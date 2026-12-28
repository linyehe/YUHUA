<?php
defined('ABSPATH') || exit;

function yh_acq_score($result) {
    $value = 0;
    foreach ($result['weights'] ?? ['identity'=>15,'market'=>15,'product'=>30,'channel'=>20] as $key=>$weight) {
        if (($result['checks'][$key]['verdict'] ?? '') === 'yes') $value += $weight;
    }
    $signals = $result['ranking'] ?? [];
    return $value + (int) round((100-array_sum($result['weights'] ?? [80])) * count(array_filter($signals))/max(1,count($signals)));
}

function yh_acq_row_hash($row) {
    return hash('sha256',wp_json_encode($row));
}

function yh_acq_eligible($row) {
    return empty($row['queue_id']) && $row['state']==='priority' && yh_lead_effective_state($row)==='priority'
        && yh_acq_contact_verified($row) && empty($row['duplicate_of'])
        && !yh_acq_find_mail(yh_lead_company_keys($row));
}

function yh_acq_review_grid($batch,$rows,$history,$filter,$data) {
    $labels = yh_lead_screening_statuses();
    $visible = array_filter($rows,static fn($row)=>!$filter || $filter===yh_lead_effective_state($row));
    $wanted = sanitize_key($_GET['view'] ?? '');
    if ($wanted==='eligible') $visible=array_filter($visible,'yh_acq_eligible');
    $page = max(1,absint($_GET['part'] ?? 1));
    $slice = array_slice($visible,($page-1)*25,25,true);
    echo '<form id="yh-members" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    wp_nonce_field('yh_members');
    echo '<input type="hidden" name="action" value="yh_members"><input type="hidden" name="batch" value="'.intval($batch).'">';
    echo '<a class="button" href="'.esc_url(yh_acq_url('review',['batch'=>$batch,'view'=>'eligible'])).'">可联系</a>';
    echo '<label><input type="checkbox" id="yh-cross"> 勾选所有符合当前筛选条件的客户（跨页）</label>';
    foreach ($visible as $index=>$row) {
        if (!isset($slice[$index]) && !isset($history[$index]) && yh_acq_eligible($row)) {
            echo '<input disabled type="hidden" class="yh-other" name="members['.($index+1).']" value="'.yh_acq_row_hash($row).'">';
        }
    }
    echo '<p style="text-align:right"><button type="button" class="button button-primary" id="yh-add">确认进入发信队列</button></p>';
    echo '<div class="yh-acq-table"><table class="widefat striped"><thead><tr><th><input aria-label="全选本页" type="checkbox" id="yh-page-all"></th>';
    foreach (['公司或店铺','国家','客户类型','主营产品','官网','商务邮箱','WA','匹配度','审核状态','操作'] as $label) echo '<th>'.$label.'</th>';
    echo '</tr></thead><tbody>';
    foreach ($slice as $index=>$row) {
        $n = $index+1;
        $result = $row['result'] ?? [];
        $disabled = isset($history[$index]) || !yh_acq_eligible($row);
        echo '<tr><td><input type="checkbox" name="members['.$n.']" aria-label="'.esc_attr($row['name']).'" value="'.yh_acq_row_hash($row).'" '.disabled($disabled,true,false).'></td>';
        foreach ([$row['name'],$result['market'] ?? '',$result['type'] ?? '',$result['checks']['product']['evidence']['quote'] ?? ''] as $value) {
            echo '<td>'.esc_html($value ?: '待核实').'</td>';
        }
        echo '<td>'.($row['website'] ? '<a target="_blank" rel="noopener noreferrer" href="'.esc_url($row['website']).'">官网 ↗</a>' : '—').'</td>';
        foreach ([$result['email'] ?? '', $result['wa'] ?? '', $result ? yh_acq_score($result) : '待评分',
            !empty($row['queue_id']) ? '已入队' : (isset($history[$index]) ? '历史重复' : $labels[yh_lead_effective_state($row)])] as $value) echo '<td>'.esc_html($value === '' ? '—' : $value).'</td>';
        echo '<td><button type="button" class="button yh-detail" aria-controls="yh-evidence-'.$n.'">审核</button><dialog id="yh-evidence-'.$n.'"><button type="button" class="button" onclick="this.closest(&quot;dialog&quot;).close()">关闭</button><h2>'.esc_html($row['name']).'</h2>';
        foreach (yh_lead_checks() as $key=>$label) {
            $check=$result['checks'][$key] ?? [];
            echo '<p><b>'.esc_html($label).'</b> · '.esc_html(yh_lead_verdicts()[$check['verdict'] ?? 'unknown']).' '.esc_html($check['evidence']['quote'] ?? '').'</p>';
        }
        foreach ($row['sources'] as $src) echo '<p><a href="'.esc_url($src['url']).'" target="_blank" rel="noopener noreferrer">'.esc_html($src['platform'] ?: $src['url']).'</a></p>';
        echo '<a class="button" href="'.esc_url(yh_acq_url('review',['batch'=>$batch,'row'=>$n,'filter'=>$filter,'part'=>$page]).'#yh-lead-row').'">补证与人工复核</a></dialog></td></tr>';
    }
    echo '</tbody></table></div>';
    for ($i=1;$i<=ceil(count($visible)/25);$i++) echo '<a class="button" href="'.esc_url(yh_acq_url('review',['batch'=>$batch,'filter'=>$filter,'part'=>$i,'view'=>$wanted])).'">'.$i.'</a> ';
    ?>
    <dialog><h2>是否确认这些公司进入我们的发信队列？</h2>
    <p></p><label>人工复核理由<input class="large-text" name="reason" required></label>
    <button type="button" class="button">取消</button> <button class="button button-primary">确认加入</button></dialog></form>
    <script>
    (() => {
        const form = document.querySelector('#yh-members');
        const dialog = form.querySelector(':scope > dialog');
        form.querySelectorAll('.yh-detail').forEach(btn=>btn.onclick=()=>document.getElementById(btn.getAttribute('aria-controls')).showModal());
        const boxes = [...form.querySelectorAll('tbody input:enabled')];
        const all = form.querySelector('#yh-page-all');
        const add = form.querySelector('#yh-add');
        const update = () => {
            const cross=form.querySelector('#yh-cross');
            const others=[...form.querySelectorAll('.yh-other')];
            others.forEach(el=>el.disabled=!cross.checked);
            const count = boxes.filter(box => box.checked).length + (cross.checked ? others.length : 0);
            add.disabled = !count;
            all.checked = count > 0 && count === boxes.length;
            all.indeterminate = count > 0 && count < boxes.length;
            add.textContent = '已选 ' + count + ' 家 · 确认进入发信队列';
            dialog.querySelector('p').textContent = '人工确认 ' + count + ' 家，只有商务邮箱已核实的客户可进入邮件起草。';
        };
        const cross = form.querySelector('#yh-cross');
        cross.onchange = () => boxes.forEach(box=>box.checked=cross.checked);
        all.onchange = () => {
            cross.checked=false;
            boxes.forEach(box => box.checked = all.checked);
        };
        form.onchange = update;
        add.onclick = () => dialog.showModal();
        dialog.querySelector('button').onclick = () => dialog.close();
        update();
    })();
    </script>
    <?php
}

