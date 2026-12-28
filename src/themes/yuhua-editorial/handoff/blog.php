<?php
defined('ABSPATH') || exit;
yh_handoff_page_head('Blog & News', 'YUHUA Blog & News', 'Factory updates and practical purchasing guides for spray bottles and travel sets.');
$journal = new WP_Query(['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 9]);
?>
<section><div class="wrap">
    <?php yh_handoff_heading('Spray Bottle Knowledge'); ?>
    <div class="grid g3">
    <?php while ($journal->have_posts()) : $journal->the_post(); ?>
        <article class="post">
            <?php the_post_thumbnail('medium_large', ['loading' => 'lazy']); ?>
            <div class="pb"><h4><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h4><p><?php echo esc_html(get_the_excerpt()); ?></p></div>
        </article>
    <?php endwhile; wp_reset_postdata(); ?>
    <?php if (!$journal->post_count) : ?>
        <div class="post"><div class="pb"><h4>Our first buying guides are being prepared.</h4><p>Have a sourcing question now? Tell our team what you need to know about the model, samples or packing.</p></div></div>
    <?php endif; ?>
    </div>
</div></section>
<section class="alt"><div class="wrap">
    <?php yh_handoff_heading('From the Workshop'); ?>
    <div class="grid g3">
        <?php foreach ([
            ['production-line', 'Production'],
            ['screen-printing', 'Bottle printing'],
            ['heating-section', 'Heating stage — up close'],
        ] as [$clip, $title]) : ?>
        <article class="post">
            <a href="<?php echo esc_url(yh_handoff_url('factory') . '#' . $clip); ?>">
                <?php yh_handoff_photo($clip . '.jpg', $title); ?><div class="pb"><h4><?php echo esc_html($title); ?></h4></div>
            </a>
        </article>
        <?php endforeach; ?>
    </div>
</div></section>
