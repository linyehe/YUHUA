<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/acquisition-migrations.php';
require_once __DIR__ . '/acquisition-jobs.php';
require_once __DIR__ . '/acquisition-queue.php';
require_once __DIR__ . '/acquisition-drafts.php';
require_once __DIR__ . '/acquisition-draft-worker.php';
require_once __DIR__ . '/acquisition-mail.php';
require_once __DIR__ . '/acquisition-inbox.php';
require_once __DIR__ . '/acquisition-pages.php';

function yh_acq_ui_enabled() {
    return defined('YH_ACQ_V2_UI') && YH_ACQ_V2_UI === true;
}

function yh_acq_discovery_enabled() {
    return yh_acq_jobs_enabled() && defined('YH_ACQ_V2_DISCOVERY') && YH_ACQ_V2_DISCOVERY === true;
}

function yh_acq_jobs_enabled() {
    return yh_acq_ui_enabled() && defined('YH_ACQ_V2_JOBS') && YH_ACQ_V2_JOBS === true && !get_option('yh_acq_rollback_hold');
}

add_action('init', static function () {
    register_post_type('yh_acq_mail', ['public' => false, 'show_ui' => false, 'rewrite' => false, 'query_var' => false]);
    if (yh_acq_jobs_enabled() && (yh_acq_sender()['email'] || get_option('yh_acq_profiles')) && !wp_next_scheduled('yh_acq_tick')) {
        wp_schedule_event(time() + 60, 'yh_acq_five_minutes', 'yh_acq_tick');
    }
});
add_filter('cron_schedules', static function ($schedules) {
    $schedules['yh_acq_five_minutes'] = ['interval' => 300, 'display' => 'YUHUA mail queue'];
    return $schedules;
});
register_deactivation_hook(__DIR__ . '/yuhua-manager.php', static function () { wp_clear_scheduled_hook('yh_acq_tick');
    wp_clear_scheduled_hook('yh_acq_jobs_watch');
    wp_unschedule_hook('yh_acq_draft_tick');
    wp_unschedule_hook('yh_acq_jobs_tick'); });

function yh_acq_allow($operation) {
    if (!yh_acq_ui_enabled() || !current_user_can('manage_options')) return false;
    if (get_option('yh_acq_rollback_hold') && !in_array($operation,['read','manage'],true)) return false;
    $tag='yh_acq_'.$operation;
    $user=wp_get_current_user();
    return !array_key_exists($tag,$user->allcaps) || current_user_can($tag);
}

function yh_acq_authorize($operation) {
    if (!yh_acq_allow($operation)) wp_die('当前账号缺少操作权限。','',['response'=>403]);
}

function yh_acq_steps() {
    return ['search' => ['yh-leads', 'AI 搜索'], 'review' => ['yh-lead-review', '客户审核'],
        'queue' => ['yh-lead-queue', '发信队列'], 'confirm' => ['yh-lead-confirm', '开发信确认'], 'crm' => ['yh-lead-crm', 'CRM 跟进']];
}

function yh_acq_url($step, $args = []) {
    if (!empty($args['queue']) && empty($args['batch']) && get_option('yh_acq_v2_schema')) {
        global $wpdb;
        $args['batch']=(int)$wpdb->get_var($wpdb->prepare("SELECT batch_id FROM {$wpdb->prefix}yh_acq_queues WHERE id=%d",$args['queue']));
    }
    if (!empty($args['mail']) && empty($args['batch'])) {
        $record=yh_acq_mail(absint($args['mail']));
        if ($record) $args['batch']=$record['batch'];
    }
    return add_query_arg(['page' => yh_acq_steps()[$step][0]] + $args, admin_url('admin.php'));
}

