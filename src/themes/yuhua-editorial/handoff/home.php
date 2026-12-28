<?php
defined('ABSPATH') || exit;
$slides = [
    ['Spray Bottle Manufacturing', 'Built Around', 'Your Market', 'Source trigger bottles, hand sprayers and portable bottle sets for wholesale. Compare ready stock and customization options, and share your requirements for a quote.', 'heating-section.jpg', 'Workshop footage', 'factory'],
    ['Spray Bottles', 'and', 'Travel Sets', 'Browse spray bottles and portable bottle sets. Choose a model, then confirm its components and packing.', 'scene-range-overview.webp', 'Product range', 'products'],
    ['Customize Color', 'and', 'Packaging', 'Start with an existing model and a reference color. Discuss screen printing, samples and packing for your order.', 'scene-custom-colors.webp', 'Color and packaging', 'customization'],
];
?>
<section class="hero" aria-label="YUHUA products and supply" aria-roledescription="carousel" tabindex="0"
         style="--workshop-image:url('<?php echo esc_url(yuhua_editorial_media('production-overview.jpg')); ?>')">
    <div class="handoff-track">
        <?php foreach ($slides as $index => [$title, $line, $accent, $copy, $image, $tag, $key]) :
            $heading = $index === 0 ? 'h1' : 'h2'; ?>
            <div class="handoff-slide" role="group" aria-roledescription="slide" id="handoff-slide-<?php echo (int) $index; ?>"<?php if ($index) echo ' inert aria-hidden="true"'; ?>>
                <div class="wrap">
                    <div>
                        <span class="eyebrow" style="color:#ffb27a">Spray bottles &amp; packaging supplier</span>
                        <<?php echo $heading; ?>><?php echo esc_html($title); ?><br><?php echo esc_html($line); ?> <em><?php echo esc_html($accent); ?></em></<?php echo $heading; ?>>
                        <p class="lead"><?php echo esc_html($copy); ?></p>
                        <div class="ctas">
                            <?php yh_handoff_link('Get a Quote', yh_handoff_url('contact'));
                            yh_handoff_link(['Browse Ready Stock', 'Explore products', 'See Custom Options'][$index], yh_handoff_url($index === 2 ? $key : 'products'), 'btn ghost'); ?>
                        </div>
                        <div class="chips"><span>Stock orders from one carton</span><span>Screen print</span><span>Samples by model</span><span>Middle East export experience</span></div>
                    </div>
                    <div class="phone">
                        <?php if (!$index) : ?>
                            <video muted loop playsinline controls preload="metadata" poster="<?php echo esc_url(yuhua_editorial_media($image)); ?>">
                                <source src="<?php echo esc_url(yuhua_editorial_media('heating-section.mp4')); ?>" type="video/mp4">
                                <track kind="captions" src="<?php echo esc_url(yuhua_editorial_media('heating-section.en.vtt')); ?>" srclang="en" label="English">
                            </video>
                        <?php else : ?>
                            <?php yh_handoff_photo($image, $tag); ?>
                        <?php endif; ?>
                        <span class="tag"><span aria-hidden="true">● </span><?php echo esc_html($tag); ?></span>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="handoff-carousel-controls" hidden>
        <button type="button" data-carousel-step="-1" aria-label="Previous banner">‹</button>
        <?php foreach ($slides as $index => $slide) : ?>
            <button type="button" data-carousel-index="<?php echo (int) $index; ?>" aria-controls="handoff-slide-<?php echo (int) $index; ?>" aria-label="<?php echo esc_attr($slide[5]); ?>"<?php if (!$index) echo ' aria-current="true"'; ?>><span></span></button>
        <?php endforeach; ?>
        <button type="button" data-carousel-step="1" aria-label="Next banner">›</button>
    </div>
