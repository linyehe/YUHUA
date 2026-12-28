<?php get_header(); ?>
<main id="main" class="article-page content-page">
<?php while (have_posts()) : the_post(); ?>
    <nav class="page-breadcrumb" aria-label="Breadcrumb"><a href="<?php echo esc_url(home_url('/')); ?>">Home</a> / <?php the_title(); ?></nav>
    <article <?php post_class(); ?>>
        <h1><?php the_title(); ?></h1>
        <div class="entry-content"><?php the_content(); ?></div>
    </article>
<?php endwhile; ?>
</main>
<?php get_footer(); ?>
