<?php
defined('ABSPATH') || exit;

function yh_acq_sender() {
    return (array)get_option('yh_acq_sender', []) + ['email' => '', 'automatic' => false, 'daily_limit' => 10];
}

function yh_acq_save_sender($input) {
    $email = strtolower(trim($input['email'] ?? ''));
    $limit = absint($input['daily_limit'] ?? 0);
    if (($email !== '' && !is_email($email)) || $limit < 1 || $limit > 100) {
        return new WP_Error('sender_invalid', '请填写有效的发件邮箱（也可留空）及 1–100 的每日上限。');
    }
    return yh_lead_with_lock('acquisition-mail', static function () use ($email, $limit, $input) {
        if ($email) add_option('yh_acq_primary_email',$email,'',false);
        update_option('yh_acq_sender', ['email' => $email, 'automatic' => $email && ($input['automatic'] ?? '') === '1',
            'daily_limit' => $limit], false);
        return true;
    });
}

function yh_acq_gmail_credentials($address = '') {
    $address = $address ?: yh_acq_sender()['email'];
    $accounts = (array)get_option('yh_acq_profiles',[]);
    $ref = $accounts['refs'][$address] ?? '';
    if (!$ref && get_option('yh_acq_primary_email') && strcasecmp(get_option('yh_acq_primary_email'),$address)!==0) return [];
    $suffix = $ref ? '_'.$ref : '';
    $settings = [];
    foreach (['client_id', 'client_secret', 'refresh_token'] as $key) {
        $name = 'YH_ACQ_GMAIL_' . strtoupper($key) . $suffix;
        $settings[$key] = defined($name) ? (string)constant($name) : (string)getenv($name);
    }
    return in_array('', $settings, true) ? [] : $settings;
}

function yh_acq_gmail($path, $token, $body = null) {
    $args = ['timeout' => 12, 'redirection' => 0, 'headers' => ['Authorization' => 'Bearer ' . $token]];
    if ($body !== null) {
        $args['method'] = 'POST';
        $args['headers']['Content-Type'] = 'application/json';
        $args['body'] = wp_json_encode($body);
    }
    $response = wp_remote_request('https://gmail.googleapis.com/gmail/v1/users/me/' . $path, $args);
    $code = (int)wp_remote_retrieve_response_code($response);
    $data = json_decode(wp_remote_retrieve_body($response), true);
    return $code >= 200 && $code < 300 && is_array($data) ? $data
        : new WP_Error('gmail_request', $code ? 'Gmail 请求失败（HTTP ' . $code . '）。' : '无法确认 Gmail 请求结果。', $code);
}

function yh_acq_gmail_token($email) {
    static $tokens = [];
    if (isset($tokens[$email])) return $tokens[$email];
    $credentials = yh_acq_gmail_credentials($email);
    if (!is_email($email) || !$credentials) {
        return new WP_Error('gmail_configuration', '请先配置并授权 Gmail 发件账号。');
    }
    $response = wp_remote_post('https://oauth2.googleapis.com/token', ['timeout' => 12, 'redirection' => 0,
        'body' => $credentials + ['grant_type' => 'refresh_token']]);
    $data = json_decode(wp_remote_retrieve_body($response), true);
    $token = $data['access_token'] ?? '';
    if (!$token || wp_remote_retrieve_response_code($response) !== 200) {
        return new WP_Error('gmail_oauth', 'Gmail 授权验证失败，请检查服务器邮件连接配置。');
    }
    $profile = yh_acq_gmail('profile', $token);
    if (is_wp_error($profile) || strcasecmp($profile['emailAddress'] ?? '', $email) !== 0) {
        return new WP_Error('gmail_sender', 'Gmail 授权邮箱与配置的发件邮箱不一致。');
    }
    return $tokens[$email] = $token;
}

function yh_acq_send_protected($mail, $from) {
    $args = ['to' => $mail['to'], 'subject' => $mail['subject'], 'message' => $mail['body'],
        'headers' => ['From: ' . $from], 'attachments' => []];
    return wp_get_environment_type() === 'local' || apply_filters('pre_wp_mail', null, $args) !== null;
}

