<?php
defined('ABSPATH') || exit;

function yh_acq_table_definitions() {
    return [
        'companies' => [
            'display_name varchar(255) NOT NULL', 'owner_id bigint NOT NULL', 'contact_stage varchar(32)',
            'first_contactable_at datetime', 'first_source varchar(191)', 'origin_batch bigint', 'merged_into bigint',
            'KEY first_contactable_at (first_contactable_at)',
        ],
        'identities' => [
            'company_id bigint NOT NULL', 'kind varchar(32) NOT NULL', 'key_hash char(64) NOT NULL',
            'exclusive_hash char(64)', 'confidence varchar(20)', 'evidence_ref text',
            'UNIQUE KEY exclusive_hash (exclusive_hash)', 'KEY key_hash (key_hash)', 'KEY company_id (company_id)',
        ],
        'jobs' => [
            'kind varchar(40) NOT NULL', 'batch_id bigint', 'parent_id bigint', 'dedupe_key varchar(150) NOT NULL',
            'payload_hash char(64)', 'state varchar(32) NOT NULL', 'attempt int DEFAULT 0', 'run_after datetime',
            'lease_token char(36)', 'lease_until datetime', 'cursor_data longtext', 'progress longtext',
            'last_error text', 'owner_id bigint', 'UNIQUE KEY dedupe_key (dedupe_key)',
            'KEY ready (state,run_after)', 'KEY batch_kind (batch_id,kind)',
        ],
        'queues' => [
            'batch_id bigint NOT NULL', 'name varchar(255)', 'owner_id bigint', 'sender_id varchar(64)',
            'wa_id varchar(64)', 'template_version varchar(80)', 'revision bigint DEFAULT 1',
            'state varchar(32)', 'KEY batch_id (batch_id)',
        ],
        'items' => [
            'queue_id bigint NOT NULL', 'company_id bigint NOT NULL', 'row_uid varchar(80)', 'contact_ref text',
            'channel varchar(24)', 'review_snapshot longtext', 'state varchar(32)', 'active_first_touch_key char(64)',
            'UNIQUE KEY member (queue_id,company_id)', 'UNIQUE KEY first_touch (active_first_touch_key)',
        ],
        'dispatches' => [
            'queue_id bigint NOT NULL', 'actor bigint', 'confirmed_at datetime', 'sender_id varchar(64)',
            'manifest_hash char(64)', 'state varchar(32)', 'KEY queue_id (queue_id)',
        ],
        'deliveries' => [
            'dispatch_id bigint NOT NULL', 'mail_id bigint NOT NULL', 'revision bigint NOT NULL',
            'approved_hash char(64)', 'attempt_id char(36)', 'message_id varchar(191)', 'reserved_at datetime',
            'sender_id varchar(64)', 'scheduled_at datetime', 'state varchar(32)',
            'UNIQUE KEY mail_revision (mail_id,revision)', 'KEY quota (sender_id,reserved_at)',
        ],
        'stops' => [
            'scope varchar(32)', 'key_hash char(64) NOT NULL', 'reason text', 'source_ref text',
            'effective_at datetime', 'KEY key_hash (key_hash)',
        ],
        'events' => [
            'event_key varchar(191) NOT NULL', 'company_id bigint', 'batch_id bigint', 'mail_id bigint',
            'source varchar(191)', 'kind varchar(40)', 'actor bigint', 'occurred_at datetime', 'payload_ref text',
            'UNIQUE KEY event_key (event_key)', 'KEY timeline (company_id,occurred_at)',
        ],
    ];
}

