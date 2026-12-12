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
    return ['pages' => $pages, 'pageStyles' => $pageStyles, 'orderCustomized' => false];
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
        'header' => primoraHeaderDefaults(),
        'invite' => ['enabled' => true, 'label' => 'Invite Friends', 'rewardText' => ''],
        'shapes' => ['social' => 'circle', 'header' => 'circle', 'tab' => 'pill', 'button' => 'pill', 'card' => 'rounded'],
        'historyTemplate' => 'table',
        'features' => [
            'verifyPhone' => true, 'search' => true, 'notifications' => true,
            'categories' => true, 'topServices' => true, 'historyFilters' => true,
            'deposit' => true, 'withdraw' => true, 'support' => true, 'holidayPromo' => true,
        ],
        'layout' => primoraCustomizationLayoutDefaults(),
    ];
}

function primoraHeaderDefaults() {
    return [
        'order' => ['avatar', 'identity', 'profileButton', 'notifications', 'search'],
        'identityOrder' => ['name', 'verified', 'balance'],
        'identityVisible' => true,
        'avatar' => ['visible' => true, 'size' => 48, 'shape' => 'circle', 'borderWidth' => 2, 'borderColor' => '', 'bgColor' => ''],
        'name' => ['visible' => true, 'font' => 16, 'color' => ''],
        'verified' => ['visible' => true, 'icon' => 'check', 'color' => '', 'bgColor' => '', 'size' => 16,
            'position' => 'afterName', 'showWhen' => 'verified'],
        'balance' => ['visible' => true, 'label' => '', 'format' => '2dec', 'currency' => 'ETB',
            'position' => 'underName', 'font' => 13, 'color' => ''],
        'notifications' => ['size' => 22, 'color' => '', 'bgColor' => ''],
        'search' => ['size' => 22, 'color' => '', 'bgColor' => ''],
        'profileButtonStyle' => ['font' => 11, 'color' => '', 'bgColor' => '', 'borderColor' => '', 'radius' => 20],
        'customItems' => [],
    ];
}

