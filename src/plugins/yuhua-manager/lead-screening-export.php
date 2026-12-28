<?php
defined('ABSPATH') || exit;

function yh_lead_xml($value) {
    $safe = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string)$value) ?? '';
    return htmlspecialchars($safe, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function yh_lead_zip($files) {
    // These small workbooks use ZIP's stored format so no temporary files are needed.
    $archive = '';
    $directory = '';
    foreach ($files as $path => $content) {
        $offset = strlen($archive);
        $size = strlen($content);
        $length = strlen($path);
        $crc = crc32($content);
        $archive .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 33, $crc, $size, $size, $length, 0) . $path . $content;
        $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 33, $crc, $size, $size, $length, 0, 0, 0, 0, 0, $offset) . $path;
    }
    $count = count($files);
    return $archive . $directory . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($directory), strlen($archive), 0);
}

function yh_lead_column($index) {
    $letter = '';
    for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
        $letter = chr(65 + ($index - 1) % 26) . $letter;
    }
    return $letter;
}

function yh_lead_workbook($sheets) {
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $package = 'http://schemas.openxmlformats.org/package/2006/relationships';
    $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $types = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
    $files = [];
    $sheet_list = '';
    $book_links = '';
    $overrides = '';
    $number = 0;
    foreach ($sheets as $title => $rows) {
        $number++;
        $data = '';
        $links = [];
        foreach ($rows as $i => $row) {
            $data .= '<row r="' . ($i + 1) . '">';
            foreach ($row as $col => $value) {
                $ref = yh_lead_column($col) . ($i + 1);
                $data .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . yh_lead_xml($value) . '</t></is></c>';
                if (yh_lead_web_url((string)$value)) {
                    $links[$ref] = $value;
                }
            }
            $data .= '</row>';
        }
        $hyperlinks = '';
        $relations = '';
        $link_index = 0;
        foreach ($links as $ref => $link) {
            $id = 'rId' . ++$link_index;
            $hyperlinks .= '<hyperlink ref="' . $ref . '" r:id="' . $id . '"/>';
            $relations .= '<Relationship Id="' . $id . '" Type="' . $office . '/hyperlink" Target="' . yh_lead_xml($link) . '" TargetMode="External"/>';
        }
        if ($links) {
            $files["xl/worksheets/_rels/sheet$number.xml.rels"] = $xml . '<Relationships xmlns="' . $package . '">' . $relations . '</Relationships>';
        }
        $last = yh_lead_column(count($rows[0]) - 1) . count($rows);
        $files["xl/worksheets/sheet$number.xml"] = $xml . '<worksheet xmlns="' . $main . '" xmlns:r="' . $office . '">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultColWidth="22"/><sheetData>' . $data . '</sheetData><autoFilter ref="A1:' . $last . '"/>'
            . ($links ? '<hyperlinks>' . $hyperlinks . '</hyperlinks>' : '') . '</worksheet>';
        $sheet_list .= '<sheet name="' . yh_lead_xml($title) . '" sheetId="' . $number . '" r:id="rId' . $number . '"/>';
        $book_links .= '<Relationship Id="rId' . $number . '" Type="' . $office . '/worksheet" Target="worksheets/sheet' . $number . '.xml"/>';
        $overrides .= '<Override PartName="/xl/worksheets/sheet' . $number . '.xml" ContentType="' . $types . 'worksheet+xml"/>';
    }
    $files['xl/workbook.xml'] = $xml . '<workbook xmlns="' . $main . '" xmlns:r="' . $office . '"><bookViews><workbookView/></bookViews><sheets>' . $sheet_list . '</sheets></workbook>';
    $files['xl/_rels/workbook.xml.rels'] = $xml . '<Relationships xmlns="' . $package . '">' . $book_links . '</Relationships>';
    $files['_rels/.rels'] = $xml . '<Relationships xmlns="' . $package . '"><Relationship Id="rId1" Type="' . $office . '/officeDocument" Target="xl/workbook.xml"/></Relationships>';
    $files['[Content_Types].xml'] = $xml . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="' . $types . 'sheet.main+xml"/>' . $overrides . '</Types>';
    return yh_lead_zip($files);
}

