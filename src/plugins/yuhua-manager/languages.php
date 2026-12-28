<?php
defined('ABSPATH') || exit;

function yh_page_language() {
    $language = $_GET['yh_lang'] ?? '';
    return in_array($language, ['ar', 'zh'], true) ? $language : 'en';
}

function yh_language_switcher() {
    $language = yh_page_language();
    $names = ['en' => 'English', 'ar' => 'العربية', 'zh' => '简体中文'];
    // A path-relative switch retains the current page and its model or topic.
    $query = wp_unslash($_GET);
    unset($query['yh_lang']);
    ?>
    <details class="language-switch">
        <summary aria-label="Choose language"><?php echo esc_html(strtoupper($language)); ?> <span aria-hidden="true">⌄</span></summary>
        <div class="language-list">
            <?php foreach ($names as $key => $name) :
                $url = '?' . http_build_query($key === 'en' ? $query : $query + ['yh_lang' => $key]); ?>
                <a data-language-choice href="<?php echo esc_url($url); ?>" lang="<?php echo $key === 'zh' ? 'zh-Hans' : esc_attr($key); ?>" <?php if ($language === $key) echo 'aria-current="true"'; ?>><?php echo esc_html($name); ?></a>
            <?php endforeach; ?>
        </div>
    </details>
    <?php
}

function yh_translated_page($html, $language) {
    $words = apply_filters('yh_page_translations', json_decode(file_get_contents(__DIR__ . '/translations.json'), true));
    $translate = static function ($text) use ($words, $language) {
        $key = trim(preg_replace('/\s+/u', ' ', $text));
        $value = $words[$key][$language] ?? null;
        if ($value === null && preg_match('/^(.+?) (?:\||–|—) YUHUA(?: Local Development)?$/u', $key, $parts)) {
            $value = ($words[$parts[1]][$language] ?? $parts[1]) . ' · YUHUA';
        }
        if ($value === null && preg_match('/^Show model ([A-Z0-9-]+)$/', $key, $parts)) {
            $value = ($language === 'ar' ? 'عرض الطراز ' : '查看型号 ') . $parts[1];
        }
        if ($value === null && preg_match('/^(.+) — model ([A-Z0-9-]+)$/u', $key, $parts)) {
            $value = ($words[$parts[1]][$language] ?? $parts[1]) . ' · ' . $parts[2];
        }
        if ($value === null) return $text;
        preg_match('/^(\s*)[\s\S]*?(\s*)$/u', $text, $space);
        return $space[1] . $value . $space[2];
    };
    $origin = wp_parse_url(home_url());
    $tags = new WP_HTML_Tag_Processor($html);
    $has_menu_translation = false;
    while ($tags->next_token()) {
        $tag = $tags->get_tag();
        if ($tags->get_token_type() === '#text' || $tag === 'TITLE') {
            $source = $tags->get_modifiable_text();
            $translated = $has_menu_translation ? $source : $translate($source);
            if ($source !== $translated) $tags->set_modifiable_text($translated);
        }
        $has_menu_translation = $tag === 'SPAN' && !$tags->is_tag_closer() && $tags->get_attribute('data-yh-menu-label') !== null;
        if (!$tag || $tags->is_tag_closer()) continue;
        if ($tag === 'HTML') {
            $tags->set_attribute('lang', $language === 'zh' ? 'zh-Hans' : 'ar');
            $tags->set_attribute('dir', $language === 'ar' ? 'rtl' : 'ltr');
        }
        foreach (['aria-label', 'alt', 'placeholder'] as $attr) {
            $source = $tags->get_attribute($attr);
            if (!is_string($source)) continue;
            $translated = $translate($source);
            if ($source !== $translated) $tags->set_attribute($attr, $translated);
        }
        if ($tag !== 'A' || $tags->get_attribute('data-language-choice') !== null) continue;
        $href = $tags->get_attribute('href');
        if (!is_string($href) || !preg_match('~^(?:https?://|/(?!/))~i', $href)) continue;
        $url = wp_parse_url($href);
        if (!$url || (isset($url['host']) && (strtolower($url['host']) !== strtolower($origin['host']) || ($url['port'] ?? null) !== ($origin['port'] ?? null)))) continue;
        if (preg_match('~/(?:wp-(?:admin|content|includes|json|login)|[^/]*\.[a-z0-9]+)(?:/|$)~i', $url['path'] ?? '')) continue;
        $tags->set_attribute('href', add_query_arg('yh_lang', $language, $href));
    }
    return $tags->get_updated_html();
}

add_action('template_redirect', static function () {
    $language = yh_page_language();
    if ($language !== 'en' && !is_feed() && !is_embed() && !wp_is_json_request()) {
        ob_start(static fn($html) => yh_translated_page($html, $language));
    }
}, 12);
