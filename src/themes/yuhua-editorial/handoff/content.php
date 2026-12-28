<?php defined('ABSPATH') || exit;
if (is_404()) {
    yh_handoff_page_head('Page not found', 'Page not found');
} else {
    yh_handoff_page_head(is_singular('post') ? 'Blog & News' : get_the_title(), get_the_title());
}
?>
<section><div class="wrap handoff-article">
    <?php if (is_404()) yh_handoff_link('Explore products', yh_handoff_url('products')); else the_content(); ?>
</div></section>