</section>
<div class="pain"><div class="wrap"><div class="grid">
    <?php foreach ([
        ['drop', 'Spray performance', 'Confirm the spray pattern and test your sample.'],
        ['box', 'Order size', 'Stock orders from one carton'],
        ['tag', 'Your branding', 'Discuss color, screen printing and labels.'],
        ['truck', 'Delivery planning', 'Confirm timing for your model and destination.'],
    ] as [$icon, $title, $description]) : ?>
        <div class="pi"><div class="ic"><?php yh_handoff_icon($icon); ?></div><div><h4><?php echo esc_html($title); ?></h4><p><?php echo esc_html($description); ?></p></div></div>
    <?php endforeach; ?>
</div></div></div>
<section><div class="wrap">
    <?php yh_handoff_heading('Find the Right Spray Packaging for Your Application', 'Browse our three product families and choose a model for your order.'); ?>
    <div class="grid g4" id="homecats">
        <?php foreach (yuhua_families() as $slug => $family) : ?>
            <a class="cat" href="<?php echo esc_url(yuhua_catalogue_url($slug)); ?>">
                <img src="<?php echo esc_url(yuhua_image_url($family['cover'])); ?>" alt="" loading="lazy">
                <h3><?php echo esc_html($family['name']); ?></h3><p><?php echo esc_html($family['summary']); ?></p>
            </a>
        <?php endforeach; ?>
        <a class="cat noimg" href="<?php echo esc_url(yh_handoff_url('contact')); ?>" style="background:var(--or)">
            <span class="big"><?php yh_handoff_icon('tag'); ?></span><h3>Need a different model?</h3><p>Send a drawing or sample reference to discuss your project.</p>
        </a>
    </div>
</div></section>
<?php
$factory_settings = array_merge(yh_defaults(), (array)get_option('yh_settings', []));
if ($factory_settings['factory_visible']) :
    $counts = ['{families}'=>count(yuhua_families()), '{models}'=>count(yuhua_catalogue())];
    $cards = [];
    foreach (range(1,8) as $i) {
        $prefix = "stat_{$i}_";
        $value = trim($factory_settings[$prefix.'value']);
        $label = trim($factory_settings[$prefix.'label']);
        if ($value !== '' && $label !== '') {
            $cards[] = [(int)$factory_settings[$prefix.'order'], $counts[$value] ?? $value, $label];
        }
    }
    usort($cards, static fn($a,$b) => $a[0] <=> $b[0]);
    $factory_link = $factory_settings['factory_link'];
    if ($factory_link === '/factory/') $factory_link = yh_handoff_url('factory');
?>
<section class="alt"><div class="wrap">
    <?php yh_handoff_heading($factory_settings['factory_title'], $factory_settings['factory_intro']); ?>
    <?php if ($cards) : ?>
    <div class="grid g<?php echo min(4,count($cards)); ?>">
        <?php foreach ($cards as [, $value, $label]) : ?>
            <div class="card stat" style="min-width:0;overflow-wrap:anywhere"><b><?php echo esc_html((string) $value); ?></b><span><?php echo esc_html($label); ?></span></div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if ($factory_link) : ?><a href="<?php echo esc_url($factory_link); ?>" aria-label="Explore our factory"><?php endif; ?>
    <div class="photos">
        <?php foreach ([1=>'production-overview.jpg',2=>'packing-team.jpg',3=>'production-detail.jpg'] as $i=>$file) {
            $src = wp_get_attachment_image_url((int)$factory_settings["factory_{$i}_image"], 'large');
            if (!$src) $src = yuhua_editorial_media($file);
            echo '<img src="'.esc_url($src).'" alt="'.esc_attr($factory_settings["factory_{$i}_alt"]).'" loading="lazy">';
        } ?>
    </div>
    <?php if ($factory_link) : ?></a><?php endif; ?>