add_action('admin_menu', static function () {
    if (!yh_acq_allow('read')) return;
    foreach (array_slice(yh_acq_steps(), 1, null, true) as $step => [$slug, $title]) {
        add_submenu_page('yh-content', $title, $title, 'manage_options', $slug, 'yh_acq_' . $step . '_page');
    }
}, 101);
add_filter('custom_menu_order', '__return_true');
add_filter('menu_order', static function ($menu) {
    $dashboard = array_search('index.php', $menu, true);
    $workbench = array_search('yh-content', $menu, true);
    if ($dashboard === false || $workbench === false) return $menu;
    array_splice($menu, $workbench, 1);
    $dashboard = array_search('index.php', $menu, true);
    array_splice($menu, $dashboard + 1, 0, ['yh-content']);
    return $menu;
});

add_action('admin_enqueue_scripts', static function () {
    global $plugin_page;
    if (in_array($plugin_page, array_merge(['yh-content'], array_column(yh_acq_steps(), 0)), true)) {
        wp_enqueue_style('yh-acquisition', plugins_url('acquisition.css', __FILE__), ['yh-admin'], filemtime(__DIR__ . '/acquisition.css'));
    }
});

function yh_acq_mail($id) {
    if (!$id || get_post_type($id) !== 'yh_acq_mail' || get_post_status($id) !== 'private') {
        return null;
    }
    $mail = get_post_meta($id, '_yh_acq_mail', true);
    return is_array($mail) ? $mail + ['id' => $id] : null;
}

function yh_acq_save_mail($id, $mail) {
    unset($mail['id']);
    $prior = get_post_meta($id, '_yh_acq_mail', true);
    if ($prior !== $mail && !update_post_meta($id, '_yh_acq_mail', wp_slash($mail))) {
        return new WP_Error('mail_save', '邮件记录保存失败。');
    }
    update_post_meta($id, '_yh_acq_batch', $mail['batch']);
    update_post_meta($id, '_yh_acq_state', $mail['state']);
    if (!empty($mail['from']) && !empty($mail['message_id'])) {
        foreach (['message_id','thread'] as $field) {
            if (!empty($mail[$field])) update_post_meta($id,'_yh_acq_ref_'.$field,yh_acq_inbox_ref($mail['from'],$mail[$field]));
        }
    }
    update_post_meta($id, '_yh_acq_checked', (int)($mail['checked'] ?? 0));
    return true;
}

function yh_acq_find_mail($keys) {
    if (!$keys) return null;
    $matches = get_posts(['post_type' => 'yh_acq_mail', 'post_status' => 'private',
        'numberposts' => 1, 'fields' => 'ids', 'meta_query' => [[
            'key' => '_yh_acq_company', 'value' => $keys, 'compare' => 'IN',
        ]]]);
    return $matches ? yh_acq_mail((int)$matches[0]) : null;
}

function yh_acq_contact_verified($row) {
    $result = $row['result'] ?? [];
    return !in_array($row['state'], ['pending', 'failed'], true) && yh_lead_company_keys($row)
        && ((!empty($result['email_evidence']) && is_email($result['email'] ?? '')) || !empty($result['form']) || (!empty($result['wa_proof']) && !empty($result['wa'])));
}

function yh_acq_source($data, $row) {
    foreach ($row['sources'] as $source) {
        if (!empty($source['platform']) && !empty($source['url']) && !empty($source['excerpt'])) {
            return $source['platform'];
        }
    }
    return $data['search']['platform'] ?? '名单导入 / 未标注';
}

function yh_acq_candidate($batch, $number) {
    $data = yh_lead_batch($batch);
    if (is_wp_error($data)) return $data;
    if (empty($data['rows'][$number - 1]) || !empty($data['rows'][$number - 1]['duplicate_of'])) {
        return new WP_Error('candidate_missing', '找不到该候选公司。');
    }
    return [$data, $data['rows'][$number - 1]];
}

function yh_acq_candidate_ready($batch, $number, $row) {
    return yh_lead_outreach_allowed($row)
        && !yh_lead_history_matches($batch, [$number - 1 => $row])
        && ($row['outreach']['status'] ?? 'draft') === 'draft';
}

