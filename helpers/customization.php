<?php
// Admin customer Mini App customization: one validated JSON setting.
// Version 2 adds a per-page layout builder on top of the version 1 fields
// (socials/tabs/news/profileButton/invite/features), which are preserved
// as-is. Brand colors, profit and discount stay in their own settings and
// are never touched here. Defaults reproduce the pre-builder app: every
// functional block present in its current order, neutral block styling
// (width 100, height 0 = auto, font 100 = 100%, no padding/margin/radius, empty
// colors = theme defaults), except blocks that would duplicate existing
// UI (topServices, withdraw, settings, theme, language, logout) which
// start hidden.

function primoraLayoutFunctionalBlocks() {
    // page => list of [type, label, visible by default], in display order.
    return [
        'order' => [
            ['header', 'Header', true],
            ['news', 'News', true],
            ['verify', 'Verify Phone', true],
            ['socials', 'Socials', true],
            ['category', 'Category', true],
            ['service', 'Service', true],
            ['orderForm', 'Order Form', true],
            ['topServices', 'Top Services', false],
        ],
        'history' => [
            ['header', 'Header', true],
            ['filters', 'Filters', true],
            ['search', 'Search', true],
            ['orders', 'Orders', true],
        ],
        'deposit' => [
            ['header', 'Header', true],
            ['balance', 'Balance', true],
            ['amount', 'Amount', true],
            ['methods', 'Payment Methods', true],
            ['depositButton', 'Deposit Button', true],
            ['depositStatus', 'Deposit Status', true],
            ['depositHistory', 'Deposit History', true],
        ],
        'more' => [
            ['header', 'Header', true],
            ['userId', 'User ID', true],
            ['invite', 'Invite Friends', true],
            ['referralEarnings', 'Referral Earnings', true],
            ['promote', 'Promote', true],
            ['contact', 'Contact Us', true],
            ['terms', 'Terms and Conditions', true],
            // Withdraw already lives inside Referral Earnings; a separate
            // block starts hidden so it is not duplicated.
            ['withdraw', 'Withdraw', false],
            ['settings', 'Settings', false],
            ['theme', 'Theme', true],
            ['language', 'Language', false],
            ['logout', 'Logout', false],
        ],
    ];
}

function primoraLayoutCustomTypes() {
    // Repeatable custom block types => [label, default text, align,
    // padding, radius, height] used only when a field is absent.
    return [
        'text' => ['Text', '', 'left', 0, 0, 0],
        'button' => ['Button', 'Button', 'center', 12, 12, 0],
        'banner' => ['Banner', 'Banner', 'center', 16, 16, 0],
        'spacer' => ['Spacer', '', 'left', 0, 0, 24],
        'divider' => ['Divider', '', 'left', 0, 0, 0],
    ];
}

function primoraLayoutDefaultBlock($id, $type, $label, $visible, $align = 'left', $padding = 0, $radius = 0, $height = 0, $text = '') {
    return [
        'id' => $id,
        'type' => $type,
        'label' => $label,
        'text' => $text,
        'url' => '',
        'visible' => $visible,
        'width' => 100,
        'height' => $height,
        'font' => 100,
        'padding' => $padding,
        'margin' => 0,
        'radius' => $radius,
        'align' => $align,
        'colors' => ['text' => '', 'bg' => '', 'border' => '', 'accent' => '', 'icon' => ''],
    ];
}

function primoraCustomizationLayoutDefaults() {
    $pages = [];
    $pageStyles = [];
    foreach (primoraLayoutFunctionalBlocks() as $page => $blocks) {
        $pages[$page] = [];
        foreach ($blocks as $b) {
            $pages[$page][] = primoraLayoutDefaultBlock($page . '-' . $b[0], $b[0], $b[1], $b[2]);
        }
        $pageStyles[$page] = ['bg' => '', 'text' => '', 'padding' => 0, 'gap' => 0];
    }
    return ['pages' => $pages, 'pageStyles' => $pageStyles];
}

