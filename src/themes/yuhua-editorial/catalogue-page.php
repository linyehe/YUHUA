<?php
/* Template Name: YUHUA Catalogue */
get_header();
$families = yuhua_families();
$products = yuhua_catalogue();
$slug = get_post_field('post_name', get_queried_object_id());
$sku = strtoupper(preg_replace('/^model-/', '', $slug));
$product = $products[$sku] ?? null;
$family_slug = $product['family'] ?? $slug;
$family = $families[$family_slug] ?? null;
$visible_products = $family ? array_filter($products, fn($item) => $item['family'] === $family_slug) : $products;
?>
<main id="main" class="cat-page">
<div class="cat-announcement">Stock orders from one carton <span aria-hidden="true">·</span> Packing & availability confirmed by model</div>
<?php if ($product) :
    $inquiry = "Hello YUHUA, please quote model $sku (" . $product['name'] . "). " . get_permalink(get_queried_object_id());
    if (!$product['image']) $inquiry .= ' Please share a model photo.';
?>
    <nav class="cat-breadcrumb" aria-label="Breadcrumb"><a href="<?php echo esc_url(home_url('/')); ?>">Home</a><span>/</span><a href="<?php echo esc_url(yuhua_catalogue_url()); ?>">Products</a><span>/</span><a href="<?php echo esc_url(yuhua_catalogue_url($family_slug)); ?>"><?php echo esc_html($family['name']); ?></a><span>/</span><span aria-current="page"><?php echo esc_html($sku); ?></span></nav>
    <article class="cat-detail">
        <figure class="cat-detail-figure">
        <?php if ($product['image']) : ?>
            <img src="<?php echo esc_url(yuhua_image_url($sku)); ?>" alt="<?php echo esc_attr(trim($product['data']['image_alt'] ?? '') ?: $product['name'] . ' — model ' . $sku); ?>" fetchpriority="high">
            <figcaption><?php echo ($product['image_kind']??'illustration')==='photo'?'Product photograph. Confirm configuration against your sample.':'Catalogue illustration. Confirm configuration against your sample.'; ?></figcaption>
        <?php else : ?><div class="cat-missing"><strong>3 L</strong><p>Model 3003</p><span>Ask our team for a model photo.</span></div><?php endif; ?>
        </figure>
        <div class="cat-detail-copy" data-cat-reveal>
            <p class="cat-eyebrow"><?php echo esc_html($family['name']); ?> / <?php echo esc_html($sku); ?></p>
            <h1><?php echo esc_html($product['name']); ?></h1>
            <p class="cat-description"><?php echo esc_html($product['description']); ?></p>
            <dl class="cat-specs"><?php foreach ($product['specs'] as $label => $value) : ?><div><dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html($value); ?></dd></div><?php endforeach; ?></dl>
            <a class="cat-button cat-button-dark" href="<?php echo esc_url(yuhua_whatsapp($inquiry)); ?>" target="_blank" rel="noopener noreferrer">Ask about <?php echo esc_html($sku); ?> <span aria-hidden="true">↗</span></a>
            <p class="cat-order-note">Send your quantity and destination. Our team will confirm carton quantities, colors and lead time.</p>
            <?php if(function_exists('yh_inquiry_form')): ?><p><a class="cat-inline-link" href="<?php echo esc_url(add_query_arg('model',$sku,home_url('/contact/'))); ?>">Send an inquiry form ↗</a></p><?php endif; ?>
            <details class="cat-buying-note"><summary>Samples & customization</summary><p>Sample availability is confirmed by model. First-time samples are charged and freight is paid by the buyer. Ask about fixed-spec color changes or screen printing for your selected bottle.</p><a href="<?php echo esc_url(home_url('/customization/')); ?>">Explore customization ↗</a></details>
        </div>
    </article>
<?php else :
    $slides = $family ? array_filter($visible_products, fn($item) => $item['image']) : array_intersect_key($products, array_flip(['439-2', '3101', 'L335']));
    $slides = array_slice($slides, 0, 3, true);
