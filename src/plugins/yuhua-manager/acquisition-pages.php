<?php
defined('ABSPATH') || exit;

function yh_acq_notice() {
    $key = 'yh_lead_notice_' . get_current_user_id();
    if ($notice = get_transient($key)) {
        delete_transient($key);
        printf('<div class="notice notice-%s"><p>%s</p></div>', $notice[0] ? 'error' : 'success', esc_html($notice[1]));
    }
}

function yh_acq_navigation($current, $batch = 0) {
    echo '<nav class="yh-acq-nav" aria-label="AI 获客工作流"><ol>';
    foreach (yh_acq_steps() as $step => [, $title]) {
        $args = $batch && $step!=='search' ? ['batch' => $batch] : [];
        if (!empty($_GET['queue']) && in_array($step,['queue','confirm'],true)) $args['queue']=absint($_GET['queue']);
        printf('<li><a href="%s"%s>%s</a></li>', esc_url(yh_acq_url($step, $args)),
            $current === $step ? ' aria-current="step"' : '', esc_html($title));
    }
    echo '</ol></nav>';
}

function yh_acq_review_page() {
    yh_lead_require_admin();
    $batch = absint($_GET['batch'] ?? 0);
    yh_admin_start('客户审核');
    yh_acq_navigation('review', $batch);
    yh_acq_notice();
    $latest = get_posts(['post_type'=>'yh_lead_batch','post_status'=>'private','numberposts'=>1,'fields'=>'ids']);
    $active = $batch ?: ($latest[0] ?? 0);
    echo '<nav class="nav-tab-wrapper"><a class="nav-tab '.($batch?'nav-tab-active':'').'" href="'.esc_url(yh_acq_url('review', ['batch'=>$active])).'">当前审核</a><a class="nav-tab '.(!$batch?'nav-tab-active':'').'" href="'.esc_url(yh_acq_url('review')).'">历史记录</a></nav>';
    if ($batch) {
        $data = yh_lead_batch($batch);
        if (!is_wp_error($data) && in_array($data['run_summary']['state'] ?? '', ['pending','running'],true)) {
            yh_acq_progress($batch);
            echo '</div>';
            return;
        }
    }
    if ($batch) {
        echo '<p><a class="button" href="' . esc_url(yh_acq_url('review')) . '">返回审核批次</a></p>';
        if (!is_wp_error($data) && isset($data['run_summary'])) {
            $run=$data['run_summary'];
            if (!empty($run['diagnostics'])) {
                echo '<details class="yh-card"><summary>批次 #'.intval($batch).' · 接口诊断</summary>';
                foreach ($run['diagnostics'] as $line) echo '<p>'.esc_html($line).'</p>';
                echo '</details>';
            }
            if ($run['state']==='paused') yh_acq_job_buttons($batch,false);
            echo '<details class="yh-card"><summary>搜索详情 · '.intval($run['round']).' 轮</summary>';
            foreach (array_merge($run['queries'] ?? [],$run['errors'] ?? []) as $line) echo '<p>'.esc_html($line).'</p>';
            echo '</details>';
        }
        yh_lead_batch_page($batch, true);
    } else {
        $page = max(1, absint($_GET['list_page'] ?? 1));
        $keyword=sanitize_text_field(wp_unslash($_GET['keyword'] ?? ''));
        echo '<form method="get"><input type="hidden" name="page" value="yh-lead-review"><input type="search" name="keyword" placeholder="按批次名称搜索" value="'.esc_attr($keyword).'"> <button class="button">查找批次</button></form>';
        $query = new WP_Query(['s'=>$keyword,'search_columns'=>['post_title'],'post_type' => 'yh_lead_batch', 'post_status'=>'private', 'posts_per_page'=>20, 'paged'=>$page]);
        echo '<section class="yh-card"><h2>按批次审核</h2><p>查看候选证据、保存人工复核、勾选客户加入队列。</p>';
        if (!$query->posts) echo '<p>暂无批次。请先在「AI 搜索」搜索客户或导入名单。</p>';
        echo '<div class="yh-acq-table"><table class="widefat striped"><thead><tr><th>批次名称</th><th>日期</th><th>市场及产品</th><th>状态</th><th>候选</th><th>可联系</th><th>操作</th></tr></thead><tbody>';
        foreach ($query->posts as $post) {
            $data = yh_lead_batch($post->ID);
            if (is_wp_error($data)) continue;
            $rows = yh_lead_sorted_rows($data['rows']);
            $count = 0;
            foreach ($rows as $row) {
                if (yh_lead_effective_state($row)==='priority' && yh_acq_contact_verified($row)) $count++;
            }
            $status = $data['run_summary']['state'] ?? 'history';
            $label = ['history'=>'历史','pending'=>'排队中','running'=>'搜索中','completed'=>'已完成','partial'=>'部分完成','failed'=>'未达标'];
            echo '<tr>';
            foreach ([$post->post_title,$post->post_date,trim(($data['search']['market'] ?? '').' '.($data['search']['keywords'] ?? '')) ?: '导入名单',
                $label[$status] ?? $status,count($rows),$count] as $value) echo '<td>'.esc_html($value).'</td>';
            echo '<td><a href="'.esc_url(yh_acq_url('review',['batch'=>$post->ID])).'">查看</a></td></tr>';
        }
        echo '</tbody></table></div>';
        yh_acq_pagination('review', $page, $query->max_num_pages);
        echo '</section>';
    }
    echo '</div>';
}