function yh_acq_capacity($from,$limit,$now) {
    global $wpdb;
    $table=$wpdb->prefix.'yh_acq_deliveries';
    $start=(new DateTimeImmutable('@'.$now))->setTimezone(wp_timezone())->setTime(0,0);
    $end=$start->modify('+1 day');
    $used=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE sender_id=%s AND reserved_at>=%s AND reserved_at<%s",
        $from,gmdate('Y-m-d H:i:s',$start->getTimestamp()),gmdate('Y-m-d H:i:s',$end->getTimestamp())));
    if ($wpdb->last_error || $used===null) return new WP_Error('quota','无法核对当日额度。');
    $key = 'yh_acq_mail_quota_' . $start->format('Ymd') . '_' . md5($from);
    return max(0,min(100,(int)$limit)-max((int)$used,(int)get_transient($key)));
}

function yh_acq_send($id) {
    $before = yh_acq_mail($id);
    if (!$before) return new WP_Error('mail_missing', '找不到该邮件记录。');
    if ($before['state']==='queued' && yh_acq_dispatch_armed()) {
        $status=get_option('yh_acq_history_'.md5(strtolower($before['sender'] ?? '')),[]);
        if (empty($status['ready']) || time()-($status['checked'] ?? 0)>300) return new WP_Error('mail_lag','请等待邮箱增量同步完成。');
    }
    if (!empty($before['parent_mail_id']) && $before['state']==='queued' && yh_acq_dispatch_armed()) {
        $synced=yh_acq_sync($before['parent_mail_id']);
        if (is_wp_error($synced)) return $synced;
    }
    return yh_lead_with_lock($before['batch'], static function () use ($before, $id) {
        return yh_lead_with_lock('acquisition-mail', static function () use ($before, $id) {
            $mail = yh_acq_mail($id);
            if ($mail && $mail['state']==='approved' && yh_acq_send_protected($mail,yh_acq_sender()['email'])) {
                return new WP_Error('send_protected','当前环境邮件保护已启用。');
            }
            if (!$mail || $mail['state'] !== 'queued' || $mail['batch'] !== $before['batch']) {
                return new WP_Error('send_state', '仅待发送的邮件可以处理。');
            }
            $sender = yh_acq_sender();
            $from = $mail['sender'] ?? $sender['email'];
            if (!empty($mail['dispatch_id']) && !yh_acq_dispatch_armed()) return new WP_Error('send_protected','投递已冻结。');
            if (yh_acq_send_protected($mail, $from)) return new WP_Error('send_protected', '当前环境邮件保护已启用。');
            if (!yh_acq_manifest_valid($mail, $from)) {
                return new WP_Error('dispatch_required', '请重新核对邮件并确认发送。');
            }
            $candidate = yh_acq_candidate($mail['batch'], $mail['row']);
            if (is_wp_error($candidate) || (!empty($mail['snapshot']) && yh_acq_review_snapshot($candidate[1])!==$mail['snapshot']) || !yh_acq_candidate_ready($mail['batch'], $mail['row'], $candidate[1])
                || strcasecmp($candidate[1]['result']['email'], $mail['to']) !== 0
                || yh_lead_last_review($candidate[1]) !== $mail['review']) {
                $mail['state'] = 'blocked';
                yh_acq_record_event($mail, 'blocked', '客户复核或邮箱已变更');
                return new WP_Error('send_changed', '复核或收件人已变化，请撤回并重新审批。');
            }
            if (!empty($mail['parent_mail_id'])) {
                $parent=yh_acq_mail($mail['parent_mail_id']);
                if (!$parent || $parent['state']!=='accepted' || $parent['thread']!==$mail['reply_thread']
                    || $parent['to']!==$mail['to'] || $parent['subject']!==$mail['subject']
                    || !preg_match('/^[a-z0-9.-]+@[a-z0-9.-]+$/iD',$mail['reply_to_id']) || time()-$parent['checked']>300) {
                    return new WP_Error('thread','跟进会话需要核实。');
                }
            }
            $today = wp_date('Y-m-d');
            $quota_key = 'yh_acq_mail_quota_' . wp_date('Ymd') . '_' . md5($from);
            global $wpdb;
            $delivery_table=$wpdb->prefix.'yh_acq_deliveries';
            $capacity=yh_acq_capacity($from,$sender['daily_limit'],time());
            if (is_wp_error($capacity)) return $capacity;
            $used=$sender['daily_limit']-$capacity;
            if (!$capacity) return new WP_Error('send_limit','已达到当日发信上限。');
            $token = yh_acq_gmail_token($from);
            if (is_wp_error($token)) {
                $wpdb->update($wpdb->prefix.'yh_acq_dispatches',['state'=>'frozen'],['state'=>'active','sender_id'=>$from]);
                return $token;
            }

            if (!yh_acq_manifest_valid($mail,$from) || yh_acq_send_protected($mail,$from)) {
                return new WP_Error('dispatch_hold','清单已暂停或保护开启。');
            }

            if (!$wpdb->update($delivery_table,['state'=>'unknown','attempt_id'=>wp_generate_uuid4(),'reserved_at'=>gmdate('Y-m-d H:i:s')],
                ['dispatch_id'=>$mail['dispatch_id'],'mail_id'=>$id,'state'=>'queued'])) return new WP_Error('dispatch_busy','待核对投递记录。');
            $mail['from'] = $from;
            $mail['message_id'] = 'yh-' . wp_generate_uuid4() . '@' . substr(strrchr($from, '@'), 1);
            $mail['state'] = 'unknown';
            $mail['attempted_at'] = time();
            $saved = yh_acq_record_event($mail, 'attempt', '开始向 Gmail 提交');
            if (is_wp_error($saved)) return $saved;
            set_transient($quota_key, $used + 1, 2 * DAY_IN_SECONDS);

            if (yh_acq_send_protected($mail,$from) || !yh_acq_dispatch_armed() || yh_acq_is_stopped($mail)) {
                $mail['state']='blocked';
                $wpdb->update($delivery_table,['state'=>'held'],['mail_id'=>$id,'dispatch_id'=>$mail['dispatch_id']]);
                return yh_acq_record_event($mail,'blocked','已暂停本次发送。');
            }
            $raw = "From: $from\r\nTo: {$mail['to']}\r\nMessage-ID: <{$mail['message_id']}>\r\n"
                . (!empty($mail['parent_mail_id']) ? "References: <{$mail['reply_to_id']}>\r\nIn-Reply-To: <{$mail['reply_to_id']}>\r\n" : '')
                . 'Subject: ' . yh_acq_encode_subject($mail['subject']) . "\r\n"
                . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($mail['body']));
            $next_at=gmdate('Y-m-d H:i:s',time()+300);
            $wpdb->query($wpdb->prepare("UPDATE $delivery_table SET scheduled_at=%s WHERE sender_id=%s AND state='queued' AND scheduled_at<%s",$next_at,$from,$next_at));
            $payload = ['raw' => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=')];
            if (!empty($mail['parent_mail_id'])) $payload['threadId']=$mail['reply_thread'];
            if (!yh_acq_dispatch_armed() || yh_acq_send_protected($mail,$from) || yh_acq_is_stopped($mail)) {
                $mail['state']='blocked';
                return yh_acq_record_event($mail,'blocked','保护策略变化，已停止提交。');
            }
            $result=yh_acq_gmail('messages/send',$token,$payload);
            if (is_wp_error($result) || empty($result['id']) || empty($result['threadId'])) {
                return new WP_Error('send_unknown', '发信结果待核对。为避免重复投递，该邮件不会再次提交。');
            }
            return yh_acq_accept_mail($mail, $result);
        });
    });
}

