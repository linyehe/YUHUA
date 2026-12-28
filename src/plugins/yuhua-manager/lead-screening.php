<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/lead-screening-rules.php';
require_once __DIR__ . '/lead-screening-api.php';
require_once __DIR__ . '/lead-screening-discovery.php';
require_once __DIR__ . '/lead-screening-outreach.php';
require_once __DIR__ . '/lead-screening-export.php';
require_once __DIR__ . '/lead-screening-page.php';
require_once __DIR__ . '/acquisition-workbench.php';

add_action('init', static function () {
    register_post_type('yh_lead_batch', ['public' => false, 'show_ui' => false, 'rewrite' => false, 'query_var' => false]);
});

add_action('admin_menu', static function () {
    if (!yh_acq_allow('read')) return;
    $page = add_submenu_page('yh-content', 'AI 搜索', 'AI 搜索', 'manage_options', 'yh-leads', 'yh_lead_page');
    add_action('load-' . $page, static function () {
        add_action('admin_enqueue_scripts', static function () {
            wp_enqueue_script('yh-lead-screening', plugins_url('lead-screening.js', __FILE__), [], filemtime(__DIR__ . '/lead-screening.js'), true);
        });
    });
}, 100);

function yh_lead_page_url($args = []) {
    return add_query_arg(['page' => 'yh-leads'] + $args, admin_url('admin.php'));
}

function yh_lead_require_admin() {
    if (!yh_acq_allow('read')) {
        wp_die('你没有权限使用客户筛选。', '', ['response' => 403]);
    }
}

function yh_lead_request() {
    return array_filter(wp_unslash($_POST), 'is_string');
}

function yh_lead_batch($id) {
    $post = $id ? get_post($id) : null;
    if (!$post || $post->post_type !== 'yh_lead_batch' || $post->post_status !== 'private') {
        return new WP_Error('batch_not_found', '找不到这批筛选记录。');
    }
    $data = json_decode($post->post_content, true);
    return is_array($data['rows'] ?? null) ? $data : new WP_Error('batch_invalid', '筛选记录无法读取。');
}

function yh_lead_write_batch($post, $data) {
    $json = wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        return new WP_Error('batch_encoding', '无法保存批次内容。');
    }
    $post['post_content'] = wp_slash($json);
    $id = isset($post['ID']) ? wp_update_post($post, true) : wp_insert_post($post, true);
    if (!is_wp_error($id) && $id) {
        yh_lead_index_companies($id, $data);
    }
    return $id;
}

function yh_lead_with_lock($resource, $callback) {
    global $wpdb;
    $name = 'yh_lead_lock_' . md5((string)$resource);
    $token = (time() + 120) . ':' . wp_generate_uuid4();
    $table = $wpdb->options;
    $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE option_name = %s AND option_value < %s", $name, time() . ':'));
    $locked = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $table (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $token));
    if ($locked !== 1) {
        return new WP_Error('batch_busy', '这批记录正在处理，请稍后再试。');
    }
    try {
        return $callback();
    } finally {
        $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE option_name = %s AND option_value = %s", $name, $token));
    }
}

function yh_lead_create_batch($input, $source_batch = 0) {
    $token = $input['token'] ?? '';
    if (!wp_is_uuid($token)) {
        return new WP_Error('batch_token', '表单已失效，请刷新后重试。');
    }
    return yh_lead_with_lock($token, static function () use ($input, $token, $source_batch) {
        $current = get_posts(['post_type' => 'yh_lead_batch', 'post_status' => 'private', 'name' => 'batch-' . $token, 'fields' => 'ids', 'posts_per_page' => 1]);
        if ($current) {
            return (int)$current[0];
        }
        $rules = yh_lead_rules();
        $data = $source_batch ? yh_lead_batch($source_batch) : (isset($input['search_source'])
            ? yh_lead_discover($input, $rules) : yh_lead_parse_input($input['candidates'] ?? '', $rules));
        if (is_wp_error($data)) {
            return $data;
        }
        if ($source_batch) {
            $data['rules'] = $rules;
            $data['version'] = yh_lead_rule_version($rules);
            foreach ($data['rows'] as &$row) {
                unset($row['result'], $row['error'], $row['reviews'], $row['duplicate_of'], $row['discovery_key'], $row['outreach'], $row['previous_outreach']);
                $row['state'] = 'pending';
                unset($row['verified_at']);
            }
            unset($row);
        }
        return yh_lead_write_batch([
            'post_type' => 'yh_lead_batch', 'post_status' => 'private', 'post_name' => 'batch-' . $token,
            'post_title' => (isset($data['search']) ? '自动找客户 · ' . $data['search']['platform'] . ' ' : '客户筛选 ') . current_time('Y-m-d H:i:s'),
        ], $data);
    });
}

