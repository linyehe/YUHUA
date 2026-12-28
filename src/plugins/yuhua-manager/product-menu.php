<?php
defined('ABSPATH') || exit;

function yh_product_menu() {
    $saved = get_option('yh_product_menu', null);
    if (is_array($saved)) return $saved;

    $menu = ['label' => ['en' => 'Products'], 'groups' => []];
    if (!function_exists('yuhua_families')) return $menu;

    $families = yuhua_families();
    foreach ($families as $slug => $family) {
        $menu['groups'][$slug] = [
            'en' => $family['name'],
            'url' => wp_make_link_relative(yuhua_catalogue_url($slug)),
            'items' => [],
        ];
    }
    foreach (yuhua_catalogue() as $sku => $product) {
        $family = $product['family'];
        if (!isset($menu['groups'][$family])) continue;
        $menu['groups'][$family]['items'][] = [
            'en' => $product['name'],
            'url' => wp_make_link_relative(yuhua_catalogue_url($family, $sku)),
        ];
    }
    $menu['groups'] = array_values($menu['groups']);
    return $menu;
}

function yh_product_menu_label($entry) {
    $language = yh_page_language();
    if ($language !== 'en' && !empty($entry[$language])) {
        return '<span data-yh-menu-label>' . esc_html($entry[$language]) . '</span>';
    }
    return esc_html($entry['en']);
}

function yh_product_menu_clean_entry($entry) {
    $clean = [];
    foreach (['en', 'zh', 'ar'] as $language) {
        $value = $entry[$language] ?? '';
        $clean[$language] = is_string($value) ? sanitize_text_field($value) : '';
    }
    return $clean;
}

function yh_product_menu_clean_url($value) {
    if (!is_string($value)) return '';
    $value = trim($value);
    if (preg_match('~^/(?![/\\\\])~', $value)) return esc_url_raw($value, ['http', 'https']);
    if (preg_match('~^https?://~i', $value) && wp_parse_url($value, PHP_URL_HOST)) {
        return esc_url_raw($value, ['http', 'https']);
    }
    return '';
}

function yh_sanitize_product_menu($input) {
    $valid = ($input['complete'] ?? '') === '1';
    $menu = ['label' => yh_product_menu_clean_entry($input['label'] ?? []), 'groups' => []];
    $valid = $valid && $menu['label']['en'] !== '';
    foreach ((array) ($input['groups'] ?? []) as $group) {
        $entry = yh_product_menu_clean_entry($group);
        $entry['url'] = yh_product_menu_clean_url($group['url'] ?? '');
        $entry['items'] = [];
        $valid = $valid && $entry['en'] !== '' && ($entry['url'] !== '' || ($group['url'] ?? '') === '');
        foreach ((array) ($group['items'] ?? []) as $child) {
            $item = yh_product_menu_clean_entry($child);
            $item['url'] = yh_product_menu_clean_url($child['url'] ?? '');
            $valid = $valid && $item['en'] !== '' && $item['url'] !== '';
            $entry['items'][] = $item;
        }
        $menu['groups'][] = $entry;
    }
    if ($valid) return $menu + ['complete' => '1'];

    add_settings_error('yh_product_menu', 'yh_product_menu_invalid', '请检查英文名称与跳转链接。选项链接为必填，支持以 / 开头的站内路径或 http/https 地址。已保留原设置。');
    return get_option('yh_product_menu', null);
}

add_action('admin_init', static function () {
    register_setting('yh_product_menu_group', 'yh_product_menu', [
        'type' => 'array',
        'sanitize_callback' => 'yh_sanitize_product_menu',
    ]);
});

add_action('admin_menu', static function () {
    $hook = add_submenu_page('yh-workbench', '产品导航', '产品导航', 'manage_options', 'yh-product-menu', 'yh_product_menu_admin', 3);
    add_action('admin_enqueue_scripts', static function ($screen) use ($hook) {
        if ($screen === $hook) {
            wp_enqueue_script('yh-product-menu-admin', plugins_url('product-menu-admin.js', __FILE__), [], (string) filemtime(__DIR__ . '/product-menu-admin.js'), true);
        }
    });
}, 100);

