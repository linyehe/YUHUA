<?php
defined('ABSPATH') || exit;

function yh_analytics_enabled() {
    return wp_parse_url(home_url('/'), PHP_URL_HOST) === 'yuhuatravelbottles.com';
}

function yh_analytics_cookie_options($expires) {
    return ['expires' => $expires, 'path' => '/contact/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax'];
}

add_action('yh_inquiry_created', function () {
    if (!yh_analytics_enabled()) return;
    setcookie('yh_lead_saved', '1', yh_analytics_cookie_options(time() + 120));
});

add_action('template_redirect', function () {
    if (!yh_analytics_enabled() || !is_page('contact') || ($_GET['inquiry'] ?? '') !== 'saved'
        || ($_COOKIE['yh_lead_saved'] ?? '') !== '1') return;
    nocache_headers();
    setcookie('yh_lead_saved', '', yh_analytics_cookie_options(time() - 3600));
    add_action('wp_head', function () {
        echo '<meta name="yh-inquiry-result" content="new-lead">';
    });
});

add_action('wp_enqueue_scripts', function () {
    if (!yh_analytics_enabled() || is_preview()) return;
    wp_enqueue_script('yh-analytics', plugins_url('analytics.js', __FILE__), [], filemtime(__DIR__ . '/analytics.js'), true);
});