function yh_acq_encode_subject($value) {
    require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
    require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
    $mime = new PHPMailer\PHPMailer\PHPMailer();
    $mime->CharSet = 'UTF-8';
    return str_replace(["\r\n", "\r", "\n"], ["\r\n", "", "\r\n"], $mime->encodeHeader($value, 'text'));
}

function yh_acq_accept_mail($mail, $receipt) {
    global $wpdb;
    if (empty($receipt['id']) || empty($receipt['threadId'])) return new WP_Error('receipt','请核对回执编号。');
    if (!empty($mail['dispatch_id'])) {
        $wpdb->update($wpdb->prefix.'yh_acq_deliveries',['state'=>'accepted'],['mail_id'=>$mail['id'],'dispatch_id'=>$mail['dispatch_id']]);
    }
    $mail['provider_id'] = $receipt['id'];
    $mail['thread'] = $receipt['threadId'];
    $mail['accepted_at'] = $mail['accepted_at'] ?? $mail['attempted_at'] ?? time();
    if ($mail['state'] !== 'stopped') $mail['state'] = 'accepted';
    return yh_acq_record_event($mail, 'accepted', 'Gmail 已接收邮件', ['provider_id' => $receipt['id']]);
}

function yh_acq_plain_parts($part) {
    $text = '';
    if (in_array($part['mimeType'] ?? '', ['text/plain', 'message/delivery-status'], true)
        && !empty($part['body']['data']) && empty($part['filename'])) {
        $text = (string)base64_decode(strtr($part['body']['data'], '-_', '+/'), true);
    }
    foreach ($part['parts'] ?? [] as $child) {
        $text .= "\n" . yh_acq_plain_parts($child);
    }
    return trim(substr($text, 0, 16000));
}