</div></section>
<?php endif; ?>
<section><div class="wrap split">
    <?php yh_handoff_photo('scene-wholesale-packing.webp', 'Spray bottles in a divided carton beside zip pouches of travel bottles', 'aspect-ratio:4/5;object-position:right'); ?>
    <div>
        <span class="eyebrow">Two ways to buy</span>
        <h2 style="font-size:clamp(26px,3vw,34px)">Test with ready stock. Scale with your own brand.</h2>
        <div class="grid g2" style="margin-top:24px">
            <div class="card"><h3>Ready to Ship</h3><p>Stock orders start from one carton. Confirm availability and quantities for the selected model.</p></div>
            <div class="card"><h3>Private Label</h3><p>Discuss color and screen printing for an existing model. Order requirements are confirmed with your quote.</p></div>
        </div>
        <ul class="ticks"><li>Color changes for selected fixed specifications</li><li>Screen printing and artwork review</li><li>Packing format and carton details confirmed by model</li></ul>
        <?php yh_handoff_link('See Custom Options', yh_handoff_url('customization'), 'btn purchase-link'); ?>
    </div>
</div></section>
<section class="alt"><div class="wrap">
    <?php yh_handoff_heading('Private Label Process', 'Confirm the model, sample and packing before production.'); ?>
    <div class="grid g4" id="steps">
        <?php foreach ([
            ['Choose a model', 'Start with the bottle or set you need.'],
            ['Review the sample', 'Confirm the sample or artwork approval requirements.'],
            ['Agree the order', 'Confirm the quotation, specifications and lead time.'],
            ['Review before release', 'Confirm products and labels through actual photos and videos.'],
        ] as $index => [$title, $description]) : ?>
        <div class="step"><span class="n"><?php echo esc_html(sprintf('%02d', $index + 1)); ?></span><h3><?php echo esc_html($title); ?></h3><p><?php echo esc_html($description); ?></p></div>
        <?php endforeach; ?>
    </div>
</div></section>
<section><div class="wrap">
    <?php yh_handoff_heading('Materials and Documentation', 'Share your destination, selected model and intended use with our team.'); ?>
    <div class="tw"><table>
        <thead><tr><th>What to confirm</th><th>Details to share</th><th>When to discuss</th></tr></thead>
        <tbody>
            <tr><td><b>Bottle and components</b></td><td>Model, intended use and filling requirements</td><td>During model selection</td></tr>
            <tr><td><b>Labels and packing</b></td><td>Artwork, pack contents and carton requirements</td><td>Before sample approval</td></tr>
            <tr><td><b>Destination documents</b></td><td>Target market and documents requested by the buyer</td><td>Before the order is agreed</td></tr>
        </tbody>
    </table></div>
    <p class="note"><?php yh_handoff_link('Materials & Sustainability', yh_handoff_url('sustainability'), ''); ?></p>
</div></section>
<section class="alt"><div class="wrap">
    <?php yh_handoff_heading('Buyer FAQ'); ?>
    <div class="faq" id="faq">
        <?php foreach ([
            ['What is the MOQ?', 'Stock orders start from one carton. Custom quantities depend on the selected model and requirements.'],
            ['How long does production take?', 'Production and transit estimates are confirmed for each order.'],
            ['Can you change colors and print our logo?', 'Ask about color changes and screen printing for the selected fixed-spec model.'],
            ['What documents are available?', 'Tell us which materials or documents your purchasing process requires so we can check availability.'],
            ['How do I get pricing?', 'Send the model or a reference, quantity and unit, color or artwork requirements, packaging and destination.'],
            ['How is shipping arranged?', 'Agree the destination, forwarder and delivery scope.'],
            ['Can I get samples first?', 'Sample availability is confirmed by model. First-time samples are charged and freight is paid by the buyer.'],
            ['What are the payment terms?', 'Confirm the deposit and balance terms with your quotation.'],
        ] as [$question, $answer]) : ?>
            <div><h4><?php echo esc_html($question); ?></h4><p><?php echo esc_html($answer); ?></p></div>
        <?php endforeach; ?>
    </div>
</div></section>
<section><div class="wrap"><div class="ctab">
    <div><h3>Send us the model and your target market</h3><p>Share the model, quantity, packaging requirements and destination. Our team will confirm the next steps.</p></div>
    <?php yh_handoff_link('Request Quote & Samples', yh_handoff_url('contact')); ?>
</div></div></section>
