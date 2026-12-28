<?php
defined('ABSPATH') || exit;
yuhua_editorial_hero('A closer look at', 'production.', 'Step onto the factory floor. See the equipment, bottle printing and packing activity behind your next order.', 'production-floor.jpg', 'Bottle production equipment on the factory floor', 'Production floor · Actual factory photograph', 'Discuss your order', yuhua_editorial_contact('factory'), 'Explore the factory');
?>
<nav class="ed-chapters ed-wrap" aria-label="Factory sections"><a href="#production">Production <span>01</span></a><a href="#printing">Bottle printing <span>02</span></a><a href="#packing">Packing <span>03</span></a></nav>
<section class="ed-band ed-dark" id="explore" aria-labelledby="production-heading">
    <div class="ed-wrap ed-split" id="production">
        <div class="ed-section-copy ed-reveal"><span class="ed-number">01 / ON THE FLOOR</span><h2 id="production-heading">Production,<br><em>in motion.</em></h2><p>A closer look at moving carriers and operating equipment on the bottle production line.</p><p>For your selected model, we confirm the bottle, components and pack configuration with you.</p><?php yuhua_editorial_link('Explore bottle models',yuhua_catalogue_url(),false); ?></div>
        <?php yuhua_editorial_video('production-line','bottle production in motion','Bottle production in motion · Actual factory footage'); ?>
    </div>
</section>
<section class="ed-wrap ed-equipment ed-reveal" aria-labelledby="equipment-heading">
    <div class="ed-section-head"><h2 id="equipment-heading">The details<br><em>behind the bottle.</em></h2><p>Equipment and working areas, seen up close. Ask our team about the process for the bottle you choose.</p></div>
    <div class="ed-equipment-grid"><?php yuhua_editorial_image('production-overview.jpg','A full view of bottle production equipment','Production equipment · Actual factory photograph','ed-equipment-wide'); ?><?php yuhua_editorial_image('production-detail.jpg','Transparent parts positioned at a production station','A closer view of the equipment','ed-equipment-detail'); ?></div>
</section>
<section class="ed-band ed-lavender" id="printing" aria-labelledby="printing-heading"><div class="ed-wrap ed-two-films">
    <div class="ed-section-copy ed-reveal"><span class="ed-number">02 / PROCESS DETAILS</span><h2 id="printing-heading">Small details.<br><em>A closer view.</em></h2><p>See bottle screen printing and an inside view of the heating section. These clips show separate working areas.</p><?php yuhua_editorial_link('Discuss printing options',home_url('/customization/'),false); ?></div>
    <div class="ed-film-pair"><div><?php yuhua_editorial_video('screen-printing','bottle screen printing','Bottle screen printing'); ?><p class="ed-small">Artwork being printed on bottle bodies.</p></div><div><?php yuhua_editorial_video('heating-section','the heating section','Heating stage — up close'); ?><p class="ed-small">Transparent parts moving through the heating section.</p></div></div>
</div></section>
<section class="ed-wrap ed-packing" id="packing" aria-labelledby="packing-heading"><div class="ed-section-head ed-reveal"><div><span class="ed-number">03 / PREPARING THE ORDER</span><h2 id="packing-heading">Packed for<br><em>the next stage.</em></h2></div><p>Pack contents, carton quantities and dispatch arrangements are confirmed for each order. Actual photos and videos help you review products and labels before release.</p></div><div class="ed-packing-grid"><?php yuhua_editorial_image('packing-equipment.jpg','Packaging equipment in the factory','Packaging equipment · Actual factory photograph','ed-reveal'); ?><?php yuhua_editorial_image('packing-team.jpg','Workers arranging and bagging bottle bodies','Sorting and bagging · Actual factory photograph','ed-reveal'); ?></div></section>
<?php yuhua_editorial_cta('Let’s talk about your order.', 'Share the model, quantity, packaging requirements and destination. Our team will confirm the next steps.', 'factory'); ?>