function yh_acq_register_company($batch,$row,$owner) {
    global $wpdb;
    $prefix = $wpdb->prefix.'yh_acq_';
    $keys = yh_lead_company_keys($row);
    if (!$keys) return 0;
    if ($owner && is_email($row['result']['email'] ?? '')) {
        $contact_key=yh_contact_key($row['result']['email']);
        $known=get_posts(['post_type'=>'yh_inquiry','post_status'=>'private','fields'=>'ids','numberposts'=>1,
            'meta_key'=>'_yh_contact_key','meta_value'=>$contact_key]);
        if ($known && !get_post_meta($known[0],'_yh_acq_inquiry_mail',true)) return 0;
    }
    $ids = [];
    foreach ($keys as $key) {
        $id = $wpdb->get_var($wpdb->prepare("SELECT company_id FROM {$prefix}identities WHERE exclusive_hash=%s",$key));
        if ($id) $ids[$id] = true;
    }
    if (count($ids)>1) return 0;
    if ($ids) {
        $id=(int)array_key_first($ids);
        foreach ($keys as $key) {
            if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$prefix}identities WHERE exclusive_hash=%s",$key)) &&
                !$wpdb->insert($prefix.'identities',['company_id'=>$id,'kind'=>'linked','key_hash'=>$key,'exclusive_hash'=>$key])) return 0;
        }
        return $id;
    }
    if (!$wpdb->insert($prefix.'companies',['display_name'=>$row['name'],'owner_id'=>$owner,'origin_batch'=>$batch,
        'contact_stage'=>'pending','first_source'=>sanitize_text_field($row['sources'][0]['platform'] ?? '')])) return 0;
    $id = (int)$wpdb->insert_id;
    foreach ($keys as $key) {
        if (!$wpdb->insert($prefix.'identities',['company_id'=>$id,'kind'=>'legacy','key_hash'=>$key,'exclusive_hash'=>$key])) return 0;
    }
    return $id;
}

