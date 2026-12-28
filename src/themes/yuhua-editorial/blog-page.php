<?php
/* Template Name: YUHUA Blog */
get_header();
?>
<main id="main" class="article-page content-page">
<?php while (have_posts()) : the_post(); ?>
    <nav class="page-breadcrumb" aria-label="Breadcrumb"><a href="<?php echo esc_url(home_url('/')); ?>">Home</a> / Blog</nav>
    <h1><?php the_title(); ?></h1>
    <div class="entry-content"><?php the_content(); ?></div>
<?php endwhile;
$guides = new WP_Query([
    'post_type' => 'post',
    'post_status' => 'publish',
    'category_name' => 'buying-guides',
    'posts_per_page' => 9,
    'paged' => max(1, (int) get_query_var('paged'), (int) get_query_var('page')),
]);
if ($guides->have_posts()) :
    while ($guides->have_posts()) : $guides->the_post(); ?>
    <article class="guide-preview">
        <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
        <div class="entry-content"><?php the_excerpt(); ?></div>
        <a class="text-link" href="<?php the_permalink(); ?>">Read guide ↗</a>
    </article>
    <?php endwhile; ?>
    <nav class="guide-pagination" aria-label="Blog pages"><?php echo paginate_links(['total' => $guides->max_num_pages]); ?></nav>
<?php else : ?>
    <p class="blog-empty">Our first buying guides are being prepared. Explore the product catalogue or ask our team a sourcing question.</p>
    <div class="page-actions"><a class="pill" href="<?php echo esc_url(yuhua_catalogue_url()); ?>">Browse products ↗</a><a class="text-link" href="<?php echo esc_url(home_url('/contact/')); ?>">Ask a question</a></div>
<?php endif;
wp_reset_postdata();
?>
</main>
<?php get_footer(); ?>
