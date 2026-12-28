<?php defined('ABSPATH') || exit;
yh_handoff_page_head('Brand Molds', 'Brand Mold Projects', 'Send a drawing, sample or bottle concept with your intended use and quantity. We will review whether it can be developed for your order.');
?>
<section><div class="wrap grid g4"><?php yh_handoff_cards([
    ['gear', 'Tooling requirements', 'Share the required shape, dimensions and closure with your brief.'],
    ['box', 'Brand packaging', 'Discuss the pack format, contents and artwork.'],
    ['shield', 'Market documentation', 'Share the target market and any requested documents.'],
    ['leaf', 'Sustainability', 'Tell us what material or packaging information your project needs.'],
]); ?></div></section>
<section class="alt"><div class="wrap split">
    <?php yh_handoff_photo('scene-custom-colors.webp', 'Color swatches beside coordinated green and cream bottles', 'aspect-ratio:4/5;object-position:right'); ?>
    <div>
        <span class="eyebrow">Development timeline</span><h2>From idea to order</h2>
        <ul class="ticks"><li>Share your project brief and intended use.</li><li>Confirm the bottle, closure and packing requirements.</li><li>Review feasibility, samples and artwork.</li><li>Agree your quotation and schedule before production.</li></ul>
        <?php yh_handoff_link('Discuss My Project', yuhua_editorial_contact('customization'), 'btn purchase-link'); ?>
    </div>
</div></section>
