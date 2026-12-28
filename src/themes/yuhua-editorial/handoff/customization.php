<?php defined('ABSPATH') || exit;
yh_handoff_page_head('Customization', 'Small-Batch Customization', 'Choose an existing model, then discuss color, artwork and packing. We confirm the available options for your order.');
?>
<section><div class="wrap">
    <?php yh_handoff_heading('Step 1 · Choose the Sprayer Head'); ?>
    <div class="grid g4" id="heads"><?php yh_handoff_cards([
        ['spray', 'Trigger sprayer', 'Explore the trigger bottles in our everyday collection.'],
        ['drop', 'Sprayer or pump', 'Confirm the working components for your chosen model.'],
        ['leaf', 'Hand sprayers', 'Compare 2 L and 3 L hand sprayers.'],
        ['plane', 'Travel bottle sets', 'Confirm the closures and components in each set.'],
    ], 'opt'); ?></div>
</div></section>
<section class="alt"><div class="wrap">
    <?php yh_handoff_heading('Step 2 · Choose the Bottle'); ?>
    <div class="grid g4" id="bottles"><?php yh_handoff_cards([
        ['box', 'Everyday spray bottles', 'Explore the available bottle shapes and finishes.'],
        ['gear', 'Hand sprayers', 'Choose a hand sprayer by capacity.'],
        ['tag', 'Custom colors', 'Share the selected model and a color reference.'],
        ['plane', 'Portable & travel bottles', 'Choose a bottle configuration, blister card or pouch.'],
    ], 'opt'); ?></div>
</div></section>
<section><div class="wrap">
    <?php yh_handoff_heading('Step 3 · Choose the Decoration', 'Send the artwork, print position, quantity and any label requirements.'); ?>
    <div class="grid g3">
        <div class="opt"><div class="swatch sw1">YOUR LOGO</div><h4>Silk Screen Printing</h4><p>Discuss artwork and print placement for your selected model.</p></div>
        <div class="opt"><div class="swatch sw2">Color sample</div><h4>Color</h4><p>Share a color reference and confirm the sample with our team.</p></div>
        <div class="opt"><div class="swatch sw3 handoff-scene-crop"><?php yh_handoff_photo('scene-graduation-marks.webp', 'Spray bottle with mL markings on a cleaning trolley'); ?></div><h4>Labels &amp; markings</h4><p>Confirm label information or discuss placement and readability of volume markings.</p></div>
    </div>
</div></section>
<section class="alt"><div class="wrap">
    <?php yh_handoff_heading('Order Options at a Glance'); ?>
    <div class="tw"><table>
        <thead><tr><th>Option</th><th>MOQ</th><th>Lead time</th><th>What you get</th></tr></thead>
        <tbody>
            <tr><td><b>Ready stock</b></td><td>1 carton</td><td>Confirm by model</td><td>Available models and pack formats</td></tr>
            <tr><td><b>Color customization</b></td><td>Confirm by model</td><td>Confirm with quote</td><td>Color and sample review</td></tr>
            <tr><td><b>Private label</b></td><td>Confirm by model</td><td>Confirm with quote</td><td>Artwork and packing review</td></tr>
        </tbody>
    </table></div>
    <div class="center-action"><?php yh_handoff_link('Start My Custom Order', yuhua_editorial_contact('customization')); ?></div>
</div></section>
