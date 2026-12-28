<?php
defined('ABSPATH') || exit;

// Message references are scoped to the authenticated mailbox, including during replay.
function yh_acq_inbox_ref($address,$value) {
    return hash('sha256',strtolower($address)."\n".trim($value," \t\r\n<>"));
}

function yh_acq_inbound($address,$message,$token) {
    if (empty($message['id']) || array_intersect(['SENT','DRAFT','TRASH'], $message['labelIds'] ?? [])) return true;
    $headers=[];
    foreach ($message['payload']['headers'] ?? [] as $header) {
        $headers[strtolower($header['name'])]=$header['value'];
    }
    $refs=[];
    preg_match_all('/<([^<>\s]+@[^<>\s]+)>/',($headers['references'] ?? '').' '.($headers['in-reply-to'] ?? ''),$refs);
    $lookups=[];
    foreach (array_reverse(array_slice(array_unique($refs[1]),-10)) as $ref) $lookups['message_id:'.$ref]=$ref;
    if (!empty($message['threadId'])) $lookups['thread:'.$message['threadId']]=$message['threadId'];
    foreach ($lookups as $label=>$ref) {
        $field=explode(':',$label,2)[0];
        $ids=get_posts(['post_type'=>'yh_acq_mail','post_status'=>'private','fields'=>'ids','numberposts'=>2,
            'meta_key'=>'_yh_acq_ref_'.$field,'meta_value'=>yh_acq_inbox_ref($address,$ref)]);
        foreach ($ids as $id) {
            $mail=yh_acq_mail((int)$id);
            if (!$mail || strcasecmp($mail['from'] ?? '',$address)!==0 || ($mail[$field] ?? null)!==$ref) continue;
            $full=yh_acq_gmail('messages/'.rawurlencode($message['id']).'?format=full',$token);
            if (is_wp_error($full)) return $full;
            if (($full['id'] ?? '')!==$message['id']) return new WP_Error('inbox_id','消息标识不匹配。');
            if (!empty($mail['parent_mail_id'])) $mail=yh_acq_mail($mail['parent_mail_id']);
            if (!$mail) return new WP_Error('parent','原始开发信待核实。');
            $key='gmail:'.$message['id'];
            if (in_array($key,array_column($mail['events'],'key'),true)) return true;
            return yh_acq_archive_messages($mail,[$full]);
        }
    }
    // Never archive unrelated inbox content. Only unresolved business references go to CRM.
    foreach ($refs[1] as $ref) {
        if (!preg_match('/^yh-[a-f0-9-]{36}@/i',$ref)) continue;
        global $wpdb;
        $key='unlinked:'.yh_acq_inbox_ref($address,$message['id']);
        $table=$wpdb->prefix.'yh_acq_events';
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE event_key=%s",$key))) return true;
        $saved=$wpdb->insert($table,['event_key'=>$key,'kind'=>'unlinked','source'=>$address,'occurred_at'=>gmdate('Y-m-d H:i:s'),
            'payload_ref'=>wp_json_encode(['provider'=>sanitize_text_field($message['id']),'ref'=>$ref])]);
        if (!$saved) return new WP_Error('unlinked_save','待关联记录写入失败。');
        break;
    }
    return true;
}

function yh_acq_history_page($address,$token,$state) {
    if (empty($state['cursor'])) {
        $profile=yh_acq_gmail('profile',$token);
        if (is_wp_error($profile)) return $profile;
        if (strcasecmp($profile['emailAddress'] ?? '',$address)!==0 || empty($profile['historyId'])) {
            return new WP_Error('gmail_sender','请核对同步邮箱。');
        }
        $state=['baseline'=>(string)$profile['historyId']];
        if (!ctype_digit($state['baseline'])) return new WP_Error('cursor','请核对账号游标。');
    }
    $initial=!empty($state['baseline']);
    $params=['maxResults'=>10];
    if (!empty($state['page'])) $params['pageToken']=$state['page'];
    if (!$initial) $params+=['startHistoryId'=>$state['cursor'],'historyTypes'=>'messageAdded'];
    $page=yh_acq_gmail(($initial?'messages':'history').'?'.http_build_query($params),$token);
    if (is_wp_error($page)) {
        if (!$initial && (int)$page->get_error_data()===404) return ['reset'=>true,'ready'=>false];
        return $page;
    }
    $ids=[];
    foreach ($page['messages'] ?? [] as $entry) $ids[$entry['id']]=true;
    foreach ($page['history'] ?? [] as $change) {
        foreach ($change['messagesAdded'] ?? [] as $entry) {
            if (!empty($entry['message']['id'])) $ids[$entry['message']['id']]=true;
        }
    }
    $offset=(int)($state['offset'] ?? 0);
    foreach (array_slice(array_keys($ids),$offset,10) as $id) {
        $id=(string)$id;
        $path='messages/'.rawurlencode($id);
        $message=yh_acq_gmail($path.'?format=metadata&metadataHeaders=References&metadataHeaders=In-Reply-To',$token);
        if (is_wp_error($message)) {
            if ((int)$message->get_error_data()===404) continue;
            return $message;
        }
        if (($message['id'] ?? '')!==(string)$id) return new WP_Error('inbox_id','消息标识不匹配。');
        $handled=yh_acq_inbound($address,$message,$token);
        if (is_wp_error($handled)) return $handled;
    }
    $state['ready']=false;
    if ($offset+10<count($ids)) {
        $state['offset']=$offset+10;
        return $state;
    }
    unset($state['offset']);
    if (!empty($page['nextPageToken'])) {
        $state['page']=$page['nextPageToken'];
        return $state;
    }
    $cursor=$initial ? $state['baseline'] : ($page['historyId'] ?? '');
    if (!ctype_digit((string)$cursor)) return new WP_Error('cursor','邮箱同步游标无效。');
    return ['cursor'=>(string)$cursor,'ready'=>!$initial];
}

