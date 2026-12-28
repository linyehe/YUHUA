<?php
defined('ABSPATH') || exit;

function yuhua_families() {
    return [
        'trigger-spray-bottles' => ['name' => 'Everyday spray bottles', 'cover' => '439A', 'summary' => '500 mL · 5 finishes', 'description' => 'Explore bottles for hair styling, personal cleansing and plant watering. Single-bottle and multi-piece pack options are available by model. Confirm the selected configuration for your intended use.'],
        'hand-sprayers' => ['name' => 'Hand sprayers', 'cover' => '3101', 'summary' => '2 L and 3 L', 'description' => 'Choose a hand sprayer by capacity. Model 3101 holds 2 L and model 3003 holds 3 L.'],
        'travel-bottle-sets' => ['name' => 'Portable & travel bottles', 'cover' => '1102', 'summary' => 'Blister cards and pouches', 'description' => 'Explore portable small bottles and travel sets. Choose the bottle configuration separately from blister-card or pouch packaging.'],
    ];
}

function yuhua_legacy_catalogue() {
    $products = [];
    foreach ([
        '439-2' => ['Tinted trigger spray bottle', 'Tinted bottle with a matching trigger accent.'],
        '409-1' => ['Clear trigger spray bottle', 'Clear bottle with a pastel trigger head.'],
        '439A' => ['Pearlescent trigger spray bottle', 'Shown in pink, aqua and lilac finishes.'],
        '429A' => ['Metallic-finish trigger spray bottle', 'Shown in gold and silver finishes.'],
        '419A' => ['Monochrome trigger spray bottle', 'Shown in black and ivory.'],
    ] as $sku => [$name, $description]) {
        $products[$sku] = ['family' => 'trigger-spray-bottles', 'name' => $name, 'description' => $description,
            'specs' => ['Bottle capacity' => '500 mL', 'Pack options' => '1, 2 or 3 pieces'], 'image' => true];
    }
    $products += [
        '3101' => ['family' => 'hand-sprayers', 'name' => '2 L hand sprayer', 'description' => 'Hand-operated sprayer with a top pump and side handle.', 'specs' => ['Bottle capacity' => '2 L'], 'image' => true],
        '3003' => ['family' => 'hand-sprayers', 'name' => '3 L hand sprayer', 'description' => 'Ask for a model photo and details of the available nozzle and packing.', 'specs' => ['Bottle capacity' => '3 L'], 'image' => false],
        '1601' => ['family' => 'travel-bottle-sets', 'name' => '60 mL blister-card set', 'description' => 'Miniature bottles packed on a hanging blister card.', 'specs' => ['Listed capacity' => '60 mL', 'Packaging' => 'Blister card'], 'image' => true],
        '1604' => ['family' => 'travel-bottle-sets', 'name' => '100 mL blister-card set', 'description' => 'Miniature bottles in a hanging blister pack.', 'specs' => ['Listed capacity' => '100 mL', 'Packaging' => 'Blister card'], 'image' => true],
        '1102' => ['family' => 'travel-bottle-sets', 'name' => 'Two-piece travel pouch', 'description' => 'A spray bottle and a pump bottle presented together in a pouch.', 'specs' => ['Listed capacity' => '60 mL', 'Pack contents' => '2 pieces', 'Packaging' => 'Pouch'], 'image' => true],
        'L335' => ['family' => 'travel-bottle-sets', 'name' => 'Eight-piece travel pouch', 'description' => 'A multi-piece set in a clear zip pouch. Ask for the component list and individual capacities.', 'specs' => ['Pack contents' => '8 pieces', 'Packaging' => 'Zip pouch'], 'image' => true],
    ];
    return $products;
}

function yuhua_catalogue() {
    return function_exists('yh_catalogue_data') && get_option('yh_catalogue_ready') ? yh_catalogue_data() : yuhua_legacy_catalogue();
}

function yuhua_catalogue_url($family = '', $sku = '') {
    if ($sku !== '' && function_exists('yh_catalogue_data') && get_option('yh_catalogue_ready')) {
        $item=yuhua_catalogue()[$sku]??null;
        if($item && ($page=(int)get_post_meta($item['id'],'_yh_page',true))) return get_permalink($page);
    }
    $segments = array_filter(['catalogue', $family, $sku === '' ? '' : 'model-' . strtolower((string) $sku)]);
    return home_url(user_trailingslashit('/' . implode('/', $segments)));
}

function yuhua_image_url($sku) {
    if (function_exists('yh_catalogue_data') && get_option('yh_catalogue_ready')) {
        $items=yuhua_catalogue(); $item=$items[$sku]??null;
        if($item && $item['image']) return get_the_post_thumbnail_url($item['id'],'full');
        // Decorative homepage scenes fall back to an available image after an item is unpublished.
        foreach($items as $available) if($available['image']) return get_the_post_thumbnail_url($available['id'],'full');
        return '';
    }
    return get_theme_file_uri('/images/' . strtolower((string) $sku) . '.webp');
}

function yuhua_family_cards() {
    foreach (yuhua_families() as $slug => $family) : ?>
        <a class="family-card" href="<?php echo esc_url(yuhua_catalogue_url($slug)); ?>">
            <div class="family-photo"><img src="<?php echo esc_url(yuhua_image_url($family['cover'])); ?>" alt="" loading="lazy"></div>
            <div class="family-caption"><div><h3><?php echo esc_html($family['name']); ?></h3><p><?php echo esc_html($family['summary']); ?></p></div><span class="arrow" aria-hidden="true">↗</span></div>
        </a>
    <?php endforeach;
}
