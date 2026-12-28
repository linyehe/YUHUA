<?php
defined('ABSPATH') || exit;

function yh_lead_rule_fields() {
    return [
        'markets' => ['目标市场', '阿联酋'],
        'market_evidence' => ['可接受的市场证据', "官网的当地经营地址\n能对应到具体卖家的当地站点商品页"],
        'primary' => ['主推品类及对应型号', "旅行分装套装、空旅行瓶、旅行小喷瓶（L335、L336、1102）"],
        'secondary' => ['次推品类及对应型号', '60/100 mL 同类空喷瓶（1601、1604）'],
        'customer_types' => ['目标客户类型', "日用品贸易商\n批发商\n第三方电商卖家"],
        'channels' => ['可接受的转售渠道证据', "批发入口\n整箱供货\n分销说明\n能核实卖家身份的在售商品页"],
        'sources' => ['候选来源参考', "Dragon Mart 商家目录\nYellow Pages UAE\nNoon\nAmazon.ae\n公司官网"],
        'ranking' => ['同档排序条件（从上到下）', "多件套\n整箱销售\n多个相近规格\n公开阶梯价\n公开商务邮箱"],
    ];
}

function yh_lead_rules() {
    $values = array_column(yh_lead_rule_fields(), 1);
    return array_merge(array_combine(array_keys(yh_lead_rule_fields()), $values), (array)get_option('yh_lead_rules', []));
}

function yh_lead_rule_version($rules) {
    return substr(hash('sha256', wp_json_encode($rules)), 0, 12);
}

function yh_lead_screening_statuses() {
    return ['pending' => '待筛选', 'priority' => '优先跟进', 'review' => '待核实', 'excluded' => '暂不跟进', 'failed' => '处理失败'];
}

function yh_lead_checks() {
    return ['identity' => '公司身份', 'market' => '目标市场', 'product' => '品类匹配', 'channel' => '批发或电商渠道'];
}

function yh_lead_verdicts() {
    return ['yes' => '符合', 'no' => '不符合', 'unknown' => '证据不足'];
}

function yh_lead_input_headers() {
    return ['公司或店铺名', '官网', '来源平台', '来源网址', '网页摘录'];
}

function yh_lead_web_url($value) {
    $value = trim($value);
    if (strlen($value) > 2000 || !filter_var($value, FILTER_VALIDATE_URL)) {
        return '';
    }
    $parts = wp_parse_url($value);
    if (!in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        return '';
    }
    return esc_url_raw($value, ['http', 'https']);
}