function yh_acq_reply_address($from) {
    if (preg_match('/<([^<>]+)>\s*$/', $from, $match)) return trim($match[1]);
    return trim($from);
}

function yh_acq_sync_thread($mail, $token) {
    $thread = yh_acq_gmail('threads/' . rawurlencode($mail['thread']) . '?format=full', $token);
    if (is_wp_error($thread)) return $thread;
    return yh_acq_archive_messages($mail,$thread['messages'] ?? []);
}

function yh_acq_archive_messages($mail,$messages) {
    $known = array_column($mail['events'], 'key');
    foreach ($messages as $message) {
        $key = 'gmail:' . ($message['id'] ?? '');
        if ($key === 'gmail:' || in_array($key, $known, true) || in_array('SENT', $message['labelIds'] ?? [], true)
            || $message['id'] === ($mail['provider_id'] ?? '')) continue;
        $known[]=$key;
        $part = $message['payload'] ?? [];
        $headers = [];
        foreach ($part['headers'] ?? [] as $header) {
            $headers[strtolower($header['name'])] = $header['value'];
        }
        $from = $headers['from'] ?? '';
        $body = sanitize_textarea_field(yh_acq_plain_parts($part));
        $details = ['key' => $key, 'from' => sanitize_text_field($from)];
        if (!empty($message['internalDate'])) $details['provider_at'] = (int)((int)$message['internalDate'] / 1000);
        if (str_contains(strtolower($headers['content-type'] ?? ''), 'report-type=delivery-status')
            && preg_match('/^Status:\s*5\.\d+\.\d+/im', $body)) {
            $type = 'bounce';
        } elseif (str_contains(strtolower($headers['content-type'] ?? ''),'report-type=delivery-status')) {
            $type='delivery_review';
        } elseif (in_array(strtolower($headers['auto-submitted'] ?? 'no'), ['auto-replied','auto-generated'],true)) {
            $type = 'automatic_reply';
        } elseif (strcasecmp(yh_acq_reply_address($from), $mail['to']) === 0
            && !in_array(strtolower($headers['auto-submitted'] ?? 'no'), ['auto-replied', 'auto-generated'], true)) {
            $type = preg_match('/\b(unsubscribe|remove me|do not contact|stop emailing)\b/i',preg_split('/^>/m',$body)[0]) ? 'optout' : 'reply';
        } else {
            $type='unmatched_reply';
            $body='回信地址有变化，需人工核实后在 CRM 补录。';
        }
        if ($type==='reply' && ($headers['precedence'] ?? '')==='bulk') $type='automatic_reply';
        if (!empty($mail['parent_mail_id'])) {
            $parent=yh_acq_mail($mail['parent_mail_id']);
            if ($parent && in_array($key,array_column($parent['events'],'key'),true)) {
                $mail['state']='stopped';
                $mail['stop']=$parent['stop'] ?? $type;
                continue;
            }
        }
        if (!empty($mail['parent_mail_id']) && $parent) {
            $parent['events'][]=yh_acq_event($type,$body ?: '会话回复',$details);
            $parent['state']='stopped';
            $parent['stop']=$type;
            $stored=yh_acq_save_mail($parent['id'],$parent);
            if (is_wp_error($stored)) return $stored;
        } else {
            $mail['events'][] = yh_acq_event($type, $body ?: '邮件已归档，请在 Gmail 查看原文。', $details);
        }
        $mail['state'] = 'stopped';
        $mail['stop'] = $type;
        yh_acq_stop_contact($mail,$type);
    }
    $mail['checked'] = time();
    return yh_acq_save_mail($mail['id'], $mail);
}