function yh_acq_form($operation, $id = 0) {
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    printf('<input type="hidden" name="action" value="yh_acq_form"><input type="hidden" name="operation" value="%s">', esc_attr($operation));
    if ($id) printf('<input type="hidden" name="mail" value="%d">', $id);
    wp_nonce_field('yh_acq_form');
}

function yh_acq_approval_form($batch, $row_number, $row, $draft) {
    echo '<p>收件邮箱 ' . esc_html($row['result']['email']) . '</p>';
    yh_acq_form('approve');
    printf('<input type="hidden" name="batch" value="%d"><input type="hidden" name="row" value="%d">', $batch, $row_number);
    printf('<input type="hidden" name="snapshot" value="%s">', esc_attr(yh_acq_review_snapshot($row)));
    ?>
    <p><label>邮件主题<input class="large-text" name="subject" value="<?php echo esc_attr($draft['subject']); ?>" maxlength="420" required></label></p>
    <p><label>邮件正文<textarea class="large-text" name="body" rows="8" maxlength="9000" required><?php echo esc_textarea($draft['body']); ?></textarea></label></p>
    <p><label><input type="checkbox" name="approved" value="1"> 我已核对公开商务邮箱、证据及这封邮件</label></p>
    <button type="submit" name="intent" value="approve" class="button button-primary">审批并加入队列</button>
    <button type="submit" name="intent" value="draft" class="button">保存草稿</button>
    </form>
    <?php
}

function yh_acq_pagination($step, $page, $max) {
    foreach ([$page - 1 => '上一页', $page + 1 => '下一页'] as $number => $label) {
        if ($number >= 1 && $number <= $max) {
            printf(' <a class="button" href="%s">%s</a>', esc_url(yh_acq_url($step, ['list_page' => $number,'batch'=>absint($_GET['batch'] ?? 0),'keyword'=>sanitize_text_field(wp_unslash($_GET['keyword'] ?? ''))])), esc_html($label));
        }
    }
}

function yh_acq_mail_list($step) {
    $page = max(1, absint($_GET['list_page'] ?? 1));
    $scope = [];
    if ($batch = absint($_GET['batch'] ?? 0)) {
        $scope['meta_key'] = '_yh_acq_batch';
        $scope['meta_value'] = $batch;
    }
    $query = new WP_Query($scope + ['post_type'=>'yh_acq_mail', 'post_status'=>'private', 'posts_per_page'=>20, 'paged'=>$page,
        'meta_query'=>[['key'=>'_yh_acq_mail','compare'=>'EXISTS']]]);
    if (!$query->posts) {
        echo '<p>暂无发信记录。请先在「客户审核」审批邮件。</p>';
        return;
    }
    echo '<div class="yh-acq-table"><table class="widefat striped"><thead><tr><th>公司</th><th>来源</th><th>商务邮箱</th><th>发信状态</th><th>操作</th></tr></thead><tbody>';
    foreach ($query->posts as $post) {
        $mail = yh_acq_mail($post->ID);
        if (!$mail) continue;
        printf('<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td><a href="%s" >查看记录</a></td></tr>',
            esc_html($mail['company']), esc_html($mail['source']), esc_html($mail['to']),
            esc_html(yh_acq_mail_states()[$mail['state']]), esc_url(yh_acq_url($step, ['mail' => $mail['id']])));
    }
    echo '</tbody></table></div>';
    yh_acq_pagination($step, $page, $query->max_num_pages);
}

