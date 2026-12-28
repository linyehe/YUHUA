<?php defined('ABSPATH') || exit;
yh_handoff_page_head('Label Workbench', 'Product Label Workbench', 'Enter your product details and preview the label layout.');
$fields = [
    'brand' => 'Brand name', 'product' => 'Product name', 'capacity' => 'Capacity',
    'material' => 'Material', 'market' => 'Target market', 'directions' => 'Directions',
    'importer' => 'Importer / responsible party', 'marks' => 'Approved marks or wording',
];
?>
<section><div class="wrap lab">
    <div class="form" id="lform">
        <?php foreach ($fields as $key => $label) : ?>
            <?php if ($key === 'capacity') echo '<div class="row">'; ?>
            <div><label for="label-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label>
                <?php if ($key === 'directions') : ?>
                    <textarea id="label-directions" data-label-field="directions" maxlength="400" rows="2"></textarea>
                <?php else : ?>
                    <input id="label-<?php echo esc_attr($key); ?>" data-label-field="<?php echo esc_attr($key); ?>" maxlength="160">
                <?php endif; ?>
            </div>
            <?php if ($key === 'material') echo '</div>'; ?>
        <?php endforeach; ?>
    </div>
    <div><div class="preview"><div class="label" id="lout">
        <div class="lb" data-label-output="brand">Brand name</div>
        <div class="lp" data-label-output="product">Product name</div>
        <hr>
        <?php foreach (array_slice($fields, 2, null, true) as $key => $label) : ?>
            <p><b><?php echo esc_html($label); ?></b> <span data-label-output="<?php echo esc_attr($key); ?>">—</span></p>
        <?php endforeach; ?>
    </div></div><p class="note">This is a design draft. Confirm the final label with your importer before printing.</p></div>
</div></section>