function yh_acq_build_queue($batch,$members,$reason) {
    global $wpdb;
    if (get_option('yh_acq_rollback_hold')) return new WP_Error('freeze','正在回退。');
    if (!$members || !is_array($members) || !$reason) return new WP_Error('empty_selection','请勾选并填写人工复核理由。');
    $schema = get_option('yh_acq_v2_schema') ?: yh_acq_install_schema(false);
    if (is_wp_error($schema)) return $schema;
    return yh_lead_with_lock($batch,static function () use ($batch,$members,$reason,$wpdb) {
        return yh_lead_with_lock('acquisition-mail',static function () use ($batch,$members,$reason,$wpdb) {
            $data = yh_lead_batch($batch);
            if (is_wp_error($data)) return $data;
            $owner = get_current_user_id();
            $prefix = $wpdb->prefix.'yh_acq_';
            if (in_array($data['run_summary']['state'] ?? '', ['pending','running'],true)) return new WP_Error('running','批次仍在处理。');
            $prior = yh_lead_history_matches($batch,$data['rows']);
            $queue = 0;
            $added = [];
            $skipped = [];
            foreach ($members as $n=>$hash) {
                $i = absint($n)-1;
                $row = $data['rows'][$i] ?? null;
                if (!$row || !empty($prior[$i]) || $hash!==yh_acq_row_hash($row) || !yh_acq_eligible($row)) {
                    $skipped[] = $n;
                    continue;
                }
                $company = yh_acq_register_company($batch,$row,$owner);
                if (!$company) {
                    $skipped[] = $n;
                    continue;
                }
                $key = hash('sha256','first:'.$company);
                if ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$prefix}items WHERE active_first_touch_key=%s",$key))) {
                    $skipped[] = $n;
                    continue;
                }
                if (yh_acq_is_stopped(['keys'=>yh_lead_company_keys($row),'to'=>$row['result']['email'] ?? ''])) {
                    $skipped[] = $n;
                    continue;
                }
                if (!$queue) {
                    if (!$wpdb->insert($prefix.'queues',['batch_id'=>$batch,'name'=>get_the_title($batch),'owner_id'=>$owner,'state'=>'building'])) return new WP_Error('queue','保存队列失败。');
                    $queue = $wpdb->insert_id;
                }
                if ((yh_lead_last_review($row)['status'] ?? '')!=='priority') {
                    $row['reviews'][] = ['status'=>'priority','reason'=>$reason,'user'=>$owner,'time'=>current_time('mysql')];
                }
                $channel = !empty($row['result']['email_evidence']) ? 'email' : (!empty($row['result']['wa_proof']) ? 'wa' : 'form');
                if (!$wpdb->insert($prefix.'items',['queue_id'=>$queue,'company_id'=>$company,'row_uid'=>$row['row_uid'] ?? "$batch-$n",
                    'contact_ref'=>$row['result']['email'] ?: (($row['result']['wa'] ?? '') ?: $row['result']['form']),'channel'=>$channel,
                    'review_snapshot'=>wp_json_encode(['number'=>$n,'snapshot'=>yh_acq_review_snapshot($row)]),
                    'state'=>$channel==='email'?'selected':'manual','active_first_touch_key'=>$key])) {
                    $skipped[] = $n;
                    continue;
                }
                $added[] = $n;
                $row['company_id'] = $company;
                $row['queue_id']=$queue;
                $data['rows'][$i] = $row;
            }
            if (!$queue) return new WP_Error('selection','请检查客户证据、历史记录和入队状态。');
            if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$prefix}items WHERE queue_id=%d LIMIT 1",$queue))) {
                $wpdb->delete($prefix.'queues',['id'=>$queue]);
                return new WP_Error('empty_queue','没有可入队公司。');
            }
            $saved = yh_lead_write_batch(['ID'=>$batch],$data);
            if (is_wp_error($saved)) {
                $wpdb->delete($prefix.'items',['queue_id'=>$queue]);
                $wpdb->delete($prefix.'queues',['id'=>$queue]);
                return $saved;
            }
            if (!$wpdb->update($prefix.'queues',['state'=>'selected'],['id'=>$queue])) return new WP_Error('queue','名单待核对。');
            update_post_meta($batch,'_yh_acq_selection_'.$queue,wp_slash(['added'=>$added,'skipped'=>$skipped,'owner'=>$owner,'at'=>time(),'reason'=>$reason]));
            return ['queue'=>$queue,'skipped'=>$skipped];
        });
    });
}

