<?php defined('ABSPATH') || exit;
yh_handoff_page_head('Contact', 'Get a Quote', 'Tell us the model, quantity, packaging requirements and destination.');
?>
<section id="inquiry"><div class="wrap split" style="align-items:start">
    <div class="handoff-inquiry">
        <?php if (shortcode_exists('yuhua_inquiry')) echo do_shortcode('[yuhua_inquiry]'); ?>
    </div>
    <div class="card">
        <h3>Factory contact</h3>
        <?php if (function_exists('yh_setting') && is_email(yh_setting('email'))) : ?>
            <p><?php yh_handoff_link(yh_setting('email'), 'mailto:' . yh_setting('email'), ''); ?></p>
        <?php endif; ?>
        <p><?php echo esc_html(yuhua_home_text('support', 'English support')); ?></p>
        <ul class="ticks"><li>Selected model and quantity</li><li>Printing or packing requirements</li><li>Destination country and city</li></ul>
        <?php yh_handoff_link('Chat on WhatsApp', yuhua_whatsapp(), 'btn purchase-link'); ?>
    </div>
</div></section>
