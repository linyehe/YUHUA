<?php
defined('ABSPATH') || exit;

const YH_MCP_KEY_META = '_yh_mcp_key';
const YH_MCP_KEY_MASK = 'yh••••••••••••••••••••';

function yh_mcp_can_get_key($user) {
    return $user && $user->exists() && (
        yh_mcp_can_read_leads($user) || yh_mcp_can_create($user, 'yh_product') || yh_mcp_can_create($user, 'post')
    );
}

function yh_mcp_copy_storage_key() {
    return hash_hmac('sha256', 'yuhua-mcp-clipboard-v1', wp_salt('secure_auth'), true);
}

function yh_mcp_seal_key($key, $user_id) {
    if (!function_exists('openssl_encrypt')) return false;
    $nonce = random_bytes(12);
    $encrypted = openssl_encrypt($key, 'aes-256-gcm', yh_mcp_copy_storage_key(), OPENSSL_RAW_DATA, $nonce, $tag, (string)$user_id);
    return $encrypted === false ? false : base64_encode($nonce . $tag . $encrypted);
}

function yh_mcp_copyable_key($stored, $user_id) {
    if (empty($stored['copy']) || !function_exists('openssl_decrypt')) return false;
    $sealed = base64_decode($stored['copy'], true);
    if ($sealed === false || strlen($sealed) <= 28) return false;
    $key = openssl_decrypt(substr($sealed, 28), 'aes-256-gcm', yh_mcp_copy_storage_key(), OPENSSL_RAW_DATA,
        substr($sealed, 0, 12), substr($sealed, 12, 16), (string)$user_id);
    return $key && hash_equals($stored['hash'], hash('sha256', $key)) ? $key : false;
}

function yh_mcp_issue_key($user_id) {
    $key = 'yhmcp_' . $user_id . '_' . bin2hex(random_bytes(32));
    $sealed = yh_mcp_seal_key($key, $user_id);
    if (!$sealed) return new WP_Error('yh_mcp_key_seal', '暂时无法加密新密钥，请稍后重试。');
    $saved = update_user_meta($user_id, YH_MCP_KEY_META, [
        'hash' => hash('sha256', $key), 'created_at' => time(), 'copy' => $sealed,
    ]);
    return $saved ? $key : new WP_Error('yh_mcp_key_save', '密钥保存失败，请重试。');
}

function yh_mcp_request_user($request) {
    $header = trim((string)$request->get_header('authorization'));
    if (preg_match('/^Bearer (yhmcp_([1-9][0-9]{0,18})_[a-f0-9]{64})$/iD', $header, $match)) {
        $id = (int)$match[2];
        $stored = get_user_meta($id, YH_MCP_KEY_META, true);
        if (!empty($stored['hash']) && hash_equals($stored['hash'], hash('sha256', $match[1]))) {
            $user = get_user_by('id', $id);
            if (yh_mcp_can_get_key($user)) {
                // A previously issued key becomes copyable after its first successful use.
                if (empty($stored['copy']) && ($sealed = yh_mcp_seal_key($match[1], $id))) {
                    update_user_meta($id, YH_MCP_KEY_META, $stored + ['copy' => $sealed], $stored);
                }
                return $user;
            }
        }
    }
    return new WP_Error('yh_mcp_key_required', '请使用 AI 工作台生成的有效 MCP 密钥。', ['status' => 401]);
}

function yh_mcp_key_page_url() {
    return admin_url('admin.php?page=yh-mcp-keys');
}

function yh_mcp_key_form($operation, $label, $primary = false) {
    ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block">
            <input type="hidden" name="action" value="yh_mcp_key">
            <input type="hidden" name="operation" value="<?php echo esc_attr($operation); ?>">
            <?php wp_nonce_field('yh_mcp_key'); ?>
            <button class="button<?php echo $primary ? ' button-primary' : ''; ?>"><?php echo esc_html($label); ?></button>
        </form>
    <?php
}