add_action('admin_post_yh_members',static function () {
    yh_lead_require_admin();
    yh_acq_authorize('review');
    check_admin_referer('yh_members');
    $batch = absint($_POST['batch'] ?? 0);
    $result = yh_acq_build_queue($batch,$_POST['members'] ?? [],sanitize_text_field(wp_unslash($_POST['reason'] ?? '')));
    $failed = is_wp_error($result);
    set_transient('yh_lead_notice_'.get_current_user_id(),[$failed,$failed ? $result->get_error_message() :
        '已加入队列，跳过 '.count($result['skipped']).' 家。'],60);
    wp_safe_redirect(yh_acq_url($failed?'review':'queue',['batch'=>$batch,'queue'=>$failed?0:$result['queue']]));
    exit;
});

function yh_acq_groups($batch) {
    global $wpdb;
    if (!get_option('yh_acq_v2_schema')) return;
    $prefix = $wpdb->prefix.'yh_acq_';
    $where = $batch ? $wpdb->prepare(' AND batch_id=%d',$batch) : '';
    $selected=absint($_GET['queue'] ?? 0);
    if ($selected) $where .= $wpdb->prepare(' AND id=%d',$selected);
    if ($selected) echo '<a class="button" href="'.esc_url(yh_acq_url('queue',['batch'=>$batch])).'">返回全部名单</a>';
    $queues = $wpdb->get_results("SELECT * FROM {$prefix}queues WHERE state='selected' $where ORDER BY id DESC LIMIT 50");
    foreach ($queues as $queue) {
        echo '<section class="yh-card"><h2><a href="'.esc_url(yh_acq_url('queue',['batch'=>$queue->batch_id,'queue'=>$queue->id])).'">'.esc_html($queue->name).' #'.intval($queue->id).'</a></h2>';
        if (absint($_GET['queue'] ?? 0)===(int)$queue->id) {
            $audit=get_post_meta($queue->batch_id,'_yh_acq_selection_'.$queue->id,true);
            if (!empty($audit['skipped'])) echo '<p>已跳过行号 '.esc_html(implode(', ',array_map('intval',$audit['skipped']))).' · 请复查证据、重复或停发记录。</p>';
            $items = $wpdb->get_results($wpdb->prepare("SELECT i.*,c.display_name FROM {$prefix}items i JOIN {$prefix}companies c ON c.id=i.company_id WHERE i.queue_id=%d AND i.state<>'removed'",$queue->id));
            foreach ($items as $item) echo '<p>'.esc_html($item->display_name.' · '.$item->contact_ref.' · '.($item->channel==='email'?'邮件':'人工跟进')).'</p>';
        }
        if (absint($_GET['queue'] ?? 0)===(int)$queue->id) {
            echo '<details><summary>管理入选名单</summary>';
            foreach ($items as $item) {
                if (!in_array($item->state,['selected','manual'],true)) continue;
                yh_acq_form('remove_item');
                echo '<input type="hidden" name="item" value="'.intval($item->id).'">';
                echo '<button class="button">移出 '.esc_html($item->display_name).'</button></form>';
            }
            echo '</details>';
            yh_acq_queue_options($queue);
        }
        echo '</section>';
    }
}


