<?php
/** Administrator-only entry for the standalone label layout tool. No label data is persisted. */
if (!defined('ABSPATH')) {
    http_response_code(403);
    exit;
}

function yh_label_editor_url() {
    return wp_nonce_url(admin_url('admin-post.php?action=yh_label_editor'), 'yh_label_editor');
}

add_action('admin_menu', function () {
    $hook = add_submenu_page('yh-workbench', '合规与标签工具', '合规与标签工具', 'manage_options', 'yh-labels', 'yh_label_workbench_page', 5);
    add_action('load-' . $hook, function () {
        nocache_headers();
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    });
}, 100);

function yh_label_workbench_page() {
    if (!current_user_can('manage_options')) {
        wp_die('无权访问此工具。', '', ['response' => 403]);
    }
    $editor_url = yh_label_editor_url();
    yh_admin_start('合规与标签工具');
    echo '<p>已保留原有分类，另增三类 YUHUA 产品。用于内部资料核对和标签排版。</p>';
    echo '<div class="notice notice-warning inline"><p><strong>标签内容和导入图稿暂不保存。</strong>刷新、离开或关闭页面前，请先打印／另存 PDF。纸张与尺寸设置可在当前浏览器保留；客户确认、版本归档仍待接入。</p></div>';
    echo '<p><a class="button" href="' . esc_url($editor_url) . '" target="_blank" rel="noopener noreferrer">在独立窗口使用 ↗</a>（独立窗口为另一次编辑，不会带入当前填写内容。）</p>';
    echo '<iframe title="YUHUA 合规与标签排版工具" src="' . esc_url($editor_url) . '" referrerpolicy="no-referrer" style="display:block;width:100%;height:82vh;min-height:650px;border:1px solid #ccd0d4;border-radius:8px;background:#eef2f1"></iframe>';
    echo '</div>';
}

function yh_label_render_editor() {
    if (!current_user_can('manage_options')) {
        wp_die('无权访问此工具。', '', ['response' => 403]);
    }
    check_admin_referer('yh_label_editor');
    $view = __DIR__ . '/label-workbench-view.php';
    $source = file_get_contents($view);
    if ($source === false) {
        wp_die('工具文件暂不可用。', '', ['response' => 503]);
    }
    preg_match_all('#<script>(.*?)</script>#s', $source, $scripts);
    $script_policy = [];
    foreach ($scripts[1] as $script) {
        $script_policy[] = "'sha256-" . base64_encode(hash('sha256', $script, true)) . "'";
    }
    nocache_headers();
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; script-src " . implode(' ', $script_policy) . "; style-src 'unsafe-inline'; img-src blob: data:; font-src 'self'; connect-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'");
    define('YH_LABEL_RENDERING', true);
    include $view;
    exit;
}
add_action('admin_post_yh_label_editor', 'yh_label_render_editor');