function yh_acq_install_schema($dry_run = true) {
    global $wpdb;
    $statements = [];
    foreach (yh_acq_table_definitions() as $entity => $fields) {
        $table = $wpdb->prefix . 'yh_acq_' . $entity;
        $columns = implode(",\n", $fields);
        $statements[$table] = "CREATE TABLE $table (\nid bigint unsigned NOT NULL AUTO_INCREMENT,\n$columns,\nPRIMARY KEY  (id)\n) " . $wpdb->get_charset_collate() . ";";
    }
    if ($dry_run) return $statements;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    foreach ($statements as $table => $sql) {
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            dbDelta($sql);
        }
        $present = $wpdb->get_col("SHOW COLUMNS FROM $table");
        $required=['id'];
        foreach (yh_acq_table_definitions()[substr($table,strlen($wpdb->prefix.'yh_acq_'))] as $definition) {
            if (!preg_match('/^(PRIMARY|UNIQUE|KEY) /',$definition)) $required[]=strtok($definition,' ');
        }
        if (!$present || array_diff($required,$present)) {
            return new WP_Error('schema_failed', '无法建立数据表 ' . $table);
        }
    }
    update_option('yh_acq_v2_schema', 1, false);
    return array_keys($statements);
}

function yh_acq_backfill($dry_run = true, $after = 0, $size = 100) {
    global $wpdb;
    $ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='yh_lead_batch' AND post_status='private' AND ID>%d ORDER BY ID LIMIT %d",$after,$size));
    $counts=['batches'=>0,'rows'=>0,'matched'=>0,'unresolved'=>0,'cursor'=>$after];
    if (!$dry_run && !get_option('yh_acq_v2_schema')) {
        $installed=yh_acq_install_schema(false);
        if (is_wp_error($installed)) return $installed;
    }
    foreach ($ids as $id) {
        $batch=yh_lead_batch($id);
        if (is_wp_error($batch)) return $batch;
        $counts['batches']++;
        foreach ($batch['rows'] as $offset=>$row) {
            $counts['rows']++;
            if (empty($row['duplicate_of']) && yh_lead_company_keys($row)) {
                if (!$dry_run) {
                    $company=yh_acq_register_company($id,$row,(int)get_post_field('post_author',$id));
                    if (!$company) {
                        $counts['unresolved']++;
                        continue;
                    }
                    $ref='batch:'.$id.':'.($offset+1);
                    $table=$wpdb->prefix.'yh_acq_events';
                    $event='index:'.hash('sha256',$ref);
                    if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE event_key=%s",$event)) &&
                        !$wpdb->insert($table,['event_key'=>$event,'company_id'=>$company,'batch_id'=>$id,'kind'=>'index',
                        'actor'=>get_current_user_id(),'occurred_at'=>get_post_field('post_date_gmt',$id),'payload_ref'=>$ref])) {
                        return new WP_Error('backfill','无法保存历史索引。');
                    }
                }
                $counts['matched']++;
            } else $counts['unresolved']++;
        }
        $counts['cursor']=(int)$id;
    }
    return $counts;
}