function primoraCustomizationCoreDefaults() {
    $socials = [];
    foreach ([
        ['top', 'Top'], ['youtube', 'YouTube'], ['tiktok', 'TikTok'],
        ['telegram', 'Telegram'], ['facebook', 'Facebook'],
        ['instagram', 'Instagram'], ['twitter', 'Twitter/X'], ['other', 'Other'],
    ] as $s) {
        $socials[] = [
            'id' => $s[0], 'label' => $s[1], 'icon' => $s[0], 'visible' => true, 'target' => '',
            'textColor' => '', 'iconColor' => '', 'bgColor' => '',
        ];
    }
    $tabs = [];
    foreach ([
        ['order', 'Order', 'grid'], ['history', 'History', 'clock'],
        ['deposit', 'Deposit', 'card'], ['more', 'More', 'menu'],
    ] as $t) {
        $tabs[] = [
            'id' => $t[0], 'label' => $t[1], 'icon' => $t[2], 'visible' => true,
            'textColor' => '', 'bgColor' => '', 'activeColor' => '', 'iconColor' => '',
            'font' => 100, 'height' => 56,
        ];
    }
    return [
        'version' => 3,
        'socials' => $socials,
        'tabs' => $tabs,
        'news' => ['mode' => 'scrolling', 'label' => 'NEWS', 'text' => '', 'speed' => 18],
        'profileButton' => ['visible' => true, 'label' => '+ ADD FUNDS', 'action' => 'deposit', 'url' => '', 'icon' => 'plus'],
        'invite' => ['enabled' => true, 'label' => 'Invite Friends', 'rewardText' => ''],
        'features' => [
            'verifyPhone' => true, 'search' => true, 'notifications' => true,
            'categories' => true, 'topServices' => true, 'historyFilters' => true,
            'deposit' => true, 'withdraw' => true, 'support' => true, 'holidayPromo' => true,
        ],
        'layout' => primoraCustomizationLayoutDefaults(),
    ];
}

function primoraCleanLabel($value, $fallback, $max = 40) {
    if (!is_scalar($value)) return $fallback;
    $v = trim((string)$value);
    if ($v === '') return $fallback;
    return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
}

function primoraCleanUrl($value) {
    if (!is_scalar($value)) return '';
    $v = trim((string)$value);
    if ($v === '') return '';
    // Only https links (Telegram links included); anything else is dropped.
    return preg_match('#^https://[^\s<>"\']+$#i', $v) ? substr($v, 0, 500) : '';
}

function primoraCleanColor($value) {
    if (!is_scalar($value)) return '';
    $v = strtolower(trim((string)$value));
    // '' means "use the theme/brand default"; otherwise #RRGGBB only.
    return preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : '';
}

function primoraClampInt($value, $fallback, $min, $max) {
    if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric(trim($value)))) {
        return $fallback;
    }
    return max($min, min($max, (int)round((float)$value)));
}

// Canonical stored font is a percent: 50-180, default 100. The admin
// builder sends px (blocks base 14px, tabs base 12px), so small values
// are px and convert to percent. Exact 70 is the corrupted legacy value
// (px input clamped at the old 70 floor on publish) and migrates to 100;
// any other percent value is kept, clamped to 50-180.
function primoraNormalizeFontPercent($value, $fallback = 100, $pxBase = 14, $pxMax = 36) {
    if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric(trim($value)))) {
        return $fallback;
    }
    $n = (float)$value;
    if ($n == 70.0) return 100;
    if ($n <= $pxMax) $n = round($n / $pxBase * 100);
    return max(50, min(180, (int)round($n)));
}

function primoraCleanBool($value, $fallback) {
    if (is_bool($value)) return $value;
    if (is_int($value) || is_float($value)) return $value != 0;
    if (is_string($value)) {
        $v = strtolower(trim($value));
        if (in_array($v, ['1', 'true', 'yes', 'on'], true)) return true;
        if (in_array($v, ['0', 'false', 'no', 'off', ''], true)) return false;
    }
    return $fallback;
}