function yh_acq_freeze_on_error($address,$error) {
    global $wpdb;
    if (!$address || !is_wp_error($error) || !get_option('yh_acq_v2_schema')) return false;
    $code=$error->get_error_code();
    $invalid=in_array($code,['gmail_oauth','gmail_sender','gmail_configuration','send_protected'],true)
        || ($code==='gmail_request' && (int)$error->get_error_data()===401);
    if (!$invalid) return false;
    $wpdb->update($wpdb->prefix.'yh_acq_dispatches',['state'=>'frozen'],['state'=>'active','sender_id'=>$address]);
    return true;
}

function yh_acq_sync($id) {
    if (get_option('yh_acq_rollback_hold')) return new WP_Error('frozen','同步已冻结。');
    $original=yh_acq_mail($id);
    $result=yh_lead_with_lock('acquisition-mail', static function () use ($id) {
        $mail = yh_acq_mail($id);
        if (!$mail || empty($mail['from'])) return new WP_Error('sync_state', '该记录还没有可同步的发信尝试。');
        $token = yh_acq_gmail_token($mail['from']);
        if (is_wp_error($token)) return $token;
        if (empty($mail['thread'])) {
            if (empty($mail['message_id'])) return new WP_Error('sync_id','缺少原始投递标识，需人工核对。');
            $query = rawurlencode('in:sent rfc822msgid:' . $mail['message_id']);
            $found = yh_acq_gmail('messages?maxResults=2&q=' . $query, $token);
            if (is_wp_error($found)) return $found;
            $matches = $found['messages'] ?? [];
            if (!empty($found['nextPageToken']) || !is_array($matches)) return new WP_Error('multiple','多条回执待核实。');
            if (!empty($mail['dispatch_id'])) {
                $matches=array_values(array_filter($matches,static fn($match)=>!empty($match['id']) && !empty($match['threadId'])));
            }
            if (count($matches) !== 1) {
                $mail['checked'] = time();
                yh_acq_save_mail($id, $mail);
                return new WP_Error('sync_uncertain', 'Gmail 暂无唯一匹配的已发邮件，继续保留待核对状态。');
            }
            if (isset($matches[0]['threadId']) && $matches[0]['threadId'] && !empty($mail['reply_thread']) && $mail['reply_thread']!==$matches[0]['threadId']) {
                return new WP_Error('sync_thread_mismatch','会话标识不一致，请人工核对。');
            }
            $saved = yh_acq_accept_mail($mail, $matches[0]);
            if (is_wp_error($saved)) return $saved;
            $mail = yh_acq_mail($id);
        }
        return yh_acq_sync_thread($mail, $token);
    });
    $address=$original['from'] ?? '';
    if ($address) {
        $failed=is_wp_error($result);
        if ($failed) yh_acq_freeze_on_error($address,$result);
        $key='yh_acq_sync_status_'.md5(strtolower($address));
        $status=get_option($key,[]);
        $status['checked']=time();
        $status['error']=$failed ? $result->get_error_code() : '';
        if (!$failed) $status['success']=time();
        update_option($key,$status,false);
    }
    return $result;
}