function yh_acq_confirm_page() {
    yh_lead_require_admin();
    yh_admin_start('开发信确认');
    yh_acq_navigation('confirm', absint($_GET['batch'] ?? 0));
    yh_acq_notice();
    $mail = yh_acq_mail(absint($_GET['mail'] ?? 0));
    if (empty($_GET['queue']) && !$mail && get_option('yh_acq_v2_schema')) {
        global $wpdb;
        $batch = absint($_GET['batch'] ?? 0);
        $clause=$batch ? $wpdb->prepare(' AND batch_id=%d',$batch) : '';
        $groups=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}yh_acq_queues WHERE state='selected' $clause ORDER BY id DESC LIMIT 50");
        echo '<section class="yh-card"><h2>按名单确认</h2>';
        foreach ($groups as $group) {
            echo '<p><a href="'.esc_url(yh_acq_url('confirm',['queue'=>$group->id,'batch'=>$group->batch_id])).'">'.esc_html($group->name).' #'.intval($group->id).'</a></p>';
        }
        echo '</section>';
    }
    if (!empty($_GET['queue'])) {
        global $wpdb;
        $qid=absint($_GET['queue']);
        $parent=get_option('yh_acq_v2_schema') ? $wpdb->get_var($wpdb->prepare("SELECT batch_id FROM {$wpdb->prefix}yh_acq_queues WHERE id=%d",$qid)) : 0;
        if (!$parent || (!empty($_GET['batch']) && intval($parent)!==absint($_GET['batch']))) echo '<p>请核实队列所属批次。</p>';
        else yh_acq_drafts_view($qid);
    }
    elseif (!empty($mail['queue_id'])) yh_acq_drafts_view($mail['queue_id']);
    elseif ($mail) yh_acq_mail_summary($mail);
    else yh_acq_mail_list('confirm');
    echo '</div>';
}

