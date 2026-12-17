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
        'photo' => ['Photo', '', 'center', 0, 16, 0],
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
        'imageUrl' => '',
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
        'profileButton' => ['visible' => true, 'label' => '+ ADD FUNDS', 'action' => 'deposit', 'url' => '', 'icon' => 'plus', 'imageUrl' => ''],
        'header' => primoraHeaderDefaults(),
        'invite' => ['enabled' => true, 'label' => 'Invite Friends', 'rewardText' => ''],
        'shapes' => ['social' => 'rounded', 'header' => 'circle', 'tab' => 'pill', 'button' => 'pill', 'card' => 'rounded'],
        'historyTemplate' => 'original-panel',
        // Empty = follow theme brand/page colours; explicit admin colours
        // are canonical across Light/Black (surface contrast only).
        'historyColors' => [
        'cardBg' => '',
        'headerBg' => '',
        'headerText' => '',
        'rowText' => '',
        'mutedText' => '',
        'orderId' => '',
        'service' => '',
        'qty' => '',
        'charge' => '',
        'statusCancelled' => '',
        'statusProcessing' => '',
        'statusCompleted' => '',
        'statusPartial' => '',
        'statusPending' => '',
        'border' => '',
        'searchBg' => '',
        'searchText' => '',
        'searchBorder' => '',
        'searchFocus' => '',
        'filterActiveBg' => '',
        'filterActiveText' => '',
        ],
        'controls' => primoraDefaultControls(),
        'depositPresets' => primoraDefaultDepositPresets(),
        'depositPresetStyle' => primoraNormalizeDepositPresetStyle(null),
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


