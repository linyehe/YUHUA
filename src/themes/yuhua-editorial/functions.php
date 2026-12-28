<?php
/** YUHUA editorial homepage prototype. Business data will live in a separate plugin. */
if (!defined('ABSPATH')) { exit; }

// WordPress still renders its normal toolbar inside wp-admin.
add_filter('show_admin_bar', '__return_false');

add_action('after_setup_theme', function () {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', ['search-form', 'gallery', 'caption', 'style', 'script']);
});

add_action('wp_enqueue_scripts', function () {
    $path = get_template_directory();
    wp_enqueue_style('yuhua-editorial', get_stylesheet_uri(), [], (string) filemtime($path . '/style.css'));
    wp_enqueue_script('yuhua-lenis', 'https://cdn.jsdelivr.net/npm/lenis@1.1.13/dist/lenis.min.js', [], '1.1.13', ['strategy' => 'defer', 'in_footer' => true]);
    wp_enqueue_script('yuhua-home', get_template_directory_uri() . '/home.js', ['yuhua-lenis'], (string) filemtime($path . '/home.js'), ['strategy' => 'defer', 'in_footer' => true]);
    if (is_page_template('catalogue-page.php')) {
        wp_enqueue_style('yuhua-catalogue', get_theme_file_uri('/catalogue.css'), ['yuhua-editorial'], (string) filemtime($path . '/catalogue.css'));
        wp_enqueue_script('yuhua-catalogue', get_theme_file_uri('/catalogue.js'), [], (string) filemtime($path . '/catalogue.js'), ['strategy' => 'defer', 'in_footer' => true]);
    }
});

add_filter('pre_get_document_title', function ($title) {
    return is_front_page() ? 'YUHUA — Spray Bottle Sets for Wholesale' : $title;
});

function yuhua_reference_assets() {
    static $assets;
    if ($assets === null) {
        $assets = json_decode(file_get_contents(get_template_directory() . '/reference-assets.json'), true) ?: [];
    }
    return $assets;
}

function yuhua_reference($key) {
    if(function_exists('yh_setting')) {
        $setting=['bust'=>'hero_image','logo'=>'logo_image','ribbon'=>'logo_image'][$key]??'';
        if($setting && ($id=absint(yh_setting($setting))) && ($url=wp_get_attachment_image_url($id,'full'))) return $url;
    }
    if ($key === 'bust') return get_theme_file_uri('/images/hero-collection.png');
    if ($key === 'logo' || $key === 'ribbon') return get_theme_file_uri('/images/yuhua-logo.png');
    $products = ['bust' => '439-2', 'cardsA' => '439A', 'cardsB' => '3101', 'stat' => '1102', 'posters' => '1601'];
    return isset($products[$key]) ? yuhua_image_url($products[$key]) : (yuhua_reference_assets()[$key] ?? '');
}

function yuhua_whatsapp($message = '') {
    if(function_exists('yh_contact_url')) return yh_contact_url($message);
    return 'https://wa.me/8615730146343?text=' . rawurlencode($message ?: 'Hello YUHUA, I am interested in your spray bottle sets for wholesale.');
}

function yuhua_mark() {
    return '<img class="brand-logo" src="' . esc_url(yuhua_reference('logo')) . '" alt="YUHUA Spray Bottle Factory" width="1734" height="571">';
}

function yuhua_home_text($key,$fallback) { return function_exists('yh_setting') ? yh_setting($key) : $fallback; }
function yuhua_promo_image() {
    $id=function_exists('yh_setting')?absint(yh_setting('decoration_image')):0;
    return ($id?wp_get_attachment_image_url($id,'full'):false) ?: get_theme_file_uri('/images/trigger-decoration.png');
}
function yuhua_animation_images() {
    $products=yuhua_catalogue();$selected=function_exists('yh_setting')?(array)yh_setting('featured'):[];$images=[];
    foreach($products as $code=>$p) if($p['image']&&(!$selected||in_array($p['id']??0,$selected))) $images[]=yuhua_image_url($code);
    $images[]=yuhua_promo_image();return $images;
}

