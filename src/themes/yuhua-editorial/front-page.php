<?php get_header(); ?>
<noscript><style>.gallery-space{display:none}.gallery-scene{height:100vh}.gallery-finale{opacity:1;pointer-events:auto}.process-draw{stroke-dashoffset:0!important}.menu-toggle{display:none}</style></noscript>
<div class="page-loader" aria-hidden="true"><svg viewBox="0 0 100 100" preserveAspectRatio="none"><path d="M0,0 H100 V100 Q50,100 0,100 Z"/></svg></div>
<main id="main">
    <?php
    $banner_slides = [
        ['products', 'Everyday spray bottles', 'Color for', 'every day.', 'Discover YUHUA trigger bottles in distinctive shapes and colors. Explore models and discuss your wholesale order.', 'Explore spray bottles', yuhua_catalogue_url('trigger-spray-bottles'), 'Pastel YUHUA trigger bottle campaign scene', 'mint'],
        ['range', 'Spray Bottles & Travel Sets', 'Spray Bottles', '& Travel Sets', 'Browse trigger bottles and portable sets for wholesale. Choose a model, then confirm its components and packing.', 'Explore products', yuhua_catalogue_url(), 'A row of teal spray bottles beside a tray of travel containers', 'range', ['scene-range-overview.webp', 1942, 809]],
        ['sustainability', 'Materials and packing', 'Consider the', 'details.', 'Discuss bottle components, material information and packing choices for your selected model and market.', 'Materials & packing', home_url('/sustainability/'), 'Travel bottle components and paper packaging campaign scene', 'sage'],
        ['middle-east', 'Middle East supply', 'Your next order.', 'The Middle East.', 'Talk to our team about products, packing, carton quantities and delivery arrangements for your destination.', 'Discuss your shipment', yuhua_editorial_contact('shipping'), 'Travel bottles and shipping cartons in a Gulf port concept scene', 'sand'],
        ['machinery', 'Production equipment', 'Behind every', 'bottle.', 'Explore bottle production, printing and packing through our factory footage and production stories.', 'Explore our factory', home_url('/factory/'), 'Campaign visualization inspired by YUHUA bottle production equipment', 'blue'],
        ['travel', 'Travel bottle sets', 'Small bottles.', 'Ready to travel.', 'Explore portable bottle sets and pouches. Confirm the components and pack format for your next order.', 'Explore travel sets', yuhua_catalogue_url('travel-bottle-sets'), 'Pink YUHUA travel pouch and bottle set campaign scene', 'pink'],
        ['hand-sprayers', 'Hand sprayers', 'A practical', 'handful.', 'Discover YUHUA hand sprayers. Compare models and confirm capacity, color and packing with our team.', 'Explore hand sprayers', yuhua_catalogue_url('hand-sprayers'), 'Amber and green YUHUA hand sprayers in a dark studio campaign scene', 'dark'],
    ];
    ?>
    <section class="home-carousel" id="top" aria-label="YUHUA products and supply" aria-roledescription="carousel" tabindex="0">
        <div class="banner-track">
            <?php foreach ($banner_slides as $index => $slide) :
                [$image, $width, $height] = $slide[9] ?? ['banner-' . $slide[0] . '-v2.png', 2172, 724]; ?>
            <article class="banner-slide banner-<?php echo esc_attr($slide[8]); ?>" id="banner-slide-<?php echo (int)$index; ?>" role="group" aria-roledescription="slide" aria-label="<?php echo esc_attr(($index + 1) . ' of ' . count($banner_slides) . ' · ' . $slide[1]); ?>">
                <div class="banner-image"><img src="<?php echo esc_url(yuhua_editorial_media($image)); ?>" alt="<?php echo esc_attr($slide[7]); ?>" width="<?php echo (int)$width; ?>" height="<?php echo (int)$height; ?>" <?php echo $index === 0 ? 'fetchpriority="high"' : 'loading="lazy"'; ?> draggable="false"></div>
                <div class="banner-copy">
                    <?php $heading_tag = $index === 0 ? 'h1' : 'h2'; ?>
                    <<?php echo $heading_tag; ?> class="banner-heading"><?php echo esc_html($slide[2]); ?><br><em><?php echo esc_html($slide[3]); ?></em></<?php echo $heading_tag; ?>>
                    <p><?php echo esc_html($slide[4]); ?></p>
                    <div class="banner-actions"><a class="pill" href="<?php echo esc_url($slide[6]); ?>"><?php echo esc_html($slide[5]); ?> <span aria-hidden="true">↗</span></a><?php if ($index === 0) : ?><a class="banner-text-link" href="#products">All products <span aria-hidden="true">↓</span></a><?php endif; ?></div>
                </div>
                <?php if ($slide[0] === 'machinery') : ?><a class="factory-watch" href="<?php echo esc_url(yuhua_editorial_media('production-line.mp4')); ?>" data-production-open aria-haspopup="dialog" aria-controls="production-dialog"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 5 11 7-11 7Z"/></svg>Watch production · 13 sec</a><?php endif; ?>
            </article>
            <?php endforeach; ?>
        </div>
        <div class="banner-controls" hidden>
            <button type="button" class="banner-arrow" data-banner-prev aria-label="Previous banner"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 6-6 6 6 6"/></svg></button>
            <div class="banner-dots" role="group" aria-label="Choose banner"><?php foreach ($banner_slides as $index => $slide) : ?><button type="button" data-banner-index="<?php echo (int)$index; ?>" aria-label="<?php echo esc_attr($slide[1]); ?>" aria-controls="banner-slide-<?php echo (int)$index; ?>" <?php if ($index === 0) echo 'aria-current="true"'; ?>><span></span></button><?php endforeach; ?></div>
            <button type="button" class="banner-arrow" data-banner-next aria-label="Next banner"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m10 6 6 6-6 6"/></svg></button>
        </div>
        <p class="screen-reader-text banner-status" role="status" aria-live="polite" aria-atomic="true"></p>
    </section>
    <dialog class="production-dialog" id="production-dialog" aria-labelledby="production-dialog-title" data-lenis-prevent>
        <div class="production-dialog-heading"><h2 id="production-dialog-title">Inside the factory</h2><form method="dialog"><button type="submit" aria-label="Close production video">Close <span aria-hidden="true">×</span></button></form></div>
        <video controls playsinline preload="none" poster="<?php echo esc_url(yuhua_editorial_media('production-line.jpg')); ?>" aria-label="YUHUA bottle production line">
            <source src="<?php echo esc_url(yuhua_editorial_media('production-line.mp4')); ?>" type="video/mp4">
            <track kind="captions" src="<?php echo esc_url(yuhua_editorial_media('production-line.en.vtt')); ?>" srclang="en" label="English">
        </video>
        <p class="production-error" role="status" hidden>Unable to play this video. <a href="<?php echo esc_url(yuhua_editorial_media('production-line.mp4')); ?>">Open video file</a>.</p>
    </dialog>
    <section class="hero" id="collection-intro" aria-labelledby="hero-heading">
        <div class="hero-stage"><div class="hero-frame">
            <div class="card-track" aria-hidden="true"><svg class="track-geometry" viewBox="0 0 1440 785"><path id="hero-track"/></svg></div>
            <img class="hero-bust" src="<?php echo esc_url(yuhua_reference('bust')); ?>" alt="YUHUA hand sprayer, trigger spray bottle and travel pouch collection" width="957" height="1082" fetchpriority="high">
            <div class="hero-text">
                <p class="eyebrow hero-eyebrow"><?php echo esc_html(yuhua_home_text('hero_eyebrow','YUHUA / SPRAY BOTTLE FACTORY')); ?></p>
                <h2 id="hero-heading"><span class="line"><span><?php echo esc_html(yuhua_home_text('hero_line1','Bottle sets for')); ?></span></span><span class="line"><span><?php echo esc_html(yuhua_home_text('hero_line2','your next')); ?> <em><?php echo esc_html(yuhua_home_text('hero_em','order.')); ?></em></span></span></h2>
                <p class="hero-copy"><?php echo esc_html(yuhua_home_text('hero_copy','Spray bottle sets for packaging importers and wholesalers. Stock orders from one carton.')); ?></p>
                <a class="pill hero-cta" href="<?php echo esc_url(yuhua_whatsapp()); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html(yuhua_home_text('hero_cta','Get in touch')); ?> <span aria-hidden="true">↗</span></a>
            </div>
            <div class="rotating-badge" aria-hidden="true"><svg viewBox="0 0 142 142"><defs><path id="badge-circle" d="M71,17 a54,54 0 1,1 -0.01,0"/></defs><text><textPath href="#badge-circle" textLength="335" lengthAdjust="spacing">YUHUA · MADE FOR YOUR NEXT ORDER · </textPath></text></svg><?php echo yuhua_mark(); ?></div>
            <span class="hero-scroll">SCROLL TO EXPLORE <span aria-hidden="true">↓</span></span>
            <span class="reference-note">Product illustrations · Confirm against sample</span>
        </div></div>
    </section>

    <nav class="collection-links" aria-label="Product families">
        <a href="<?php echo esc_url(yuhua_catalogue_url('trigger-spray-bottles')); ?>">Everyday spray bottles <span>500 mL · 5 models ↗</span></a>
        <a href="<?php echo esc_url(yuhua_catalogue_url('hand-sprayers')); ?>">Hand sprayers <span>2 L and 3 L ↗</span></a>
        <a href="<?php echo esc_url(yuhua_catalogue_url('travel-bottle-sets')); ?>">Portable & travel bottles <span>Cards and pouches ↗</span></a>
    </nav>
    <section class="supply-scene" id="supply" aria-labelledby="supply-heading">
        <div class="supply-stage">
            <div class="scene-heading"><span class="eyebrow">A SUPPLY PARTNER, FROM THE FIRST CARTON</span><h2 class="screen-reader-text" id="supply-heading">Supply options from YUHUA</h2></div>
            <p class="supply-sentence" aria-hidden="true">from a first sample to your next <em>shipment</em> · from a first sample to your next <em>shipment</em></p>
            <div class="box-perspective"><div class="supply-box">
            <?php $facts = [
                ['Stock supply', '1 carton', 'Carton quantities vary by model and pack size.', '0% 0%', 'blue-face'],
                ['Fixed specifications', 'Your color', 'Color changes, subject to order requirements.', '100% 0%', 'peri-face'],
                ['Decoration option', 'Screen print', 'Share your requirements for confirmation.', '0% 100%', 'ink-face'],
                ['Export experience', 'Middle East', 'Let’s discuss your destination and quantity.', '100% 100%', 'pale-face'],
            ]; foreach ($facts as $i => $fact) : ?>
                <div class="supply-face <?php echo esc_attr($fact[4]); ?>" style="--face:<?php echo (int)$i; ?>;--sprite:url('<?php echo esc_url(yuhua_image_url(['439-2','439A','419A','1102'][$i])); ?>');--crop:<?php echo esc_attr($fact[3]); ?>"><span class="face-label"><?php echo esc_html($fact[0]); ?></span><strong><?php echo esc_html($fact[1]); ?></strong><span class="face-detail"><?php echo esc_html($fact[2]); ?></span><img class="supply-product" src="<?php echo esc_url(yuhua_image_url(['439-2','439A','419A','1102'][$i])); ?>" alt="" loading="lazy"></div>
            <?php endforeach; ?>
            </div></div>
            <div class="scene-foot"><span>FIXED SPECS. FLEXIBLE CONVERSATIONS.</span><span class="scene-progress" aria-hidden="true"><i></i></span><span>SUPPLY / YUHUA</span></div>
            <div class="supply-accessible screen-reader-text"><p>Stock supply starts from one carton. Fixed specifications with color changes and screen printing are available, subject to order confirmation. We have export experience in the Middle East.</p></div>
        </div>
    </section>

    <section class="gallery-scene" id="products" aria-labelledby="products-heading">
        <div class="gallery-stage">
            <div class="gallery-heading"><p class="eyebrow">THE COLLECTION / SPRAY BOTTLE SETS</p><h2 id="products-heading">A small bottle.<br>A world of <em>possibilities.</em></h2></div>
            <div class="gallery-space" aria-hidden="true">
            <?php $posters = [
                [-560, -210, -200, 150, 'posters', '0% 0%', 1.327], [-250, 30, -420, 330, 'posters', '100% 0%', 1.327],
                [170, 140, -640, 220, 'posters', '0% 100%', 1.327], [520, -200, -300, 140, 'posters', '100% 100%', 1.327],
                [-430, 240, -1100, 200, 'cardsA', '0% 100%', 1.25], [380, 260, -1350, 190, 'cardsB', '100% 0%', 1.25],
                [-120, -260, -1600, 180, 'cardsA', '100% 0%', 1.25], [40, 40, -2000, 240, 'cardsB', '0% 0%', 1.25]
            ]; foreach ($posters as $poster_index => $poster) : ?>
                <div class="gallery-poster" data-x="<?php echo (int)$poster[0]; ?>" data-y="<?php echo (int)$poster[1]; ?>" data-z="<?php echo (int)$poster[2]; ?>" style="width:<?php echo (int)$poster[3]; ?>px;height:<?php echo $poster[3]*$poster[6]; ?>px;--sprite:url('<?php echo esc_url(($poster_index === 7 ? yuhua_promo_image() : yuhua_image_url(['439-2','409-1','439A','429A','419A','3101','1601','1102'][$poster_index]))); ?>');--crop:<?php echo esc_attr($poster[5]); ?>"></div>
            <?php endforeach; ?>
            </div>
            <div class="gallery-finale"><img src="<?php echo esc_url(yuhua_reference('logo')); ?>" width="1734" height="571" loading="lazy" alt="YUHUA Spray Bottle Factory"><div><span class="eyebrow">LET’S FIND YOUR NEXT SET</span><p>Your product.<br>Our <em>conversation.</em></p><a class="pill" href="<?php echo esc_url(yuhua_catalogue_url()); ?>">Explore all <?php echo count(yuhua_catalogue()); ?> models</a></div></div>
            <div class="gallery-bottom"><p>YUHUA collection · <?php echo count(yuhua_catalogue()); ?> models.<br><a href="<?php echo esc_url(yuhua_catalogue_url()); ?>">Browse specifications &amp; enquire ↗</a></p><span>SCROLL THROUGH THE POSSIBILITIES</span></div>
        </div>
    </section>

    <section class="process-section" id="process" aria-labelledby="process-heading">
        <div class="process-frame">
            <p class="process-intro reveal">From product and packing approval to production and delivery, we confirm each stage directly with you.</p>
            <h2 class="process-heading reveal" id="process-heading">Four steps to<br>your <em>next shipment.</em></h2>
            <svg class="process-track" viewBox="0 0 1440 1800" aria-hidden="true"><path class="process-base" d="M-60 430 C120 300 330 260 470 300 C600 338 660 470 700 560 C740 650 700 760 610 760 C520 760 500 650 590 610 C700 560 1000 640 1130 760 C1260 880 1250 1050 1120 1140 C960 1250 640 1220 560 1380 C500 1500 700 1600 900 1620 C1100 1640 1300 1600 1520 1560"/><path class="process-draw" d="M-60 430 C120 300 330 260 470 300 C600 338 660 470 700 560 C740 650 700 760 610 760 C520 760 500 650 590 610 C700 560 1000 640 1130 760 C1260 880 1250 1050 1120 1140 C960 1250 640 1220 560 1380 C500 1500 700 1600 900 1620 C1100 1640 1300 1600 1520 1560"/></svg>
            <div class="process-nodes" aria-hidden="true"><?php for ($i=1;$i<=4;$i++) echo '<span class="process-node">0'.$i.'</span>'; ?></div>
            <ol class="process-steps"><span class="mobile-rail" aria-hidden="true"><i></i></span>
            <?php $steps = [
                ['Confirm your requirements', 'Discuss products, quantities, packaging, labels and printing. We arrange samples according to your requirements before you confirm the order.'],
                ['Agree the order', 'Confirm the order and contract, estimated production lead time and freight transit time to your destination. Pay the agreed deposit before production.'],
                ['Produce & approve dispatch', 'We complete production and prepare shipment. Pay the remaining balance before dispatch. After full payment, confirm the products and labels using actual photos and videos before release.'],
                ['Ship & receive', 'The designated forwarder ships by sea to the agreed destination port. After customs clearance, collect at the port or use the agreed final-mile delivery to your warehouse.']
            ]; foreach ($steps as $i=>$step) : ?>
                <li class="process-step step-<?php echo $i+1; ?>"><span class="mobile-node" aria-hidden="true">0<?php echo $i+1; ?></span><h3><?php echo esc_html($step[0]); ?></h3><p><?php echo esc_html($step[1]); ?></p><?php if ($i===0): ?><a class="text-link" href="<?php echo esc_url(yuhua_whatsapp('Hello YUHUA, I would like to discuss products, packaging, labels, printing and samples for my order.')); ?>" target="_blank" rel="noopener noreferrer">Discuss your order</a><?php endif; ?></li>
            <?php endforeach; ?></ol>
            <img class="process-ribbon" src="<?php echo esc_url(yuhua_reference('ribbon')); ?>" width="1734" height="571" loading="lazy" alt="">
            <p class="process-signoff">Production and transit estimates are confirmed for each order. Delivery scope and charges are agreed before shipment.</p>
        </div>
    </section>

    <aside class="company-notes" aria-label="More about YUHUA">
        <div class="notes-intro"><span class="eyebrow">BEHIND THE BOTTLE</span><p>Get to know<br>your <em>supply partner.</em></p></div>
        <div class="notes-list">
            <details id="factory"><summary><span>Our factory</span><span aria-hidden="true">+</span></summary><div class="note-body"><p>YUHUA is a Zhejiang-based supplier with its own factory and export experience in Middle Eastern markets. We focus this collection on spray bottle sets for packaging importers and wholesalers.</p><p class="muted">Factory and production photographs are being prepared.</p><a class="text-link" href="<?php echo esc_url(yuhua_whatsapp('Hello YUHUA, I would like to learn more about your factory and spray bottle set supply.')); ?>" target="_blank" rel="noopener noreferrer">Talk to our factory</a></div></details>
            <details id="sustainability"><summary><span>Materials & sustainability</span><span aria-hidden="true">+</span></summary><div class="note-body"><p>Start with the details: bottle material, components and packing. Share your material or packaging requirements so we can confirm what is available for the selected set.</p><p>Material information is confirmed by model. Environmental certifications and recycled-content claims are not stated without supporting information.</p><a class="text-link" href="<?php echo esc_url(yuhua_whatsapp('Hello YUHUA, I would like material and component details for a spray bottle set.')); ?>" target="_blank" rel="noopener noreferrer">Ask about materials</a></div></details>
            <details id="journal"><summary><span>Journal & buying guides</span><span aria-hidden="true">+</span></summary><div class="note-body"><p>Our buying guides are being prepared. In the meantime, tell us what you need to know about stock supply, color options, samples or packing.</p><a class="text-link" href="<?php echo esc_url(yuhua_whatsapp('Hello YUHUA, I have a question about buying spray bottle sets for wholesale.')); ?>" target="_blank" rel="noopener noreferrer">Ask a sourcing question</a></div></details>
        </div>
    </aside>
</main>
<?php get_footer(); ?>