function yh_acq_queue_page() {
    yh_lead_require_admin();
    yh_admin_start('发信队列');
    $batch = absint($_GET['batch'] ?? 0);
    yh_acq_navigation('queue',$batch);
    yh_acq_groups($batch);
    yh_acq_profile_form();
    if (get_option('yh_acq_v2_schema')) {
        global $wpdb;
        $prefix=$wpdb->prefix.'yh_acq_';
        foreach (array_keys(yh_acq_profiles()['emails']) as $address) {
            $status=get_option('yh_acq_sync_status_'.md5(strtolower($address)),[]);
            $last=empty($status['success']) ? '暂无成功记录' : wp_date('Y-m-d H:i',$status['success']);
            $unknown=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$prefix}deliveries WHERE state='unknown' AND sender_id=%s",$address));
            $frozen=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$prefix}dispatches WHERE state='frozen' AND sender_id=%s",$address));
            echo '<p>'.esc_html($address.' · 最近同步成功 '.$last.' · 待核对 '.($unknown ?? '未知').' · 已冻结批次 '.($frozen ?? '未知')).'</p>';
            if (!empty($status['error'])) {
                echo '<p class="yh-warning">'.esc_html('同步异常 '.$status['error'].'，请核对账号授权和原始会话，待核对邮件请勿重复提交。').'</p>';
            }
        }
    }
    yh_acq_notice();
    $settings = yh_acq_sender();
    $mail = yh_acq_mail(absint($_GET['mail'] ?? 0));
    echo '<details class="yh-card"><summary>邮箱授权与每日额度</summary>';
    if (!yh_acq_dispatch_armed() || yh_acq_send_protected(['to'=>$settings['email'], 'subject'=>'', 'body'=>''], $settings['email'])) {
        echo '<p class="yh-warning">服务器邮件保护已启用。可以审批和查看队列，实际发送处于关闭状态。</p>';
    }
    echo '<p>服务商 Gmail / Google Workspace · ';
    echo yh_acq_gmail_credentials() ? '服务器已配置授权凭据，发送时核对实际邮箱。' : '服务器尚未配置 Gmail 授权。';
    echo '</p>';
    yh_acq_form('sender');
    ?>
    <p><label>发件邮箱（可留空） <input type="email" name="email" value="<?php echo esc_attr($settings['email']); ?>" autocomplete="off"></label></p>
    <p><label>每日上限 <input type="number" name="daily_limit" min="1" max="100" required value="<?php echo (int)$settings['daily_limit']; ?>"></label></p>
    <p><label><input type="checkbox" name="automatic" value="1" <?php checked($settings['automatic']); ?>> 授权后自动处理已审批邮件</label></p>
    <p><button type="submit" class="button">保存发件设置</button></p>
    </form></details>
    <?php
    echo '<section class="yh-card"><h2>已审批邮件</h2>';
    if (!$mail) {
        yh_acq_mail_list('queue');
    } else {
        yh_acq_mail_summary($mail);
        if ($mail['state'] === 'queued' && $settings['email'] && yh_acq_gmail_credentials()
            && !yh_acq_send_protected($mail, $settings['email'])) {
            yh_acq_form('send', $mail['id']);
            echo '<button class="button button-primary">交给 Gmail 发送</button></form>';
        }
        if (in_array($mail['state'], ['queued', 'blocked', 'approved'], true)) {
            yh_acq_form('cancel', $mail['id']);
            echo '<button class="button">撤回审批</button></form>';
        }
        if (!empty($mail['from'])) {
            yh_acq_form('sync', $mail['id']);
            echo '<button class="button">核对 Gmail 回执和回信</button></form>';
        }
        printf('<p><a class="button" href="%s">查看 CRM 跟进</a> <a class="button" href="%s">返回队列</a></p>',
            esc_url(yh_acq_url('crm', ['mail'=>$mail['id']])), esc_url(yh_acq_url('queue')));
    }
    echo '</section></div>';
}

function yh_acq_mail_summary($mail) {
    printf('<h3>%s</h3><p>%s · %s</p><p>%s</p>', esc_html($mail['company']), esc_html($mail['to']),
        esc_html($mail['source']), esc_html(yh_acq_mail_states()[$mail['state']]));
    if (!empty($mail['provider_id'])) {
        printf('<p>Gmail 回执编号 <code>%s</code>。服务商已接收，送达未确认。</p>', esc_html($mail['provider_id']));
    }
    printf('<details><summary>查看审批后的邮件</summary><p>%s</p><p>%s</p></details>',
        esc_html($mail['subject']), nl2br(esc_html($mail['body'])));
}

function yh_acq_pipeline($inquiry_id = 0) {
    $status = $inquiry_id ? get_post_meta($inquiry_id, '_yh_status', true) : '';
    $current = match ($status) { 'new','contacted'=>'clarify','quoted'=>'quote','sample'=>'sample','won','closed'=>'done',default=>'' };
    echo '<ol class="yh-acq-pipeline" aria-label="商机阶段">';
    foreach (['clarify'=>'待澄清','quote'=>'报价','sample'=>'寄样','done'=>'成交或关闭'] as $key => $label) {
        printf('<li%s>%s</li>', $key === $current ? ' aria-current="step"' : '', esc_html($label));
    }
    echo '</ol>';
}