function primoraCleanBlockText($value, $fallback, $max, $multiline = false) {
    if (!is_scalar($value)) return $fallback;
    $v = strip_tags((string)$value);
    // Drop control characters; keep line breaks/tabs only for body text.
    $v = preg_replace($multiline ? '/[^\P{C}\n\t]/u' : '/\p{C}/u', '', $v);
    if ($v === null) $v = '';
    if (!$multiline) $v = preg_replace('/\s+/u', ' ', $v);
    $v = trim($v);
    if ($v === '') return $fallback;
    return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
}

function primoraUniqueBlockId($candidate, $fallbackBase, &$seenIds) {
    $id = is_scalar($candidate) ? trim((string)$candidate) : '';
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/', $id)) $id = $fallbackBase;
    if (!isset($seenIds[$id])) {
        $seenIds[$id] = true;
        return $id;
    }
    // Keep the block, just make its id unique (ids are unique across pages).
    for ($n = 2; $n < 1000; $n++) {
        $suffix = '-' . $n;
        $next = substr($id, 0, 64 - strlen($suffix)) . $suffix;
        if (!isset($seenIds[$next])) {
            $seenIds[$next] = true;
            return $next;
        }
    }
    return $id;
}

function primoraNormalizeLayoutBlock($item, $default, &$seenIds) {
    $colorsIn = (isset($item['colors']) && is_array($item['colors'])) ? $item['colors'] : [];
    $align = is_scalar($item['align'] ?? null) ? strtolower(trim((string)$item['align'])) : '';
    if (!in_array($align, ['left', 'center', 'right'], true)) $align = $default['align'];
    return [
        'id' => primoraUniqueBlockId($item['id'] ?? null, $default['id'], $seenIds),
        'type' => $default['type'],
        'label' => primoraCleanBlockText($item['label'] ?? null, $default['label'], 80),
        // An explicitly empty text stays empty; only a missing one defaults.
        'text' => array_key_exists('text', $item)
            ? primoraCleanBlockText($item['text'], '', 1000, true)
            : $default['text'],
        'url' => primoraCleanUrl($item['url'] ?? ''),
        'visible' => array_key_exists('visible', $item)
            ? primoraCleanBool($item['visible'], $default['visible'])
            : $default['visible'],
        'width' => primoraClampInt($item['width'] ?? null, $default['width'], 40, 100),
        'height' => primoraClampInt($item['height'] ?? null, $default['height'], 0, 400),
        'font' => primoraNormalizeFontPercent($item['font'] ?? null, $default['font'], 14, 36),
        'padding' => primoraClampInt($item['padding'] ?? null, $default['padding'], 0, 40),
        'margin' => primoraClampInt($item['margin'] ?? null, $default['margin'], 0, 40),
        'radius' => primoraClampInt($item['radius'] ?? null, $default['radius'], 0, 40),
        'align' => $align,
        'colors' => [
            'text' => primoraCleanColor($colorsIn['text'] ?? ''),
            'bg' => primoraCleanColor($colorsIn['bg'] ?? ''),
            'border' => primoraCleanColor($colorsIn['border'] ?? ''),
            'accent' => primoraCleanColor($colorsIn['accent'] ?? ''),
            'icon' => primoraCleanColor($colorsIn['icon'] ?? ''),
        ],
    ];
}

