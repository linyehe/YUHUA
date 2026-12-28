<?php
defined('ABSPATH') || exit;
$families = yuhua_families();
$products = yuhua_catalogue();
$slug = get_post_field('post_name', get_queried_object_id());
$sku = strtoupper(preg_replace('/^model-/', '', (string) $slug));
$product = $products[$sku] ?? null;
$family_key = $product['family'] ?? (isset($families[$slug]) ? $slug : '');
$family = $families[$family_key] ?? null;
$selected = $family ? array_filter($products, static fn($item) => $item['family'] === $family_key) : $products;
yh_handoff_page_head('Products', $product['name'] ?? $family['name'] ?? 'Products by Application', $product['description'] ?? $family['description'] ?? 'Browse our spray bottles, hand sprayers and portable bottle sets for wholesale.');
if ($product) : ?>
    <section><div class="wrap split">
        <?php if ($product['image']) : ?>
            <img class="handoff-model-image" src="<?php echo esc_url(yuhua_image_url($sku)); ?>" alt="<?php echo esc_attr($product['name']); ?>" fetchpriority="high">
        <?php else : ?><div class="card handoff-missing"><h2><?php echo esc_html($sku); ?></h2><p>Photo on request</p></div><?php endif; ?>
        <div>
            <span class="eyebrow"><?php echo esc_html($sku); ?></span>
            <h2><?php echo esc_html($family['name']); ?></h2>
            <dl class="handoff-specs">
                <?php foreach ($product['specs'] as $name => $value) : ?>
                    <div><dt><?php echo esc_html($name); ?></dt><dd><?php echo esc_html($value); ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <div class="ctas">
                <?php yh_handoff_link('Get a Quote', add_query_arg('model', $sku, yh_handoff_url('contact')) . '#inquiry');
                yh_handoff_link('Chat on WhatsApp', yuhua_whatsapp('Hello YUHUA, please quote model ' . $sku . '. ' . get_permalink()), 'btn line'); ?>
            </div>
        </div>
    </div></section>
<?php endif; ?>
<section<?php if ($product) echo ' class="alt"'; ?>><div class="wrap">
    <?php if ($product) yh_handoff_heading('More from this collection.'); ?>
    <div class="tabs" id="tabs">
        <?php yh_handoff_link('All models', yuhua_catalogue_url(), $family ? '' : 'on');
        foreach ($families as $key => $item) {
            yh_handoff_link($item['name'], yuhua_catalogue_url($key), $key === $family_key ? 'on' : '');
        } ?>
    </div>
    <div class="grid g4" id="plist">
        <?php foreach ($selected as $code => $item) :
            if ($product && (string) $code === $sku) continue; ?>
            <article class="prod">
                <div class="pimg">
                    <?php if ($item['image']) : ?>
                        <img src="<?php echo esc_url(yuhua_image_url($code)); ?>" alt="<?php echo esc_attr($item['name']); ?>" loading="lazy">
                    <?php else : ?><?php yh_handoff_icon('spray'); ?><p>Photo on request</p><?php endif; ?>
                </div>
                <div class="pb">
                    <span class="sku"><?php echo esc_html($code); ?></span>
                    <h4><?php echo esc_html($item['name']); ?></h4>
                    <span class="spec"><?php echo esc_html(implode(' · ', $item['specs'])); ?></span>
                    <?php yh_handoff_link('View model', yuhua_catalogue_url($item['family'], $code), ''); ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</div></section>
<?php if (!$product && (!$family || $family_key === 'trigger-spray-bottles')) : ?>
    <section class="alt" id="applications"><div class="wrap">
        <?php yh_handoff_heading('Spray Bottle Applications'); ?>
        <div class="grid g3">
            <?php foreach ([
                ['scene-household-cleaning.webp', 'Household Cleaning'],
                ['scene-pet-grooming.webp', 'Pet Grooming Packaging'],
                ['scene-auto-detailing.webp', 'Auto Detailing'],
            ] as [$file, $title]) : ?>
                <div class="post"><?php yh_handoff_photo($file, $title); ?><div class="pb"><h4><?php echo esc_html($title); ?></h4></div></div>
            <?php endforeach; ?>
        </div>
        <?php if ($family) : ?>
            <details class="card purchase-link">
                <summary>Mist or Stream?</summary>
                <div class="split purchase-link">
                    <p>Tell us which spray pattern your application needs. We can check whether the nozzle on your chosen model switches between mist and stream.</p>
                    <div class="handoff-scene-crop"><?php yh_handoff_photo('scene-garden-nozzle.webp', 'A green spray bottle on a greenhouse bench'); ?></div>
                </div>
            </details>
        <?php endif; ?>
    </div></section>
<?php endif; ?>