function yh_lead_fold($value) {
    $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

function yh_lead_shared_site($url) {
    return yh_lead_discovery_host_matches($url, ['noon.com', 'amazon.ae', 'amazon.com', 'dragonmart.ae', 'messefrankfurt.com', 'carrefouruae.com', 'wee.ae', 'linkedin.com', 'facebook.com', 'instagram.com', 'reachuae.com', 'yellowpages.ae']);
}

function yh_lead_parse_input($input, $rules) {
    if (strlen($input) > 250000) {
        return new WP_Error('input_size', '粘贴的内容过大，请拆成几个批次。');
    }
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $input));
    rewind($stream);
    $lines = [];
    while (($line = fgetcsv($stream, 0, "\t", '"', '')) !== false) {
        if (count($line) === 1 && trim($line[0] ?? '') === '') {
            continue;
        }
        $lines[] = $line;
        if (count($lines) > 61) {
            break;
        }
    }
    fclose($stream);

    if (($lines[0][0] ?? '') === yh_lead_input_headers()[0]) {
        array_shift($lines);
    }
    if (!$lines || count($lines) > 60) {
        return new WP_Error('input_count', '每批须录入 1 至 60 行来源。');
    }

    $groups = [];
    foreach ($lines as $index => $line) {
        if (count($line) > 5) {
            return new WP_Error('input_columns', sprintf('第 %d 条线索超过五列，请按模板粘贴。', $index + 1));
        }
        [$name, $website_input, $platform, $url_input, $excerpt] = array_pad(array_map('trim', $line), 5, '');
        $name = sanitize_text_field($name);
        $platform = sanitize_text_field($platform);
        $excerpt = sanitize_textarea_field($excerpt);
        $website = yh_lead_web_url($website_input);
        $url = yh_lead_web_url($url_input);
        if ($name === '' || strlen($name) > 400 || strlen($platform) > 400 || strlen($excerpt) > 4200) {
            return new WP_Error('input_row', sprintf('第 %d 条线索缺少公司名，或字段太长（每条摘录限 4200 字节）。', $index + 1));
        }
        if (($website_input !== '' && !$website) || ($url_input !== '' && !$url)) {
            return new WP_Error('input_url', sprintf('第 %d 条线索的网址无效，请填写完整的 HTTP 或 HTTPS 网址。', $index + 1));
        }

        $host = preg_replace('/^www\./i', '', strtolower(wp_parse_url($website, PHP_URL_HOST) ?? ''));
        if ($website && yh_lead_shared_site($website)) {
            $url = $url ?: $website;
            $website = '';
            $host = '';
        }
        $groups[] = compact('name', 'website', 'host') + ['sources' => [['platform' => $platform, 'url' => $url, 'excerpt' => $excerpt]]];
    }

    $by_name = [];
    foreach ($groups as $group) {
        if ($group['host']) {
            $by_name[yh_lead_fold($group['name'])][$group['host']] = true;
        }
    }
    $merged = [];
    foreach ($groups as $group) {
        $name_key = yh_lead_fold($group['name']);
        $possible = array_keys($by_name[$name_key] ?? []);
        $source = $group['sources'][0];
        $source_host = preg_replace('/^www\./i', '', strtolower(wp_parse_url($source['url'], PHP_URL_HOST) ?? ''));
        $host = $group['host'] ?: (in_array($source_host, $possible, true) ? $source_host : '');
        if (!$host && count($possible) > 1) {
            $group['identity_conflict'] = true;
        }
        $scope = $source_host ?: yh_lead_fold($source['platform']);
        $key = $host ? 'host:' . $host : 'name:' . $name_key . ':' . $scope;
        if (!isset($merged[$key])) {
            $merged[$key] = $group;
            continue;
        }
        $merged[$key]['website'] = $merged[$key]['website'] ?: $group['website'];
        $merged[$key]['sources'] = array_merge($merged[$key]['sources'], $group['sources']);
    }

    foreach ($merged as &$row) {
        $row['sources'] = array_values(array_unique($row['sources'], SORT_REGULAR));
        $row['state'] = 'pending';
        unset($row['host']);
    }
    unset($row);
    return ['rules' => $rules, 'version' => yh_lead_rule_version($rules), 'rows' => array_values($merged)];
}

function yh_lead_evidence($raw, $sources) {
    $source_id = filter_var($raw['source'] ?? null, FILTER_VALIDATE_INT);
    $quote = is_string($raw['quote'] ?? null) ? trim($raw['quote']) : '';
    if (!$source_id || $quote === '' || strlen($quote) > 550 || empty($sources[$source_id - 1]['url'])) {
        return [];
    }
    $source = $sources[$source_id - 1];
    if (!str_contains(yh_lead_fold($source['excerpt']), yh_lead_fold($quote))) {
        return [];
    }
    return ['source' => $source_id, 'quote' => sanitize_text_field($quote), 'url' => $source['url']];
}

