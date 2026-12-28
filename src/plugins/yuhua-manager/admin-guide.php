<?php
/** Read-only operating guide, placed last in the main administrator menu. */
if (!defined('ABSPATH')) {
    http_response_code(403);
    exit;
}

add_action('admin_menu', function () {
    add_menu_page('后台使用手册', '使用手册', 'manage_options', 'yh-guide', 'yh_admin_guide_page', 'dashicons-book-alt', 999);
}, 120);

add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook === 'toplevel_page_yh-guide') {
        wp_enqueue_style('yh-admin-guide', plugins_url('admin-guide.css', __FILE__), [], filemtime(__DIR__ . '/admin-guide.css'));
    }
});

function yh_admin_guide_page() {
    if (!current_user_can('manage_options')) {
        wp_die('无权访问使用手册。', '', ['response' => 403]);
    }
    yh_admin_start('后台使用手册');
    echo '<div class="yh-guide">';
    include __DIR__ . '/admin-guide-content.php';
    echo '</div></div>';
}