?>
    <section class="cat-hero" aria-labelledby="cat-title">
        <div class="cat-hero-story">
            <img class="cat-story-photo" src="<?php echo esc_url(yuhua_promo_image()); ?>" alt="">
            <div class="cat-story-copy" data-cat-reveal>
                <p class="cat-eyebrow">YUHUA / Wholesale collection</p>
                <h1 id="cat-title"><?php if ($family) : echo esc_html($family['name']); else : ?>Your next<br>collection<br>starts <span class="cat-title-accent">here.<svg viewBox="0 0 220 18" preserveAspectRatio="none" aria-hidden="true"><path d="M2 6Q55 14 110 5T218 7"/><path d="M4 10Q55 17 110 9T215 11"/><path d="M8 14Q55 20 110 13T210 15"/></svg></span><?php endif; ?></h1>
                <p><?php echo esc_html($family['description'] ?? 'Spray bottles and travel sets for packaging importers and wholesalers. Find your shape, color and pack.'); ?></p>
                <a class="cat-button cat-button-light" href="#models">Explore <?php echo $family ? 'models' : 'the collection'; ?> <span aria-hidden="true">↓</span></a>
            </div>
        </div>
        <div class="cat-slideshow" aria-label="Featured products" aria-roledescription="carousel">
            <div class="cat-slides" aria-live="off">
            <?php $index = 0; foreach ($slides as $code => $slide) : ?>
                <a class="cat-slide<?php if ($index === 0) echo ' is-active'; ?>" href="<?php echo esc_url(yuhua_catalogue_url($slide['family'], $code)); ?>" aria-hidden="<?php echo $index === 0 ? 'false' : 'true'; ?>" tabindex="<?php echo $index === 0 ? '0' : '-1'; ?>">
                    <img src="<?php echo esc_url(yuhua_image_url($code)); ?>" alt="<?php echo esc_attr($slide['name']); ?>" <?php echo $index === 0 ? 'fetchpriority="high"' : 'loading="lazy"'; ?>>
                    <span class="cat-slide-caption"><span><small>Model <?php echo esc_html($code); ?></small><strong><?php echo esc_html($slide['name']); ?></strong></span><span aria-hidden="true">↗</span></span>
                </a>
            <?php $index++; endforeach; ?>
            </div>
            <?php if (count($slides) > 1) : ?>
            <div class="cat-slide-controls" hidden>
                <div class="cat-slide-dots" aria-label="Choose featured product"><?php $index=0; foreach ($slides as $code => $slide) : ?><button type="button" aria-label="Show model <?php echo esc_attr($code); ?>" aria-pressed="<?php echo $index===0 ? 'true':'false'; ?>" data-slide="<?php echo $index++; ?>"></button><?php endforeach; ?></div>
                <button type="button" class="cat-autoplay" aria-label="Pause slideshow">Ⅱ</button>
            </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>
<section class="cat-models" id="models" aria-labelledby="models-heading">
    <div class="cat-collection-heading" data-cat-reveal>
        <div><p class="cat-eyebrow"><?php echo $product ? 'Keep exploring' : 'Choose your model'; ?></p><h2 id="models-heading"><?php echo $product ? 'More from this collection.' : 'Made for your next order.'; ?></h2></div>
        <?php if ($family) : ?><a class="cat-inline-link" href="<?php echo esc_url(yuhua_catalogue_url()); ?>">All products ↗</a><?php endif; ?>
    </div>
    <div class="cat-filter-row">
    <?php if (!$family) : ?>
        <div class="cat-filters" aria-label="Filter models by family" hidden>
            <button type="button" data-filter="all" aria-pressed="true">All models</button>
            <button type="button" data-filter="trigger-spray-bottles" aria-pressed="false">Everyday bottles</button>
            <button type="button" data-filter="hand-sprayers" aria-pressed="false">Hand sprayers</button>
            <button type="button" data-filter="travel-bottle-sets" aria-pressed="false">Portable & travel</button>
        </div>
    <?php else : ?><p class="cat-family-label"><?php echo esc_html($family['name']); ?></p><?php endif; ?>
        <div class="cat-carousel-actions" hidden><button type="button" class="cat-previous" aria-label="Previous products">←</button><button type="button" class="cat-next" aria-label="Next products">→</button></div>
    </div>
    <div class="cat-product-rail" tabindex="0" role="region" aria-label="Product models">
        <?php $index=0; foreach ($visible_products as $code => $item) :
            if ($product && (string)$code === $sku) continue; ?>
            <a class="cat-product-card" data-family="<?php echo esc_attr($item['family']); ?>" data-cat-reveal style="--cat-delay:<?php echo ($index++ % 4) * 80; ?>ms" href="<?php echo esc_url(yuhua_catalogue_url($item['family'], $code)); ?>">
                <div class="cat-card-label"><span><?php echo esc_html($families[$item['family']]['name']); ?></span><strong>Model <?php echo esc_html($code); ?></strong></div>
                <div class="cat-card-photo">
                <?php if ($item['image']) : ?><img src="<?php echo esc_url(yuhua_image_url($code)); ?>" alt="<?php echo esc_attr($item['name']); ?>" loading="lazy">
                <?php else : ?><div class="cat-missing"><strong>3 L</strong><span>Photo on request</span></div><?php endif; ?>
                </div>
                <div class="cat-card-caption"><h3><?php echo esc_html($item['name']); ?></h3><p><?php echo esc_html(implode(' · ', $item['specs'])); ?></p><span class="cat-card-cta">View model <span aria-hidden="true">↗</span></span></div>
            </a>
        <?php endforeach; ?>
    </div>
    <?php $model_count = count($visible_products) - ($product ? 1 : 0); ?>
    <div class="cat-rail-footer"><p class="cat-model-count" role="status" aria-live="polite"><?php echo $model_count; ?> <?php echo $model_count === 1 ? 'model' : 'models'; ?></p><progress class="cat-scroll-progress" max="1" value="0" aria-label="Position in product list" hidden></progress><span class="cat-rail-hint">Scroll to explore →</span></div>