function primoraNormalizeLayout($input) {
    $defaults = primoraCustomizationLayoutDefaults();
    if (!is_array($input)) return $defaults;
    $pagesIn = (isset($input['pages']) && is_array($input['pages'])) ? $input['pages'] : [];
    $stylesIn = (isset($input['pageStyles']) && is_array($input['pageStyles'])) ? $input['pageStyles'] : [];
    $customTypes = primoraLayoutCustomTypes();
    $seenIds = [];
    $pages = [];
    $pageStyles = [];

    foreach (primoraLayoutFunctionalBlocks() as $page => $functional) {
        $functionalByType = [];
        foreach ($functional as $b) {
            $functionalByType[$b[0]] = primoraLayoutDefaultBlock($page . '-' . $b[0], $b[0], $b[1], $b[2]);
        }
        // Max 40 blocks per page in total; functional blocks are always
        // kept, so they reserve their slots against the custom cap.
        $maxCustom = 40 - count($functional);
        $customCount = 0;
        $seenTypes = [];
        $list = [];
        $items = (isset($pagesIn[$page]) && is_array($pagesIn[$page])) ? $pagesIn[$page] : [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_scalar($item['type'] ?? null)) continue;
            $type = trim((string)$item['type']);
            if (isset($functionalByType[$type])) {
                // A known functional type may appear at most once per page,
                // and only on its own page.
                if (isset($seenTypes[$type])) continue;
                $seenTypes[$type] = true;
                $list[] = primoraNormalizeLayoutBlock($item, $functionalByType[$type], $seenIds);
            } elseif (isset($customTypes[$type])) {
                if ($customCount >= $maxCustom) continue;
                $customCount++;
                $c = $customTypes[$type];
                $default = primoraLayoutDefaultBlock(
                    $page . '-' . $type . '-' . $customCount,
                    $type, $c[0], true, $c[2], $c[3], $c[4], $c[5], $c[1]
                );
                $list[] = primoraNormalizeLayoutBlock($item, $default, $seenIds);
            }
            // Unknown types are dropped.
        }
        // Restore any functional block the input omitted (hide it with
        // visible=false instead of deleting it).
        foreach ($functional as $b) {
            if (!isset($seenTypes[$b[0]])) {
                $default = $functionalByType[$b[0]];
                $default['id'] = primoraUniqueBlockId($default['id'], $default['id'], $seenIds);
                $list[] = $default;
            }
        }
        $pages[$page] = $list;

        $styleIn = (isset($stylesIn[$page]) && is_array($stylesIn[$page])) ? $stylesIn[$page] : [];
        $styleDefault = $defaults['pageStyles'][$page];
        $pageStyles[$page] = [
            'bg' => primoraCleanColor($styleIn['bg'] ?? ''),
            'text' => primoraCleanColor($styleIn['text'] ?? ''),
            'padding' => primoraClampInt($styleIn['padding'] ?? null, $styleDefault['padding'], 0, 40),
            'gap' => primoraClampInt($styleIn['gap'] ?? null, $styleDefault['gap'], 0, 40),
        ];
    }

    return ['pages' => $pages, 'pageStyles' => $pageStyles];
}