function primoraNormalizeHeader($input) {
    $d = primoraHeaderDefaults();
    if (!is_array($input)) return $d;
    $pick = function ($v, $list, $fb) { return in_array($v, $list, true) ? $v : $fb; };
    $icons = ['star','wallet','gift','plus','bell','search','check','shield','crown','heart','bolt','chat','phone','globe','home','user','card','clock','menu','grid','telegram','youtube','tiktok','facebook','instagram','twitter','settings','help','share','qr'];
    $items = []; $seenItem = [];
    foreach ((isset($input['customItems']) && is_array($input['customItems'])) ? $input['customItems'] : [] as $it) {
        if (!is_array($it) || count($items) >= 8) continue;
        $id = is_scalar($it['id'] ?? null) ? substr(trim((string)$it['id']), 0, 48) : '';
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $id) || isset($seenItem[$id])) continue;
        $seenItem[$id] = true;
        $items[] = [
            'id' => $id,
            'visible' => array_key_exists('visible', $it) ? primoraCleanBool($it['visible'], true) : true,
            'label' => primoraCleanLabel($it['label'] ?? null, '', 24),
            'icon' => $pick(is_scalar($it['icon'] ?? null) ? (string)$it['icon'] : '', $icons, 'star'),
            'action' => $pick(is_scalar($it['action'] ?? null) ? (string)$it['action'] : '',
                ['deposit','invite','url','order','history','more','notifications','search','none'], 'none'),
            'url' => primoraCleanUrl($it['url'] ?? ''),
            'color' => primoraCleanColor($it['color'] ?? ''),
            'bgColor' => primoraCleanColor($it['bgColor'] ?? ''),
            'size' => primoraClampInt($it['size'] ?? null, 22, 14, 40),
            'side' => (($it['side'] ?? '') === 'left') ? 'left' : 'right',
        ];
        if ($items[count($items)-1]['action'] === 'url' && $items[count($items)-1]['url'] === '') {
            $items[count($items)-1]['action'] = 'none';
        }
    }
    $knownTop = array_merge(['avatar','identity','profileButton','notifications','search'],
        array_map(function ($i) { return 'custom:' . $i['id']; }, $items));
    $order = [];
    foreach ((isset($input['order']) && is_array($input['order'])) ? $input['order'] : [] as $id) {
        if (is_string($id) && in_array($id, $knownTop, true) && !in_array($id, $order, true)) $order[] = $id;
    }
    foreach ($knownTop as $id) if (!in_array($id, $order, true)) $order[] = $id;
    $identityOrder = [];
    foreach ((isset($input['identityOrder']) && is_array($input['identityOrder'])) ? $input['identityOrder'] : [] as $id) {
        if (in_array($id, ['name','verified','balance'], true) && !in_array($id, $identityOrder, true)) $identityOrder[] = $id;
    }
    foreach (['name','verified','balance'] as $id) if (!in_array($id, $identityOrder, true)) $identityOrder[] = $id;
    $a = is_array($input['avatar'] ?? null) ? $input['avatar'] : [];
    $n = is_array($input['name'] ?? null) ? $input['name'] : [];
    $v = is_array($input['verified'] ?? null) ? $input['verified'] : [];
    $b = is_array($input['balance'] ?? null) ? $input['balance'] : [];
    $act = function ($x, $fb) {
        $x = is_array($x) ? $x : [];
        return ['size' => primoraClampInt($x['size'] ?? null, $fb['size'], 14, 40),
            'color' => primoraCleanColor($x['color'] ?? ''), 'bgColor' => primoraCleanColor($x['bgColor'] ?? '')];
    };
    $ps = is_array($input['profileButtonStyle'] ?? null) ? $input['profileButtonStyle'] : [];
    return [
        'order' => $order,
        'identityOrder' => $identityOrder,
        'identityVisible' => array_key_exists('identityVisible', $input)
            ? primoraCleanBool($input['identityVisible'], true) : true,
        'avatar' => [
            'visible' => array_key_exists('visible', $a) ? primoraCleanBool($a['visible'], true) : true,
            'size' => primoraClampInt($a['size'] ?? null, 48, 28, 80),
            'shape' => $pick(is_scalar($a['shape'] ?? null) ? (string)$a['shape'] : '', ['circle','rounded','square'], 'circle'),
            'borderWidth' => primoraClampInt($a['borderWidth'] ?? null, 2, 0, 6),
            'borderColor' => primoraCleanColor($a['borderColor'] ?? ''),
            'bgColor' => primoraCleanColor($a['bgColor'] ?? ''),
        ],
        'name' => [
            'visible' => array_key_exists('visible', $n) ? primoraCleanBool($n['visible'], true) : true,
            'font' => primoraClampInt($n['font'] ?? null, 16, 10, 28),
            'color' => primoraCleanColor($n['color'] ?? ''),
        ],
        'verified' => [
            'visible' => array_key_exists('visible', $v) ? primoraCleanBool($v['visible'], true) : true,
            'icon' => $pick(is_scalar($v['icon'] ?? null) ? (string)$v['icon'] : '',
                ['check','star','shield','crown','heart','bolt'], 'check'),
            'color' => primoraCleanColor($v['color'] ?? ''),
            'bgColor' => primoraCleanColor($v['bgColor'] ?? ''),
            'size' => primoraClampInt($v['size'] ?? null, 16, 10, 36),
            'position' => $pick(is_scalar($v['position'] ?? null) ? (string)$v['position'] : '',
                ['afterName','beforeName','avatarCorner','ownRow'], 'afterName'),
            'showWhen' => $pick(is_scalar($v['showWhen'] ?? null) ? (string)$v['showWhen'] : '',
                ['verified','always'], 'verified'),
        ],
        'balance' => [
            'visible' => array_key_exists('visible', $b) ? primoraCleanBool($b['visible'], true) : true,
            'label' => primoraCleanLabel($b['label'] ?? null, '', 24),
            'format' => $pick(is_scalar($b['format'] ?? null) ? (string)$b['format'] : '', ['2dec','0dec','compact'], '2dec'),
            'currency' => primoraCleanLabel($b['currency'] ?? null, 'ETB', 8),
            'position' => $pick(is_scalar($b['position'] ?? null) ? (string)$b['position'] : '',
                ['underName','right','belowHeader'], 'underName'),
            'font' => primoraClampInt($b['font'] ?? null, 13, 9, 26),
            'color' => primoraCleanColor($b['color'] ?? ''),
        ],
        'notifications' => $act($input['notifications'] ?? null, $d['notifications']),
        'search' => $act($input['search'] ?? null, $d['search']),
        'profileButtonStyle' => [
            'font' => primoraClampInt($ps['font'] ?? null, 11, 9, 22),
            'color' => primoraCleanColor($ps['color'] ?? ''),
            'bgColor' => primoraCleanColor($ps['bgColor'] ?? ''),
            'borderColor' => primoraCleanColor($ps['borderColor'] ?? ''),
            'radius' => primoraClampInt($ps['radius'] ?? null, 20, 0, 32),
        ],
        'customItems' => $items,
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
        // Theme is always visible in both variants: it is how customers
        // switch Auto Telegram / Light / Black, so a stored false from an
        // old template must never hide it.
        'visible' => $default['type'] === 'theme' ? true : (array_key_exists('visible', $item)
            ? primoraCleanBool($item['visible'], $default['visible'])
            : $default['visible']),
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
        if ($page === 'order' && empty($input['orderCustomized'])) {
            // Template/default layouts always put socials before
            // Category/Service. Only an explicit admin reorder, recorded
            // as orderCustomized=true by the builder, may change that.
            // Custom blocks keep their slots; functional blocks fill
            // theirs in canonical order.
            $canonical = [];
            foreach ($functional as $b) {
                foreach ($list as $block) {
                    if ($block['type'] === $b[0]) { $canonical[] = $block; break; }
                }
            }
            $i = 0;
            foreach ($list as $idx => $block) {
                if (isset($functionalByType[$block['type']])) $list[$idx] = $canonical[$i++];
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

    return ['pages' => $pages, 'pageStyles' => $pageStyles,
        'orderCustomized' => !empty($input['orderCustomized'])];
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
        if ($mode === 'hidden') $mode = 'disabled'; // legacy alias
        if (!in_array($mode, ['scrolling','static','fade','typewriter','pulse','card','minimal','disabled'], true)) $mode = 'scrolling';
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

    $out['header'] = primoraNormalizeHeader($input['header'] ?? null);
    $shapeKinds = ['circle','hexagon','square','rounded','pill','diamond','squircle','blob','arch'];
    $shapesIn = (isset($input['shapes']) && is_array($input['shapes'])) ? $input['shapes'] : [];
    foreach (['social','header','tab','button','card'] as $shapeKey) {
        $shapeVal = is_scalar($shapesIn[$shapeKey] ?? null) ? (string)$shapesIn[$shapeKey] : '';
        if (in_array($shapeVal, $shapeKinds, true)) $out['shapes'][$shapeKey] = $shapeVal;
    }
    $historyVal = is_scalar($input['historyTemplate'] ?? null) ? (string)$input['historyTemplate'] : '';
    if (in_array($historyVal, ['table','classic','cards','compact','timeline','chips','grouped','grid','minimal','detailed'], true)) {
        $out['historyTemplate'] = $historyVal;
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