function yh_lead_export_sheets($data, $filter, $batch = 0) {
    $fields = $data['search']['fields'] ?? [];
    $list = [['公司或店铺名', '官网', '市场', '客户类型', '匹配品类档次', '公司身份', '目标市场', '品类匹配', '批发或电商渠道', '跟进状态', 'AI 原判', '匹配理由', '公开商务邮箱', '邮箱来源', '联系表单', '人工复核理由', '复核时间', '规则版本', '处理错误', '历史批次', '开发信状态', '回复摘要或下次动作', ...$fields]];
    $evidence = [['公司或店铺名', '对应判断项', '结论', '来源平台', '来源链接', '摘录']];
    $labels = yh_lead_screening_statuses();
    $rows = yh_lead_sorted_rows($data['rows']);
    $history = yh_lead_history_matches($batch, $rows);
    foreach ($rows as $index => $row) {
        $status = yh_lead_effective_state($row);
        if ($filter && $status !== $filter) {
            continue;
        }
        $result = $row['result'] ?? [];
        $review = yh_lead_last_review($row);
        $values = [];
        foreach (yh_lead_checks() as $key => $label) {
            $check = $result['checks'][$key] ?? [];
            $values[] = yh_lead_verdicts()[$check['verdict'] ?? ''] ?? '';
            if (!empty($check['evidence'])) {
                $proof = $check['evidence'];
                $evidence[] = [$row['name'], $label, end($values), $row['sources'][$proof['source'] - 1]['platform'] ?? '', $proof['url'], $proof['quote']];
            }
        }
        $extras = [];
        foreach ($fields as $field) {
            $proof = $result['requested'][$field] ?? [];
            $extras[] = $proof['quote'] ?? '';
            if ($proof) {
                $evidence[] = [$row['name'], $field, '有证据', $row['sources'][$proof['source'] - 1]['platform'] ?? '', $proof['url'], $proof['quote']];
            }
        }
        $outreach = $row['outreach'] ?? [];
        $list[] = [$row['name'], $row['website'], $result['market'] ?? '', $result['type'] ?? '',
            ['primary' => '主推', 'secondary' => '次推'][$result['tier'] ?? ''] ?? '', ...$values, $labels[$status],
            $labels[$result['status'] ?? ''] ?? '', $result ? yh_lead_reason($result) : '', $result['email'] ?? '',
            $result['email_evidence']['url'] ?? '', $result['form'] ?? '', $review['reason'] ?? '', $review['time'] ?? '', $data['version'], $row['error'] ?? '',
            isset($history[$index]) ? yh_lead_page_url(['batch' => $history[$index]]) : '', yh_lead_outreach_statuses()[$outreach['status'] ?? ''] ?? '', $outreach['next'] ?? '', ...$extras];
        foreach ($row['sources'] as $source) {
            $evidence[] = [$row['name'], '原始来源', '', $source['platform'], $source['url'], $source['excerpt']];
        }
    }
    return ['筛选名单' => $list, '证据' => $evidence];
}

add_action('admin_post_yh_lead_export', static function () {
    yh_lead_require_admin();
    check_admin_referer('yh_lead_export');
    $batch = absint($_GET['batch'] ?? 0);
    $filter = sanitize_key($_GET['filter'] ?? '');
    if ($batch) {
        $data = yh_lead_batch($batch);
        if (is_wp_error($data)) {
            wp_die(esc_html($data->get_error_message()));
        }
        $sheets = yh_lead_export_sheets($data, $filter, $batch);
        $name = 'yuhua-leads-' . $batch . '.xlsx';
    } else {
        $sheets = ['候选公司' => [yh_lead_input_headers()]];
        $name = 'yuhua-lead-template.xlsx';
    }
    $bytes = yh_lead_workbook($sheets);
    if (is_wp_error($bytes)) {
        wp_die(esc_html($bytes->get_error_message()));
    }
    nocache_headers();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    echo $bytes;
    exit;
});