function primoraNormalizeCustomizationCore($input) {
    if (is_string($input)) {
        $decoded = json_decode($input, true);
        $input = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($input)) $input = [];
    $defaults = primoraCustomizationCoreDefaults();
    $out = $defaults;

    // Socials: keep only known ids, preserve admin order, append missing.
    if (!empty($input['socials']) && is_array($input['socials'])) {
        $known = [];
        foreach ($defaults['socials'] as $d) $known[$d['id']] = $d;
        $seen = [];
        $list = [];
        foreach ($input['socials'] as $item) {
            if (!is_array($item)) continue;
            $id = is_scalar($item['id'] ?? null) ? (string)$item['id'] : '';
            if (!isset($known[$id]) || isset($seen[$id])) continue;
            $seen[$id] = true;
            $icon = is_scalar($item['icon'] ?? null) ? (string)$item['icon'] : $id;
            if (!isset($known[$icon])) $icon = $id;
            $list[] = [
                'id' => $id,
                'label' => primoraCleanLabel($item['label'] ?? null, $known[$id]['label'], 24),
                'icon' => $icon,
                'visible' => array_key_exists('visible', $item)
                    ? primoraCleanBool($item['visible'], true) : true,
                'target' => primoraCleanUrl($item['target'] ?? ''),
                'textColor' => primoraCleanColor($item['textColor'] ?? ''),
                'iconColor' => primoraCleanColor($item['iconColor'] ?? ''),
                'bgColor' => primoraCleanColor($item['bgColor'] ?? ''),
            ];
        }
        foreach ($defaults['socials'] as $d) {
            if (!isset($seen[$d['id']])) $list[] = $d;
        }
        $out['socials'] = $list;
    }

    // Tabs: known ids only, admin order, Order always visible.
    if (!empty($input['tabs']) && is_array($input['tabs'])) {
        $known = [];
        foreach ($defaults['tabs'] as $d) $known[$d['id']] = $d;
        $icons = ['grid', 'clock', 'card', 'menu', 'star', 'wallet', 'gift', 'user'];
        $seen = [];
        $list = [];
        foreach ($input['tabs'] as $item) {
            if (!is_array($item)) continue;
            $id = is_scalar($item['id'] ?? null) ? (string)$item['id'] : '';
            if (!isset($known[$id]) || isset($seen[$id])) continue;
            $seen[$id] = true;
            $icon = is_scalar($item['icon'] ?? null) ? (string)$item['icon'] : $known[$id]['icon'];
            if (!in_array($icon, $icons, true)) $icon = $known[$id]['icon'];
            $list[] = [
                'id' => $id,
                'label' => primoraCleanLabel($item['label'] ?? null, $known[$id]['label'], 20),
                'icon' => $icon,
                'visible' => $id === 'order' ? true : (array_key_exists('visible', $item)
                    ? primoraCleanBool($item['visible'], true) : true),
                'textColor' => primoraCleanColor($item['textColor'] ?? ''),
                'bgColor' => primoraCleanColor($item['bgColor'] ?? ''),
                'activeColor' => primoraCleanColor($item['activeColor'] ?? ''),
                'iconColor' => primoraCleanColor($item['iconColor'] ?? ''),
                'font' => primoraNormalizeFontPercent($item['font'] ?? null, 100, 12, 20),
                'height' => primoraClampInt($item['height'] ?? null, 56, 40, 96),
            ];
        }
        foreach ($defaults['tabs'] as $d) {
            if (!isset($seen[$d['id']])) $list[] = $d;
        }
        $out['tabs'] = $list;
    }

    if (!empty($input['news']) && is_array($input['news'])) {
        $mode = is_scalar($input['news']['mode'] ?? null) ? (string)$input['news']['mode'] : 'scrolling';
        if (!in_array($mode, ['scrolling', 'static', 'hidden'], true)) $mode = 'scrolling';
        $out['news'] = [
            'mode' => $mode,
            'label' => primoraCleanLabel($input['news']['label'] ?? null, 'NEWS', 16),
            'text' => primoraCleanLabel($input['news']['text'] ?? null, '', 300),
            'speed' => primoraClampInt($input['news']['speed'] ?? null, 18, 5, 60),
        ];
    }

    if (!empty($input['profileButton']) && is_array($input['profileButton'])) {
        $action = is_scalar($input['profileButton']['action'] ?? null)
            ? (string)$input['profileButton']['action'] : 'deposit';
        if (!in_array($action, ['deposit', 'invite', 'url', 'order', 'history', 'more'], true)) $action = 'deposit';
        $icon = is_scalar($input['profileButton']['icon'] ?? null)
            ? (string)$input['profileButton']['icon'] : 'plus';
        if (!in_array($icon, ['plus', 'wallet', 'gift', 'star', 'none'], true)) $icon = 'plus';
        $out['profileButton'] = [
            'visible' => array_key_exists('visible', $input['profileButton'])
                ? primoraCleanBool($input['profileButton']['visible'], true) : true,
            'label' => primoraCleanLabel($input['profileButton']['label'] ?? null, '+ ADD FUNDS', 24),
            'action' => $action,
            'url' => primoraCleanUrl($input['profileButton']['url'] ?? ''),
            'icon' => $icon,
        ];
        if ($action === 'url' && $out['profileButton']['url'] === '') {
            $out['profileButton']['action'] = 'deposit';
        }
    }

    if (!empty($input['invite']) && is_array($input['invite'])) {
        $out['invite'] = [
            'enabled' => array_key_exists('enabled', $input['invite'])
                ? primoraCleanBool($input['invite']['enabled'], true) : true,
            'label' => primoraCleanLabel($input['invite']['label'] ?? null, 'Invite Friends', 40),
            'rewardText' => primoraCleanLabel($input['invite']['rewardText'] ?? null, '', 200),
        ];
    }

    if (!empty($input['features']) && is_array($input['features'])) {
        foreach ($defaults['features'] as $key => $def) {
            $out['features'][$key] = array_key_exists($key, $input['features'])
                ? primoraCleanBool($input['features'][$key], $def) : $def;
        }
    }

    // Version 2 layout. Old (version 1) JSON has no layout and normalizes
    // to the default layout; existing fields above are kept untouched.
    $out['version'] = 3;
    $out['layout'] = primoraNormalizeLayout($input['layout'] ?? null);

    return $out;
}