function yh_acq_approve($input) {
    $batch = absint($input['batch'] ?? 0);
    $number = absint($input['row'] ?? 0);
    $subject = sanitize_text_field($input['subject'] ?? '');
    $body = sanitize_textarea_field($input['body'] ?? '');
    $snapshot = $input['snapshot'] ?? '';
    if (!$subject || !$body || strlen($subject) > 420 || strlen($body) > 9000 || ($input['approved'] ?? '') !== '1') {
        return new WP_Error('approval_required', '请核对收件邮箱和邮件证据、填写完整邮件，再勾选审批。');
    }
    return yh_lead_with_lock($batch, static function () use ($batch, $number, $subject, $body, $snapshot) {
        return yh_lead_with_lock('acquisition-mail', static function () use ($batch, $number, $subject, $body, $snapshot) {
            $candidate = yh_acq_candidate($batch, $number);
            if (is_wp_error($candidate)) return $candidate;
            [$data, $row] = $candidate;
            $keys = yh_lead_company_keys($row);
            if (!$keys || !yh_acq_candidate_ready($batch, $number, $row) || $snapshot !== yh_acq_review_snapshot($row)) {
                return new WP_Error('candidate_changed', '客户复核、邮箱或历史记录已变化，请重新审核。');
            }
            $prior = yh_acq_find_mail($keys);
            if ($prior && $prior['state'] !== 'cancelled') {
                return new WP_Error('mail_duplicate', '该公司已有首封开发信记录。');
            }
            $id = $prior['id'] ?? wp_insert_post(['post_type' => 'yh_acq_mail', 'post_status' => 'private',
                'post_title' => wp_slash($row['name'])], true);
            if (is_wp_error($id) || !$id) return $id ?: new WP_Error('mail_insert', '无法写入发信队列。');
            foreach (array_diff($keys, get_post_meta($id, '_yh_acq_company', false)) as $key) {
                if (!add_post_meta($id, '_yh_acq_company', $key)) {
                    return new WP_Error('mail_index', '公司身份索引保存失败，请重试。');
                }
            }
            $mail = ['state' => 'approved', 'batch' => $batch, 'row' => $number, 'company' => $row['name'],
                'source' => yh_acq_source($data, $row), 'keys' => $keys, 'to' => $row['result']['email'],
                'subject' => $subject, 'body' => $body, 'review' => yh_lead_last_review($row),
                'approved_by' => get_current_user_id(), 'approved_at' => time(), 'events' => $prior['events'] ?? []];
            $mail['events'][] = yh_acq_event('approved', '审批并加入发信队列');
            $saved = yh_acq_save_mail($id, $mail);
            return is_wp_error($saved) ? $saved : $id;
        });
    });
}

function yh_acq_review_snapshot($row) {
    $snapshot = [$row['result']['email'] ?? '', $row['result']['email_evidence'] ?? [], yh_lead_last_review($row)];
    return hash('sha256', wp_json_encode($snapshot));
}

function yh_acq_event($type, $text, $details = []) {
    return ['type' => $type, 'text' => $text, 'at' => time(), 'user' => get_current_user_id()] + $details;
}

function yh_acq_mail_states() {
    return ['draft'=>'待审核','approved'=>'已审批，待确认发送','queued' => '待发送', 'cancelled' => '已撤回', 'unknown' => '发送结果待核对', 'blocked' => '需重新审批',
        'accepted' => '服务商已接收', 'stopped' => '已停发'];
}

function yh_acq_record_event($mail, $type, $text, $details = []) {
    $mail['events'][] = yh_acq_event($type, $text, $details);
    if (in_array($type, ['reply', 'bounce', 'optout', 'stop'], true)) {
        $mail['state'] = 'stopped';
        $mail['stop'] = $type;
        yh_acq_stop_contact($mail,$type);
    }
    return yh_acq_save_mail($mail['id'], $mail);
}