function yh_acq_crm_page() {
    yh_lead_require_admin();
    yh_admin_start('CRM 跟进');
    yh_acq_navigation('crm',absint($_GET['batch'] ?? 0));
    yh_acq_reminders();
    yh_acq_manual_channels();
    yh_acq_inbox_notices();
    yh_acq_notice();
    $mail = yh_acq_mail(absint($_GET['mail'] ?? 0));
    if (!$mail) {
        yh_acq_pipeline();
        yh_acq_metrics();
        echo '<section class="yh-card"><h2>获客跟进</h2><p><a class="button" href="' . esc_url(admin_url('edit.php?post_type=yh_inquiry')) . '">打开现有询盘与客户</a></p>';
        yh_acq_mail_list('crm');
        echo '</section></div>';
        return;
    }
    $inquiries = get_posts(['post_type'=>'yh_inquiry', 'post_status'=>'private', 'numberposts'=>-1,
        'meta_key'=>'_yh_acq_inquiry_mail', 'meta_value'=>$mail['id']]);
    $linked_replies = [];
    yh_acq_company_timeline($mail);
    echo '<section class="yh-card"><h2>关联商机</h2>';
    if (!$inquiries) {
        yh_acq_pipeline();
        echo '<p>暂无已确认询盘。客户明确询问某款产品的报价、样品、规格或供货条件时，由跟进负责人确认并计入。</p>';
    }
    foreach ($inquiries as $inquiry) {
        printf('<p><a href="%s">%s · 打开现有 CRM 跟进</a></p>', esc_url(get_edit_post_link($inquiry->ID, 'raw')), esc_html($inquiry->post_title));
        yh_acq_pipeline($inquiry->ID);
        $linked_replies[] = get_post_meta($inquiry->ID, '_yh_acq_reply_key', true);
    }
    echo '</section><section class="yh-card"><h2>回信与发信事件</h2>';
    yh_acq_mail_summary($mail);
    echo '<ol class="yh-acq-events">';
    $replies = [];
    $labels = ['delivery_review'=>'投递报告待核对','unmatched_reply'=>'回信待人工分派','follow'=>'人工跟进','draft'=>'草稿','edited'=>'编辑','dispatch'=>'确认发送','linked'=>'关联商机','automatic_reply'=>'自动应答','approved'=>'审批','attempt'=>'发信提交','accepted'=>'服务商回执','reply'=>'客户回信',
        'bounce'=>'硬退信','optout'=>'停止联系请求','stop'=>'人工停发','cancelled'=>'撤回','blocked'=>'复核变更','inquiry'=>'有效询盘'];
    foreach (array_reverse($mail['events']) as $event) {
        printf('<li><b>%s</b> · %s<p>%s</p></li>', esc_html($labels[$event['type']] ?? $event['type']),
            esc_html(wp_date('Y-m-d H:i', $event['provider_at'] ?? $event['at'])), nl2br(esc_html($event['text'])));
        if ($event['type'] === 'linked') $linked_replies[]=$event['reply_key'];
        if ($event['type'] === 'reply' && !in_array($event['key'], $linked_replies, true)) $replies[] = $event;
    }
    echo '</ol>';
    if ($replies) yh_acq_inquiry_form($mail, $replies);
    yh_acq_form('event', $mail['id']);
    ?>
    <h3>补录回信或停发事件</h3>
    <input type="hidden" name="event_key" value="<?php echo esc_attr(wp_generate_uuid4()); ?>">
    <label>类型 <select name="event_type"><option value="reply">客户回信</option><option value="bounce">硬退信</option><option value="optout">停止联系请求</option><option value="stop">人工停发</option></select></label>
    <p><label>原文或原因<textarea class="large-text" name="event_text" rows="3" maxlength="16000" required></textarea></label></p>
    <p><button class="button">归档并停止自动触达</button></p>
    </form>
    <p><a class="button" href="<?php echo esc_url(yh_acq_url('crm')); ?>">返回 CRM 跟进</a></p>
    </section></div>
    <?php
}

function yh_acq_inquiry_form($mail, $replies) {
    $user = wp_get_current_user();
    yh_acq_form('confirm', $mail['id']);
    ?>
    <h3>确认有效询盘</h3>
    <p>跟进负责人 <?php echo esc_html($user->display_name); ?></p>
    <p><label>客户原始回信 <select name="reply_key" required>
        <?php foreach ($replies as $reply) : ?>
            <option value="<?php echo esc_attr($reply['key']); ?>"><?php echo esc_html(wp_trim_words($reply['text'], 16)); ?></option>
        <?php endforeach; ?>
    </select></label></p>
    <p><label>明确询问的产品或型号 <input name="product" type="text" maxlength="300" required></label></p>
    <p><label>采购需求 <select name="kind" required>
        <?php foreach (yh_acq_inquiry_types() as $key => $label) : ?>
            <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
        <?php endforeach; ?>
    </select></label></p>
    <p><label><input type="checkbox" name="confirmed" value="1" required> 我已核对原文，确认客户明确询问此产品的采购条件</label></p>
    <p><button class="button button-primary">确认为有效询盘并写入 CRM</button></p>
    </form>
    <?php
}