function yh_acq_migrate_archive($apply=false,$after=0,$limit=100) {
    global $wpdb;
    $prefix=$wpdb->prefix.'yh_acq_';
    $ids=$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='yh_acq_mail' AND post_status='private' AND ID>%d ORDER BY ID LIMIT %d",$after,$limit));
    $report=['cursor'=>$after,'mails'=>0,'frozen'=>0,'stops'=>0,'inquiries'=>0,'unresolved'=>0];
    if ($apply && !get_option('yh_acq_v2_schema')) return new WP_Error('schema','请先建立索引。');
    foreach ($ids as $id) {
        $report['cursor']=(int)$id;
        $mail=yh_acq_mail($id);
        if (!$mail) {
            $report['unresolved']++;
            continue;
        }
        $report['mails']++;
        if (empty($mail['dispatch_id']) && $mail['state']==='queued') {
            $report['frozen']++;
            if ($apply) {
                $mail['state']='blocked';
                $saved=yh_acq_record_event($mail,'blocked','历史待发邮件冻结，需重新核实');
                if (is_wp_error($saved)) return $saved;
            }
        }

        if (!empty($mail['stop'])) {
            $report['stops']++;
            if ($apply && !$wpdb->get_var($wpdb->prepare("SELECT id FROM {$prefix}stops WHERE source_ref=%s",(string)$id))) {
                yh_acq_stop_contact($mail,$mail['stop']);
                if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$prefix}stops WHERE source_ref=%s",(string)$id))) {
                    return new WP_Error('archive_stop','停发名单回填失败，请核对 #'.$id);
                }
            }
        }
        $candidate=yh_acq_candidate($mail['batch'],$mail['row']);
        if (is_wp_error($candidate)) {
            $report['unresolved']++;
            continue;
        }
        $company=$apply ? yh_acq_register_company($mail['batch'],$candidate[1],(int)get_post_field('post_author',$id)) : 0;
        if ($apply && !$company) {
            $report['unresolved']++;
            continue;
        }
        $inquiries=get_posts(['post_type'=>'yh_inquiry','post_status'=>'private','fields'=>'ids','numberposts'=>-1,
            'meta_key'=>'_yh_acq_inquiry_mail','meta_value'=>$id]);
        $report['inquiries']+=count($inquiries);
        if (!$apply) continue;
        update_post_meta($id,'_yh_acq_batch',$mail['batch']);
        update_post_meta($id,'_yh_acq_company_id',$company);
        foreach ($inquiries as $inquiry) update_post_meta($inquiry,'_yh_acq_company_id',$company);
        foreach ($mail['events'] as $idx=>$event) {
            $key=hash('sha256',$id.'|'.($event['key'] ?? $idx));
            if ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$prefix}events WHERE event_key=%s",$key))) continue;
            if (!$wpdb->insert($prefix.'events',['event_key'=>$key,'company_id'=>$company,'batch_id'=>$mail['batch'],'mail_id'=>$id,
                'kind'=>$event['type'],'actor'=>$event['user'] ?? 0,'occurred_at'=>gmdate('Y-m-d H:i:s',$event['at']),
                'payload_ref'=>'mail:'.$id.':'.$idx])) return new WP_Error('archive','不能归档事件。');
        }
    }
    return $report;
}


function yh_acq_freeze_v2() {
    global $wpdb;
    if (yh_acq_dispatch_armed()) return new WP_Error('armed','请关闭发送授权。');
    if (!get_option('yh_acq_v2_schema')) return new WP_Error('schema','请核对索引状态。');
    return yh_lead_with_lock('acquisition-mail',static function () use ($wpdb) {
        $prefix=$wpdb->prefix.'yh_acq_';
        $busy=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$prefix}jobs WHERE lease_until>=%s",gmdate('Y-m-d H:i:s')));
        if ($busy===null || $busy || $wpdb->last_error) return new WP_Error('leased','等待后台任务退出后重试。');
        update_option('yh_acq_rollback_hold',1,false);
        if (!get_option('yh_acq_rollback_hold')) return new WP_Error('freeze_option','回退保护登记失败。');
        $frozen=$wpdb->query("UPDATE {$prefix}dispatches SET state='frozen' WHERE state IN ('active','paused','building')");
        if ($frozen===false) return new WP_Error('hold','投递冻结失败。');
        $paused=$wpdb->query("UPDATE {$prefix}jobs SET state='paused' WHERE state IN ('running','pending')");
        if ($paused===false) return new WP_Error('pause','后台任务暂停失败。');
        foreach (['yh_acq_jobs_watch','yh_acq_jobs_tick','yh_acq_draft_tick','yh_acq_tick'] as $hook) {
            $removed=wp_unschedule_hook($hook,true);
            if (is_wp_error($removed)) return $removed;
        }
        $pending=$wpdb->get_col("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key='_yh_acq_state' AND meta_value='queued'");
        if ($wpdb->last_error) return new WP_Error('queue','待发送邮件核对失败。');
        foreach ($pending as $id) {
            $mail=yh_acq_mail($id);
            if (!$mail) return new WP_Error('mail','需核对历史邮件 #'.$id);
            $mail['state']='blocked';
            $saved=yh_acq_record_event($mail,'blocked','回退前冻结待投递邮件');
            if (is_wp_error($saved)) return $saved;
        }
        return ['frozen'=>$frozen,'paused'=>$paused,'blocked'=>count($pending)];
    });
}
