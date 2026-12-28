<?php
defined('ABSPATH') || exit;
get_header();
$prompts = [
    'factory'=>'Hello YUHUA, I would like to discuss a bottle order and learn more about production and packing.',
    'customization'=>'Hello YUHUA, I would like to discuss color, artwork or packaging for a bottle order.',
    'printing'=>'Hello YUHUA, I would like to discuss bottle screen printing and artwork requirements.',
    'materials'=>'Hello YUHUA, I would like material, component and packaging information for a selected model.',
    'packing'=>'Hello YUHUA, I would like to confirm pack contents, packaging and carton details.',
    'samples'=>'Hello YUHUA, I would like to discuss sample requirements for a bottle or set.',
];
$topic = yuhua_editorial_route()==='contact' ? sanitize_key(wp_unslash($_GET['topic']??'')) : '';
?>
<main id="main" class="ed-page ed-page-<?php echo esc_attr(yuhua_editorial_route()); ?>"<?php if(isset($prompts[$topic])) echo ' data-inquiry-prompt="'.esc_attr($prompts[$topic]).'"'; ?>>
<?php while (have_posts()) : the_post();
    get_template_part('sections/editorial', yuhua_editorial_route());
endwhile; ?>
</main>
<?php get_footer(); ?>