function yh_acq_weekly_companies($from, $to) {
    $groups = [];
    $lookup = [];
    $page = 1;
    $start = gmdate('Y-m-d H:i:s', $from);
    $end = gmdate('Y-m-d H:i:s', $to);
    do {
        $batches = new WP_Query(['post_type'=>'yh_lead_batch', 'post_status'=>'private',
            'posts_per_page'=>100, 'paged'=>$page++, 'orderby'=>'ID', 'order'=>'ASC',
            'date_query'=>[['column'=>'post_date_gmt', 'before'=>$end, 'inclusive'=>false]]]);
        foreach ($batches->posts as $post) {
            $batch = json_decode($post->post_content, true);
            foreach ($batch['rows'] ?? [] as $position=>$row) {
                if (!empty($row['duplicate_of'])) continue;
                $at = $row['verified_at'] ?? $post->post_date_gmt;
                if ($at >= $end || yh_lead_effective_state($row)!=='priority' || !yh_acq_contact_verified($row)) continue;
                $keys = yh_lead_company_keys($row);
                if (!$keys) continue;
                $source = yh_acq_source($batch, $row);
                $matches = array_values(array_unique(array_intersect_key($lookup, array_fill_keys($keys, true))));
                $id = $matches ? array_shift($matches) : $keys[0];
                $group = $groups[$id] ?? ['at'=>$at, 'source'=>$source, 'keys'=>[]];
                if ($at < $group['at']) { $group['at'] = $at; $group['source'] = $source; }
                foreach ($matches as $other) {
                    if ($groups[$other]['at'] < $group['at']) {
                        $group['at'] = $groups[$other]['at'];
                        $group['source'] = $groups[$other]['source'];
                        $group=array_merge($group,array_intersect_key($groups[$other],array_flip(['batch','row','name'])));
                    }
                    $keys = array_merge($keys, $groups[$other]['keys']);
                    unset($groups[$other]);
                }
                if (empty($group['batch']) || $group['at']===$at) {
                    $group['batch']=$post->ID;
                    $group['row']=$position+1;
                    $group['name']=$row['name'];
                }
                foreach ($keys as $key) $lookup[$key] = $id;
                $group['keys'] = array_values(array_unique(array_merge($group['keys'], $keys)));
                $groups[$id] = $group;
            }
        }
    } while ($page <= $batches->max_num_pages);
    return array_filter($groups,static fn($entry)=>$entry['at'] >= $start);
}