function yh_acq_manual_channels() {
    global $wpdb;
    if (!get_option('yh_acq_v2_schema')) return;
    $prefix=$wpdb->prefix.'yh_acq_';
    $batch=absint($_GET['batch'] ?? 0);
    $where=$batch ? $wpdb->prepare(' AND q.batch_id=%d',$batch) : '';
    $items=$wpdb->get_results("SELECT i.*,c.display_name,q.batch_id FROM {$prefix}items i JOIN {$prefix}companies c ON c.id=i.company_id
        JOIN {$prefix}queues q ON q.id=i.queue_id WHERE i.channel IN ('form','wa') AND i.state IN ('manual','stopped') AND q.state='selected' $where ORDER BY i.id DESC LIMIT 100");
    if (!$items) return;
    echo '<details class="yh-card"><summary>WhatsApp 与表单人工跟进 · '.count($items).'</summary>';
    foreach ($items as $item) {
        $audit=json_decode($item->review_snapshot,true);
        $link=yh_acq_url('review',['batch'=>$item->batch_id,'row'=>$audit['number']]);
        echo '<article><a href="'.esc_url($link).'">'.esc_html($item->display_name).'</a> · '.esc_html($item->contact_ref);
        $logs=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$prefix}events WHERE company_id=%d AND kind IN ('manual_contact','manual_reply','manual_stop') ORDER BY id",$item->company_id));
        foreach ($logs as $log) echo '<p>'.esc_html($log->occurred_at.' · '.$log->payload_ref).'</p>';
        if ($item->state==='manual') {
            yh_acq_form('manual_channel');
            echo '<input type="hidden" name="item" value="'.intval($item->id).'"><input type="hidden" name="event_key" value="'.esc_attr(wp_generate_uuid4()).'">';
            echo '<select name="activity"><option value="manual_contact">确认触达</option><option value="manual_reply">客户回信</option><option value="manual_stop">停发</option></select>';
            echo '<textarea name="note" class="large-text" required placeholder="原文或人工联系结果"></textarea><button class="button">保存跟进</button></form>';
        }
        echo '</article>';
    }
    echo '</details>';
}