function primoraCleanImageUrl($value) {
    if (!is_scalar($value)) return '';
    $s = trim((string)$value);
    if (preg_match('#^https://[^\s"\'<>]+$#i', $s)) return substr($s, 0, 500);
    if (strlen($s) <= 450000 && preg_match('#^data:image/(png|jpeg|webp);base64,[a-z0-9+/=]+$#i', $s)) return $s;
    return '';
}
function primoraControlIds() {
    return ['verifyButton','categoryPicker','servicePicker','placeOrder','topServicesButton','historyFilterAll','historyFilterPending','historyFilterProcessing','historyFilterCompleted','historyFilterPartial','historyFilterCancelled','historySearchButton','historyRefreshButton','historyCancelButton','historyCopyButton','historyPlaceOrderButton','depositAmountInput','depositPayButton','depositOpenCheckoutButton','depositCheckAgainButton','depositDoneButton','userIdCopyButton','inviteCopyButton','referralApplyButton','referralRefreshButton','referralWithdrawButton','promoteButton','contactTelegramButton','contactPhoneButton','contactSupportButton','termsButton','withdrawButton','settingsButton','languageButton','logoutButton'];
}
function primoraDefaultControls() {
    $out = [];
    foreach (primoraControlIds() as $id) {
        $out[$id] = ['visible' => true, 'label' => '', 'icon' => '', 'imageUrl' => '',
            'textColor' => '', 'bgColor' => '', 'borderColor' => '',
            'radius' => 0, 'font' => 0, 'padding' => 0];
    }
    return $out;
}
function primoraNormalizeControls($input) {
    $out = primoraDefaultControls();
    if (!is_array($input)) return $out;
    foreach (primoraControlIds() as $id) {
        $x = (isset($input[$id]) && is_array($input[$id])) ? $input[$id] : null;
        if (!$x) continue;
        $out[$id] = [
            'visible' => array_key_exists('visible', $x) ? primoraCleanBool($x['visible'], true) : true,
            'label' => primoraCleanLabel($x['label'] ?? null, '', 60),
            'icon' => primoraCleanLabel($x['icon'] ?? null, '', 24),
            'imageUrl' => primoraCleanImageUrl($x['imageUrl'] ?? ''),
            'textColor' => primoraCleanColor($x['textColor'] ?? ''),
            'bgColor' => primoraCleanColor($x['bgColor'] ?? ''),
            'borderColor' => primoraCleanColor($x['borderColor'] ?? ''),
            'radius' => primoraClampInt($x['radius'] ?? null, 0, 0, 64),
            'font' => primoraClampInt($x['font'] ?? null, 0, 0, 32),
            'padding' => primoraClampInt($x['padding'] ?? null, 0, 0, 40),
        ];
    }
    return $out;
}
function primoraDefaultDepositPresets() {
    $out = [];
    foreach ([10, 100, 1000, 10000] as $amount) {
        $out[] = ['id' => 'preset-' . $amount, 'amount' => $amount, 'label' => '', 'visible' => true];
    }
    return $out;
}
function primoraNormalizeDepositPresets($input) {
    if (!is_array($input)) return primoraDefaultDepositPresets();
    $out = []; $seen = [];
    foreach ($input as $x) {
        if (!is_array($x) || count($out) >= 12) continue;
        $amount = is_numeric($x['amount'] ?? null) ? (int)round((float)$x['amount']) : 0;
        if ($amount < 1 || $amount > 100000) continue;
        $id = is_scalar($x['id'] ?? null) ? substr(trim((string)$x['id']), 0, 48) : '';
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $id)) $id = 'preset-' . $amount;
        if (isset($seen[$id])) $id = $id . '-' . (count($out) + 1);
        $seen[$id] = true;
        $out[] = ['id' => $id, 'amount' => $amount,
            'label' => primoraCleanLabel($x['label'] ?? null, '', 24),
            'visible' => array_key_exists('visible', $x) ? primoraCleanBool($x['visible'], true) : true];
    }
    return $out;
}
function primoraNormalizeDepositPresetStyle($input) {
    $x = is_array($input) ? $input : [];
    return [
        'textColor' => primoraCleanColor($x['textColor'] ?? ''),
        'bgColor' => primoraCleanColor($x['bgColor'] ?? ''),
        'borderColor' => primoraCleanColor($x['borderColor'] ?? ''),
        'activeTextColor' => primoraCleanColor($x['activeTextColor'] ?? ''),
        'activeBgColor' => primoraCleanColor($x['activeBgColor'] ?? ''),
        'activeBorderColor' => primoraCleanColor($x['activeBorderColor'] ?? ''),
        'radius' => primoraClampInt($x['radius'] ?? null, 0, 0, 64),
        'font' => primoraClampInt($x['font'] ?? null, 0, 0, 32),
        'padding' => primoraClampInt($x['padding'] ?? null, 0, 0, 40),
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
        'imageUrl' => primoraCleanImageUrl($item['imageUrl'] ?? ''),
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
            'imageUrl' => primoraCleanImageUrl($input['profileButton']['imageUrl'] ?? ''),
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
    if (in_array($historyVal, ['table','original-panel','classic','cards','compact','timeline','chips','grouped','grid','minimal','detailed'], true)) {
        $out['historyTemplate'] = $historyVal;
    }

    $historyColorsIn = (isset($input['historyColors']) && is_array($input['historyColors']))
        ? $input['historyColors'] : [];
    foreach (array_keys($out['historyColors']) as $historyColorKey) {
        $out['historyColors'][$historyColorKey] =
            primoraCleanColor($historyColorsIn[$historyColorKey] ?? '');
    }

    $out['controls'] = primoraNormalizeControls($input['controls'] ?? null);
    $out['depositPresets'] = primoraNormalizeDepositPresets($input['depositPresets'] ?? null);
    $out['depositPresetStyle'] = primoraNormalizeDepositPresetStyle($input['depositPresetStyle'] ?? null);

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

// One canonical customisation: Light/Black is night mode only.
// Structure + brand are shared; mode only transforms surface/text/border
// contrast. Legacy divergent variants canonicalise on normalize:
// core-matching variant wins (core = last published/edited slot),
// otherwise the more customised variant wins over an untouched default.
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
function primoraHexToHsl($hex) {
    if (!preg_match('/^#[0-9a-f]{6}$/', strtolower((string)$hex))) return null;
    $r = hexdec(substr($hex, 1, 2)) / 255; $g = hexdec(substr($hex, 3, 2)) / 255; $b = hexdec(substr($hex, 5, 2)) / 255;
    $max = max($r, $g, $b); $min = min($r, $g, $b); $l = ($max + $min) / 2;
    if ($max === $min) return [0, 0, $l];
    $d = $max - $min;
    $sat = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
    if ($max === $r) $h = ($g - $b) / $d + ($g < $b ? 6 : 0);
    elseif ($max === $g) $h = ($b - $r) / $d + 2;
    else $h = ($r - $g) / $d + 4;
    return [$h * 60, $sat, $l];
}
function primoraHslToHex($h, $s, $l) {
    $c = (1 - abs(2 * $l - 1)) * $s; $x = $c * (1 - abs(fmod($h / 60, 2) - 1)); $m = $l - $c / 2;
    if ($h < 60) $rgb = [$c, $x, 0]; elseif ($h < 120) $rgb = [$x, $c, 0];
    elseif ($h < 180) $rgb = [0, $c, $x]; elseif ($h < 240) $rgb = [0, $x, $c];
    elseif ($h < 300) $rgb = [$x, 0, $c]; else $rgb = [$c, 0, $x];
    $out = '#';
    foreach ($rgb as $v) $out .= str_pad(dechex((int)round(($v + $m) * 255)), 2, '0', STR_PAD_LEFT);
    return $out;
}
function primoraLuminance($hex) {
    if (!preg_match('/^#[0-9a-f]{6}$/', strtolower((string)$hex))) return 0;
    $f = function ($v) { $x = $v / 255; return $x <= 0.03928 ? $x / 12.92 : pow(($x + 0.055) / 1.055, 2.4); };
    return 0.2126 * $f(hexdec(substr($hex, 1, 2))) + 0.7152 * $f(hexdec(substr($hex, 3, 2)))
        + 0.0722 * $f(hexdec(substr($hex, 5, 2)));
}
function primoraContrast($a, $b) {
    $x = max(primoraLuminance($a), primoraLuminance($b));
    $y = min(primoraLuminance($a), primoraLuminance($b));
    return ($x + 0.05) / ($y + 0.05);
}
function primoraSurfaceForMode($hex, $mode, $kind = 'card') {
    if ($hex === '' || $hex === null) return '';
    $hsl = primoraHexToHsl($hex);
    if (!$hsl) return $hex;
    $light = $mode === 'light';
    $defaults = $light
        ? ['#181824' => '#f4f4f6', '#12121a' => '#ffffff', '#262633' => '#e2e8f0',
           '#080d19' => '#fff7ed', '#101827' => '#ffffff', '#0d1526' => '#ffffff', '#2a3650' => '#fed7aa']
        : ['#f4f4f6' => '#181824', '#ffffff' => '#12121a', '#e2e8f0' => '#262633',
           '#fff7ed' => '#080d19', '#fed7aa' => '#2a3650'];
    if (isset($defaults[strtolower($hex)])) return $defaults[strtolower($hex)];
    if ($light ? $hsl[2] >= 0.72 : $hsl[2] <= 0.32) return strtolower($hex);
    $l = $light ? ($kind === 'page' ? 0.96 : ($kind === 'border' ? 0.82 : 0.97))
        : ($kind === 'page' ? 0.06 : ($kind === 'border' ? 0.28 : 0.10));
    return primoraHslToHex($hsl[0], min($hsl[1], $light ? 0.38 : 0.45), $l);
}
function primoraForegroundForMode($hex, $bg, $mode, $min = 4.5) {
    if ($hex === '' || $hex === null) return '';
    $hsl = primoraHexToHsl($hex);
    if (!$hsl || !primoraHexToHsl($bg)) return strtolower($hex);
    $defaults = $mode === 'light'
        ? ['#94a3b8' => '#64748b', '#f8fafc' => '#0f172a', '#ffd700' => '#9a3412', '#00f5d4' => '#0f766e']
        : ['#64748b' => '#94a3b8', '#0f172a' => '#f8fafc', '#57534e' => '#94a3b8', '#78716c' => '#94a3b8'];
    if (isset($defaults[strtolower($hex)])) return $defaults[strtolower($hex)];
    if (primoraContrast($hex, $bg) >= $min) return strtolower($hex);
    if ($hsl[1] < 0.08) return $mode === 'light' ? '#0f172a' : '#f8fafc';
    $l = $hsl[2];
    for ($i = 0; $i < 40; $i++) {
        $l += $mode === 'light' ? -0.025 : 0.025;
        if ($l <= 0.08 || $l >= 0.94) break;
        $candidate = primoraHslToHex($hsl[0], $hsl[1], $l);
        if (primoraContrast($candidate, $bg) >= $min) return $candidate;
    }
    return primoraHslToHex($hsl[0], $hsl[1], $mode === 'light' ? 0.22 : 0.82);
}
function primoraCanonicalStructure($c) {
    $strip = function ($v) use (&$strip) {
        if (!is_array($v)) return $v;
        $out = [];
        foreach ($v as $k => $x) {
            if (in_array($k, ['color', 'bgColor', 'borderColor'], true)) continue;
            $out[$k] = $strip($x);
        }
        return $out;
    };
    $pages = []; $styles = [];
    foreach ($c['layout']['pages'] as $page => $blocks) {
        $pages[$page] = [];
        foreach ($blocks as $b) {
            $pages[$page][] = [$b['id'], $b['type'], $b['label'], $b['text'], $b['url'], $b['action'] ?? '', $b['imageUrl'] ?? '',
                $b['visible'], (string)$b['width'], $b['height'], $b['font'], $b['padding'], $b['margin'],
                $b['radius'], $b['align']];
        }
        $st = $c['layout']['pageStyles'][$page];
        $styles[$page] = [$st['padding'], $st['gap']];
    }
    return [
        'socials' => array_map(function ($x) { return [$x['id'], $x['label'], $x['icon'], $x['visible'], $x['target']]; }, $c['socials']),
        'tabs' => array_map(function ($x) { return [$x['id'], $x['label'], $x['icon'], $x['visible'], $x['font'], $x['height']]; }, $c['tabs']),
        'news' => $c['news'], 'profileButton' => $c['profileButton'], 'header' => $strip($c['header']),
        'invite' => $c['invite'], 'shapes' => $c['shapes'], 'historyTemplate' => $c['historyTemplate'],
        'features' => $c['features'],
        'controls' => array_map(function ($x) {
            return [$x['visible'], $x['label'], $x['icon'], $x['imageUrl'], $x['radius'], $x['font'], $x['padding']];
        }, $c['controls'] ?? []),
        'depositPresets' => $c['depositPresets'] ?? [],
        'depositPresetStyle' => isset($c['depositPresetStyle'])
            ? [$c['depositPresetStyle']['radius'], $c['depositPresetStyle']['font'], $c['depositPresetStyle']['padding']] : [],
        'layout' => ['orderCustomized' => !empty($c['layout']['orderCustomized']),
            'pageStyles' => $styles, 'pages' => $pages],
    ];
}
function primoraDiffCount($a, $b) {
    if ($a === $b) return 0;
    if (!is_array($a) || !is_array($b)) return 1;
    $n = 0;
    foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
        $n += primoraDiffCount($a[$k] ?? null, $b[$k] ?? null);
    }
    return $n;
}
function primoraColorFingerprint($c) {
    $parts = [
        array_map(function ($x) { return [$x['textColor'], $x['iconColor'], $x['bgColor']]; }, $c['socials']),
        array_map(function ($x) { return [$x['textColor'], $x['bgColor'], $x['activeColor'], $x['iconColor']]; }, $c['tabs']),
        $c['header'], $c['historyColors'] ?? [], $c['controls'] ?? [], $c['depositPresetStyle'] ?? [],
    ];
    foreach ($c['layout']['pageStyles'] as $st) $parts[] = [$st['bg'], $st['text']];
    foreach ($c['layout']['pages'] as $blocks) foreach ($blocks as $b) $parts[] = $b['colors'];
    return strtolower(json_encode($parts));
}
function primoraFillVariantDefaults($v, $mode) {
    $light = $mode === 'light';
    // Reset/default standard users palette, same blue in Light and Black.
    $pageBg = $light ? '#f4f4f6' : '#181824';
    $pageText = $light ? '#0f172a' : '#f8fafc';
    $cardBg = $light ? '#ffffff' : '#12121a';
    $border = $light ? '#e2e8f0' : '#262633';
    $accent = '#2481cc';
    $icon = '#2481cc';
    foreach (['order', 'history', 'deposit', 'more'] as $page) {
        if (empty($v['layout']['pageStyles'][$page]['bg'])) $v['layout']['pageStyles'][$page]['bg'] = $pageBg;
        if (empty($v['layout']['pageStyles'][$page]['text'])) $v['layout']['pageStyles'][$page]['text'] = $pageText;
        foreach ($v['layout']['pages'][$page] as $i => $b) {
            if (empty($b['colors']['text'])) {
                $v['layout']['pages'][$page][$i]['colors']['text'] =
                    primoraIsLightHex($b['colors']['bg'] ?: $cardBg) ? '#0f172a' : '#f8fafc';
            }
            if (empty($b['colors']['bg']) && !in_array($b['type'], ['header', 'text', 'photo', 'spacer', 'divider'], true)) {
                $v['layout']['pages'][$page][$i]['colors']['bg'] = $cardBg;
            }
            if (empty($b['colors']['border']) && !in_array($b['type'], ['header', 'text', 'photo', 'spacer', 'divider'], true)) {
                $v['layout']['pages'][$page][$i]['colors']['border'] = $border;
            }
            if (empty($b['colors']['accent'])) $v['layout']['pages'][$page][$i]['colors']['accent'] = $accent;
            if (empty($b['colors']['icon'])) $v['layout']['pages'][$page][$i]['colors']['icon'] = $icon;
        }
    }
    foreach ($v['socials'] as $i => $x) {
        if (empty($x['bgColor'])) $v['socials'][$i]['bgColor'] = $cardBg;
        if (empty($x['textColor'])) {
            $v['socials'][$i]['textColor'] = $pageText;
        }
    }
    foreach ($v['tabs'] as $i => $t) {
        if (empty($t['bgColor'])) $v['tabs'][$i]['bgColor'] = $cardBg;
        if (empty($t['textColor'])) {
            $v['tabs'][$i]['textColor'] = $light ? '#64748b' : '#94a3b8';
        }
        if (empty($t['activeColor'])) $v['tabs'][$i]['activeColor'] = '#2481cc';
        if (empty($t['iconColor'])) $v['tabs'][$i]['iconColor'] = $light ? '#64748b' : '#94a3b8';
    }
    if (empty($v['header']['name']['color'])) $v['header']['name']['color'] = $pageText;
    if (empty($v['header']['balance']['color'])) $v['header']['balance']['color'] = $light ? '#64748b' : '#94a3b8';
    if (empty($v['header']['notifications']['color'])) $v['header']['notifications']['color'] = $pageText;
    if (empty($v['header']['notifications']['bgColor'])) $v['header']['notifications']['bgColor'] = $cardBg;
    if (empty($v['header']['search']['color'])) $v['header']['search']['color'] = $icon;
    if (empty($v['header']['search']['bgColor'])) $v['header']['search']['bgColor'] = $cardBg;
    return $v;
}
function primoraTransformVariantForMode($source, $sourceMode, $targetMode, $primary, $secondary) {
    $c = $source;
    unset($c['appearance'], $c['brandPrimaryColor'], $c['brandSecondaryColor']);
    if ($sourceMode !== $targetMode) {
        foreach (['order', 'history', 'deposit', 'more'] as $page) {
            $st = &$c['layout']['pageStyles'][$page];
            $st['bg'] = primoraSurfaceForMode($st['bg'], $targetMode, 'page');
            $st['text'] = primoraForegroundForMode($st['text'],
                $st['bg'] ?: ($targetMode === 'light' ? '#f4f4f6' : '#181824'), $targetMode);
            foreach ($c['layout']['pages'][$page] as $i => $b) {
                $bg = primoraSurfaceForMode($b['colors']['bg'], $targetMode, 'card');
                $c['layout']['pages'][$page][$i]['colors']['bg'] = $bg;
                $c['layout']['pages'][$page][$i]['colors']['border'] =
                    primoraSurfaceForMode($b['colors']['border'], $targetMode, 'border');
                $against = $bg ?: ($st['bg'] ?: ($targetMode === 'light' ? '#ffffff' : '#12121a'));
                $c['layout']['pages'][$page][$i]['colors']['text'] =
                    primoraForegroundForMode($b['colors']['text'], $against, $targetMode);
                $c['layout']['pages'][$page][$i]['colors']['accent'] =
                    primoraForegroundForMode($b['colors']['accent'], $against, $targetMode, 3);
                $c['layout']['pages'][$page][$i]['colors']['icon'] =
                    primoraForegroundForMode($b['colors']['icon'], $against, $targetMode, 3);
            }
            unset($st);
        }
        $pageBg = $c['layout']['pageStyles']['order']['bg'] ?: ($targetMode === 'light' ? '#f4f4f6' : '#181824');
        foreach ($c['socials'] as $i => $x) {
            $bg = primoraSurfaceForMode($x['bgColor'], $targetMode, 'card');
            $c['socials'][$i]['bgColor'] = $bg;
            $c['socials'][$i]['textColor'] = primoraForegroundForMode($x['textColor'], $bg ?: $pageBg, $targetMode);
            $c['socials'][$i]['iconColor'] = primoraForegroundForMode($x['iconColor'], $bg ?: $pageBg, $targetMode, 3);
        }
        foreach ($c['tabs'] as $i => $t) {
            $bg = primoraSurfaceForMode($t['bgColor'], $targetMode, 'card');
            $c['tabs'][$i]['bgColor'] = $bg;
            $c['tabs'][$i]['textColor'] = primoraForegroundForMode($t['textColor'], $bg ?: $pageBg, $targetMode);
            $c['tabs'][$i]['activeColor'] = primoraForegroundForMode($t['activeColor'], $bg ?: $pageBg, $targetMode, 3);
            $c['tabs'][$i]['iconColor'] = primoraForegroundForMode($t['iconColor'], $bg ?: $pageBg, $targetMode, 3);
        }
        $h = &$c['header'];
        $h['avatar']['bgColor'] = primoraSurfaceForMode($h['avatar']['bgColor'], $targetMode, 'card');
        $h['avatar']['borderColor'] = primoraSurfaceForMode($h['avatar']['borderColor'], $targetMode, 'border');
        $h['name']['color'] = primoraForegroundForMode($h['name']['color'], $pageBg, $targetMode);
        $h['balance']['color'] = primoraForegroundForMode($h['balance']['color'], $pageBg, $targetMode);
        $h['verified']['bgColor'] = primoraSurfaceForMode($h['verified']['bgColor'], $targetMode, 'card');
        $h['verified']['color'] = primoraForegroundForMode($h['verified']['color'],
            $h['verified']['bgColor'] ?: $pageBg, $targetMode, 3);
        foreach (['notifications', 'search'] as $key) {
            $h[$key]['bgColor'] = primoraSurfaceForMode($h[$key]['bgColor'], $targetMode, 'card');
            $h[$key]['color'] = primoraForegroundForMode($h[$key]['color'],
                $h[$key]['bgColor'] ?: $pageBg, $targetMode, 3);
        }
        $h['profileButtonStyle']['bgColor'] =
            primoraSurfaceForMode($h['profileButtonStyle']['bgColor'], $targetMode, 'card');
        $h['profileButtonStyle']['borderColor'] =
            primoraSurfaceForMode($h['profileButtonStyle']['borderColor'], $targetMode, 'border');
        $h['profileButtonStyle']['color'] = primoraForegroundForMode($h['profileButtonStyle']['color'],
            $h['profileButtonStyle']['bgColor'] ?: $pageBg, $targetMode);
        foreach ($h['customItems'] as $i => $x) {
            $bg = primoraSurfaceForMode($x['bgColor'], $targetMode, 'card');
            $h['customItems'][$i]['bgColor'] = $bg;
            $h['customItems'][$i]['color'] = primoraForegroundForMode($x['color'], $bg ?: $pageBg, $targetMode, 3);
        }
        unset($h);

        foreach (($c['controls'] ?? []) as $cid => $x) {
            $c['controls'][$cid]['bgColor'] = primoraSurfaceForMode($x['bgColor'] ?? '', $targetMode, 'card');
            $c['controls'][$cid]['borderColor'] = primoraSurfaceForMode($x['borderColor'] ?? '', $targetMode, 'border');
            $c['controls'][$cid]['textColor'] = primoraForegroundForMode($x['textColor'] ?? '',
                !empty($c['controls'][$cid]['bgColor']) ? $c['controls'][$cid]['bgColor'] : $pageBg, $targetMode);
        }
        if (!empty($c['depositPresetStyle']) && is_array($c['depositPresetStyle'])) {
            $ps = &$c['depositPresetStyle'];
            $ps['bgColor'] = primoraSurfaceForMode($ps['bgColor'] ?? '', $targetMode, 'card');
            $ps['borderColor'] = primoraSurfaceForMode($ps['borderColor'] ?? '', $targetMode, 'border');
            $ps['textColor'] = primoraForegroundForMode($ps['textColor'] ?? '',
                !empty($ps['bgColor']) ? $ps['bgColor'] : $pageBg, $targetMode);
            $ps['activeBgColor'] = primoraSurfaceForMode($ps['activeBgColor'] ?? '', $targetMode, 'card');
            $ps['activeBorderColor'] = primoraSurfaceForMode($ps['activeBorderColor'] ?? '', $targetMode, 'border');
            $ps['activeTextColor'] = primoraForegroundForMode($ps['activeTextColor'] ?? '',
                !empty($ps['activeBgColor']) ? $ps['activeBgColor'] : $pageBg, $targetMode);
            unset($ps);
        }
        if (!empty($c['historyColors']) && is_array($c['historyColors'])) {
            $hc = &$c['historyColors'];
            foreach (['cardBg', 'headerBg', 'searchBg'] as $k) {
                $hc[$k] = primoraSurfaceForMode($hc[$k] ?? '', $targetMode, 'card');
            }
            foreach (['border', 'searchBorder'] as $k) {
                $hc[$k] = primoraSurfaceForMode($hc[$k] ?? '', $targetMode, 'border');
            }
            $against = !empty($hc['cardBg']) ? $hc['cardBg'] : $pageBg;
            foreach (['headerText', 'rowText', 'mutedText', 'service', 'qty', 'searchText'] as $k) {
                $hc[$k] = primoraForegroundForMode($hc[$k] ?? '', $against, $targetMode);
            }
            foreach (['orderId', 'charge', 'statusCancelled', 'statusProcessing',
                'statusCompleted', 'statusPartial', 'statusPending', 'searchFocus'] as $k) {
                $hc[$k] = primoraForegroundForMode($hc[$k] ?? '', $against, $targetMode, 3);
            }
            $hc['filterActiveBg'] = primoraSurfaceForMode($hc['filterActiveBg'] ?? '', $targetMode, 'card');
            if (!empty($hc['filterActiveText'])) {
                $hc['filterActiveText'] = primoraForegroundForMode($hc['filterActiveText'],
                    !empty($hc['filterActiveBg']) ? $hc['filterActiveBg'] : $against, $targetMode);
            }
            unset($hc);
        }
    }
    $c['brandPrimaryColor'] = $primary;
    $c['brandSecondaryColor'] = $secondary;
    return primoraFillVariantDefaults($c, $targetMode);
}
function normalizePrimoraCustomization($input) {
    if (is_string($input)) {
        $decoded = json_decode($input, true);
        $input = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($input)) $input = [];
    $coreIn = primoraNormalizeCustomizationCore($input);
    $appearanceIn = (isset($input['appearance']) && is_array($input['appearance'])) ? $input['appearance'] : [];
    $mode = is_scalar($appearanceIn['mode'] ?? null) ? strtolower(trim((string)$appearanceIn['mode'])) : 'system';
    if (!in_array($mode, ['system', 'dark', 'light'], true)) $mode = 'system';
    $has = function ($raw) { return is_array($raw) && !empty($raw); };
    $darkRaw = $has($appearanceIn['dark'] ?? null)
        ? primoraAppearanceVariant($appearanceIn['dark'], $coreIn, '#2481cc', '#5b8def') : null;
    $lightRaw = $has($appearanceIn['light'] ?? null)
        ? primoraAppearanceVariant($appearanceIn['light'], $coreIn, '#2481cc', '#5b8def') : null;
    $coreMode = primoraIsLightHex($coreIn['layout']['pageStyles']['order']['bg'] ?? '') ? 'light' : 'dark';
    if ($darkRaw && $lightRaw) {
        $coreStruct = json_encode(primoraCanonicalStructure($coreIn));
        $darkStruct = json_encode(primoraCanonicalStructure($darkRaw));
        $lightStruct = json_encode(primoraCanonicalStructure($lightRaw));
        $defaults = primoraCanonicalStructure(primoraNormalizeCustomizationCore([]));
        $darkScore = primoraDiffCount(primoraCanonicalStructure($darkRaw), $defaults);
        $lightScore = primoraDiffCount(primoraCanonicalStructure($lightRaw), $defaults);
        if ($darkStruct === $lightStruct) {
            if (($appearanceIn['canonicalMode'] ?? '') === 'light') {
                $canonical = $lightRaw; $canonicalMode = 'light';
            } elseif (($appearanceIn['canonicalMode'] ?? '') === 'dark') {
                $canonical = $darkRaw; $canonicalMode = 'dark';
            } else {
                $coreColors = primoraColorFingerprint($coreIn);
                if (primoraColorFingerprint($lightRaw) === $coreColors
                    && primoraColorFingerprint($darkRaw) !== $coreColors) {
                    $canonical = $lightRaw; $canonicalMode = 'light';
                } else { $canonical = $darkRaw; $canonicalMode = 'dark'; }
            }
        } elseif ($darkStruct === $coreStruct && $lightStruct !== $coreStruct
            && !($darkScore <= 3 && $lightScore > $darkScore + 3)) {
            $canonical = $darkRaw; $canonicalMode = 'dark';
        } elseif ($lightStruct === $coreStruct && $darkStruct !== $coreStruct
            && !($lightScore <= 3 && $darkScore > $lightScore + 3)) {
            $canonical = $lightRaw; $canonicalMode = 'light';
        } elseif ($lightScore > $darkScore) { $canonical = $lightRaw; $canonicalMode = 'light'; }
        else { $canonical = $darkRaw; $canonicalMode = 'dark'; }
    } elseif ($darkRaw) { $canonical = $darkRaw; $canonicalMode = 'dark'; }
    elseif ($lightRaw) { $canonical = $lightRaw; $canonicalMode = 'light'; }
    else {
        $canonical = $coreIn; $canonicalMode = $coreMode;
        $canonical['brandPrimaryColor'] = '#2481cc';
        $canonical['brandSecondaryColor'] = '#5b8def';
    }
    $primary = strtolower($canonical['brandPrimaryColor']);
    $secondary = strtolower($canonical['brandSecondaryColor']);
    $dark = primoraTransformVariantForMode($canonical, $canonicalMode, 'dark', $primary, $secondary);
    $light = primoraTransformVariantForMode($canonical, $canonicalMode, 'light', $primary, $secondary);
    $core = $canonicalMode === 'dark' ? $dark : $light;
    unset($core['brandPrimaryColor'], $core['brandSecondaryColor']);
    $core['version'] = 3;
    $core['appearance'] = ['mode' => $mode, 'canonicalMode' => $canonicalMode, 'dark' => $dark, 'light' => $light];
    return $core;
}


function primoraCustomizationDefaults() {
    return normalizePrimoraCustomization(primoraCustomizationCoreDefaults());
}