function yh_product_menu_fields($entry, $prefix, $url_label = '', $url_required = false) {
    $fields = ['en' => '英文名称', 'zh' => '简体中文（选填）', 'ar' => '阿拉伯语（选填）'];
    if ($url_label !== '') $fields['url'] = $url_label;
    foreach ($fields as $key => $label) :
        $required = $key === 'en' || ($key === 'url' && $url_required);
        ?>
        <label>
            <?php echo esc_html($label); ?>
            <input type="text" data-yh-field="<?php echo esc_attr($key); ?>"
                name="<?php echo esc_attr($prefix . '[' . $key . ']'); ?>"
                value="<?php echo esc_attr($entry[$key] ?? ''); ?>"
                <?php echo $key === 'url' ? ' class="regular-text" placeholder="/catalogue/…/" dir="ltr"' : ' dir="auto"'; ?>
                <?php if ($required) echo 'required'; ?>>
        </label>
    <?php endforeach;
}

function yh_product_menu_controls($kind) {
    printf(
        '<button type="button" class="button" data-yh-menu-action="up" disabled>上移%s</button>
        <button type="button" class="button" data-yh-menu-action="down" disabled>下移%s</button>
        <button type="button" class="button" data-yh-menu-action="remove" disabled>移除%s</button>',
        esc_html($kind), esc_html($kind), esc_html($kind)
    );
}

function yh_product_menu_admin_item($item, $prefix) {
    ?>
    <div class="yh-menu-item" data-yh-item>
        <div class="yh-menu-fields"><?php yh_product_menu_fields($item, $prefix, '跳转链接', true); ?></div>
        <div class="yh-menu-actions"><?php yh_product_menu_controls('选项'); ?></div>
    </div>
    <?php
}

function yh_product_menu_admin_group($group, $index) {
    $prefix = "yh_product_menu[groups][$index]";
    ?>
    <fieldset class="yh-menu-group" data-yh-group>
        <legend>分类 <span data-yh-group-number><?php echo esc_html((string) ($index + 1)); ?></span></legend>
        <div class="yh-menu-fields" data-yh-group-fields><?php yh_product_menu_fields($group, $prefix, '分类标题链接（选填）'); ?></div>
        <div data-yh-item-list>
            <?php foreach ($group['items'] ?? [] as $position => $item) yh_product_menu_admin_item($item, "{$prefix}[items][$position]"); ?>
        </div>
        <div class="yh-menu-actions">
            <button type="button" class="button button-secondary" data-yh-menu-action="add-item" disabled>添加选项</button>
            <?php yh_product_menu_controls('分类'); ?>
        </div>
    </fieldset>
    <?php
}

function yh_product_menu_admin() {
    if (!current_user_can('manage_options')) return;
    $menu = yh_product_menu();
    yh_admin_start('产品导航');
    settings_errors('yh_product_menu');
    ?>
    <p>管理前台「产品」下拉菜单。每个分类对应一栏，选项按此处顺序显示。中文和阿语留空时沿用已有译文，找不到译文时显示英文。</p>
    <style>
        #yh-product-menu-form .yh-menu-group { margin-block: 20px; padding: 12px 18px 18px; border: 1px solid #c3c4c7; background: #fff; }
        #yh-product-menu-form legend { font-weight: 600; padding-inline: 6px; }
        #yh-product-menu-form .yh-menu-fields { display: flex; flex-wrap: wrap; gap: 10px 14px; }
        #yh-product-menu-form label { display: grid; gap: 4px; flex: 1 1 155px; max-width: 310px; }
        #yh-product-menu-form input { width: 100%; }
        #yh-product-menu-form .yh-menu-item { border-top: 1px solid #dcdcde; padding: 12px 0; margin-top: 12px; }
        #yh-product-menu-form .yh-menu-actions { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 10px; }
    </style>
    <form id="yh-product-menu-form" method="post" action="options.php">
        <?php settings_fields('yh_product_menu_group'); ?>
        <fieldset class="yh-menu-group">
            <legend>页头菜单名称</legend>
            <div class="yh-menu-fields"><?php yh_product_menu_fields($menu['label'], 'yh_product_menu[label]'); ?></div>
        </fieldset>
        <div data-yh-group-list>
            <?php foreach ($menu['groups'] as $index => $group) yh_product_menu_admin_group($group, $index); ?>
        </div>
        <button type="button" class="button button-secondary" data-yh-menu-action="add-group" disabled>添加分类</button>
        <input type="hidden" name="yh_product_menu[complete]" value="1">
        <?php submit_button('保存产品导航'); ?>
    </form>
    <template id="yh-menu-group-template"><?php yh_product_menu_admin_group([], 0); ?></template>
    <template id="yh-menu-item-template"><?php yh_product_menu_admin_item([], 'yh_product_menu[groups][0][items][0]'); ?></template>
    </div>
    <?php
}
