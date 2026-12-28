<?php
/** Shared presentation for the six editorial pages. Business settings stay in the manager plugin. */
defined('ABSPATH') || exit;

function yuhua_editorial_route() {
    foreach (['factory','customization','about-us','contact','sustainability','blog'] as $slug) {
        if (is_page($slug)) return $slug;
    }
    return '';
}

add_filter('template_include', function ($template) {
    return yuhua_editorial_route() ? __DIR__ . '/editorial-page.php' : $template;
}, 30);

add_action('wp_enqueue_scripts', function () {
    if (!yuhua_editorial_route() && !is_singular('post')) return;
    wp_enqueue_style('yuhua-editorial-pages', get_theme_file_uri('/editorial.css'), ['yuhua-editorial'], (string) filemtime(__DIR__ . '/editorial.css'));
    wp_enqueue_script('yuhua-editorial-pages', get_theme_file_uri('/editorial.js'), [], (string) filemtime(__DIR__ . '/editorial.js'), ['strategy'=>'defer','in_footer'=>true]);
});

add_filter('body_class', function ($classes) {
    if (yuhua_editorial_route() || is_singular('post')) $classes[] = 'editorial-layout';
    return $classes;
});

add_filter('pre_get_document_title', function ($title) {
    $titles = ['factory'=>'Our Factory','customization'=>'Customization','about-us'=>'About Us','contact'=>'Contact YUHUA','sustainability'=>'Materials & Sustainability','blog'=>'Blog & Buying Guides'];
    return isset($titles[yuhua_editorial_route()]) ? $titles[yuhua_editorial_route()] . ' | YUHUA' : $title;
}, 30);

function yuhua_editorial_media($file) {
    return get_theme_file_uri('/media/editorial/' . basename($file));
}

function yuhua_editorial_contact($topic='') {
    $url = home_url('/contact/');
    return $topic ? add_query_arg('topic', sanitize_key($topic), $url) . '#inquiry' : $url;
}

function yuhua_editorial_link($label, $url, $primary=true) {
    echo '<a class="' . ($primary ? 'pill' : 'text-link') . '" href="' . esc_url($url) . '">' . esc_html($label) . ' <span aria-hidden="true">↗</span></a>';
}

function yuhua_editorial_image($file, $alt, $caption='', $classes='', $eager=false) {
    $path = __DIR__ . '/media/editorial/' . basename($file);
    $size = is_file($path) ? getimagesize($path) : false;
    echo '<figure class="ed-photo ' . esc_attr($classes) . '"><img src="' . esc_url(yuhua_editorial_media($file)) . '" alt="' . esc_attr($alt) . '"';
    if ($size) echo ' width="' . (int)$size[0] . '" height="' . (int)$size[1] . '"';
    echo $eager ? ' fetchpriority="high" decoding="async">' : ' loading="lazy" decoding="async">';
    if ($caption) echo '<figcaption>' . esc_html($caption) . '</figcaption>';
    echo '</figure>';
}

function yuhua_editorial_hero($line, $emphasis, $intro, $file='', $alt='', $caption='', $primary='Explore products', $url='', $secondary='') {
    ?>
    <section class="ed-hero ed-wrap" id="top" aria-labelledby="ed-heading">
        <div class="ed-hero-copy ed-reveal">
            <h1 id="ed-heading"><?php echo esc_html($line); ?><br><em><?php echo esc_html($emphasis); ?></em></h1>
            <p><?php echo esc_html($intro); ?></p>
            <div class="ed-actions"><?php yuhua_editorial_link($primary, $url ?: yuhua_catalogue_url()); if ($secondary) yuhua_editorial_link($secondary, '#explore', false); ?></div>
        </div>
        <?php if ($file) : ?><div class="ed-hero-media ed-reveal"><?php yuhua_editorial_image($file,$alt,$caption,'',true); ?><svg class="ed-swoop" viewBox="0 0 560 110" aria-hidden="true"><path d="M8 76 C116 18 237 19 275 54 S420 111 553 20"/></svg></div><?php endif; ?>
    </section>
    <?php
}

