<?php
defined('ABSPATH') || exit;

function yh_lead_form($operation) {
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="yh_lead_form"><input type="hidden" name="operation" value="' . esc_attr($operation) . '">';
    wp_nonce_field('yh_lead_form');
}

function yh_lead_export_url($args = []) {
    return wp_nonce_url(add_query_arg(['action' => 'yh_lead_export'] + $args, admin_url('admin-post.php')), 'yh_lead_export');
}

function yh_lead_page() {
    yh_lead_require_admin();
    $batch = absint($_GET['batch'] ?? 0);
    $tab = sanitize_key($_GET['tab'] ?? '');
    if (!empty($_GET['row']) && $batch && $tab !== 'settings') {
        yh_acq_review_page();
        return;
    }
    if ($batch && $tab !== 'settings' && !isset($_GET['run'])) {
        $prior = yh_lead_batch($batch);
        if (!is_wp_error($prior) && !in_array($prior['run_summary']['state'] ?? '', ['pending','running'], true)) {
            yh_acq_review_page();
            return;
        }
    }
    yh_admin_start($tab === 'settings' ? 'AI 筛查设置' : 'AI 搜索');
    yh_acq_navigation('search', $batch);
    yh_acq_notice();
    if ($tab === 'settings') {
        yh_acq_authorize('manage');
        yh_acq_strategy_form();
        yh_lead_settings_page();
    } elseif ($batch) {
        $record = yh_lead_batch($batch);
        if (!is_wp_error($record) && isset($record['run_summary'])) {
            yh_acq_progress($batch);
        } else {
            yh_lead_batch_page($batch);
        }
    } else {
        yh_lead_index();
    }
    echo '</div>';
}

function yh_lead_settings_page() {
    $config = yh_lead_config();
    $rules = yh_lead_rules();
    ?>
    <section class="yh-card">
        <h2>模型连接</h2>
        <?php yh_lead_form('save_api'); ?>
        <table class="form-table" role="presentation">
            <tr><th><label for="yh-lead-api-url">API Base URL</label></th><td><input class="regular-text" id="yh-lead-api-url" name="url" type="url" required placeholder="https://api.example.com/v1" value="<?php echo esc_attr($config['url']); ?>"></td></tr>
            <tr><th><label for="yh-lead-model">模型名</label></th><td><input class="regular-text" id="yh-lead-model" name="model" required value="<?php echo esc_attr($config['model']); ?>"></td></tr>
            <tr><th><label for="yh-lead-key">API Key</label></th><td><input class="regular-text" id="yh-lead-key" name="key" type="password" autocomplete="new-password" <?php echo $config['key'] ? '' : 'required'; ?>>
                <p class="description"><?php echo $config['key'] ? '已设置。保持地址不变时，留空可继续使用现有密钥。' : '未设置。填写服务商提供的密钥。'; ?></p></td></tr>
        </table>
        <?php submit_button('保存模型连接'); ?>
        </form>
        <?php if ($config['key']) : yh_lead_form('test_api'); ?>
            <button class="button" type="submit">测试连接</button>
        </form>
        <?php endif; ?>
    </section>
    <section class="yh-card">
        <h2>网页搜索连接</h2>
        <p><?php echo yh_lead_discovery_key() ? '使用上方已配置的 Gemini 模型与 Key，通过网关的 Responses 联网搜索。' : '先保存上方的模型连接并测试。网页搜索使用同一连接。'; ?></p>
    </section>
    <section class="yh-card">
        <h2>筛选规则</h2>
        <p>规则版本 <?php echo esc_html(yh_lead_rule_version($rules)); ?>。每行填写一项，新批次使用已保存的规则。</p>
        <?php yh_lead_form('save_rules'); ?>
        <table class="form-table" role="presentation">
        <?php foreach (yh_lead_rule_fields() as $key => [$label]) : ?>
            <tr><th><label for="yh-lead-rule-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
                <td><textarea class="large-text" rows="3" id="yh-lead-rule-<?php echo esc_attr($key); ?>" name="<?php echo esc_attr($key); ?>" required><?php echo esc_textarea($rules[$key]); ?></textarea></td></tr>
        <?php endforeach; ?>
        </table>
        <?php submit_button('保存筛选规则'); ?>
        </form>
    </section>
    <?php
}

