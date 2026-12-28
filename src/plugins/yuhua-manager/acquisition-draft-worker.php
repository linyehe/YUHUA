<?php
defined('ABSPATH') || exit;

function yh_acq_start_drafts($queue,$input) {
    global $wpdb;
    $prefix=$wpdb->prefix.'yh_acq_';
    if (!yh_acq_jobs_enabled() || !get_option('yh_acq_v2_schema')) return new WP_Error('disabled','后台任务已暂停。');
    if (!yh_acq_allow('review')) return new WP_Error('permission','缺少审核权限。');
    $params=['personalize'=>!empty($input['personalize'])];
    foreach (['emails','wa','signature','templates'] as $key) {
        if (!is_string($input[$key] ?? '')) return new WP_Error('field','请检查发件身份。');
        $params[$key]=sanitize_text_field($input[$key] ?? '');
    }
    $profiles=yh_acq_profiles();
    $template=$profiles['templates'][$params['templates']] ?? '';
    if (!$template || !$params['signature']) return new WP_Error('template','请核实模板与签名。');
    return yh_lead_with_lock('drafts-'.$queue,static function () use ($wpdb,$prefix,$queue,$params,$template) {
        $group=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$prefix}queues WHERE id=%d AND state='selected'",$queue));
        if (!$group) return new WP_Error('group','名单已变化。');
        $ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM {$prefix}items WHERE queue_id=%d AND state='selected' AND channel='email' ORDER BY id",$queue));
        if (!$ids) return new WP_Error('empty','没有待起草的邮件。');
        $key='drafts:'.$queue;
        $job=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$prefix}jobs WHERE dedupe_key=%s",$key));
        if ($job && in_array($job->state,['pending','running'],true)) return new WP_Error('busy','当前名单正在生成草稿。');
        $payload=['input'=>$params,'members'=>array_map('intval',$ids),'queue'=>$queue,'template'=>hash('sha256',$template),'done'=>0,'failed'=>0];
        $record=['kind'=>'drafts','state'=>'pending','batch_id'=>$group->batch_id,'owner_id'=>get_current_user_id(),
            'dedupe_key'=>$key,'cursor_data'=>wp_json_encode($payload),'lease_until'=>null,'last_error'=>'','run_after'=>gmdate('Y-m-d H:i:s')];
        $ok=$job ? $wpdb->update($prefix.'jobs',$record,['id'=>$job->id,'state'=>$job->state]) : $wpdb->insert($prefix.'jobs',$record);
        if (!$ok) return new WP_Error('queue_error','无法登记起草任务。');
        if (!wp_next_scheduled('yh_acq_draft_tick',[$queue])) wp_schedule_single_event(time(),'yh_acq_draft_tick',[$queue]);
        return true;
    });
}

function yh_acq_run_draft_job($queue) {
    if (!yh_acq_jobs_enabled()) return;
    return yh_lead_with_lock('drafts-'.$queue,static function () use ($queue) {
        global $wpdb;
        $table=$wpdb->prefix.'yh_acq_jobs';
        $job=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE dedupe_key=%s AND state IN ('pending','running')",'drafts:'.$queue));
        if (!$job || ($job->lease_until && $job->lease_until>=gmdate('Y-m-d H:i:s'))) return;
        $token=wp_generate_uuid4();
        if (!$wpdb->update($table,['state'=>'running','lease_token'=>$token,'lease_until'=>gmdate('Y-m-d H:i:s',time()+120)],['id'=>$job->id,'lease_token'=>$job->lease_token,'state'=>$job->state])) return;
        $payload=json_decode($job->cursor_data,true);
        $prior=get_current_user_id();
        wp_set_current_user((int)$job->owner_id);
        try {
            $input=$payload['input'];
            $template=yh_acq_profiles()['templates'][$input['templates']] ?? '';
            $error='';
            $i=$payload['done'];
            if (!yh_acq_allow('review') || !$template || hash('sha256',$template)!==$payload['template']) {
                $error='权限或模板已变化，需重新选择。';
            } else {
                $chunk=array_slice($payload['members'],$i,!empty($input['personalize'])?1:10);
                foreach ($chunk as $item) {
                    if (!yh_acq_jobs_enabled()) return;
                    $result=yh_acq_create_drafts($queue,$input+['only'=>$item]);
                    if (is_wp_error($result)) {
                        $payload['failed']++;
                        $payload['errors'][(string)$item]=sanitize_key($result->get_error_code());
                    }
                    $payload['done']++;
                }
            }
            $state=$error ? 'failed' : ($payload['done']<count($payload['members'])?'pending':($payload['failed']?'partial':'finished'));
            if (!$wpdb->update($table,['state'=>$state,'lease_until'=>null,'lease_token'=>null,'cursor_data'=>wp_json_encode($payload),
                'last_error'=>$error],['id'=>$job->id,'lease_token'=>$token])) return;
            if ($state==='pending') wp_schedule_single_event(time()+2,'yh_acq_draft_tick',[$queue]);
        } finally {
            wp_set_current_user($prior);
        }
    });
}
add_action('yh_acq_draft_tick','yh_acq_run_draft_job');

function yh_acq_resume_draft_jobs() {
    global $wpdb;
    if (!yh_acq_jobs_enabled() || !get_option('yh_acq_v2_schema')) return;
    $keys=$wpdb->get_col($wpdb->prepare("SELECT dedupe_key FROM {$wpdb->prefix}yh_acq_jobs WHERE kind='drafts' AND state IN ('pending','running') AND (lease_until IS NULL OR lease_until<%s) ORDER BY id LIMIT 10",gmdate('Y-m-d H:i:s')));
    foreach ($keys as $key) {
        $queue=absint(substr($key,7));
        if (!wp_next_scheduled('yh_acq_draft_tick',[$queue])) wp_schedule_single_event(time(),'yh_acq_draft_tick',[$queue]);
    }
}

function yh_acq_draft_progress($queue) {
    global $wpdb;
    if (!get_option('yh_acq_v2_schema')) return;
    $job=$wpdb->get_row($wpdb->prepare("SELECT state,cursor_data,last_error FROM {$wpdb->prefix}yh_acq_jobs WHERE dedupe_key=%s",'drafts:'.$queue));
    if (!$job) return;
    $data=json_decode($job->cursor_data,true);
    $running=in_array($job->state,['pending','running'],true);
    echo '<section class="yh-card" data-draft-running="'.intval($running).'"><h2>'.($running?'正在生成开发信':'起草结果').'</h2>';
    echo '<p>'.esc_html('已处理 '.$data['done'].' / '.count($data['members']).' · 失败 '.$data['failed'].' '.$job->last_error).'</p>';
    if ($running) echo '<progress value="'.intval($data['done']).'" max="'.count($data['members']).'"></progress><p>可以关闭页面，稍后从同一队列查看。</p>';
    if (!empty($data['errors'])) echo '<p>请返回名单核对记录编号 '.esc_html(implode('、',array_keys($data['errors']))).'，修正后再次生成。</p>';
    echo '</section>';
}