function yh_acq_weekly_events($from, $to, &$counts) {
    $page = 1;
    do {
        $results = new WP_Query(['post_type'=>'yh_acq_mail', 'post_status'=>'private', 'posts_per_page'=>100,
            'paged'=>$page++, 'orderby'=>'ID', 'order'=>'ASC']);
        foreach ($results->posts as $post) {
            $mail = yh_acq_mail($post->ID);
            if (!$mail) continue;
            $source = $mail['source'];
            $sent = $mail['accepted_at'] ?? 0;
            if ($sent >= $from && $sent < $to) {
                $counts[$source]['sent'] = ($counts[$source]['sent'] ?? 0) + 1;
            }
            $company_key = $mail['company_id'] ?? (get_post_meta($post->ID,'_yh_acq_company_id',true) ?: ($mail['keys'][0] ?? $mail['id']));
            foreach ($mail['events'] as $event) {
                $time = $event['provider_at'] ?? $event['at'];
                if (in_array($event['type'],['delivered','reply','manual_contact'],true) && $time >= $from && $time < $to && empty($reached[$company_key])) {
                    $reached[$company_key]=true;
                    $counts[$source]['reached']=($counts[$source]['reached'] ?? 0)+1;
                }
                if ($event['type'] === 'reply' && $time >= $from && $time < $to && empty($replies[$company_key])) {
                    $replies[$company_key]=true;
                    $counts[$source]['reply'] = ($counts[$source]['reply'] ?? 0) + 1;
                    break;
                }
            }
        }
    } while ($page <= $results->max_num_pages);
    if (get_option('yh_acq_v2_schema')) {
        global $wpdb;
        $manual=$wpdb->get_results($wpdb->prepare("SELECT company_id,kind,source FROM {$wpdb->prefix}yh_acq_events WHERE occurred_at >= %s AND occurred_at < %s AND kind IN ('manual_contact','manual_reply') ORDER BY id",gmdate('Y-m-d H:i:s',$from),gmdate('Y-m-d H:i:s',$to)));
        foreach ($manual as $event) {
            $company_id=$event->company_id;
            $channel=$event->source;
            if (empty($reached[$company_id])) {
                $counts[$channel]['reached']=($counts[$channel]['reached'] ?? 0)+1;
                $reached[$company_id]=true;
            }
            if ($event->kind==='manual_reply' && empty($replies[$company_id])) {
                $counts[$channel]['reply']=($counts[$channel]['reply'] ?? 0)+1;
                $replies[$company_id]=true;
            }
        }
    }
    $inquiries = get_posts(['post_type'=>'yh_inquiry','post_status'=>'private','numberposts'=>-1,
        'meta_query'=>[['key'=>'_yh_acq_confirmed_at','value'=>[$from, $to - 1],'compare'=>'BETWEEN','type'=>'NUMERIC']]]);
    foreach ($inquiries as $inquiry) {
        $mail = yh_acq_mail((int)get_post_meta($inquiry->ID, '_yh_acq_inquiry_mail', true));
        if ($mail) {
            $source=$mail['source'];
            $counts[$source]['inquiry']=($counts[$source]['inquiry'] ?? 0)+1;
            $company=$mail['company_id'] ?? (get_post_meta($mail['id'],'_yh_acq_company_id',true) ?: ($mail['keys'][0] ?? $mail['id']));
            if (!isset($qualified[$company])) {
                $qualified[$company]=true;
                $counts[$source]['qualified']=($counts[$source]['qualified'] ?? 0)+1;
            }
        }
    }
}

function yh_acq_metrics() {
    $today = new DateTimeImmutable('today', wp_timezone());
    $requested = $_GET['week'] ?? '';
    $week = is_string($requested) ? DateTimeImmutable::createFromFormat('!Y-m-d', $requested, wp_timezone()) : false;
    if (!$week || $week->format('Y-m-d') !== $requested || $week > $today || $week < $today->modify('-2 years')) {
        $week = $today;
    }
    $week = $week->modify('monday this week');
    $end = $week->modify('+1 week');
    $from = $week->getTimestamp();
    $to = $end->getTimestamp();
    $companies = yh_acq_weekly_companies($from, $to);
    $counts = [];
    foreach ($companies as $company) $counts[$company['source']]['verified'] = ($counts[$company['source']]['verified'] ?? 0) + 1;
    yh_acq_weekly_events($from, $to, $counts);
    ksort($counts);
    echo '<details class="yh-card"><summary>按获客批次查看累计转化</summary>';
    foreach (yh_acq_batch_report($from,$to) as $id=>$totals) {
        $rate=$totals['reached'] ? round(100*$totals['inquiries']/$totals['reached'],1).'%' : '—';
        $budget=get_post_meta($id,'_yh_actual_cost',true);
        $unit=$totals['added'] && is_numeric($budget) ? number_format((float)$budget/$totals['added'],2) : '—';
        echo '<p><a href="'.esc_url(yh_acq_url('review',['batch'=>$id])).'">'.esc_html(get_the_title($id)).'</a> · '.
            esc_html('累计核实触达 '.$totals['reached'].' 家 · 询盘公司 '.$totals['inquiries'].' 家 · 转化 '.$rate.' · 单家成本 '.$unit).'</p>';
    }
    echo '</details>';
    ?>
    <section class="yh-card"><h2>获客周报</h2>
    <p><b><?php echo count($companies); ?> 家</b> · 本周去重且有已核实公开商务联系方式的公司数</p>
    <p><?php echo esc_html($week->format('Y-m-d') . ' 至 ' . $end->modify('-1 day')->format('Y-m-d')); ?>
        · <a href="<?php echo esc_url(yh_acq_url('crm', ['week'=>$week->modify('-1 week')->format('Y-m-d')])); ?>">上一周</a>
        <?php if ($end <= $today) : ?> · <a href="<?php echo esc_url(yh_acq_url('crm', ['week'=>$end->format('Y-m-d')])); ?>">下一周</a><?php endif; ?></p>
    <div class="yh-acq-table"><table class="widefat striped"><thead><tr><th>来源</th><th>可联系公司</th><th>服务商已接收</th><th>已核实触达</th><th>回复公司</th><th>有效询盘</th><th>询盘公司</th></tr></thead><tbody>
    <?php foreach ($counts as $source => $row) : ?>
        <tr><td><?php echo esc_html($source); ?></td><td><?php echo (int)($row['verified'] ?? 0); ?></td><td><?php echo (int)($row['sent'] ?? 0); ?></td>
            <td><?php echo isset($row['reached']) ? intval($row['reached']) : '未知'; ?></td><td><?php echo (int)($row['reply'] ?? 0); ?></td><td><?php echo (int)($row['inquiry'] ?? 0); ?></td><td><?php echo intval($row['qualified'] ?? 0); ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$counts) : ?><tr><td colspan="7">本周还没有记录。</td></tr><?php endif; ?>
    </tbody></table></div>
    <details><summary>本周新增公司与归属证据</summary>
    <?php foreach ($companies as $company) {
        echo '<p>'.esc_html($company['source'].' · '.$company['at']).' ';
        if (!empty($company['batch'])) echo '<a href="'.esc_url(yh_acq_url('review',['batch'=>$company['batch'],'row'=>$company['row']])).'">'.esc_html($company['name']).'</a>';
        echo '</p>';
    } ?>
    </details>
    <p class="description">新增公司按首次达标来源归属。已接收按服务商回执计数，触达按送达证据、真实回复或人工确认计算。回复按周每家公司计一次，有效询盘按负责人确认的 CRM 记录计数。</p>
    </section>
    <?php
}


