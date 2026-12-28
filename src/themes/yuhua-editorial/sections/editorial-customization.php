<?php
defined('ABSPATH') || exit;
?>
<section class="ed-wrap ed-wide-scene ed-color-scene" id="top" aria-labelledby="ed-heading">
    <div class="ed-wide-scene-copy">
        <h1 id="ed-heading">Customize<br><em>Your Color</em></h1>
        <p>Start with a bottle model and a color reference. We can discuss bottle and sprayer colors, then confirm your sample requirements.</p>
        <div class="ed-actions">
            <?php yuhua_editorial_link('Discuss Color Options', yuhua_editorial_contact('customization')); ?>
            <?php yuhua_editorial_link('See the options', '#explore', false); ?>
        </div>
    </div>
    <?php yuhua_editorial_image('scene-custom-colors.webp', 'Color swatches beside coordinated green and cream bottles', '', 'ed-wide-scene-image', true); ?>
</section>
<nav class="ed-chapters ed-wrap" aria-label="Customization sections"><a href="#color">Color <span>01</span></a><a href="#artwork">Artwork <span>02</span></a><a href="#packaging">Packaging <span>03</span></a></nav>
<section class="ed-wrap ed-options" id="explore" aria-labelledby="options-heading"><div class="ed-section-head ed-reveal"><h2 id="options-heading">Your model.<br><em>Your requirements.</em></h2><p>Start with the bottle specification. Tell us what you would like to change, and we will check what is available.</p></div><div class="ed-option-row" id="color"><span class="ed-number">01</span><h3>Find your color.</h3><div><p>Share the selected model and a color reference. Availability, order requirements and sample details are confirmed with our team.</p><?php yuhua_editorial_link('Choose a bottle model',yuhua_catalogue_url(),false); ?></div></div><div class="ed-option-row"><span class="ed-number">02</span><h3>Prepare your artwork.</h3><p>Send the artwork, print position, quantity and any label requirements. Printing suitability is checked for your selected bottle.</p></div><div class="ed-option-row"><span class="ed-number">03</span><h3>Define the pack.</h3><p>Confirm single bottles or sets, the components in each pack, and the packaging format you need.</p></div></section>
<section class="ed-band ed-dark" id="artwork" aria-labelledby="artwork-heading"><div class="ed-wrap ed-split ed-split-reverse">
    <?php yuhua_editorial_video('screen-printing','bottle screen printing','Bottle screen printing · Actual factory footage'); ?>
    <div class="ed-section-copy ed-reveal"><span class="ed-number">FROM ARTWORK TO BOTTLE</span><h2 id="artwork-heading">Your artwork,<br><em>on the bottle.</em></h2><p>See bottle screen printing on the production floor. Share your selected model and artwork to discuss print placement and sample requirements.</p><ul class="ed-simple-list"><li>Selected model and quantity</li><li>Artwork and print position</li><li>Sample or approval requirements</li></ul><?php yuhua_editorial_link('Discuss printing',yuhua_editorial_contact('printing')); ?></div>
</div></section>
<section class="ed-wrap ed-graduation ed-reveal" id="graduation-marks" aria-labelledby="graduation-heading">
    <div class="ed-section-copy">
        <h2 id="graduation-heading">Graduation Marks</h2>
        <p>For a bottle with volume markings, send the model and tell us the scale range, units and placement you need. We can then discuss readability and printing options for that bottle.</p>
        <?php yuhua_editorial_link('Discuss printing', yuhua_editorial_contact('printing'), false); ?>
    </div>
    <?php yuhua_editorial_image('scene-graduation-marks.webp', 'Spray bottle with mL markings on a cleaning trolley', '', 'scene-right-half'); ?>
</section>
<section class="ed-wrap ed-pack-options" id="packaging" aria-labelledby="packaging-heading">
    <div class="ed-wide-scene ed-packing-scene ed-reveal">
        <div class="ed-wide-scene-copy">
            <h2 id="packaging-heading">Packing for<br><em>Wholesale Orders</em></h2>
            <p>Tell us how you want the single bottles or sets packed. We confirm the set contents, packing method and quantity per carton for your selected model.</p>
            <div class="ed-actions"><?php yuhua_editorial_link('Discuss Packing Options', yuhua_editorial_contact('packaging'), false); ?></div>
        </div>
        <?php yuhua_editorial_image('scene-wholesale-packing.webp', 'Spray bottles in a divided carton beside zip pouches of travel bottles', '', 'ed-wide-scene-image'); ?>
    </div>
    <div class="ed-packing-reference ed-reveal">
        <?php yuhua_editorial_image('packing-team.jpg', 'Bottle bodies being arranged and bagged in the factory', 'Actual sorting and packing activity'); ?>
    </div>
</section>
<?php yuhua_editorial_process([
    ['Choose a model','Start with the bottle or set you need.'],
    ['Share the details','Send your quantity, artwork, packing and destination.'],
    ['Review the sample','Confirm the sample or artwork approval requirements.'],
    ['Agree the order','Confirm the quotation, specifications and lead time.'],
]); ?>
<section class="ed-wrap ed-faq ed-reveal" aria-labelledby="custom-faq"><h2 id="custom-faq">Before we <em>begin.</em></h2><div><details><summary>What should I send for a quotation?<span aria-hidden="true">+</span></summary><p>Send the model or a reference, quantity and unit, color or artwork requirements, packaging and destination.</p></details><details><summary>Are minimum quantities and lead times fixed?<span aria-hidden="true">+</span></summary><p>Minimum quantities, sample costs and production lead times depend on the selected model and requirements. Confirm these with our team for your order.</p></details></div></section>
<?php yuhua_editorial_cta('Have a project in mind?', 'Tell us what you are planning. Start with a model, a quantity or a reference.', 'customization'); ?>
