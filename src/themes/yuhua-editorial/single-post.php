<?php
defined('ABSPATH') || exit;
get_header();
?>
<main id="main" class="ed-page ed-article">
<?php while(have_posts()): the_post(); ?>
<header class="ed-wrap ed-article-header" id="top"><a class="text-link" href="<?php echo esc_url(home_url('/blog/')); ?>">← Back to buying guides</a><h1><?php the_title(); ?></h1><time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date('F j, Y')); ?></time><?php if(has_excerpt()): ?><p><?php echo esc_html(get_the_excerpt()); ?></p><?php endif; ?></header>
<?php if(has_post_thumbnail()): ?><figure class="ed-wrap ed-article-cover"><?php the_post_thumbnail('full'); ?></figure><?php endif; ?>
<article class="ed-article-body entry-content"><?php the_content(); wp_link_pages(['before'=>'<nav class="ed-pagination" aria-label="Article pages">','after'=>'</nav>']); ?></article>
<?php endwhile; yuhua_editorial_cta('A question about your order?', 'Tell us the model, quantity, packing and destination you have in mind.'); ?>
</main>
<?php get_footer(); ?>