</section>
<?php if (!$product && (!$family || $family_slug === 'trigger-spray-bottles')) : ?>
    <section class="cat-applications" id="applications" aria-labelledby="applications-heading">
        <div class="cat-collection-heading">
            <h2 id="applications-heading">Spray Bottle Applications</h2>
            <a class="cat-inline-link" href="<?php echo $family ? '#models' : esc_url(yuhua_catalogue_url('trigger-spray-bottles')); ?>">Explore spray bottles <span aria-hidden="true">↗</span></a>
        </div>
        <div class="cat-application-grid">
            <?php
            $scenes = [
                ['household-cleaning', 'Household Cleaning', 'A clear trigger bottle beside a cloth on a kitchen worktop'],
                ['pet-grooming', 'Pet Grooming Packaging', 'A spray bottle and brush at a pet grooming station'],
                ['auto-detailing', 'Auto Detailing', 'A dark trigger bottle on a detailing trolley next to a car'],
            ];
            foreach ($scenes as [$file, $title, $alt]) : ?>
                <article class="cat-application">
                    <?php yuhua_editorial_image('scene-' . $file . '.webp', $alt); ?>
                    <h3><?php echo esc_html($title); ?></h3>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
<?php if (!$product && $family_slug === 'trigger-spray-bottles') : ?>
    <section class="cat-nozzle-guide" aria-labelledby="nozzle-guide-heading">
        <div>
            <h2 id="nozzle-guide-heading">Choosing a Nozzle</h2>
            <details>
                <summary>Mist or Stream?</summary>
                <p>Tell us which spray pattern your application needs. We can check whether the nozzle on your chosen model switches between mist and stream.</p>
                <?php yuhua_editorial_link('Discuss nozzle options', yuhua_editorial_contact('nozzle'), false); ?>
            </details>
        </div>
        <?php yuhua_editorial_image('scene-garden-nozzle.webp', 'A green spray bottle on a greenhouse bench', '', 'scene-right-half'); ?>
    </section>
<?php endif; ?>
<section class="cat-family-tiles" aria-label="Explore product families">
<?php foreach ($families as $key => $group) : ?>
    <a class="cat-family-tile" data-cat-reveal href="<?php echo esc_url(yuhua_catalogue_url($key)); ?>">
        <img src="<?php echo esc_url(yuhua_image_url($group['cover'])); ?>" alt="" loading="lazy">
        <div class="cat-family-shade"></div><h2><?php echo esc_html($group['name']); ?></h2>
        <span class="cat-family-bottom"><small><?php echo esc_html($group['summary']); ?></small><span class="cat-button cat-button-light">Explore collection ↗</span></span>
    </a>
<?php endforeach; ?>
</section>
</main>
<?php get_footer(); ?>