function yh_lead_result($raw, $row, $rules) {
    if (!is_array($raw['checks'] ?? null)) {
        return new WP_Error('model_format', '模型没有返回判断项。请检查模型兼容性后重试。');
    }
    $checks = [];
    foreach (yh_lead_checks() as $key => $label) {
        $item = $raw['checks'][$key] ?? null;
        if (!is_array($item) || !in_array($item['verdict'] ?? '', ['yes', 'no', 'unknown'], true)) {
            return new WP_Error('model_format', '模型返回的判断项不完整，请重试。');
        }
        $evidence = yh_lead_evidence($item, $row['sources']);
        $verdict = $evidence ? $item['verdict'] : 'unknown';
        if ($key === 'identity' && !empty($row['identity_conflict'])) {
            $verdict = 'unknown';
        }
        $checks[$key] = ['verdict' => $verdict, 'evidence' => $evidence];
    }

    $tier = $raw['tier'] ?? '';
    if ($checks['product']['verdict'] !== 'yes' || !in_array($tier, ['primary', 'secondary'], true)) {
        $tier = '';
        if ($checks['product']['verdict'] === 'yes') {
            $checks['product']['verdict'] = 'unknown';
        }
    }
    $status = 'priority';
    foreach ($checks as $key => $check) {
        if ($key !== 'identity' && $check['verdict'] === 'no') {
            $status = 'excluded';
            break;
        }
        if ($check['verdict'] !== 'yes') {
            $status = 'review';
        }
    }

    $contact = is_array($raw['contact'] ?? null) ? $raw['contact'] : [];
    $email = is_string($contact['email'] ?? null) ? sanitize_email($contact['email']) : '';
    $email_evidence = yh_lead_evidence(is_array($contact['email_evidence'] ?? null) ? $contact['email_evidence'] : [], $row['sources']);
    preg_match_all('/[a-z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[a-z0-9-]+(?:\.[a-z0-9-]+)+/i', $email_evidence['quote'] ?? '', $matches);
    if (!$email || !in_array(strtolower($email), array_map('strtolower', $matches[0]), true)) {
        $email = '';
        $email_evidence = [];
    }
    $form = is_string($contact['form'] ?? null) ? yh_lead_web_url($contact['form']) : '';
    $form_evidence = yh_lead_evidence(is_array($contact['form_evidence'] ?? null) ? $contact['form_evidence'] : [], $row['sources']);
    if (!$form || !$form_evidence || ($form !== $form_evidence['url'] && !in_array($form, wp_extract_urls($form_evidence['quote']), true))) {
        $form = '';
    }

    $wa = '';
    $wa_proof = yh_lead_evidence(is_array($contact['wa_evidence'] ?? null) ? $contact['wa_evidence'] : [],$row['sources']);
    if ($wa_proof && preg_match('/(?:whatsapp|wa[.]me[\/])\s*[:：]?\s*(\+?[0-9][0-9 ()-]{6,20})/iu',$wa_proof['quote'],$match)) {
        $digits=preg_replace('/[^0-9]/','',$match[1]);
        if (preg_match('/^[1-9][0-9]{6,14}$/D',$digits) && (str_starts_with($match[1],'+') || stripos($wa_proof['quote'],'wa.me/')!==false)) {
            $wa='+'.$digits;
        }
    }
    if (!$wa) $wa_proof=[];
    $ranking = [];
    foreach (preg_split('/\R/u', $rules['ranking'], -1, PREG_SPLIT_NO_EMPTY) as $condition) {
        $condition = trim($condition);
        $signal = $raw['signals'][$condition] ?? [];
        $ranking[$condition] = $condition === '公开商务邮箱'
            ? $email_evidence
            : yh_lead_evidence(is_array($signal) ? $signal : [], $row['sources']);
    }

    $market = $checks['market']['verdict'] === 'yes' && is_string($raw['market'] ?? null) ? sanitize_text_field(substr($raw['market'], 0, 180)) : '';
    $type = $checks['channel']['verdict'] === 'yes' && is_string($raw['customer_type'] ?? null) ? sanitize_text_field(substr($raw['customer_type'], 0, 180)) : '';
    return compact('wa','wa_proof','checks', 'tier', 'status', 'email', 'email_evidence', 'form', 'ranking', 'market', 'type');
}

function yh_lead_reason($result) {
    $pieces = [];
    foreach (yh_lead_checks() as $key => $label) {
        $check = $result['checks'][$key];
        $pieces[] = $label . '：' . yh_lead_verdicts()[$check['verdict']] . (empty($check['evidence']) ? '' : '（' . $check['evidence']['quote'] . '）');
    }
    return implode('；', $pieces);
}