function yuhua_editorial_video($name, $label, $caption) {
    $id = 'ed-video-' . sanitize_html_class($name);
    ?>
    <figure class="ed-film ed-reveal">
        <div class="ed-video-frame">
            <video class="ed-video" id="<?php echo esc_attr($id); ?>" controls playsinline preload="none" poster="<?php echo esc_url(yuhua_editorial_media($name.'.jpg')); ?>" aria-label="<?php echo esc_attr($label); ?>">
                <source src="<?php echo esc_url(yuhua_editorial_media($name.'.mp4')); ?>" type="video/mp4">
                <track kind="captions" src="<?php echo esc_url(yuhua_editorial_media($name.'.en.vtt')); ?>" srclang="en" label="English">
                Your browser does not support this video. <a href="<?php echo esc_url(yuhua_editorial_media($name.'.mp4')); ?>">Open the video</a>.
            </video>
            <button type="button" class="ed-play" aria-label="<?php echo esc_attr('Play '.$label); ?>" aria-controls="<?php echo esc_attr($id); ?>" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 5 11 7-11 7Z"/></svg><span>Watch the process</span></button>
        </div>
        <figcaption><?php echo esc_html($caption); ?></figcaption>
        <p class="ed-video-error" role="status" hidden>Unable to play this video. <a href="<?php echo esc_url(yuhua_editorial_media($name.'.mp4')); ?>">Open the video file</a>.</p>
    </figure>
    <?php
}

function yuhua_editorial_process($steps, $heading='From a first idea to', $emphasis='an agreed order.') {
    ?>
    <section class="ed-process ed-wrap ed-reveal" aria-labelledby="ed-process-heading">
        <h2 id="ed-process-heading"><?php echo esc_html($heading); ?><br><em><?php echo esc_html($emphasis); ?></em></h2>
        <div class="ed-process-track" aria-hidden="true"><svg viewBox="0 0 1200 100" preserveAspectRatio="none"><path class="ed-track-base" d="M0 65 C120 5 210 15 300 55 S480 95 600 50 S790 10 900 55 S1100 85 1200 30"/><path class="ed-track-progress" pathLength="1" d="M0 65 C120 5 210 15 300 55 S480 95 600 50 S790 10 900 55 S1100 85 1200 30"/></svg></div>
        <ol><?php foreach ($steps as $i=>$step) : ?><li><span class="ed-number"><?php echo esc_html(sprintf('%02d',$i+1)); ?></span><h3><?php echo esc_html($step[0]); ?></h3><p><?php echo esc_html($step[1]); ?></p></li><?php endforeach; ?></ol>
    </section>
    <?php
}

function yuhua_editorial_cta($title, $text, $topic='') {
    ?><aside class="ed-next ed-wrap ed-reveal"><h2><?php echo esc_html($title); ?></h2><div><p><?php echo esc_html($text); ?></p><?php yuhua_editorial_link('Talk to our team', yuhua_editorial_contact($topic)); ?></div></aside><?php
}

// Keep the current editing boundary explicit until the planned resource-slot phase.
add_action('admin_notices', function () {
    $screen = get_current_screen();
    $post = get_post();
    $page_editor = $screen && $screen->base === 'post' && $post && $post->post_type === 'page'
        && in_array($post->post_name, ['factory','customization','about-us','contact','sustainability','blog'], true)
        && current_user_can('edit_post', $post->ID);
    $workbench = sanitize_key($_GET['page'] ?? '') === 'yh-pages' && current_user_can('manage_options');
    if ($page_editor || $workbench) {
        echo '<div class="notice notice-info"><p>六个介绍页面已启用新版前端模板。当前版式文案与展示素材在主题中维护，原 WordPress 正文继续保留，但暂不用于新版展示；后台资源位将在前端确认后接入。联系方式仍从“联系设置”读取，博客仍读取已发布文章。</p></div>';
    }
});