function yh_acq_batch_report($from,$to) {
    $batches=get_posts(['post_type'=>'yh_lead_batch','post_status'=>'private','numberposts'=>-1,'fields'=>'ids',
        'date_query'=>[['column'=>'post_date_gmt','after'=>gmdate('Y-m-d H:i:s',$from),'before'=>gmdate('Y-m-d H:i:s',$to-1),'inclusive'=>true]]]);
    $stats=[];
    foreach ($batches as $batch) {
        $data=yh_lead_batch($batch);
        if (is_wp_error($data)) continue;
        $rows=yh_lead_sorted_rows($data['rows']);
        $history=yh_lead_history_matches($batch,$rows);
        $added=0;
        foreach ($rows as $idx=>$row) {
            if (!isset($history[$idx]) && yh_lead_effective_state($row)==='priority' && yh_acq_contact_verified($row)) $added++;
        }
        $reached=[];
        $inquiries=[];
        $mails=get_posts(['post_type'=>'yh_acq_mail','post_status'=>'private','numberposts'=>-1,'fields'=>'ids',
            'meta_key'=>'_yh_acq_batch','meta_value'=>$batch]);
        foreach ($mails as $id) {
            $mail=yh_acq_mail($id);
            if (!$mail || $mail['batch']!=$batch) continue;
            $company=$mail['company_id'] ?? (get_post_meta($id,'_yh_acq_company_id',true) ?: ($mail['keys'][0] ?? $id));
            foreach ($mail['events'] as $event) {
                if (in_array($event['type'],['reply','delivered','manual_contact'],true)) $reached[$company]=true;
                if ($event['type']==='inquiry' && get_post_status($event['inquiry'] ?? 0)==='private') $inquiries[$company]=true;
            }
        }
        global $wpdb;
        if (get_option('yh_acq_v2_schema')) {
            $manual=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT company_id FROM {$wpdb->prefix}yh_acq_events WHERE batch_id=%d AND kind IN ('manual_contact','manual_reply')",$batch));
            foreach ($manual as $company) $reached[$company]=true;
        }
        $stats[$batch]=['added'=>$added,'reached'=>count($reached),'inquiries'=>count(array_intersect_key($inquiries,$reached))];
    }
    return $stats;
}