function yh_acq_inquiry_types() {
    return ['quote'=>'报价', 'sample'=>'样品', 'spec'=>'规格', 'supply'=>'供货条件'];
}

function yh_acq_confirm_inquiry($mail, $input) {
    $owner = wp_get_current_user();
    $kind = $input['kind'] ?? '';
    $product = sanitize_text_field($input['product'] ?? '');
    $reply_key = $input['reply_key'] ?? '';
    $reply = null;
    foreach ($mail['events'] as $event) {
        if ($event['type'] === 'reply' && ($event['key'] ?? '') === $reply_key) {
            $reply = $event;
            break;
        }
    }
    if (!$owner->ID || !user_can($owner, 'manage_options') || !$product || strlen($product) > 300
        || !isset(yh_acq_inquiry_types()[$kind]) || !$reply || ($input['confirmed'] ?? '') !== '1') {
        return new WP_Error('inquiry_validation', '请由指定负责人确认客户回信明确询问的产品与需求。');
    }
    if (!empty($mail['company_id'])) {
        foreach ($mail['events'] as $past) {
            if (in_array($past['type'],['inquiry','linked'],true) && ($past['reply_key'] ?? '')===$reply_key) return new WP_Error('duplicate','该回信已确认。');
        }
        $existing = get_posts(['post_type'=>'yh_inquiry','post_status'=>'private','fields'=>'ids',
            'meta_key'=>'_yh_acq_company_id','meta_value'=>$mail['company_id'],'numberposts'=>100]);
        foreach ($existing as $linked) {
            $lead = get_post_meta($linked,'_yh_lead',true);
            if (strcasecmp($lead['sku'] ?? '',$product)===0 && !in_array(get_post_meta($linked,'_yh_status',true),['closed','won'],true)) {
                $reference = hash('sha256',$mail['id'].'|'.$reply_key);
                if (get_post_meta($linked,'_yh_acq_thread_'.$reference,true)) return new WP_Error('duplicate','这封回信已关联。');
                update_post_meta($linked,'_yh_acq_thread_'.$reference,$reply_key);
                yh_history($linked,'客户补充需求 · '.sanitize_textarea_field($reply['text']));
                return yh_acq_record_event($mail,'linked','关联原有商机',['inquiry'=>$linked,'reply_key'=>$reply_key]);
            }
        }
    }
    $key = 'acq-' . $mail['id'] . '-' . substr(hash('sha256', $reply_key), 0, 28);
    $matches = get_posts(['post_type' => 'yh_inquiry', 'post_status' => ['private', 'trash'], 'name' => $key,
        'fields' => 'ids', 'numberposts' => 1]);
    if ($matches) {
        return new WP_Error('inquiry_exists', '这条回信已确认并关联现有 CRM 记录。');
    }
    $fields = ['company' => $mail['company'], 'contact' => $mail['to'], 'sku' => $product, 'request' => $reply['text'],
        'source' => 'AI 获客 / ' . $mail['source'], 'owner' => $owner->display_name];
    $id = wp_insert_post(['post_type' => 'yh_inquiry', 'post_status' => 'private', 'post_name' => $key,
        'post_title' => wp_slash($mail['company'] . ' · ' . $product), 'meta_input' => wp_slash([
            '_yh_lead' => $fields, '_yh_original' => $fields, '_yh_status' => 'new',
            '_yh_contact_key' => yh_contact_key($mail['to']), '_yh_acq_inquiry_mail' => $mail['id'], '_yh_acq_company_id'=>($mail['company_id'] ?? 0),
            '_yh_acq_reply_key' => $reply_key, '_yh_acq_confirmed_at' => time(), '_yh_acq_owner_id' => $owner->ID,
        ])], true);
    if (is_wp_error($id)) return $id;
    yh_history($id, '负责人确认有效询盘 · ' . yh_acq_inquiry_types()[$kind]);
    return yh_acq_record_event($mail, 'inquiry', '确认有效询盘 · ' . $product . ' · ' . yh_acq_inquiry_types()[$kind], ['inquiry' => $id]);
}

