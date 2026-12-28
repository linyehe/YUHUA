<?php
defined('ABSPATH') || exit;

add_filter('option_rewrite_rules', static function ($rules) {
    return [
        '^brand-molds/?$' => 'index.php?yh_handoff=mold',
        '^label-tool/?$' => 'index.php?yh_handoff=label',
    ] + (array) $rules;
});
add_filter('query_vars', static fn($vars) => array_merge($vars, ['yh_handoff']));
add_filter('redirect_canonical', static fn($url) => yh_handoff_special() ? false : $url);

function yh_handoff_special() {
    $key = get_query_var('yh_handoff');
    return in_array($key, ['mold', 'label'], true) ? $key : '';
}

function yh_handoff_view() {
    if (is_feed() || is_embed()) return '';
    if ($page = yh_handoff_special()) return $page;
    if (is_front_page()) return 'home';
    if (is_page_template('catalogue-page.php')) return 'products';
    if ($page = yuhua_editorial_route()) return $page;
    if (is_singular() || is_404()) return 'content';
    return '';
}

add_filter('template_include', static fn($file) => yh_handoff_view() ? __DIR__ . '/layout.php' : $file, 45);
add_filter('pre_get_document_title', static function ($title) {
    $titles = [
        'home' => 'Spray Bottle Manufacturer & Custom Packaging Supplier | YUHUA',
        'mold' => 'Brand Mold Projects | YUHUA',
        'label' => 'Product Label Workbench | YUHUA',
    ];
    return $titles[yh_handoff_view()] ?? $title;
}, 45);
add_filter('yh_page_translations', static function ($words) {
    if (!yh_handoff_view()) return $words;
    return json_decode(file_get_contents(__DIR__ . '/dictionary.json'), true) + $words;
});
add_action('wp_enqueue_scripts', static function () {
    if (!yh_handoff_view()) return;
    foreach (['yuhua-editorial', 'yuhua-editorial-pages', 'yuhua-catalogue', 'yh-form'] as $style) {
        wp_dequeue_style($style);
    }
    foreach (['yuhua-home', 'yuhua-lenis', 'yuhua-editorial-pages', 'yuhua-catalogue'] as $script) {
        wp_dequeue_script($script);
    }
    wp_enqueue_style('yh-handoff-fonts', 'https://fonts.googleapis.com/css2?family=Archivo:wght@500;700;800&family=Inter:wght@400;500;600&display=swap', [], null);
    wp_enqueue_style('yh-handoff-template', get_theme_file_uri('/handoff/template.css'), ['yh-handoff-fonts'], (string) filemtime(__DIR__ . '/template.css'));
    wp_enqueue_style('yh-handoff', get_theme_file_uri('/handoff/site.css'), ['yh-handoff-template'], (string) filemtime(__DIR__ . '/site.css'));
    wp_enqueue_script('yh-handoff', get_theme_file_uri('/handoff/site.js'), [], (string) filemtime(__DIR__ . '/site.js'), ['strategy' => 'defer', 'in_footer' => true]);
}, 50);

function yh_handoff_url($key) {
    $paths = [
        'home' => '/', 'products' => '/catalogue/', 'about-us' => '/about-us/',
        'customization' => '/customization/', 'mold' => '/brand-molds/',
        'blog' => '/blog/', 'label' => '/label-tool/', 'contact' => '/contact/',
        'factory' => '/factory/', 'sustainability' => '/sustainability/',
    ];
    return home_url($paths[$key]);
}

function yh_handoff_link($text, $url, $class = 'btn') {
    printf('<a class="%s" href="%s">%s</a>', esc_attr($class), esc_url($url), esc_html($text));
}

function yh_handoff_heading($title, $description = '') {
    echo '<div class="st"><h2>' . esc_html($title) . '</h2>';
    if ($description !== '') echo '<p>' . esc_html($description) . '</p>';
    echo '</div>';
}

function yh_handoff_page_head($label, $title, $description = '') {
    ?>
    <div class="ph"><div class="wrap">
        <div class="crumb"><?php yh_handoff_link('Home', yh_handoff_url('home'), ''); ?> / <?php echo esc_html($label); ?></div>
        <h1><?php echo esc_html($title); ?></h1>
        <?php if ($description !== '') : ?><p><?php echo esc_html($description); ?></p><?php endif; ?>
    </div></div>
    <?php
}

function yh_handoff_icon($name) {
    printf('<svg aria-hidden="true"><use href="#i-%s"/></svg>', esc_attr($name));
}

function yh_handoff_cards($cards, $class = 'card') {
    foreach ($cards as [$icon, $title, $text]) : ?>
        <div class="<?php echo esc_attr($class); ?>">
            <div class="ic"><?php yh_handoff_icon($icon); ?></div>
            <h3 style="margin-top:14px"><?php echo esc_html($title); ?></h3>
            <?php if ($text !== '') : ?><p><?php echo esc_html($text); ?></p><?php endif; ?>
        </div>
    <?php endforeach;
}

function yh_handoff_photo($file, $alt, $style = '') {
    echo '<img src="' . esc_url(yuhua_editorial_media($file)) . '" alt="' . esc_attr($alt) . '" loading="lazy"';
    if ($style !== '') echo ' style="' . esc_attr($style) . '"';
    echo '>';
}

function yh_handoff_photos($factory = false) {
    $scenes = $factory ? [
        ['packing-team.jpg', 'Actual sorting and packing activity'],
        ['packing-equipment.jpg', 'Packaging equipment in the factory'],
        ['heating-section.jpg', 'The heating section of the production line'],
    ] : [
        ['production-overview.jpg', 'Production equipment on the factory floor'],
        ['packing-team.jpg', 'Actual sorting and packing activity'],
        ['production-detail.jpg', 'A closer view of the equipment'],
    ];
    echo '<div class="photos">';
    foreach ($scenes as [$file, $alt]) yh_handoff_photo($file, $alt, $factory ? 'aspect-ratio:3/4' : '');
    echo '</div>';
}
