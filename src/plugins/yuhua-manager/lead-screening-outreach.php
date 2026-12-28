<?php
defined('ABSPATH') || exit;

function yh_lead_company_keys($row) {
    $result = $row['result'] ?? [];
    if (!empty($row['duplicate_of']) || (($result['checks']['identity']['verdict'] ?? '') !== 'yes' && (yh_lead_last_review($row)['status'] ?? '') !== 'priority')) {
        return [];
    }
    $keys = [];
    $host = preg_replace('/^www\./i', '', strtolower(wp_parse_url($row['website'] ?? '', PHP_URL_HOST) ?? ''));
    if ($host && !yh_lead_shared_site($row['website'])) {
        $keys[] = 'web:' . $host;
    }
    if (str_starts_with($row['discovery_key'] ?? '', 'store:')) {
        $keys[] = $row['discovery_key'];
    }
    if (!empty($result['email']) && !empty($result['email_evidence'])) {
        $keys[] = 'email:' . strtolower($result['email']);
    }
    return array_values(array_unique(array_map(static fn($key) => hash('sha256', $key), $keys)));
}

function yh_lead_index_companies($batch, $data) {
    $current = array_unique(get_post_meta($batch, '_yh_lead_company', false));
    $keys = [];
    foreach ($data['rows'] as $row) {
        array_push($keys, ...yh_lead_company_keys($row));
    }
    $keys = array_unique($keys);
    foreach (array_diff($current, $keys) as $key) {
        delete_post_meta($batch, '_yh_lead_company', $key);
    }
    foreach (array_diff($keys, $current) as $key) {
        add_post_meta($batch, '_yh_lead_company', $key);
    }
}

function yh_lead_history_matches($batch, $rows) {
    global $wpdb;
    $row_keys = array_map('yh_lead_company_keys', $rows);
    $keys = array_values(array_unique(array_merge([], ...array_values($row_keys))));
    if (!$keys || !$batch) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($keys), '%s'));
    $query = $wpdb->prepare("SELECT m.meta_value AS identity_key, MAX(p.ID) AS batch_id
        FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID=m.post_id
        WHERE m.meta_key='_yh_lead_company' AND p.post_type='yh_lead_batch' AND p.post_status='private'
        AND p.ID < %d AND m.meta_value IN ($placeholders) GROUP BY m.meta_value", $batch, ...$keys);
    $matches = array_column($wpdb->get_results($query, ARRAY_A) ?: [], 'batch_id', 'identity_key');
    $result = [];
    foreach ($row_keys as $number => $candidate) {
        foreach ($candidate as $key) {
            if (isset($matches[$key])) {
                $result[$number] = max($result[$number] ?? 0, (int)$matches[$key]);
            }
        }
    }
    return $result;
}

function yh_lead_outreach_allowed($row) {
    return yh_lead_effective_state($row) === 'priority'
        && (yh_lead_last_review($row)['status'] ?? '') === 'priority'
        && !empty($row['result']['email_evidence']) && is_email($row['result']['email'] ?? '')
        && strcasecmp($row['outreach']['recipient'] ?? $row['result']['email'], $row['result']['email']) === 0;
}

function yh_lead_outreach_seed($row) {
    $name = sanitize_text_field($row['name']);
    $line = ($row['result']['tier'] ?? '') === 'secondary' ? 'refillable fine-mist spray bottles' : 'refillable travel toiletry bottle sets';
    $source = $row['result']['checks']['product']['evidence']['url'] ?? '';
    $opening = $source ? "I came across your product listing at $source." : 'I came across your company while researching travel and personal care packaging.';
    return [
        'recipient' => $row['result']['email'],
        'subject' => ucfirst($line) . ' for ' . $name,
        'body' => "Hi $name team,\n\n$opening We are YUHUA, a manufacturer of $line.\n\nIf you are reviewing this range, which sizes or set configurations are you interested in? I can share product options and carton details.\n\nBest regards,\nYUHUA",
        'status' => 'draft',
    ];
}

function yh_lead_outreach_statuses() {
    return ['draft' => '草稿', 'sent' => '已发送', 'inquiry' => '已收到询盘', 'paused' => '已暂停'];
}

function yh_lead_outreach_update($input) {
    $subject = sanitize_text_field($input['outreach_subject'] ?? '');
    $body = sanitize_textarea_field($input['outreach_body'] ?? '');
    $status = $input['outreach_status'] ?? '';
    $next = sanitize_textarea_field($input['outreach_next'] ?? '');
    if (!$subject || !$body || strlen($subject) > 420 || strlen($body) > 9000 || strlen($next) > 1800 || !isset(yh_lead_outreach_statuses()[$status])) {
        return new WP_Error('outreach_fields', '请填写邮件主题与正文，并选择有效的跟进状态。');
    }
    return compact('subject', 'body', 'status', 'next') + ['changed' => current_time('mysql')];
}
