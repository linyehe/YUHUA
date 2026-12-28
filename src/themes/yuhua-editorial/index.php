<?php get_header(); ?>
<main id="main" class="article-page">
<?php if (have_posts()) : while (have_posts()) : the_post(); ?>
<article <?php post_class(); ?>><h1><?php the_title(); ?></h1><div class="entry-content"><?php the_content(); ?></div></article>
<?php endwhile; else : ?><h1>There’s more to come.</h1><p>Explore our bottle sets or talk to YUHUA about your next order.</p><a class="pill" href="<?php echo esc_url(home_url('/')); ?>">Back to home</a><?php endif; ?>
</main>
<?php get_footer(); ?>