function yh_lead_save_rules($input) {
    $rules = [];
    foreach (yh_lead_rule_fields() as $key => [$label]) {
        $value = sanitize_textarea_field($input[$key] ?? '');
        $lines = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/u', $value)), 'strlen')));
        if (!$lines || count($lines) > 18 || strlen($value) > 2000) {
            return new WP_Error('rules', $label . '请填写 1 至 18 行，总计不超过 2000 字节。');
        }
        $rules[$key] = implode("\n", $lines);
    }
    update_option('yh_lead_rules', $rules, false);
    return '筛选规则已保存。新批次将使用此版本。';
}

function yh_lead_edit_row($batch_id, $input) {
    return yh_lead_with_lock($batch_id, static function () use ($batch_id, $input) {
        $data = yh_lead_batch($batch_id);
        if (is_wp_error($data)) {
            return $data;
        }
        $index = absint($input['row'] ?? 0) - 1;
        if (!isset($data['rows'][$index])) {
            return new WP_Error('row_not_found', '找不到该候选公司。');
        }
        $row = &$data['rows'][$index];
        $mode = $input['mode'] ?? '';
        if ($mode === 'review') {
            $choice = $input['choice'] ?? '';
            $reason = sanitize_textarea_field($input['reason'] ?? '');
            if (empty($row['result']) || !in_array($choice, ['priority', 'review', 'excluded'], true) || !$reason || strlen($reason) > 2400) {
                return new WP_Error('review', '请选择有效的复核结论，并填写复核理由。');
            }
            $row['reviews'][] = ['status' => $choice, 'reason' => $reason, 'user' => get_current_user_id(), 'time' => current_time('mysql')];
            $draft = $row['outreach'] ?? [];
            if ($choice === 'priority' && ($draft['status'] ?? '') === 'draft' && !empty($row['result']['email'])
                && strcasecmp($draft['recipient'] ?? '', $row['result']['email']) !== 0) {
                $row['previous_outreach'] = $draft;
                unset($row['outreach']);
            }
            if (empty($row['outreach']) && yh_lead_outreach_allowed($row) && !yh_lead_history_matches($batch_id, [$index => $row])) {
                $row['outreach'] = yh_lead_outreach_seed($row);
            }
        } elseif (in_array($mode, ['draft', 'outreach'], true)) {
            $mail = yh_acq_find_mail(yh_lead_company_keys($row));
            if ($mail && $mail['state'] !== 'cancelled') {
                return new WP_Error('outreach_queued', '该公司已有发信队列记录，请从队列查看。');
            }
            if (isset($input['snapshot']) && $input['snapshot'] !== yh_acq_review_snapshot($row)) {
                return new WP_Error('outreach_changed', '客户资料已变化，请重新核对草稿和收件地址。');
            }
            if (!yh_lead_outreach_allowed($row) || yh_lead_history_matches($batch_id, [$index => $row])) {
                return new WP_Error('outreach_state', '请先复核客户和公开邮箱。历史重复客户请回到原批次跟进。');
            }
            $outreach = $mode === 'draft' ? ($row['outreach'] ?? yh_lead_outreach_seed($row)) : yh_lead_outreach_update($input);
            if (is_wp_error($outreach)) {
                return $outreach;
            }
            $row['outreach'] = $outreach + ['recipient' => $row['result']['email']];
        } elseif ($mode === 'source') {
            $url = yh_lead_web_url($input['source_url'] ?? '');
            $excerpt = sanitize_textarea_field($input['excerpt'] ?? '');
            if (!$url || !$excerpt || strlen($excerpt) > 4200 || count($row['sources']) >= 60) {
                return new WP_Error('source', '请填写有效来源网址和网页摘录，每条不超过 4200 字节，每家公司最多 60 条来源。');
            }
            $source = ['platform' => '', 'url' => $url, 'excerpt' => $excerpt];
            if (!in_array($source, $row['sources'], true)) {
                $row['sources'][] = $source;
            }
            $row['state'] = 'pending';
            unset($row['error']);
        } else {
            return new WP_Error('row_action', '无法识别这项操作。');
        }
        $saved = yh_lead_write_batch(['ID' => $batch_id], $data);
        return is_wp_error($saved) ? $saved : match ($mode) {
            'source' => '补充的证据已保存，可重新筛选这家公司。',
            'draft', 'outreach' => '开发信与跟进状态已保存。',
            default => '人工复核已保存。',
        };
    });
}

