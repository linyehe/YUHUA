<?php
defined('ABSPATH') || exit;
yh_handoff_page_head('About Us', 'A Spray Packaging Factory', 'YUHUA supplies spray bottles, hand sprayers and portable bottle sets for packaging importers and wholesalers.');
?>
<section><div class="wrap split">
    <div>
        <span class="eyebrow">Our factory</span><h2>From production to packing</h2>
        <p>Take a closer look at the production equipment, bottle printing and packing activity behind our supply.</p>
        <ul class="ticks"><li>Stock orders from one carton</li><li>Screen printing and color options by model</li><li>Middle East export experience</li></ul>
        <?php yh_handoff_link('Explore our factory', yh_handoff_url('factory'), 'btn purchase-link'); ?>
    </div>
    <?php yh_handoff_photo('production-overview.jpg', 'Production equipment on the factory floor'); ?>
</div></section>
<section class="alt"><div class="wrap">
    <?php yh_handoff_heading('How an Order Runs'); ?>
    <div class="grid g3"><?php yh_handoff_cards([
        ['plane', '1. Inquiry & quote', 'Send the model, quantity, packaging and destination.'],
        ['spray', '2. Sample', 'Confirm sample availability and requirements for the selected model.'],
        ['gear', '3. Deposit & production', 'Agree the deposit and lead time before production.'],
        ['shield', '4. Review', 'Confirm products and labels through actual photos and videos.'],
        ['box', '5. Balance & packing', 'Confirm carton details and settle the balance before dispatch.'],
        ['truck', '6. Shipping', 'Agree the destination, forwarder and delivery scope.'],
    ]); ?></div>
</div></section>
<section><div class="wrap"><?php yh_handoff_photos(true); ?></div></section>