add_action('yh_acq_tick', static function () {
    $sender = yh_acq_sender();
    if (!yh_acq_jobs_enabled()) return;
    if (get_option('yh_acq_v2_schema') && !yh_acq_dispatch_armed()) {
        global $wpdb;
        $wpdb->update($wpdb->prefix.'yh_acq_dispatches',['state'=>'frozen'],['state'=>'active']);
    }
    if (!defined('YH_ACQ_V2_MAIL_SYNC') || YH_ACQ_V2_MAIL_SYNC!==true) return;
    if (!$sender['email'] && !get_option('yh_acq_profiles')) return;
    $args = ['post_type' => 'yh_acq_mail', 'post_status' => 'private', 'fields' => 'ids'];
    $ready=[];
    foreach (array_keys(yh_acq_profiles()['emails']) as $address) {
        if (yh_acq_gmail_credentials($address)) {
            $ready[$address]=yh_acq_poll_account($address);
        }
    }
    if (yh_acq_dispatch_armed() && get_option('yh_acq_v2_schema')) {
        global $wpdb;
        $prefix=$wpdb->prefix.'yh_acq_';
        $due=$wpdb->get_col($wpdb->prepare("SELECT d.mail_id FROM {$prefix}deliveries d JOIN {$prefix}dispatches p ON d.dispatch_id=p.id
            WHERE d.state='queued' AND p.state='active' AND d.scheduled_at<=%s ORDER BY d.scheduled_at,d.id LIMIT 20",gmdate('Y-m-d H:i:s')));
        foreach ($due as $mail_id) {
            $candidate=yh_acq_mail((int)$mail_id);
            if ($candidate && ($ready[$candidate['sender'] ?? ''] ?? false)!==true) continue;
            $result=yh_acq_send((int)$mail_id);
            if (!is_wp_error($result)) break;
            $record=yh_acq_mail($mail_id);
            if ($record && yh_acq_freeze_on_error($record['sender'] ?? '',$result)) break;
            if (!$record || $record['state']!=='queued') {
                $wpdb->update($prefix.'deliveries',['state'=>'held'],['mail_id'=>$mail_id,'state'=>'queued']);
                continue;
            }
            $delay=$result->get_error_code()==='send_limit' ? strtotime('tomorrow',current_time('timestamp')) - current_time('timestamp') : 900;
            $wpdb->update($prefix.'deliveries',['scheduled_at'=>gmdate('Y-m-d H:i:s',time()+$delay)],['mail_id'=>$mail_id,'state'=>'queued']);
            if ($result->get_error_code()!=='send_limit') break;
        }
    }
    $active = get_posts($args + ['numberposts' => 5, 'meta_key' => '_yh_acq_checked', 'orderby' => 'meta_value_num',
        'order' => 'ASC', 'date_query' => [['after' => '90 days ago']], 'meta_query' => [[
            'key' => '_yh_acq_state', 'value' => ['accepted', 'unknown', 'stopped'], 'compare' => 'IN',
        ]]]);
    foreach ($active as $id) {
        $mail = yh_acq_mail((int)$id);
        if (!empty($mail['from'])) {
            $sync=yh_acq_sync((int)$id);
            if (!is_wp_error($sync) && ($ready[$mail['from']] ?? false)===true) {
                yh_acq_prepare_followups((int)$id);
            } else {
                update_post_meta($id,'_yh_acq_checked',time());
            }
        }
    }
});