add_action('admin_menu', static function () {
    if (!function_exists('yh_content_workbench_capability')) return;
    $hook = add_submenu_page('yh-content', '管理 MCP 密钥', 'MCP 密钥', yh_content_workbench_capability(),
        'yh-mcp-keys', 'yh_mcp_keys_page');
    if (!$hook) return;
    add_action('load-' . $hook, static function () {
        nocache_headers();
        header('Cache-Control: private, no-store', true);
        add_action('admin_enqueue_scripts', static function () {
            wp_enqueue_script('yh-mcp-keys', plugins_url('key-manager.js', __FILE__), [],
                filemtime(__DIR__ . '/key-manager.js'), true);
        });
    });
}, 102);

add_action('yh_content_workbench_cards', static function () {
    $user = wp_get_current_user();
    if (!yh_mcp_can_get_key($user)) return;
    $key = get_user_meta($user->ID, YH_MCP_KEY_META, true);
    ?>
    <section class="yh-card">
        <h2>MCP 密钥</h2>
        <p>用当前账号授权 AI 访问工作台。已生成的密钥可复制、更新或撤销。</p>
        <?php if ($key) : ?>
            <a class="button button-primary" href="<?php echo esc_url(yh_mcp_key_page_url()); ?>">管理密钥</a>
        <?php else : yh_mcp_key_form('issue', '获取密钥', true); endif; ?>
    </section>
    <?php
});

function yh_mcp_agent_instruction($key) {
    return "请帮我把 YUHUA AI 工作台 MCP 接入本机 Codex 或兼容客户端，名称为 yuhua-workbench。\n"
        . '站点：' . home_url('/') . "\n"
        . 'MCP 密钥：' . $key . "\n"
        . "如果本机已有 YUHUA MCP 客户端，沿用现有登记。如果尚未安装，请使用我从管理密钥页面下载的 yuhua-mcp-client.zip，先阅读里面的 README.md。"
        . '请验证连接，将密钥保存在本机凭据管理器或当前客户端的私有凭据配置，并在完成后只报告授权结果。';
}

function yh_mcp_keys_page() {
    $user = wp_get_current_user();
    if (!yh_mcp_can_get_key($user)) wp_die('没有管理 MCP 密钥的权限。', '', ['response' => 403]);
    $stored = get_user_meta($user->ID, YH_MCP_KEY_META, true);
    $copyable = (bool)yh_mcp_copyable_key($stored, $user->ID);
    $notice = [
        'issued' => '密钥已生成，可以复制。',
        'revoked' => '密钥已撤销。',
    ][sanitize_key($_GET['status'] ?? '')] ?? '';
    yh_admin_start('管理 MCP 密钥');
    ?>
    <div id="yh-mcp-key-manager" data-endpoint="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
        data-nonce="<?php echo esc_attr(wp_create_nonce('yh_mcp_copy_key')); ?>">
        <?php if ($notice) : ?><div class="notice notice-success inline"><p><?php echo esc_html($notice); ?></p></div><?php endif; ?>
        <section class="yh-card">
            <h2>我的密钥</h2>
            <?php if ($stored) : ?>
                <p><code aria-label="已隐藏的密钥"><?php echo esc_html(YH_MCP_KEY_MASK); ?></code></p>
                <p>生成时间 <?php echo esc_html(wp_date('Y-m-d H:i', (int)$stored['created_at'])); ?></p>
                <?php if (!$copyable) : ?>
                    <p><?php echo empty($stored['copy']) ? '此密钥暂不可复制。通过已接入的客户端调用一次，或重新生成密钥。' : '此密钥暂不可复制，请重新生成密钥。'; ?></p>
                <?php endif; ?>
                <p>重新生成或撤销后，使用旧密钥的客户端需要重新授权。</p>
                <button type="button" class="button button-primary" data-yh-mcp-copy="key" <?php disabled(!$copyable); ?>>复制密钥</button>
                <?php yh_mcp_key_form('issue', '重新生成'); yh_mcp_key_form('revoke', '撤销密钥'); ?>
            <?php else : ?>
                <p>当前账号还没有 MCP 密钥。</p>
                <?php yh_mcp_key_form('issue', '获取密钥', true); ?>
            <?php endif; ?>
        </section>
        <section class="yh-card" style="margin-top:16px">
            <h2>员工接入</h2>
            <p>点击「复制接入指令」，把这段话发给你要授权的 Agent。指令包含当前账号的密钥。</p>
            <pre style="white-space:pre-wrap;overflow-wrap:anywhere"><?php echo esc_html(yh_mcp_agent_instruction(YH_MCP_KEY_MASK)); ?></pre>
            <button type="button" class="button button-primary" data-yh-mcp-copy="instruction" <?php disabled(!$copyable); ?>>复制接入指令</button>
            <?php if (is_file(__DIR__ . '/client-package.php')) : ?>
                <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=yh_mcp_client_package'), 'yh_mcp_client_package')); ?>">下载接入包</a>
            <?php endif; ?>
            <p role="status" data-yh-mcp-copy-status></p>
        </section>
    </div>
    </div>
    <?php
}