// Version 3: separate dark/light appearance variants, per reseller.
// Each variant is a full core customization plus its own brand colors, so
// admin can pick a different template/layout for dark and light. The
// top-level fields remain the admin default variant for old clients.
function primoraAppearanceVariant($input, $fallbackCore, $fallbackPrimary, $fallbackSecondary) {
    $core = is_array($input) && !empty($input)
        ? primoraNormalizeCustomizationCore($input)
        : $fallbackCore;
    $primary = is_array($input) ? primoraCleanColor($input['brandPrimaryColor'] ?? ($input['brand_primary_color'] ?? '')) : '';
    $secondary = is_array($input) ? primoraCleanColor($input['brandSecondaryColor'] ?? ($input['brand_secondary_color'] ?? '')) : '';
    $core['brandPrimaryColor'] = $primary !== '' ? $primary : $fallbackPrimary;
    $core['brandSecondaryColor'] = $secondary !== '' ? $secondary : $fallbackSecondary;
    return $core;
}

function primoraIsLightHex($hex) {
    if (!preg_match('/^#[0-9a-f]{6}$/', strtolower((string)$hex))) return false;
    $r = hexdec(substr($hex, 1, 2)) / 255;
    $g = hexdec(substr($hex, 3, 2)) / 255;
    $b = hexdec(substr($hex, 5, 2)) / 255;
    return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) > 0.55;
}

function normalizePrimoraCustomization($input) {
    if (is_string($input)) {
        $decoded = json_decode($input, true);
        $input = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($input)) $input = [];
    $core = primoraNormalizeCustomizationCore($input);
    $appearanceIn = (isset($input['appearance']) && is_array($input['appearance'])) ? $input['appearance'] : [];
    $mode = is_scalar($appearanceIn['mode'] ?? null) ? strtolower(trim((string)$appearanceIn['mode'])) : 'system';
    if (!in_array($mode, ['system', 'dark', 'light'], true)) $mode = 'system';

    // Legacy single theme: it becomes the variant matching its page
    // background (published Sandstone is light), the other variant starts
    // from defaults. Nothing intentional is overwritten.
    $pageBg = $core['layout']['pageStyles']['order']['bg'] ?? '';
    $legacyIsLight = primoraIsLightHex($pageBg);
    $defaults = primoraNormalizeCustomizationCore([]);
    $darkFallback = $legacyIsLight ? $defaults : $core;
    $lightFallback = $legacyIsLight ? $core : $defaults;
    $dark = primoraAppearanceVariant($appearanceIn['dark'] ?? null, $darkFallback, '#ffd700', '#00f5d4');
    $light = primoraAppearanceVariant($appearanceIn['light'] ?? null, $lightFallback, '#b45309', '#0f766e');
    // If only one variant was saved, keep legacy core in its matching slot.
    if (empty($appearanceIn['dark']) && !$legacyIsLight) $dark = primoraAppearanceVariant($core, $core, $dark['brandPrimaryColor'], $dark['brandSecondaryColor']);
    if (empty($appearanceIn['light']) && $legacyIsLight) $light = primoraAppearanceVariant($core, $core, $light['brandPrimaryColor'], $light['brandSecondaryColor']);

    $core['version'] = 3;
    $core['appearance'] = ['mode' => $mode, 'dark' => $dark, 'light' => $light];
    return $core;
}


function primoraCustomizationDefaults() {
    return normalizePrimoraCustomization(primoraCustomizationCoreDefaults());
}
