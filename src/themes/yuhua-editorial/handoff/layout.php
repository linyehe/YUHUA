<?php
defined('ABSPATH') || exit;
$view = yh_handoff_view();
if (have_posts() && $view !== 'home' && !yh_handoff_special()) the_post();
$navigation = [
    'home' => 'Home', 'products' => 'Products', 'about-us' => 'About Us',
    'customization' => 'Custom', 'mold' => 'Brand Molds', 'blog' => 'Blog', 'label' => 'Label Tool',
];
$menu = function_exists('yh_product_menu') ? yh_product_menu() : ['groups' => []];
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class('yh-handoff'); ?>>
<?php wp_body_open(); require __DIR__ . '/symbols.php'; ?>
<a class="handoff-skip" href="#main">Skip to content</a>
<div class="top"><div class="wrap"><span>Spray bottles &amp; packaging supplier</span><span><?php echo esc_html(yuhua_home_text('support', 'English support')); ?></span></div></div>
<header class="handoff-header"><div class="wrap">
    <a href="<?php echo esc_url(yh_handoff_url('home')); ?>" class="logo" aria-label="YUHUA homepage"><b>YU<span>HUA</span></b><small>Spray Packaging Factory</small></a>
    <button class="burger" type="button" aria-label="Open navigation" aria-controls="handoff-nav" aria-expanded="false">☰</button>
    <nav id="handoff-nav" aria-label="Main navigation">
        <?php foreach ($navigation as $item => $name) : ?>
        <div<?php if ($item === 'products') echo ' class="nav-products"'; ?>>
            <a class="nl<?php if ($view === $item) echo ' on'; ?>" href="<?php echo esc_url(yh_handoff_url($item)); ?>"<?php if ($view === $item) echo ' aria-current="page"'; ?>><?php echo $item === 'products' && isset($menu['label']) ? yh_product_menu_label($menu['label']) : esc_html($name); ?></a>
            <?php if ($item === 'products' && $menu['groups']) : ?>
                <button class="dd-toggle" type="button" aria-label="Product categories" aria-controls="ddcats" aria-expanded="false">▾</button>
                <div class="dd" id="ddcats" hidden>
                    <?php foreach ($menu['groups'] as $group) : ?>
                    <div class="dd-group">
                        <?php if ($group['url'] !== '') : ?>
                            <a href="<?php echo esc_url($group['url']); ?>"><?php echo yh_product_menu_label($group); ?></a>
                        <?php else : ?><strong><?php echo yh_product_menu_label($group); ?></strong><?php endif; ?>
                        <?php foreach ($group['items'] as $entry) : ?>
                            <a class="dd-child" href="<?php echo esc_url($entry['url']); ?>"><?php echo yh_product_menu_label($entry); ?></a>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </nav>
    <?php yh_handoff_link('Get a Quote', yh_handoff_url('contact'), 'btn hq'); ?>
</div></header>
<main id="main">
    <div class="page on" id="p-<?php echo esc_attr($view); ?>">
        <?php require __DIR__ . '/' . $view . '.php'; ?>
    </div>
</main>
<footer><div class="wrap"><div class="fg">
    <div><div class="logo"><b style="color:#fff">YU<span>HUA</span></b><small style="color:#7f93a8">Spray Packaging Factory</small></div>
        <p style="margin-top:14px">Spray bottles, hand sprayers and travel bottle sets for wholesale.</p></div>
    <div><h4>Products</h4><div id="fcats">
        <?php foreach (yuhua_families() as $key => $family) yh_handoff_link($family['name'], yuhua_catalogue_url($key), ''); ?>
    </div></div>
    <div><h4>Services</h4>
        <?php foreach (['customization' => 'Customization', 'mold' => 'Brand Molds', 'label' => 'Label Workbench', 'about-us' => 'About Us', 'factory' => 'Factory', 'sustainability' => 'Materials & Sustainability', 'blog' => 'Blog & News'] as $key => $text) yh_handoff_link($text, yh_handoff_url($key), ''); ?>
    </div>
    <div><h4>Contact</h4>
        <?php if (function_exists('yh_setting') && is_email(yh_setting('email'))) yh_handoff_link(yh_setting('email'), 'mailto:' . yh_setting('email'), ''); ?>
        <p><?php echo esc_html(yuhua_home_text('support', 'English support')); ?></p>
        <?php yh_handoff_link('Get a Quote', yh_handoff_url('contact'), 'btn'); ?>
    </div>
</div><div class="copy"><span>© <?php echo esc_html(wp_date('Y')); ?> YUHUA Spray Packaging.</span>
    <?php if (function_exists('yh_language_switcher')) yh_language_switcher(); ?>
</div></div></footer>
<?php if (!function_exists('yh_widget_enabled') || !yh_widget_enabled()) : ?>
    <a class="wa" href="<?php echo esc_url(yuhua_whatsapp()); ?>" aria-label="Chat on WhatsApp"><?php yh_handoff_icon('plane'); ?></a>
<?php endif; ?>
<?php wp_footer(); ?>
</body></html>