add_action('wp_head', function () {
    if (is_front_page()) {
        echo '<meta name="description" content="'.esc_attr(yuhua_home_text('home_description','Explore YUHUA spray bottle sets for wholesale.')).'">';
        if (!function_exists('yh_handoff_view') || !yh_handoff_view()) {
            echo '<link rel="preload" as="image" href="' . esc_url(yuhua_reference('bust')) . '">';
        }
    }
    echo '<link rel="icon" type="image/png" sizes="64x64" href="' . esc_url(get_theme_file_uri('/images/yuhua-trigger-icon.png')) . '">';
});

require_once __DIR__ . '/catalogue.php';
require_once __DIR__ . '/editorial.php';
require_once __DIR__ . '/handoff/site.php';

function yuhua_navigation() {
    return [
        'catalogue' => 'Products',
        'about-us' => 'About Us',
        'customization' => 'Customization',
        'factory' => 'Factory',
        'sustainability' => 'Sustainability',
        'blog' => 'Blog',
        'contact' => 'Contact',
    ];
}

function yuhua_header_links($mobile = false) {
    $id = $mobile ? 'mobile-families' : 'desktop-families';
    $menu = function_exists('yh_product_menu') ? yh_product_menu() : [
        'label' => ['en' => 'Products'],
        'groups' => array_map(
            static fn($family, $slug) => ['en' => $family['name'], 'url' => yuhua_catalogue_url($slug), 'items' => []],
            yuhua_families(),
            array_keys(yuhua_families())
        ),
    ];
    $menu_label = static fn($entry) => function_exists('yh_product_menu_label') ? yh_product_menu_label($entry) : esc_html($entry['en']);
    $current_url = is_singular() ? get_permalink() : '';
    $submenu_link = static function ($entry) use ($menu_label, $current_url) {
        $url = esc_url($entry['url']);
        $label = $menu_label($entry);
        if ($url === '') return $label;
        $active = $current_url && in_array($entry['url'], [$current_url, wp_make_link_relative($current_url)], true);
        return '<a href="' . $url . '"' . ($active ? ' aria-current="page"' : '') . '>' . $label . '</a>';
    };
    foreach (['' => 'Home'] + yuhua_navigation() as $slug => $label) {
        $current = $slug === '' ? is_front_page() : is_page($slug);
        if ($slug !== 'catalogue') {
            printf('<a href="%s"%s>%s</a>', esc_url(home_url($slug ? "/$slug/" : '/')), $current ? ' aria-current="page"' : '', esc_html($label));
            continue;
        }
        ?>
        <?php if (!$menu['groups']) : ?>
            <a href="<?php echo esc_url(yuhua_catalogue_url()); ?>" <?php if ($current) echo 'aria-current="page"'; ?>><?php echo $menu_label($menu['label']); ?></a>
            <?php continue; ?>
        <?php endif; ?>
        <div class="product-nav">
            <a href="<?php echo esc_url(yuhua_catalogue_url()); ?>" <?php if ($current) echo 'aria-current="page"'; ?>><?php echo $menu_label($menu['label']); ?></a>
            <button class="family-toggle" type="button" aria-label="Product categories" aria-expanded="false" aria-controls="<?php echo esc_attr($id); ?>">⌄</button>
            <div class="product-subnav" id="<?php echo esc_attr($id); ?>" hidden>
                <?php foreach ($menu['groups'] as $group) : ?>
                    <section class="product-subnav-group">
                        <p class="product-subnav-title"><?php echo $submenu_link($group); ?></p>
                        <?php if ($group['items']) : ?>
                            <ul class="product-subnav-items">
                                <?php foreach ($group['items'] as $item) : ?>
                                    <li><?php echo $submenu_link($item); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }
}

add_filter('body_class', function ($classes) {
    if (is_page_template('catalogue-page.php')) $classes[] = 'catalogue-layout';
    return $classes;
});
