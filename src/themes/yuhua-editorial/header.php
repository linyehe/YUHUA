<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header">
    <a class="wordmark" href="<?php echo esc_url(home_url('/')); ?>" aria-label="YUHUA homepage"><?php echo yuhua_mark(); ?></a>
    <nav class="desktop-nav" aria-label="Main navigation">
        <?php yuhua_header_links(); ?>
    </nav>
    <div class="header-actions"><?php if (function_exists('yh_language_switcher')) yh_language_switcher(); ?><a class="pill" href="<?php echo esc_url(yuhua_whatsapp()); ?>" target="_blank" rel="noopener noreferrer">Let’s talk <span aria-hidden="true">↗</span></a><button class="menu-toggle" aria-label="Open navigation" aria-expanded="false" aria-controls="mobile-menu"><span></span><span></span></button></div>
    <nav class="mobile-menu" id="mobile-menu" aria-label="Mobile navigation" hidden>
        <?php yuhua_header_links(true); ?>
    </nav>
</header>