function yh_lead_index() {
    $page = max(1, absint($_GET['history_page'] ?? 1));
    $history = new WP_Query(['post_type' => 'yh_lead_batch', 'post_status' => 'private', 'posts_per_page' => 20, 'paged' => $page]);
    $draft_key = 'yh_lead_draft_' . get_current_user_id();
    $draft = get_transient($draft_key) ?: '';
    delete_transient($draft_key);
    $markets = preg_split('/\R/u', yh_lead_rules()['markets']);
    $market = $markets[0] ?? '';
    $default_terms = $market === '阿联酋' ? 'refillable travel toiletry bottle set' : '';
    ?>
    <section class="yh-card">
        <?php yh_lead_form('search'); ?>
        <input type="hidden" name="token" value="<?php echo esc_attr(wp_generate_uuid4()); ?>">
        <p><label>搜索名称<input class="large-text" name="name" placeholder="留空自动命名"></label></p>
        <div class="yh-search-grid">
        <label>目标市场<input name="search_market" required value="<?php echo esc_attr($market); ?>"></label>
        <label>目标产品<input name="search_product" required list="yh-products" value="<?php echo esc_attr($default_terms); ?>"></label>
        </div>
        <datalist id="yh-products"><?php foreach (get_posts(['post_type'=>'yh_product','numberposts'=>100]) as $product) {
            echo '<option value="'.esc_attr($product->post_title).'"></option>';
        } ?></datalist>
        <p><label>搜索目标<input class="large-text" name="goal" placeholder="例如，优先寻找有公开商务邮箱的旅行用品分销商"></label></p>
        <button class="button button-primary yh-search-start" <?php disabled(!yh_acq_discovery_enabled()); ?>>搜索</button>
        <?php if (!yh_acq_discovery_enabled()) echo '<p>自动搜索已暂停，可从客户审核查看历史批次。</p>'; ?>
        <dialog id="yh-search-dialog"><h2>正在搜索客户…</h2><progress></progress></dialog>
        <script>
        document.querySelector('.yh-search-start').form.addEventListener('submit', function () {
            document.querySelector('#yh-search-dialog').showModal();
            this.querySelector('button').disabled = true;
        });
        </script>
        </form>
    </section>
    <details class="yh-card"><summary>导入已有名单</summary>
        <h2>导入已有名单</h2>
        <p><a class="button" href="<?php echo esc_url(yh_lead_export_url()); ?>">下载 Excel 模板</a></p>
        <?php yh_lead_form('create'); ?>
        <input type="hidden" name="token" value="<?php echo esc_attr(wp_generate_uuid4()); ?>">
        <p><label for="yh-lead-candidates">从 Excel 粘贴候选公司和来源</label></p>
        <textarea class="large-text" rows="8" name="candidates" id="yh-lead-candidates" aria-describedby="yh-lead-input-help" required><?php echo esc_textarea($draft); ?></textarea>
        <p class="description" id="yh-lead-input-help">列顺序为公司或店铺名、官网、来源平台、来源网址、网页摘录。每行一个来源，单批最多 60 行。公司名必填，链接和摘录用于核实判定。</p>
        <?php submit_button('预览批次'); ?>
        </form>
    </details>
    <details class="yh-card"><summary>历史记录</summary>
        <?php if (!$history->posts) : ?><p>当前没有筛选批次。</p><?php endif; ?>
        <ul>
            <?php foreach ($history->posts as $post) : ?>
                <li><a href="<?php echo esc_url(yh_lead_page_url(['batch' => $post->ID])); ?>"><?php echo esc_html($post->post_title); ?></a></li>
            <?php endforeach; ?>
        </ul>
        <?php if ($page > 1) : ?><a class="button" href="<?php echo esc_url(yh_lead_page_url(['history_page' => $page - 1])); ?>">上一页</a><?php endif; ?>
        <?php if ($page < $history->max_num_pages) : ?><a class="button" href="<?php echo esc_url(yh_lead_page_url(['history_page' => $page + 1])); ?>">下一页</a><?php endif; ?>
    </details>
    <?php
}