add_action('admin_post_yh_acq_form', static function () {
    yh_lead_require_admin();
    check_admin_referer('yh_acq_form');
    $input = yh_lead_request();
    $action = $input['operation'] ?? '';
    yh_acq_authorize(match ($action) {
        'sender'=>'manage','approve'=>'approve','send'=>'dispatch','confirm'=>'confirm_inquiry',default=>'review'
    });
    $id = absint($input['mail'] ?? 0);
    $target = yh_acq_url('queue', $id ? ['mail' => $id] : []);
    if ($action === 'approve') {
        $legacy_batch=absint($_POST['batch']);

        $record=yh_lead_batch($legacy_batch);
        if (!is_wp_error($record) && ($record['schema_version'] ?? 1)>=2) {
            wp_safe_redirect(yh_acq_url('review',['batch'=>$legacy_batch]));
            exit;
        }
    }
    if ($action === 'approve') {
        $batch = absint($input['batch'] ?? 0);
        $target = yh_acq_url('review', ['batch' => $batch, 'row' => absint($input['row'] ?? 0)]) . '#yh-lead-row';
        if (($input['intent'] ?? '') === 'draft') {
            $result = yh_lead_edit_row($batch, [
                'mode'=>'outreach', 'row'=>$input['row'] ?? '',
                'outreach_subject'=>$input['subject'] ?? '', 'outreach_body'=>$input['body'] ?? '', 'outreach_status'=>'draft',
                'snapshot'=>$input['snapshot'] ?? '',
            ]);
        } else {
            $result = yh_acq_approve($input);
            if (!is_wp_error($result)) $target = yh_acq_url('queue', ['mail' => $result]);
        }
    } elseif ($action === 'sender') {
        $result = yh_acq_save_sender($input);
    } elseif (in_array($action, ['send', 'sync'], true)) {
        $result = $action === 'send' ? yh_acq_send($id) : yh_acq_sync($id);
    } else {
        if (in_array($action, ['confirm', 'event'], true)) $target = yh_acq_url('crm', ['mail' => $id]);
        $result = yh_lead_with_lock('acquisition-mail', static function () use ($id, $input, $action) {
            $mail = yh_acq_mail($id);
            if (!$mail) return new WP_Error('mail_missing', '找不到该邮件记录。');
            if ($action === 'cancel' && in_array($mail['state'], ['queued', 'blocked', 'approved'], true)) {
                $mail['state'] = 'cancelled';
                return yh_acq_record_event($mail, 'cancelled', '撤回审批');
            }
            if ($action === 'confirm') return yh_acq_confirm_inquiry($mail, $input);
            if ($action === 'event') {
                $kind = $input['event_type'] ?? '';
                $body = sanitize_textarea_field($input['event_text'] ?? '');
                $key = sanitize_text_field($input['event_key'] ?? '');
                if (!in_array($kind, ['reply', 'bounce', 'optout', 'stop'], true) || !$body || strlen($body) > 16000 || !wp_is_uuid($key)) {
                    return new WP_Error('event_invalid', '请选择事件类型并填写原文或停止原因。');
                }
                foreach ($mail['events'] as $event) {
                    if (($event['key'] ?? '') === $key) return true;
                }
                return yh_acq_record_event($mail, $kind, $body, ['key' => $key]);
            }
            return new WP_Error('mail_operation', '该记录状态已变化，请刷新后检查。');
        });
    }
    set_transient('yh_lead_notice_' . get_current_user_id(), [is_wp_error($result), is_wp_error($result) ? $result->get_error_message() : '已保存。'], 60);
    wp_safe_redirect($target);
    exit;
});