add_action('admin_post_yh_lead_form', static function () {
    yh_lead_require_admin();
    check_admin_referer('yh_lead_form');
    $input = yh_lead_request();
    $batch = absint($input['batch'] ?? 0);
    $operation = $input['operation'] ?? '';
    yh_acq_authorize(in_array($operation,['save_api','test_api','save_rules'],true) ? 'manage' : ($operation==='edit_row' ? 'review' : 'search'));
    $args = $batch ? ['batch' => $batch] : [];
    $result = match ($operation) {
        'save_api' => yh_lead_save_config($input),
        'test_api' => yh_lead_test_connection(),
        'save_rules' => yh_lead_save_rules($input),
        'create' => yh_lead_create_batch($input),
        'search' => yh_acq_search_start($input),
        'copy' => $batch ? yh_lead_create_batch($input, $batch) : new WP_Error('batch_not_found', '找不到这批筛选记录。'),
        'edit_row' => yh_lead_edit_row($batch, $input),
        default => new WP_Error('operation', '无法识别这项操作。'),
    };
    if (in_array($operation, ['save_api', 'test_api', 'save_rules'], true)) {
        $args['tab'] = 'settings';
    }
    if (in_array($operation, ['create', 'copy', 'search'], true) && !is_wp_error($result)) {
        $args['batch'] = $result;
        if ($operation === 'search') {
            $args['progress'] = 1;
        }
    } elseif ($operation === 'create') {
        set_transient('yh_lead_draft_' . get_current_user_id(), substr($input['candidates'] ?? '', 0, 250000), 300);
    }
    if ($operation === 'edit_row') {
        $args['row'] = absint($input['row'] ?? 0);
    }
    if (!in_array($operation, ['create', 'copy', 'search'], true) || is_wp_error($result)) {
        set_transient('yh_lead_notice_' . get_current_user_id(), [is_wp_error($result), is_wp_error($result) ? $result->get_error_message() : $result], 60);
    }
    $review = $operation === 'edit_row';
    wp_safe_redirect(($review ? yh_acq_url('review', $args) : yh_lead_page_url($args)) . ($review ? '#yh-lead-row' : ''));
    exit;
});

function yh_lead_run_row($batch_id, $number) {
    $index = $number - 1;
    return yh_lead_with_lock($batch_id, static function () use ($batch_id, $index) {
        $data = yh_lead_batch($batch_id);
        if (is_wp_error($data)) {
            return $data;
        }
        if (!isset($data['rows'][$index])) {
            return new WP_Error('row_not_found', '找不到该候选公司。');
        }
        $row = &$data['rows'][$index];
        if (!in_array($row['state'], ['pending', 'failed'], true)) {
            return ['state' => $row['state']];
        }
        if (!empty($row['discovery'])) {
            yh_lead_discovery_fetch($row);
        }
        $result = yh_lead_extract($row, $data['rules'], $data['search']['fields'] ?? []);
        if (is_wp_error($result)) {
            $row['state'] = 'failed';
            $row['error'] = $result->get_error_message();
        } else {
            $row['state'] = $result['status'];
            $row['result'] = $result;
            $row['verified_at'] = gmdate('Y-m-d H:i:s');
            unset($row['error']);
            if (!empty($result['identity'])) {
                $row['name'] = $result['identity']['name'];
                $row['website'] = $result['identity']['website'];
                $row['discovery_key'] = $result['identity']['key'];
                yh_lead_merge_discovered($data['rows'], $index);
            }
        }
        $saved = yh_lead_write_batch(['ID' => $batch_id], $data);
        return is_wp_error($saved) ? $saved : ['state' => $row['state'], 'message' => $row['error'] ?? ''];
    });
}

add_action('wp_ajax_yh_lead_run_row', static function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => '你没有权限使用客户筛选。'], 403);
    }
    check_ajax_referer('yh_lead_run_row', 'nonce');
    $input = yh_lead_request();
    $result = yh_lead_run_row(absint($input['batch'] ?? 0), absint($input['row'] ?? 0));
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], 409);
    }
    wp_send_json_success($result);
});

function yh_lead_last_review($row) {
    $reviews = $row['reviews'] ?? [];
    return $reviews ? $reviews[array_key_last($reviews)] : [];
}

function yh_lead_effective_state($row) {
    if (in_array($row['state'], ['pending', 'failed'], true)) {
        return $row['state'];
    }
    return yh_lead_last_review($row)['status'] ?? $row['state'];
}

function yh_lead_sorted_rows($rows) {
    $rows = array_filter($rows, static fn($row) => empty($row['duplicate_of']));
    $states = array_flip(['priority', 'review', 'excluded', 'failed', 'pending']);
    $tiers = array_flip(['primary', 'secondary', '']);
    uasort($rows, static function ($left, $right) use ($states, $tiers) {
        $state = $states[yh_lead_effective_state($left)] <=> $states[yh_lead_effective_state($right)];
        $tier = $tiers[$left['result']['tier'] ?? ''] <=> $tiers[$right['result']['tier'] ?? ''];
        if ($state || $tier) {
            return $state ?: $tier;
        }
        $left_signals = $left['result']['ranking'] ?? [];
        $right_signals = $right['result']['ranking'] ?? [];
        foreach ($left_signals as $name => $evidence) {
            $order = !empty($right_signals[$name]) <=> !empty($evidence);
            if ($order) {
                return $order;
            }
        }
        return strnatcasecmp($left['name'], $right['name']);
    });
    return $rows;
}
