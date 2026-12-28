<?php
defined('ABSPATH') || exit;
yh_handoff_page_head('Factory', 'A Closer Look at Production', 'See the equipment, bottle printing and packing activity behind your next order.');
?>
<section><div class="wrap"><div class="grid g3">
    <?php foreach ([
        ['production-line', 'Production'],
        ['screen-printing', 'Bottle printing'],
        ['heating-section', 'Heating stage — up close'],
    ] as [$clip, $title]) : ?>
        <article class="post workshop-card" id="<?php echo esc_attr($clip); ?>">
            <video controls playsinline preload="none" poster="<?php echo esc_url(yuhua_editorial_media($clip . '.jpg')); ?>" aria-label="<?php echo esc_attr($title); ?>">
                <source src="<?php echo esc_url(yuhua_editorial_media($clip . '.mp4')); ?>" type="video/mp4">
                <track kind="captions" src="<?php echo esc_url(yuhua_editorial_media($clip . '.en.vtt')); ?>" srclang="en" label="English">
            </video>
            <div class="pb"><h4><?php echo esc_html($title); ?></h4><p>Actual factory footage</p></div>
        </article>
    <?php endforeach; ?>
</div><?php yh_handoff_photos(true); ?></div></section>
