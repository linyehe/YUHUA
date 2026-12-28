<?php
defined('ABSPATH') || exit;

function yh_acq_model_signature() {
    $config=yh_lead_config();
    return hash('sha256',($config['model'] ?? '').'|'.($config['url'] ?? ''));
}

function yh_acq_search_start($input) {
    if (!yh_acq_discovery_enabled()) return new WP_Error('paused','搜索已暂停。');
    if (!yh_acq_jobs_enabled()) return new WP_Error('frozen','管理员已暂停后台任务，请稍后重试。');
    $token = $input['token'] ?? '';
    if (!is_string($token) || !wp_is_uuid($token)) return new WP_Error('invalid_token', '请刷新后重试。');
    $market = sanitize_text_field($input['search_market'] ?? '');
    $product = sanitize_text_field($input['search_product'] ?? '');
    $goal = sanitize_text_field($input['goal'] ?? '');
    $name = sanitize_text_field($input['name'] ?? '') ?: "$market · $product · " . current_time('Y-m-d H:i:s');
    if (strlen($name)>600 || !$market || !$product || strlen($market)>150 || strlen($product)>300 || strlen($goal)>450) {
        return new WP_Error('invalid_search', '请填写目标市场和产品，适当缩短搜索目标。');
    }
    if (!yh_lead_discovery_key()) return new WP_Error('missing_api', '请先配置模型。');
    if (!get_option('yh_acq_v2_schema')) {
        $schema = yh_lead_with_lock('yh_acq_install',static fn()=>yh_acq_install_schema(false));
        if (is_wp_error($schema)) return $schema;
    }
    $owner = get_current_user_id();
    $hash = hash('sha256', wp_json_encode([$market,$product,$goal,$input['name'] ?? '',$owner]));
    return yh_lead_with_lock($token, static function () use ($token,$owner,$hash,$name,$market,$product,$goal) {
        global $wpdb;
        $table = $wpdb->prefix . 'yh_acq_jobs';
        $job = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE dedupe_key=%s", $token));
        if ($job && $job->payload_hash !== $hash) return new WP_Error('conflict', '请求参数已变化，请刷新。');
        if ($job && $job->batch_id) return (int)$job->batch_id;
        if (!$job && !$wpdb->insert($table, ['kind'=>'search','dedupe_key'=>$token,'payload_hash'=>$hash,
            'state'=>'creating','owner_id'=>$owner])) return new WP_Error('create_job','无法保存任务。');
        $rules = yh_lead_rules();
        $rules['markets'] = $market;
        $rules['weights']=get_option('yh_acq_weights',['identity'=>15,'market'=>15,'product'=>30,'channel'=>20]);
        $sources = array_keys(yh_lead_discovery_sources());
        $strategy = get_option('yh_acq_strategy', []);
        $strategy['sources'] ??= $sources;
        $rules['acquisition_strategy']=$strategy;
        $plan = array_values(array_intersect($strategy['sources'] ?? ['web','directories','noon','amazon'], $sources));
        if (!$plan) $plan = ['web'];
        $post = get_page_by_path('batch-'.$token, OBJECT, 'yh_lead_batch');
        if ($post && (get_post_meta($post->ID,'_yh_request_hash',true) !== $hash)) return new WP_Error('conflict','该批次号已使用。');
        $id = $post ? $post->ID : yh_lead_write_batch([
            'post_type'=>'yh_lead_batch','post_status'=>'private','post_name'=>'batch-'.$token,
            'post_title'=>wp_slash($name),'meta_input'=>['_yh_request_hash'=>$hash]
        ], ['schema_version'=>2,'model_signature'=>yh_acq_model_signature(),'request_id'=>$token,'owner_id'=>$owner,'rules'=>$rules,'version'=>yh_lead_rule_version($rules),
            'product_ref'=>(int)($wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_title=%s AND post_type='yh_product' AND post_status='publish' ORDER BY ID LIMIT 1",$product)) ?: 0),
            'search'=>['market'=>$market,'keywords'=>$product,'platform'=>'多渠道','fields'=>($strategy['fields'] ?? []),'hits'=>0,'query'=>$goal],
            'goal'=>$goal,'rows'=>[],'strategy_snapshot'=>['skip_sites'=>!empty($strategy['skip_sites']),'sources'=>$plan,'rounds'=>min(6,max(1,(int)($strategy['rounds'] ?? 4))),
            'target'=>max(1,(int)($strategy['target'] ?? 10))],
            'run_summary'=>['max_requests'=>absint($strategy['max_requests'] ?? 100),'state'=>'pending','round'=>0,'started'=>time(),'errors'=>[]]]);
        if (is_wp_error($id)) return $id;
        if (!$wpdb->update($table,['batch_id'=>$id,'state'=>'pending','run_after'=>gmdate('Y-m-d H:i:s')],['dedupe_key'=>$token])) {
            return new WP_Error('job_pending','任务登记失败，请重试。');
        }
        $scheduled=wp_schedule_single_event(time(), 'yh_acq_jobs_tick', [(int)$id],true);
        if (is_wp_error($scheduled)) {
            $wpdb->update($table,['last_error'=>'schedule_failed'],['batch_id'=>$id]);
        }
        return $id;
    });
}

function yh_acq_search_step($id,$lease=null) {
    $data = yh_lead_batch($id);
    if (is_wp_error($data)) return 'failed';
    $original = $data['rows'];
    $summary = $data['run_summary'];
    $summary['calls']=(int)get_option('yh_acq_api_calls_'.$id,0);
    if (!in_array($summary['state'], ['pending','running'],true)) return $summary['state'];
    $strategy = $data['strategy_snapshot'];
    if (!empty($data['model_signature']) && $data['model_signature']!==yh_acq_model_signature()) {
        $data['run_summary']['state']='paused';
        $data['run_summary']['errors'][]='模型连接已变更，请恢复原模型或复制批次。';
        yh_lead_write_batch(['ID'=>$id],$data);
        return 'paused';
    }
    if (!isset($strategy['queries']) && !$summary['round'] && empty($data['rows']) && !empty($data['goal']) && ($summary['calls'] ?? 0)<($summary['max_requests'] ?? 100)) {
        yh_search_trace(false);
        $plan=yh_lead_chat([
            ['role'=>'system','content'=>'Produce JSON {"queries":["..."]} for public B2B search. English and local-language short product and channel keywords only. No host restrictions, links, executable commands, or site operators.'],
            ['role'=>'user','content'=>wp_json_encode(['market'=>$data['search']['market'],'product'=>$data['search']['keywords'],'goal'=>$data['goal']])]
        ]);
        $summary['diagnostics']=array_map(static fn($entry)=>'关键词规划 · '.$entry,yh_search_trace());
        $strategy['queries']=[];
        if (!is_wp_error($plan) && is_array($plan['queries'] ?? null)) {
            foreach (array_slice($plan['queries'],0,$strategy['rounds']) as $query) {
                if (!is_string($query) || str_contains($query,':') || strlen($query)>260) continue;
                $strategy['queries'][]=sanitize_text_field($query);
            }
        }
        $data['strategy_snapshot']=$strategy;
    }
    $round = $summary['round'];
    $pending = false;
    foreach ($data['rows'] as $index=>$candidate) {
        if ($candidate['state']==='pending' && empty($candidate['duplicate_of'])) {
            $pending = $index;
            break;
        }
    }
    $ready = 0;
    $counted = [];
    $rows = yh_lead_sorted_rows($data['rows']);
    $prior = yh_lead_history_matches($id,$rows);
    foreach ($rows as $i=>$row) {
        if (isset($prior[$i]) || $row['state']!=='priority' || !yh_acq_contact_verified($row)) continue;
        $keys=yh_lead_company_keys($row);
        if (!$keys || array_intersect($keys,$counted ?? []) || yh_acq_find_mail($keys)
            || yh_acq_is_stopped(['keys'=>$keys,'to'=>$row['result']['email'] ?? ''])) continue;
        $counted=array_merge($counted ?? [],$keys);
        $ready++;
    }
    $summary['ready'] = $ready;
    $summary['state'] = 'running';
    if (isset($summary['max_requests']) && ($summary['calls'] ?? 0) >= $summary['max_requests']) {
        $strategy['rounds']=$round;
        $pending=false;
        $summary['reason']='达到调用预算';
    }
    if (!empty($summary['idle_rounds']) && $summary['idle_rounds']>=2 && $pending===false) {
        $strategy['rounds']=$round;
        $summary['reason']='连续两轮无新网址';
    }

    if (time()-$summary['started'] >= 1800 || ($pending === false && ($round >= $strategy['rounds'] || $ready >= $strategy['target']))) {
        $summary['reason'] ??= time()-$summary['started'] >= 1800 ? '时间上限' : ($ready >= $strategy['target'] ? '目标已达成' : '来源轮次用尽');
        $summary['state'] = $ready >= $strategy['target'] ? 'completed' : ($rows ? 'partial' : 'failed');
    } elseif ($pending !== false) {
        $row = $data['rows'][$pending];
        if (!empty($row['discovery'])) yh_lead_discovery_fetch($row);
        if (!empty($row['unverified_link']) && empty($row['sources'][0]['excerpt'])) {
            $result=new WP_Error('no_original',$row['discovery_note'] ?? '无法读取来源原文。');
        } else {
            if (!empty($row['unverified_link']) && empty($row['page_checked'])) {
                $summary['readable_links']=($summary['readable_links'] ?? 0)+1;
                $row['page_checked']=true;
            }
            $result = yh_lead_extract($row,$data['rules'],$data['search']['fields']);
        }
        if (!is_wp_error($result) && !empty($result['identity']['website']) && !$result['email']
            && $result['status']!=='excluded' && count($row['sources'])<4) {
            $site = $result['identity']['website'];
            $host = wp_parse_url($site,PHP_URL_HOST);
            if ($host && !yh_lead_shared_site($site) && yh_lead_discovery_host_matches($row['sources'][0]['url'],[$host])) {
                $initial = count($row['sources']);
                foreach (['/contact-us','/contact','/wholesale'] as $relative) {
                    if (($summary['additional_pages'] ?? 0)>=60 || time()-$summary['started']>=1800) break;
                    $url = rtrim($site,'/').$relative;
                    if (in_array($url,array_column($row['sources'],'url'),true)) continue;
                    $summary['additional_pages']=($summary['additional_pages'] ?? 0)+1;
                    $excerpt=yh_lead_read_public_page($url);
                    if (is_wp_error($excerpt) || !$excerpt) continue;
                    $row['sources'][]=['platform'=>'官网补证','url'=>$url,'excerpt'=>$excerpt];
                    if (preg_match('/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/i',$excerpt)) break;
                }
                if (count($row['sources'])>$initial) {
                    $more=yh_lead_extract($row,$data['rules'],[]);
                    if (!is_wp_error($more) && ($more['identity']['key'] ?? '')===$result['identity']['key']) $result=$more;
                }
            }
        }
        if (is_wp_error($result) && ($row['attempts'] ?? 0)<2 && !in_array($result->get_error_code(),['budget','missing_api','invalid_api','model_format'],true)) {
            $row['attempts']=($row['attempts'] ?? 0)+1;
            $summary['retry_at']=time()+15*(2**$row['attempts']);
            $row['state']='pending';
        } elseif (is_wp_error($result)) {
            $row['state'] = 'failed';
            $row['error'] = $result->get_error_message();
            if ($result->get_error_code()==='no_original') $summary['errors'][]='网页核验 · '.$row['error'];
        } else {
            $row['state'] = $result['status'];
            $result['weights']=$data['rules']['weights'] ?? ['identity'=>15,'market'=>15,'product'=>30,'channel'=>20];
            $row['result'] = $result;
            $row['verified_at'] = gmdate('Y-m-d H:i:s');
            if (!empty($result['identity'])) {
                $row['name'] = $result['identity']['name'];
                $row['website'] = $result['identity']['website'];
                $row['discovery_key'] = $result['identity']['key'];
            }
        }
        $data['rows'][$pending] = $row;
        if (!empty($row['discovery_key'])) yh_lead_merge_discovered($data['rows'],$pending);
    } else {
        $source = $strategy['sources'][$round % count($strategy['sources'])];
        $search = $data['search'];
        $term = trim($search['keywords'].' '.$data['goal']);
        if ($round>0 && !empty($strategy['queries'][$round])) {
            $term = $strategy['queries'][$round];
        }
        if ($round >= count($strategy['sources'])) $term .= $round%2 ? ' importers supplier contact' : ' private label wholesale distributors';
        yh_search_trace(false);
        $found = yh_lead_discover(['search_market'=>$search['market'],'search_product'=>mb_strcut($term,0,300),
            'search_source'=>$source,'prefer_responses'=>($summary['provider'] ?? '')==='responses'],$data['rules']);
        $summary['diagnostics'] ??=[];
        foreach (yh_search_trace() as $line) {
            $summary['diagnostics'][]='#'.($round+1).' '.$source.' · '.$line;
        }
        if (!yh_search_trace()) $summary['diagnostics'][]='#'.($round+1).' '.$source.' · 未观察到接口请求';
        $summary['diagnostics']=array_slice($summary['diagnostics'],-24);
        $summary['round']++;
        if (is_wp_error($found)) {
            $code=$found->get_error_code();
            $summary['errors'][]=$source.' · '.$found->get_error_message();
            if (in_array($code,['search_transport','search_temporary'],true) && empty($summary['retries'][$round])) {
                $summary['retries'][$round]=1;
                $summary['round']--;
                $summary['retry_at']=time()+30;
            } elseif ($code!=='search_empty') {
                $summary['state']=$rows?'partial':'failed';
                $summary['reason']=$code==='budget'?'达到调用预算':'搜索服务异常，已停止重复调用';
            }
        } else {
            $summary['provider']=$found['search']['provider'] ?? 'external';
            $before_count=count($data['rows']);
            $data['search']['hits'] += $found['search']['hits'];
            $summary['queries'][] = $found['search']['query'];
            $seen = [];
            foreach ($data['rows'] as $item) foreach ($item['sources'] as $src) $seen[$src['url']] = true;
            foreach ($found['rows'] as $row) {
                $url=$row['sources'][0]['url'];
                if (isset($seen[$url])) continue;
                if (!empty($strategy['skip_sites']) && !yh_lead_shared_site($url)) {
                    $host=strtolower(wp_parse_url($url,PHP_URL_HOST) ?? '');
                    foreach ($rows as $known) {
                        if ($host && strtolower(wp_parse_url($known['website'] ?? '',PHP_URL_HOST) ?? '')===$host && yh_acq_contact_verified($known)) continue 2;
                    }
                }
                $row['row_uid'] = wp_generate_uuid4();
                $row['row_version'] = 1;
                if (!empty($row['unverified_link'])) $summary['text_links']=($summary['text_links'] ?? 0)+1;
                $data['rows'][] = $row;
            }
            $summary['idle_rounds']=count($data['rows'])===$before_count ? ($summary['idle_rounds'] ?? 0)+1 : 0;
        }
    }
    return yh_lead_with_lock($id, static function () use ($id,$data,$summary,$original,$lease) {
        global $wpdb;
        if ($lease) {
            $table=$wpdb->prefix.'yh_acq_jobs';
            $owner=$wpdb->get_var($wpdb->prepare("SELECT lease_token FROM $table WHERE batch_id=%d AND kind='search' AND lease_until>=%s",$id,gmdate('Y-m-d H:i:s')));
            if ($owner!==$lease) return 'running';
        }
        $latest = yh_lead_batch($id);
        if (is_wp_error($latest)) return 'failed';
        if ($latest['run_summary'] !== $data['run_summary']) return $latest['run_summary']['state'];
        if ($latest['rows'] !== $original) return 'running';
        $summary['calls']=(int)get_option('yh_acq_api_calls_'.$id,0);
        if (!empty($summary['reason'])) $summary['errors']=array_values(array_unique($summary['errors']));
        if (!in_array($summary['state'],['pending','running'],true)) {
            $summary['finished']=time();
            $summary['elapsed_seconds']=max(0,time()-$summary['started']);
        }
        $data['run_summary'] = $summary;
        return is_wp_error(yh_lead_write_batch(['ID'=>$id],$data)) ? 'failed' : $summary['state'];
    });
}

add_action('init',static function () {
    if (yh_acq_jobs_enabled() && get_option('yh_acq_v2_schema') && !wp_next_scheduled('yh_acq_jobs_watch')) {
        wp_schedule_event(time()+60,'yh_acq_five_minutes','yh_acq_jobs_watch');
    }
});
add_action('yh_acq_jobs_watch',static function () {
    if (!yh_acq_jobs_enabled()) return;
    update_option('yh_acq_last_heartbeat',time(),false);
    yh_acq_resume_draft_jobs();
    if (!yh_acq_discovery_enabled()) return;
    global $wpdb;
    $table=$wpdb->prefix.'yh_acq_jobs';
    $jobs=$wpdb->get_col($wpdb->prepare("SELECT batch_id FROM $table WHERE kind='search' AND state IN ('pending','running')
        AND (lease_until IS NULL OR lease_until<%s) ORDER BY id LIMIT 20",gmdate('Y-m-d H:i:s')));
    foreach ($jobs as $batch) {
        $id=(int)$batch;
        if (!wp_next_scheduled('yh_acq_jobs_tick',[$id])) wp_schedule_single_event(time(),'yh_acq_jobs_tick',[$id]);
    }
});

add_action('yh_acq_jobs_tick', static function ($id) {
    if (!yh_acq_discovery_enabled()) return;
    if (!yh_acq_jobs_enabled()) return;
    global $wpdb;
    $table = $wpdb->prefix.'yh_acq_jobs';
    $lease = wp_generate_uuid4();
    $now = gmdate('Y-m-d H:i:s');
    $claimed = $wpdb->query($wpdb->prepare("UPDATE $table SET lease_token=%s,lease_until=%s,state='running'
        WHERE batch_id=%d AND kind='search' AND state IN ('pending','running') AND (lease_until IS NULL OR lease_until < %s)",
        $lease,gmdate('Y-m-d H:i:s',time()+600),$id,$now));
    if (!$claimed) return;
    wp_schedule_single_event(time()+610,'yh_acq_jobs_tick',[$id]);
    $record = yh_lead_batch($id);
    $limit = is_wp_error($record) ? 0 : ($record['run_summary']['max_requests'] ?? 100);
    $budget = static function ($pre,$args,$url) use ($id,$limit,$lease,$wpdb,$table) {
        if ($wpdb->get_var($wpdb->prepare("SELECT lease_token FROM $table WHERE batch_id=%d AND kind='search' AND state='running' AND lease_until>%s",$id,gmdate('Y-m-d H:i:s')))!==$lease) return new WP_Error('expired','任务已暂停或租约到期。');
        if (!in_array($args['method'] ?? 'GET',['POST'],true)) return $pre;
        $key='yh_acq_api_calls_'.$id;
        $used=(int)get_option($key,0);
        if ($used>=$limit || !update_option($key,$used+1,false)) return new WP_Error('budget','本批调用额度已用完。');
        return $pre;
    };
    add_filter('pre_http_request',$budget,1,3);
    try {
        $state = yh_acq_search_step($id,$lease);
    } catch (Throwable $failure) {
        $state='failed';
        yh_lead_with_lock($id,static function () use ($id,$table,$lease,$wpdb) {
            if ($wpdb->get_var($wpdb->prepare("SELECT lease_token FROM $table WHERE batch_id=%d AND kind='search'",$id))!==$lease) return;
            $batch=yh_lead_batch($id);
            if (is_wp_error($batch)) return;
            $batch['run_summary']['state']='failed';
            $batch['run_summary']['errors'][]='搜索任务异常终止，已保存已处理记录。';
            yh_lead_write_batch(['ID'=>$id],$batch);
        });
    } finally {
        remove_filter('pre_http_request',$budget,1);
    }
    $released = $wpdb->update($table,['lease_token'=>null,'lease_until'=>null,'state'=>is_wp_error($state)?'running':$state],
        ['batch_id'=>$id,'lease_token'=>$lease]);
    if (!$released) return;
    wp_clear_scheduled_hook('yh_acq_jobs_tick',[$id]);
    if ($state === 'running' || is_wp_error($state)) {
        $batch=yh_lead_batch($id);
        $when=is_wp_error($batch) ? time()+30 : max(time(),(int)($batch['run_summary']['retry_at'] ?? 0));
        wp_schedule_single_event($when,'yh_acq_jobs_tick',[$id]);
    }
});

function yh_acq_progress($id) {
    yh_acq_job_buttons($id,true);
    echo '<dialog id="yh-search-dialog"><h2>正在搜索客户…</h2><progress></progress><p></p><button class="button">转入后台</button></dialog>';
    echo '<p><a href="'.esc_url(yh_acq_url('review')).'">历史记录</a></p>';
    ?>
    <script>
    (() => {
        const dialog = document.querySelector('#yh-search-dialog');
        dialog.style.maxHeight='85vh';
        dialog.style.overflowY='auto';
        dialog.showModal();
        dialog.querySelector('button').onclick = () => dialog.close();
        async function poll() {
            try {
                const res = await fetch(<?php echo wp_json_encode(add_query_arg(['action'=>'yh_acq_progress','batch'=>$id,'_ajax_nonce'=>wp_create_nonce('yh_acq_progress')],admin_url('admin-ajax.php'))); ?>);
                const result = await res.json();
                if (!result.success) throw Error();
                const data = result.data;
                dialog.querySelector('p').textContent = data.summary;
                dialog.querySelector('p').style.whiteSpace='pre-line';
                dialog.querySelector('p').style.textAlign='left';
                dialog.querySelector('p').style.overflowWrap='anywhere';
                if (data.done) {
                    dialog.querySelector('h2').textContent = data.title;
                    dialog.querySelector('progress').remove();
                    const button = dialog.querySelector('button');
                    button.textContent = data.paused ? '返回任务控制' : data.empty ? '返回搜索' : '进入客户审核';
                    button.onclick = () => location.assign(data.url);
                    return;
                }
                setTimeout(poll,3000);
            } catch {
                dialog.querySelector('h2').textContent = '进度读取失败，请刷新';
            }
        }
        poll();
    })();
    </script>
    <?php
}

add_action('wp_ajax_yh_acq_progress',static function () {
    yh_lead_require_admin();
    check_ajax_referer('yh_acq_progress');
    $id = absint($_GET['batch'] ?? 0);
    $data = yh_lead_batch($id);
    if (is_wp_error($data) || empty($data['run_summary'])) wp_send_json_error();
    if (!current_user_can('manage_options') && (int)$data['owner_id']!==get_current_user_id()) wp_send_json_error([],403);
    $run = $data['run_summary'];
    $has_rows=(bool)yh_lead_sorted_rows($data['rows']);
    $empty=!$has_rows && !in_array($run['state'],['pending','running','paused'],true);
    $run['errors']=array_values(array_unique(array_filter($run['errors'] ?? [])));
    if (!$has_rows && $run['state']==='failed' && !empty($run['errors']) && ($run['reason'] ?? '')==='来源轮次用尽') {
        $run['reason']='未获得可审核的网页证据';
    }
    if ($run['state']==='completed') $run['errors']=[];
    if (!empty($run['reason'])) array_unshift($run['errors'],$run['reason']);
    if (!empty($run['calls'])) $run['errors'][]='接口请求尝试 '.intval($run['calls']).' 次';
    if (!empty($run['text_links'])) $run['errors'][]='正文链接 '.intval($run['text_links']).' 条 · 读取到原文 '.intval($run['readable_links'] ?? 0).' 条（仍需核实公司身份）';
    if (!empty($run['diagnostics'])) {
        $run['errors'][]='批次 #'.$id.' · 请求诊断（各阶段增量耗时）';
        foreach ($run['diagnostics'] as $entry) $run['errors'][]=$entry;
    }
    wp_send_json_success([
        'done'=>!in_array($run['state'],['pending','running'],true),
        'title'=>($run['state']==='failed' && !$has_rows) ? '未获得可审核的客户' : (['paused'=>'搜索已暂停','cancelled'=>'已取消','completed'=>'搜索完成','partial'=>'部分完成','failed'=>'搜索未达标'][$run['state']] ?? '搜索中'),
        'summary'=>sprintf('已搜索 %d 轮，候选 %d 条，初步可联系 %d 家。',$run['round'],count(yh_lead_sorted_rows($data['rows'])),$run['ready'] ?? 0)
            ."\n".implode("\n", $run['errors']),
        'url'=>$run['state']==='paused'?yh_acq_url('search',['batch'=>$id]):($empty?yh_acq_url('search'):yh_acq_url('review',['batch'=>$id])),
        'empty'=>$empty,'paused'=>$run['state']==='paused',
    ]);
});

function yh_acq_strategy_form() {
    $strategy = get_option('yh_acq_strategy', []);
    echo '<section class="yh-card"><h2>搜索规则</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    wp_nonce_field('yh_strategy');
    echo '<input type="hidden" name="action" value="yh_strategy">';
    foreach (yh_lead_discovery_sources() as $code=>[$title]) {
        echo '<label><input type="checkbox" name="sources[]" value="'.esc_attr($code).'" '.checked(in_array($code,$strategy['sources'] ?? array_keys(yh_lead_discovery_sources()),true),true,false).'>'.esc_html($title).'</label> ';
    }
    echo '<p>目标公司数 <input type="number" required name="target" min="1" max="60" value="'.intval($strategy['target'] ?? 10).'"> 最多轮次 <input type="number" required name="rounds" min="1" max="6" value="'.intval($strategy['rounds'] ?? 4).'"></p>';
    echo '<h3>去重规则</h3><p>自动合并同主体证据，跨批次查重和重复发送保护持续生效。</p>';
    echo '<label><input type="checkbox" name="skip_sites" value="1" '.checked(!empty($strategy['skip_sites']),true,false).'> 提前跳过本轮已核实的独立官网</label>';
    echo '<h3>评分规则</h3>';
    $weights=get_option('yh_acq_weights',['identity'=>15,'market'=>15,'product'=>30,'channel'=>20]);
    foreach (yh_lead_checks() as $key=>$label) {
        echo '<label>'.esc_html($label).' <input name="weights['.esc_attr($key).']" type="number" min="0" max="100" required value="'.intval($weights[$key]).'"></label> ';
    }
    echo '<p>剩余分值由同档排序条件均分。四项权重相加最多 100 分。</p>';
    echo '<h3>后台调度</h3>';
    $heartbeat=(int)get_option('yh_acq_last_heartbeat',0);
    echo '<p>'.esc_html($heartbeat ? wp_date('Y-m-d H:i:s',$heartbeat) : '等待首次心跳').($heartbeat && time()-$heartbeat>900 ? ' · 调度延迟，请检查 WP Cron' : '').'</p>';
    echo '<h3>历史记录</h3><a class="button" href="'.esc_url(yh_acq_url('review')).'">查看历史批次与查询记录</a>';
    echo '<p><label>每批接口调用上限 <input name="max_requests" type="number" min="1" max="100" required value="'.intval($strategy['max_requests'] ?? 100).'"></label></p>';
    echo '<p><label>补采字段 <input class="large-text" name="extra" value="'.esc_attr(implode('，',$strategy['fields'] ?? [])).'" placeholder="最多六项，用逗号分隔"></label></p>';
    echo '<p><label>人工跟进日期 <input name="days" value="'.esc_attr(implode(',',get_option('yh_acq_follow_days',[3,7,14]))).'"> 天</label></p>';
    submit_button('保存搜索策略');
    echo '</form></section>';
}

add_action('admin_post_yh_strategy',static function () {
    yh_lead_require_admin();
    yh_acq_authorize('manage');
    check_admin_referer('yh_strategy');
    $sources = array_values(array_intersect(array_keys(yh_lead_discovery_sources()),(array)($_POST['sources'] ?? [])));
    if (!$sources) wp_die('请至少选择一个渠道。');
    $weights=[];
    foreach (yh_lead_checks() as $key=>$label) $weights[$key]=min(100,absint($_POST['weights'][$key] ?? 0));
    if (array_sum($weights)>100 || !array_sum($weights)) wp_die('请检查评分权重。');
    update_option('yh_acq_weights',$weights,false);
    $days = array_unique(array_filter(array_map('absint',preg_split('/[，,]+/u',sanitize_text_field($_POST['days'] ?? '3,7,14')))));
    sort($days);
    if (!$days || max($days)>90 || count($days)>6) wp_die('请填写 1–90 天内最多六次的提醒。');
    update_option('yh_acq_follow_days',$days,false);
    $fields=array_values(array_unique(array_filter(array_map('trim',preg_split('/[，,、]+/u',sanitize_text_field($_POST['extra'] ?? ''))))));
    if (count($fields)>6 || array_filter($fields,static fn($item)=>strlen($item)>100)) wp_die('请使用最多 6 个简短字段。');
    update_option('yh_acq_strategy',['fields'=>$fields,'max_requests'=>min(100,max(1,absint($_POST['max_requests'] ?? 100))),'skip_sites'=>!empty($_POST['skip_sites']),'sources'=>$sources,'target'=>max(1,min(60,absint($_POST['target'] ?? 10))),
        'rounds'=>max(1,min(6,absint($_POST['rounds'] ?? 4)))],false);
    wp_safe_redirect(yh_lead_page_url(['tab'=>'settings']));
    exit;
});

function yh_acq_job_buttons($id,$running) {
    echo '<form action="'.esc_url(admin_url('admin-post.php')).'" method="post">';
    wp_nonce_field('yh_job_'.$id);
    echo '<input type="hidden" name="action" value="yh_job_control"><input type="hidden" name="batch" value="'.intval($id).'">';
    if ($running) echo '<button class="button" name="command" value="pause">暂停</button> <button class="button" name="command" value="cancel">取消搜索</button>';
    else echo '<button class="button" name="command" value="resume">继续执行</button>';
    echo '</form>';
}

add_action('admin_post_yh_job_control',static function () {
    global $wpdb;
    yh_lead_require_admin();
    yh_acq_authorize('search');
    if (!yh_acq_jobs_enabled()) wp_die('工作流已冻结。');
    $id=absint($_POST['batch'] ?? 0);
    check_admin_referer('yh_job_'.$id);
    $command=sanitize_key($_POST['command'] ?? '');
    $result = yh_lead_with_lock($id,static function () use ($id,$command,$wpdb) {
        $data=yh_lead_batch($id);
        if (is_wp_error($data) || empty($data['run_summary'])) return new WP_Error('missing','找不到任务。');
        $state=$data['run_summary']['state'];
        if (in_array($state,['running','pending'],true) && in_array($command,['pause','cancel'],true)) {
            $next=$command==='pause'?'paused':'cancelled';
        } elseif ($state==='paused' && $command==='resume') {
            $next='running';
        } else return new WP_Error('state','任务状态已更新。');
        if ($next==='paused') $data['run_summary']['paused_at']=time();
        if ($next==='running') $data['run_summary']['started']+=max(0,time()-($data['run_summary']['paused_at'] ?? time()));
        $data['run_summary']['state']=$next;
        $saved=yh_lead_write_batch(['ID'=>$id],$data);
        if (is_wp_error($saved)) return $saved;
        $wpdb->update($wpdb->prefix.'yh_acq_jobs',['state'=>$next,'lease_token'=>null,'lease_until'=>null],['batch_id'=>$id]);
        wp_clear_scheduled_hook('yh_acq_jobs_tick',[$id]);
        if ($next==='running') wp_schedule_single_event(time(),'yh_acq_jobs_tick',[$id]);
        return true;
    });
    if (is_wp_error($result)) wp_die(esc_html($result->get_error_message()));
    wp_safe_redirect(yh_acq_url('review',['batch'=>$id]));
    exit;
});