function yh_acq_poll_account($address) {
    $key='yh_acq_history_'.md5(strtolower($address));
    return yh_lead_with_lock('acquisition-mail',static function () use ($address,$key) {
        $state=get_option($key,[]);
        $token=yh_acq_gmail_token($address);
        $result=is_wp_error($token) ? $token : yh_acq_history_page($address,$token,$state);
        if (is_wp_error($result)) {
            yh_acq_freeze_on_error($address,$result);
            $state['ready']=false;
            $state['error']=$result->get_error_code();
        } else {
            $state=$result;
            unset($state['error']);
        }
        $state['checked']=time();
        update_option($key,$state,false);
        return !empty($state['ready']) && get_option($key)===$state;
    });
}

function yh_acq_inbox_notices() {
    if (!get_option('yh_acq_v2_schema')) return;
    global $wpdb;
    $table=$wpdb->prefix.'yh_acq_events';
    foreach (array_keys(yh_acq_profiles()['emails']) as $address) {
        $status=get_option('yh_acq_history_'.md5(strtolower($address)),[]);
        if (!$status) continue;
        $state=$status['error'] ?? (empty($status['ready']) ? '补同步中，投递暂停' : '已同步');
        echo '<p>'.esc_html($address.' · '.$state.' · '.wp_date('Y-m-d H:i',$status['checked'])).'</p>';
    }
    $records=$wpdb->get_results("SELECT id,source,occurred_at,payload_ref FROM $table WHERE kind='unlinked' ORDER BY id DESC LIMIT 20");
    if (!$records) return;
    echo '<section class="yh-card"><h2>待关联回信</h2>';
    foreach ($records as $record) {
        $data=json_decode($record->payload_ref,true);
        echo '<p>'.esc_html($record->source.' · '.$record->occurred_at.' UTC · '.$data['ref']).'</p>';
        yh_acq_form('attach_inbound');
        echo '<input type="hidden" name="event" value="'.intval($record->id).'"><label>原发信记录编号 <input type="number" name="original" min="1" required></label> <button class="button">核对原始邮件标识并归档</button></form>';
    }
    echo '</section>';
}

add_action('admin_post_yh_acq_form',static function () {
    if (($_POST['operation'] ?? '')!=='attach_inbound') return;
    yh_acq_authorize('review');
    check_admin_referer('yh_acq_form');
    global $wpdb;
    $table=$wpdb->prefix.'yh_acq_events';
    $event=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d AND kind='unlinked'",absint($_POST['event'] ?? 0)));
    $mail=yh_acq_mail(absint($_POST['original'] ?? 0));
    if (!$event || !$mail || empty($mail['from']) || strcasecmp($mail['from'],$event->source)!==0) wp_die('发件账号不匹配。');
    $data=json_decode($event->payload_ref,true);
    if (empty($mail['message_id']) || $mail['message_id']!==$data['ref']) wp_die('原始邮件标识不符。');
    $token=yh_acq_gmail_token($event->source);
    if (is_wp_error($token)) wp_die(esc_html($token->get_error_message()));
    $msg=yh_acq_gmail('messages/'.rawurlencode($data['provider']).'?format=full',$token);
    if (is_wp_error($msg) || ($msg['id'] ?? '')!==$data['provider']) wp_die('无法核实原信。');
    $saved=yh_lead_with_lock('acquisition-mail',static function () use ($mail,$msg) {
        return yh_acq_archive_messages(yh_acq_mail($mail['id']),[$msg]);
    });
    if (is_wp_error($saved)) wp_die(esc_html($saved->get_error_message()));
    $wpdb->update($table,['kind'=>'linked_reply','actor'=>get_current_user_id(),'mail_id'=>$mail['id']],['id'=>$event->id,'kind'=>'unlinked']);
    wp_safe_redirect(yh_acq_url('crm',['mail'=>$mail['id']]));
    exit;
},2);