add_action('admin_post_yh_mcp_key', static function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('请在 AI 工作台操作。', '', ['response' => 405]);
    $user = wp_get_current_user();
    if (!yh_mcp_can_get_key($user)) wp_die('没有获取 MCP 密钥的权限。', '', ['response' => 403]);
    check_admin_referer('yh_mcp_key');
    nocache_headers();
    header('Cache-Control: private, no-store', true);
    header('Referrer-Policy: no-referrer');
    if (($_POST['operation'] ?? '') === 'revoke') {
        delete_user_meta($user->ID, YH_MCP_KEY_META);
        if (get_user_meta($user->ID, YH_MCP_KEY_META, true)) wp_die('密钥撤销失败，请重试。', '', ['response' => 500]);
        wp_safe_redirect(add_query_arg('status', 'revoked', yh_mcp_key_page_url()));
        exit;
    }
    if (($_POST['operation'] ?? '') !== 'issue') wp_die('无法识别此操作。', '', ['response' => 400]);
    $key = yh_mcp_issue_key($user->ID);
    if (is_wp_error($key)) wp_die(esc_html($key->get_error_message()), '', ['response' => 500]);
    wp_safe_redirect(add_query_arg('status', 'issued', yh_mcp_key_page_url()));
    exit;
});

add_action('wp_ajax_yh_mcp_copy_key', static function () {
    nocache_headers();
    header('Cache-Control: private, no-store', true);
    $user = wp_get_current_user();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !yh_mcp_can_get_key($user)
        || !check_ajax_referer('yh_mcp_copy_key', 'nonce', false)) {
        wp_send_json_error(['message' => '无法复制，请登录后刷新管理页。'], 403);
    }
    $mode = $_POST['mode'] ?? '';
    if (!in_array($mode, ['key', 'instruction'], true)) wp_send_json_error(['message' => '复制请求无效。'], 400);
    $key = yh_mcp_copyable_key(get_user_meta($user->ID, YH_MCP_KEY_META, true), $user->ID);
    if (!$key) wp_send_json_error(['message' => '此密钥暂不可复制。请刷新或重新生成。'], 409);
    wp_send_json_success(['text' => $mode === 'key' ? $key : yh_mcp_agent_instruction($key)]);
});

add_action('admin_post_yh_mcp_client_package', static function () {
    if (!yh_mcp_can_get_key(wp_get_current_user())) wp_die('没有下载权限。', '', ['response' => 403]);
    check_admin_referer('yh_mcp_client_package');
    if (!is_file(__DIR__ . '/client-package.php')) wp_die('接入包暂不可用。', '', ['response' => 404]);
    $archive = require __DIR__ . '/client-package.php';
    nocache_headers();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="yuhua-mcp-client.zip"');
    header('Content-Length: ' . strlen($archive));
    echo $archive;
    exit;
});