add_action('admin_post_yh_acq_form',static function () {
    if (($_POST['operation'] ?? '')!=='manual_channel') return;
    yh_lead_require_admin();
    yh_acq_authorize('review');
    check_admin_referer('yh_acq_form');
    global $wpdb;
    $prefix=$wpdb->prefix.'yh_acq_';
    $input=yh_lead_request();
    $kind=$input['activity'] ?? '';
    $ref=sanitize_textarea_field($input['note'] ?? '');
    $token=$input['event_key'] ?? '';
    if (!in_array($kind,['manual_contact','manual_reply','manual_stop'],true) || !$ref || !wp_is_uuid($token)) wp_die('检查记录内容。');
    $result=yh_lead_with_lock('acquisition-mail',static function () use ($wpdb,$prefix,$input,$kind,$ref,$token) {
        $item=$wpdb->get_row($wpdb->prepare("SELECT i.*,q.batch_id FROM {$prefix}items i JOIN {$prefix}queues q ON q.id=i.queue_id WHERE i.id=%d AND i.state='manual' AND i.channel IN ('form','wa') AND q.state='selected'",absint($input['item'] ?? 0)));
        if (!$item) return new WP_Error('item','该客户已变更。');
        $event='manual:'.$token;
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$prefix}events WHERE event_key=%s",$event))) return $item->batch_id;
        $snapshot=json_decode($item->review_snapshot,true);
        $candidate=yh_acq_candidate($item->batch_id,$snapshot['number']);
        if (is_wp_error($candidate)) return $candidate;
        if ($kind!=='manual_contact') {
            yh_acq_stop_contact(['keys'=>yh_lead_company_keys($candidate[1]),'to'=>'','id'=>$item->id],$kind);
        }
        if (!$wpdb->insert($prefix.'events',['event_key'=>$event,'company_id'=>$item->company_id,'batch_id'=>$item->batch_id,
            'kind'=>$kind,'actor'=>get_current_user_id(),'occurred_at'=>gmdate('Y-m-d H:i:s'),'source'=>$item->channel,'payload_ref'=>$ref])) return new WP_Error('write','记录保存失败。');
        if ($kind==='manual_stop') $wpdb->update($prefix.'items',['state'=>'stopped'],['id'=>$item->id]);
        return $item->batch_id;
    });
    if (is_wp_error($result)) wp_die(esc_html($result->get_error_message()));
    wp_safe_redirect(yh_acq_url('crm',['batch'=>$result]));
    exit;
},3);


add_action('admin_post_yh_acq_form',static function () {
    if (($_POST['operation'] ?? '')!=='remove_item') return;
    yh_lead_require_admin();
    yh_acq_authorize('review');
    check_admin_referer('yh_acq_form');
    global $wpdb;
    $prefix=$wpdb->prefix.'yh_acq_';
    $item_id=absint($_POST['item'] ?? 0);
    $item=$wpdb->get_row($wpdb->prepare("SELECT i.*,q.batch_id FROM {$prefix}items i JOIN {$prefix}queues q ON q.id=i.queue_id WHERE i.id=%d",$item_id));
    if (!$item || !in_array($item->state,['selected','manual'],true)) wp_die('名单已变化。');
    $result=yh_lead_with_lock($item->batch_id,static function () use ($item,$prefix,$wpdb) {
        return yh_lead_with_lock('acquisition-mail',static function () use ($item,$prefix,$wpdb) {
            $snapshot=json_decode($item->review_snapshot,true);
            $data=yh_lead_batch($item->batch_id);
            if (is_wp_error($data)) return $data;
            $offset=$snapshot['number']-1;
            if (empty($data['rows'][$offset]) || yh_acq_find_mail(yh_lead_company_keys($data['rows'][$offset]))) return new WP_Error('already','请先核对已有邮件。');
            if (!$wpdb->update($prefix.'items',['state'=>'removed','active_first_touch_key'=>null],
                ['id'=>$item->id,'state'=>$item->state,'queue_id'=>$item->queue_id])) return new WP_Error('stale','客户状态已变化。');
            unset($data['rows'][$offset]['queue_id']);
            return yh_lead_write_batch(['ID'=>$item->batch_id],$data);
        });
    });
    if (is_wp_error($result)) wp_die(esc_html($result->get_error_message()));
    wp_safe_redirect(yh_acq_url('queue',['batch'=>$item->batch_id,'queue'=>$item->queue_id]));
    exit;
},3);