function yh_lead_batch_page($id, $review_page = false) {
    $data = yh_lead_batch($id);
    if (is_wp_error($data)) {
        echo '<p>' . esc_html($data->get_error_message()) . '</p>';
        return;
    }
    $post = get_post($id);
    $selected = absint($_GET['row'] ?? 0);
    $filter = sanitize_key($_GET['filter'] ?? '');
    $labels = yh_lead_screening_statuses();
    $page_url = $review_page ? static fn($args) => yh_acq_url('review', $args) : 'yh_lead_page_url';
    $auto_run = !$review_page && !empty($data['search']) && is_string($_GET['run'] ?? null)
        && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['run'])), 'yh_lead_auto_run_' . $id);
    $numbers = ['pending' => [], 'failed' => []];
    $missing_evidence = 0;
    $rows = yh_lead_sorted_rows($data['rows']);
    $history = yh_lead_history_matches($id, $rows);
    $fields = $data['search']['fields'] ?? [];
    foreach ($rows as $index => $row) {
        if (isset($numbers[$row['state']])) {
            $numbers[$row['state']][] = $index + 1;
        }
        if (!array_filter($row['sources'], static fn($source) => $source['url'] && $source['excerpt'])) {
            $missing_evidence++;
        }
    }
    ?>
    <section class="yh-card" id="yh-lead-batch" data-id="<?php echo esc_attr($id); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('yh_lead_run_row')); ?>" data-auto-run="<?php echo $auto_run ? '1' : '0'; ?>"
        data-endpoint="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-return="<?php echo esc_url(yh_lead_page_url(['batch' => $id])); ?>">
        <h2><?php echo esc_html($post->post_title); ?></h2>
        <p><?php echo esc_html(count($rows)); ?> 条候选记录，规则版本 <?php echo esc_html($data['version']); ?>。</p>
        <?php if (!empty($data['search'])) : ?><p>搜索来源 <?php echo esc_html($data['search']['platform']); ?> · 返回 <?php echo esc_html($data['search']['hits']); ?> 条网页 · 合并 <?php echo esc_html(count($data['rows']) - count($rows)); ?> 条重复记录。</p><?php endif; ?>
        <?php if ($fields) : ?><p>指定信息 <?php echo esc_html(implode('、', $fields)); ?></p><?php endif; ?>
        <?php if ($history) : ?><p><?php echo esc_html(count($history)); ?> 条与较早批次匹配，可回原批次跟进。</p><?php endif; ?>
        <?php if ($missing_evidence) : ?><p><?php echo esc_html($missing_evidence); ?> 家缺少来源网址或网页摘录，筛选时会标为待核实。</p><?php endif; ?>
        <div class="yh-acq-heading"><h3>候选公司</h3><details><summary>评分规则与依据</summary><dl>
            <?php foreach (yh_lead_rule_fields() as $key => [$label]) : ?>
                <dt><strong><?php echo esc_html($label); ?></strong></dt><dd><?php echo nl2br(esc_html($data['rules'][$key])); ?></dd>
            <?php endforeach; ?>
        </dl></details></div>
        <p>
            <?php if (!$review_page && $numbers['pending']) : ?><button type="button" id="yh-lead-run-pending" class="button button-primary" data-yh-run="<?php echo esc_attr(implode(',', $numbers['pending'])); ?>">筛选待处理公司</button><?php endif; ?>
            <?php if (!$review_page && $numbers['failed']) : ?><button type="button" class="button" data-yh-run="<?php echo esc_attr(implode(',', $numbers['failed'])); ?>">重试失败公司</button><?php endif; ?>
            <a class="button" href="<?php echo esc_url(yh_lead_export_url(['batch' => $id, 'filter' => $filter])); ?>">下载<?php echo esc_html($labels[$filter] ?? '整批'); ?> Excel</a>
        </p>
        <p id="yh-lead-progress" role="status" aria-live="polite" hidden></p>
        <?php if (!$review_page && $data['version'] !== yh_lead_rule_version(yh_lead_rules())) : ?>
            <?php yh_lead_form('copy'); ?>
            <input type="hidden" name="batch" value="<?php echo esc_attr($id); ?>">
            <input type="hidden" name="token" value="<?php echo esc_attr(wp_generate_uuid4()); ?>">
            <button class="button" type="submit">按当前规则建立新批次</button>
            </form>
        <?php endif; ?>
        <p><a href="<?php echo esc_url($page_url(['batch' => $id])); ?>">全部</a>
            <?php foreach ($labels as $key => $label) : ?>
                · <a <?php echo $filter === $key ? 'aria-current="true"' : ''; ?> href="<?php echo esc_url($page_url(['batch' => $id, 'filter' => $key])); ?>"><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </p>
        <?php if ($review_page && !$selected) {
            yh_acq_review_grid($id,$rows,$history,$filter,$data);
            echo '</section>';
            return;
        } ?>
        <div class="yh-acq-table"><table class="widefat striped">
            <thead><tr><th>公司或店铺</th><th>来源</th><th>跟进状态</th><th>匹配品类</th><th>商务邮箱</th><th>开发信与跟进</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $index => $row) :
                $status = yh_lead_effective_state($row);
                if ($filter && $status !== $filter) continue;
                $result = $row['result'] ?? [];
                ?>
                <tr><td><?php echo esc_html($row['name']); ?></td><td><?php echo esc_html(count($row['sources'])); ?></td>
                    <td><?php echo esc_html($labels[$status]); ?></td>
                    <td><?php echo esc_html(['primary' => '主推', 'secondary' => '次推'][$result['tier'] ?? ''] ?? ''); ?></td>
                    <td><?php echo esc_html($result['email'] ?? ''); ?></td>
                    <td><?php if (isset($history[$index])) : ?><a href="<?php echo esc_url(yh_lead_page_url(['batch' => $history[$index]])); ?>">历史重复 · 查看原批次</a>
                        <?php else : echo esc_html(yh_lead_outreach_statuses()[$row['outreach']['status'] ?? ''] ?? ''); endif; ?></td>
                    <td><a href="<?php echo esc_url(yh_acq_url('review', ['batch' => $id, 'row' => $index + 1, 'filter' => $filter]) . '#yh-lead-row'); ?>">查看与复核</a>
                        <?php if (!$review_page && in_array($row['state'], ['pending', 'failed'], true)) : ?><button type="button" class="button button-small" data-yh-run="<?php echo esc_attr($index + 1); ?>"><?php echo $row['state'] === 'failed' ? '重试' : '筛选'; ?></button><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <?php
    if ($review_page && $selected && isset($rows[$selected - 1])) {
        yh_lead_row_page($id, $selected, $data['rows'][$selected - 1], $fields, $history[$selected - 1] ?? 0);
    }
}

function yh_lead_row_page($batch, $index, $row, $fields, $previous) {
    $result = $row['result'] ?? [];
    $review = yh_lead_last_review($row);
    ?>
    <section class="yh-card" id="yh-lead-row">
        <h2><?php echo esc_html($row['name']); ?></h2>
        <?php if ($row['website']) : ?><p><a href="<?php echo esc_url($row['website']); ?>" target="_blank" rel="noopener noreferrer">访问公司官网</a></p><?php endif; ?>
        <?php if (!empty($row['error'])) : ?><p><?php echo esc_html($row['error']); ?></p><?php endif; ?>
        <?php if (!empty($row['discovery_note'])) : ?><p><?php echo esc_html($row['discovery_note']); ?></p><?php endif; ?>
        <?php if ($result) : ?>
            <p><strong>AI 原判</strong> <?php echo esc_html(yh_lead_screening_statuses()[$result['status']]); ?></p>
            <ul>
                <?php foreach (yh_lead_checks() as $key => $label) : $check = $result['checks'][$key]; ?>
                    <li><strong><?php echo esc_html($label); ?></strong> <?php echo esc_html(yh_lead_verdicts()[$check['verdict']]); ?>
                        <?php if ($check['evidence']) : ?><a href="<?php echo esc_url($check['evidence']['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($check['evidence']['quote']); ?></a><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($result['email']) : ?><p>公开商务邮箱 <a href="<?php echo esc_url($result['email_evidence']['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($result['email']); ?></a></p><?php endif; ?>
            <?php if ($result['form']) : ?><p><a href="<?php echo esc_url($result['form']); ?>" target="_blank" rel="noopener noreferrer">公开联系表单</a></p><?php endif; ?>
            <?php if ($fields) : ?>
                <h3>指定信息</h3><dl>
                <?php foreach ($fields as $field) : $evidence = $result['requested'][$field] ?? []; ?>
                    <dt><strong><?php echo esc_html($field); ?></strong></dt>
                    <dd><?php if ($evidence) : ?><a href="<?php echo esc_url($evidence['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($evidence['quote']); ?></a>
                        <?php else : ?>证据不足<?php endif; ?></dd>
                <?php endforeach; ?>
                </dl>
            <?php endif; ?>
        <?php endif; ?>
        <details><summary>原始来源</summary>
            <?php foreach ($row['sources'] as $source) : ?>
                <p><?php if ($source['url']) : ?><a href="<?php echo esc_url($source['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($source['platform'] ?: $source['url']); ?></a><br><?php endif; ?>
                    <?php echo nl2br(esc_html($source['excerpt'] ?: '无网页摘录')); ?></p>
            <?php endforeach; ?>
        </details>
        <?php if ($result) : ?>
            <h3>人工复核</h3>
            <?php if ($review) : ?><p><?php echo esc_html(yh_lead_screening_statuses()[$review['status']] . ' · ' . $review['reason'] . ' · ' . $review['time']); ?></p><?php endif; ?>
            <?php yh_lead_edit_form_fields($batch, $index, 'review'); ?>
            <label for="yh-lead-choice">跟进状态</label>
            <select id="yh-lead-choice" name="choice">
                <?php foreach (['priority', 'review', 'excluded'] as $key) : ?><option value="<?php echo esc_attr($key); ?>" <?php selected($key, $review['status'] ?? $result['status']); ?>><?php echo esc_html(yh_lead_screening_statuses()[$key]); ?></option><?php endforeach; ?>
            </select>
            <p><label for="yh-lead-reason">复核理由</label><br><textarea class="large-text" name="reason" id="yh-lead-reason" rows="2" required></textarea></p>
            <button class="button" type="submit">保存人工复核</button>
            </form>
        <?php endif; ?>
        <?php yh_lead_outreach_panel($batch, $index, $row, $previous); ?>
        <h3>补充证据</h3>
        <?php yh_lead_edit_form_fields($batch, $index, 'source'); ?>
        <p><label for="yh-lead-source-url">来源网址</label><br><input class="regular-text" id="yh-lead-source-url" name="source_url" type="url" required></p>
        <p><label for="yh-lead-excerpt">网页摘录</label><br><textarea class="large-text" name="excerpt" id="yh-lead-excerpt" rows="3" required></textarea></p>
        <button class="button" type="submit">保存来源并标记待筛选</button>
        </form>
    </section>
    <?php
}

function yh_lead_outreach_panel($batch, $index, $row, $previous) {
    if ($previous) {
        printf('<p>该客户在<a href="%s">较早批次</a>已有记录，请沿用原跟进记录。</p>', esc_url(yh_lead_page_url(['batch' => $previous])));
        return;
    }
    if (!yh_lead_outreach_allowed($row)) {
        return;
    }
    echo '<h3>开发信与跟进</h3>';
    $mail = yh_acq_find_mail(yh_lead_company_keys($row));
    if ($mail && $mail['state'] !== 'cancelled') {
        printf('<p><a class="button" href="%s">查看发信队列记录</a></p>', esc_url(yh_acq_url('queue', ['mail' => $mail['id']])));
        return;
    }
    $draft = $row['outreach'] ?? [];
    if (!$draft) {
        yh_lead_edit_form_fields($batch, $index, 'draft');
        echo '<button class="button" type="submit">生成开发信草稿</button></form>';
        return;
    }
    if ($draft['status'] === 'draft') {
        $source_batch=yh_lead_batch($batch);
        if (($source_batch['schema_version'] ?? 1)>=2) {
            echo '<p><a class="button" href="'.esc_url(yh_acq_url('review',['batch'=>$batch])).'">返回表格并勾选入队</a></p>';
        } else yh_acq_approval_form($batch, $index, $row, $draft);
        return;
    }
    ?>
    <p>收件人 <?php echo esc_html($row['result']['email']); ?></p>
    <?php yh_lead_edit_form_fields($batch, $index, 'outreach'); ?>
    <p><label for="yh-lead-subject">邮件主题</label><br><input class="large-text" id="yh-lead-subject" name="outreach_subject" value="<?php echo esc_attr($draft['subject']); ?>" required></p>
    <p><label for="yh-lead-body">邮件正文</label><br><textarea class="large-text" id="yh-lead-body" name="outreach_body" rows="8" required><?php echo esc_textarea($draft['body']); ?></textarea></p>
    <label for="yh-lead-status">跟进状态</label>
    <select id="yh-lead-status" name="outreach_status">
        <?php foreach (yh_lead_outreach_statuses() as $key => $label) : ?><option value="<?php echo esc_attr($key); ?>" <?php selected($draft['status'], $key); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
    </select>
    <p><label for="yh-lead-next">回复摘要或下次动作</label><br><textarea class="large-text" id="yh-lead-next" name="outreach_next" rows="2"><?php echo esc_textarea($draft['next'] ?? ''); ?></textarea></p>
    <button class="button" type="submit">保存开发信与跟进</button>
    <?php if ($draft['status'] === 'draft') :
        $compose = 'mailto:' . $row['result']['email'] . '?subject=' . rawurlencode($draft['subject']) . '&body=' . rawurlencode($draft['body']); ?>
        <a class="button" href="<?php echo esc_attr($compose); ?>">用邮件客户端打开已保存草稿</a>
    <?php endif; ?>
    </form>
    <?php
}

function yh_lead_edit_form_fields($batch, $index, $mode) {
    yh_lead_form('edit_row');
    printf('<input type="hidden" name="batch" value="%d"><input type="hidden" name="row" value="%d"><input type="hidden" name="mode" value="%s">', $batch, $index, esc_attr($mode));
}
