<?php
// CLI synthetic tests only; .htaccess denies test_*.php on the web.
require_once __DIR__ . '/helpers/customization.php';

function check($name, $cond) {
    if (!$cond) { fwrite(STDERR, "$name FAILED\n"); exit(1); }
    echo "$name OK\n";
}
function typesOf($blocks) { return array_map(function ($b) { return $b['type']; }, $blocks); }

// Old version 1 JSON normalizes to version 2 with the default layout and
// keeps its existing values.
$old = normalizePrimoraCustomization(json_encode([
    'socials' => [['id' => 'telegram', 'label' => 'TG', 'icon' => 'telegram', 'visible' => false, 'target' => 'https://t.me/example']],
    'tabs' => [['id' => 'more', 'label' => 'Menu', 'icon' => 'user', 'visible' => true]],
    'news' => ['mode' => 'static', 'label' => 'HI', 'text' => 'Hello', 'speed' => 30],
    'features' => ['search' => false],
]));
check('version 3', $old['version'] === 3);
check('old social kept + colors added', $old['socials'][0]['label'] === 'TG'
    && $old['socials'][0]['visible'] === false
    && $old['socials'][0]['textColor'] === '' && $old['socials'][0]['bgColor'] === '');
check('old tab kept + style defaults', $old['tabs'][0]['label'] === 'Menu'
    && $old['tabs'][0]['font'] === 100 && $old['tabs'][0]['height'] === 56
    && $old['tabs'][0]['activeColor'] === '');
check('old news/features kept', $old['news']['text'] === 'Hello' && $old['features']['search'] === false);
check('order defaults', typesOf($old['layout']['pages']['order']) ===
    ['header', 'news', 'verify', 'socials', 'category', 'service', 'orderForm', 'topServices']);
check('history defaults', typesOf($old['layout']['pages']['history']) ===
    ['header', 'filters', 'search', 'orders']);
check('deposit defaults', typesOf($old['layout']['pages']['deposit']) ===
    ['header', 'balance', 'amount', 'methods', 'depositButton', 'depositStatus', 'depositHistory']);
check('more defaults', typesOf($old['layout']['pages']['more']) ===
    ['header', 'userId', 'invite', 'referralEarnings', 'promote', 'contact', 'terms',
     'withdraw', 'settings', 'theme', 'language', 'logout']);
$more = [];
foreach ($old['layout']['pages']['more'] as $b) $more[$b['type']] = $b;
check('more hidden defaults', $more['withdraw']['visible'] === false
    && $more['settings']['visible'] === false && $more['theme']['visible'] === true
    && $more['language']['visible'] === false && $more['logout']['visible'] === false
    && $more['invite']['visible'] === true);
check('topServices hidden default', $old['layout']['pages']['order'][7]['visible'] === false);
check('page style defaults', $old['layout']['pageStyles']['order'] ===
    ['bg' => '', 'text' => '', 'padding' => 0, 'gap' => 0]);
check('block default shape', $old['layout']['pages']['order'][0] === [
    'id' => 'order-header', 'type' => 'header', 'label' => 'Header', 'text' => '', 'url' => '',
    'visible' => true, 'width' => 100, 'height' => 0, 'font' => 100, 'padding' => 0,
    'margin' => 0, 'radius' => 0, 'align' => 'left',
    'colors' => ['text' => '', 'bg' => '', 'border' => '', 'accent' => '', 'icon' => ''],
]);

// Validation: clamps, colors, urls, duplicate/wrong-page/unknown types,
// unsafe and duplicate ids, custom repeats, page style clamps.
$custom = [];
for ($i = 0; $i < 50; $i++) $custom[] = ['id' => 'promo', 'type' => 'text', 'text' => 'Hi ' . $i];
$v = normalizePrimoraCustomization([
    'tabs' => [['id' => 'order', 'label' => 'Buy', 'icon' => 'grid', 'visible' => false,
        'textColor' => '#AABBCC', 'bgColor' => 'red', 'activeColor' => '#12345',
        'iconColor' => '#00ff00', 'font' => 999, 'height' => 1]],
    'socials' => [['id' => 'top', 'label' => 'Top', 'icon' => 'top', 'visible' => true,
        'target' => 'javascript:alert(1)', 'textColor' => '#111111', 'iconColor' => 'x', 'bgColor' => '#222222']],
    'layout' => [
        'pages' => [
            'order' => array_merge([
                ['id' => 'bad id!', 'type' => 'header', 'label' => str_repeat('L', 200),
                    'width' => 1, 'height' => 9999, 'font' => 1, 'padding' => -5,
                    'margin' => 99, 'radius' => 99, 'align' => 'middle',
                    'url' => 'http://example.com', 'visible' => 'false',
                    'colors' => ['text' => '#FF0000', 'bg' => 'blue', 'border' => '#1234567',
                        'accent' => '', 'icon' => '#abcdef']],
                ['id' => 'order-header', 'type' => 'header'],          // duplicate functional
                ['id' => 'x1', 'type' => 'orders'],                      // wrong page
                ['id' => 'x2', 'type' => 'nope'],                        // unknown
                ['id' => 'cta', 'type' => 'button', 'text' => 'Go', 'url' => 'https://example.com/x'],
                ['id' => 'cta', 'type' => 'banner', 'text' => ''],       // duplicate id, empty text
            ], $custom),
            'more' => [['id' => 'order-header', 'type' => 'header']],   // id collides across pages
        ],
        'pageStyles' => ['order' => ['bg' => '#101010', 'text' => 'nope', 'padding' => 999, 'gap' => -1]],
    ],
]);
$order = $v['layout']['pages']['order'];
check('tab validation', $v['tabs'][0]['visible'] === true
    && $v['tabs'][0]['textColor'] === '#aabbcc' && $v['tabs'][0]['bgColor'] === ''
    && $v['tabs'][0]['activeColor'] === '' && $v['tabs'][0]['iconColor'] === '#00ff00'
    && $v['tabs'][0]['font'] === 180 && $v['tabs'][0]['height'] === 40);
check('social validation', $v['socials'][0]['target'] === ''
    && $v['socials'][0]['textColor'] === '#111111' && $v['socials'][0]['iconColor'] === ''
    && $v['socials'][0]['bgColor'] === '#222222');
check('40 blocks per page total', count($order) === 40);
$orderTypes = typesOf($order);
check('functional once, wrong-page/unknown dropped',
    count(array_keys($orderTypes, 'header', true)) === 1
    && !in_array('orders', $orderTypes, true) && !in_array('nope', $orderTypes, true)
    && in_array('topServices', $orderTypes, true));
$head = $order[0];
check('block clamps/colors/url/align/visible', $head['id'] === 'order-header'
    && strlen($head['label']) === 80 && $head['width'] === 40 && $head['height'] === 400
    && $head['font'] === 50 && $head['padding'] === 0 && $head['margin'] === 40
    && $head['radius'] === 40 && $head['align'] === 'left' && $head['url'] === ''
    && $head['visible'] === false && $head['colors']['text'] === '#ff0000'
    && $head['colors']['bg'] === '' && $head['colors']['border'] === ''
    && $head['colors']['icon'] === '#abcdef');
check('custom button kept', $order[1]['type'] === 'button' && $order[1]['url'] === 'https://example.com/x'
    && $order[1]['align'] === 'center');
check('duplicate custom id renamed, empty text kept', $order[2]['id'] === 'cta-2' && $order[2]['text'] === '');
$ids = [];
foreach ($v['layout']['pages'] as $blocks) foreach ($blocks as $b) $ids[] = $b['id'];
check('ids globally unique', count($ids) === count(array_unique($ids)));
check('page style validation', $v['layout']['pageStyles']['order'] ===
    ['bg' => '#101010', 'text' => '', 'padding' => 40, 'gap' => 0]);

// Font units: canonical stored percent 50-180, default 100. Admin px
// (blocks base 14, tabs base 12) converts; exact legacy 70 (corrupted
// clamp floor from a px publish) migrates to 100; other percents keep.
$fontOf = function ($blockFont, $tabFont) {
    $c = normalizePrimoraCustomization([
        'tabs' => [['id' => 'order', 'font' => $tabFont]],
        'layout' => ['pages' => ['order' => [['id' => 'order-header', 'type' => 'header', 'font' => $blockFont]]]],
    ]);
    return [$c['layout']['pages']['order'][0]['font'], $c['tabs'][0]['font']];
};
check('font px defaults convert to 100', $fontOf(14, 12) === [100, 100]);
check('font legacy 70 migrates to 100', $fontOf(70, 70) === [100, 100]);
check('font px scales', $fontOf(21, 18) === [150, 150] && $fontOf(7, 6) === [50, 50]);
check('font percent kept', $fontOf(80, 90) === [80, 90] && $fontOf(50, 180) === [50, 180]);
check('font percent clamped 50-180', $fontOf(37, 21) === [50, 50] && $fontOf(999, 999) === [180, 180]);
check('font missing defaults 100', $fontOf(null, null) === [100, 100]);

// Round trip is stable.
check('round trip stable', normalizePrimoraCustomization(json_encode($v)) === $v);
check('defaults round trip', normalizePrimoraCustomization(json_encode(primoraCustomizationDefaults()))
    === primoraCustomizationDefaults());

// Dark/light appearance variants: legacy light theme stays light, dark
// variant exists separately, explicit variants round-trip.
$legacyLight = normalizePrimoraCustomization([
    'layout' => ['pageStyles' => ['order' => ['bg' => '#fff7ed', 'text' => '#1c1917', 'padding' => 12, 'gap' => 10]]],
]);
check('appearance defaults system', $legacyLight['appearance']['mode'] === 'system');
check('legacy light preserved', $legacyLight['appearance']['light']['layout']['pageStyles']['order']['bg'] === '#fff7ed');
check('dark variant separate', isset($legacyLight['appearance']['dark']['layout']['pages']['order']));
$both = normalizePrimoraCustomization([
    'appearance' => [
        'mode' => 'light',
        'dark' => ['brandPrimaryColor' => '#ffd700', 'brandSecondaryColor' => '#00f5d4',
            'profileButton' => ['visible' => false, 'label' => '+ ADD FUNDS', 'action' => 'deposit', 'icon' => 'plus'],
            'features' => ['notifications' => false, 'search' => false]],
        'light' => ['brandPrimaryColor' => '#b45309', 'brandSecondaryColor' => '#0f766e',
            'socials' => [['id' => 'telegram', 'label' => 'Telegram', 'icon' => 'telegram', 'visible' => false]]],
    ],
]);
check('appearance mode kept', $both['appearance']['mode'] === 'light');
check('canonical dark deletions both modes', $both['appearance']['dark']['profileButton']['visible'] === false
    && $both['appearance']['light']['profileButton']['visible'] === false
    && $both['appearance']['light']['features']['notifications'] === false
    && $both['appearance']['light']['features']['search'] === false);
check('canonical brand shared', $both['appearance']['dark']['brandPrimaryColor'] === '#ffd700'
    && $both['appearance']['light']['brandPrimaryColor'] === '#ffd700');
check('appearance round trip', normalizePrimoraCustomization(json_encode($both)) === $both);

// Header profile elements: defaults, order, custom icon validation.
$hdr = normalizePrimoraCustomization([]);
check('header defaults', $hdr['header']['order'] === ['avatar','identity','profileButton','notifications','search']
    && $hdr['header']['avatar']['size'] === 48 && $hdr['header']['verified']['icon'] === 'check'
    && $hdr['header']['balance']['currency'] === 'ETB' && $hdr['header']['customItems'] === []);
$hdr2 = normalizePrimoraCustomization(['header' => [
    'order' => ['search','custom:promo','avatar','bogus','identity','profileButton','notifications'],
    'identityOrder' => ['balance','name'],
    'avatar' => ['visible' => false, 'size' => 999, 'shape' => 'rounded', 'borderColor' => '#AABBCC'],
    'verified' => ['icon' => 'crown', 'position' => 'avatarCorner', 'showWhen' => 'always', 'size' => 1],
    'balance' => ['label' => 'Wallet', 'format' => 'compact', 'position' => 'right', 'font' => 99],
    'customItems' => [
        ['id' => 'promo', 'label' => 'Promo', 'icon' => 'gift', 'action' => 'url', 'url' => 'javascript:x', 'size' => 99, 'side' => 'left'],
        ['id' => 'bad id', 'icon' => 'star'],
    ],
]]);
check('header order/custom kept', $hdr2['header']['order'][0] === 'search'
    && in_array('custom:promo', $hdr2['header']['order'], true)
    && count($hdr2['header']['customItems']) === 1
    && $hdr2['header']['customItems'][0]['action'] === 'none'
    && $hdr2['header']['customItems'][0]['size'] === 40);
check('header clamps', $hdr2['header']['avatar']['visible'] === false
    && $hdr2['header']['avatar']['size'] === 80 && $hdr2['header']['avatar']['borderColor'] === '#aabbcc'
    && $hdr2['header']['verified']['size'] === 10 && $hdr2['header']['balance']['font'] === 26
    && $hdr2['header']['identityOrder'] === ['balance','name','verified']);
check('header appearance round trip', normalizePrimoraCustomization(json_encode($hdr2)) === $hdr2);


// Disabled list persistence: every element type disabled stays disabled
// after normalization (admin enables later from the Disabled list).
$dis = normalizePrimoraCustomization([
    'socials' => [['id' => 'instagram', 'label' => 'Instagram', 'icon' => 'instagram', 'visible' => false]],
    'tabs' => [['id' => 'history', 'label' => 'History', 'icon' => 'clock', 'visible' => false]],
    'profileButton' => ['visible' => false],
    'features' => ['notifications' => false, 'search' => false, 'categories' => false],
    'header' => ['avatar' => ['visible' => false], 'name' => ['visible' => false],
        'verified' => ['visible' => false], 'balance' => ['visible' => false],
        'customItems' => [['id' => 'promo', 'icon' => 'gift', 'visible' => false]]],
    'layout' => ['pages' => [
        'order' => [
            ['id' => 'order-category', 'type' => 'category', 'visible' => false],
            ['id' => 'order-service', 'type' => 'service', 'visible' => false],
            ['id' => 'order-socials', 'type' => 'socials', 'visible' => false],
        ],
        'more' => [['id' => 'more-invite', 'type' => 'invite', 'visible' => false]],
    ]],
]);
$disOrder = [];
foreach ($dis['layout']['pages']['order'] as $b) $disOrder[$b['type']] = $b['visible'];
check('disabled social/tab/profile kept', $dis['socials'][0]['visible'] === false
    && $dis['tabs'][0]['visible'] === false && $dis['profileButton']['visible'] === false);
check('disabled category/service/socials blocks kept', $disOrder['category'] === false
    && $disOrder['service'] === false && $disOrder['socials'] === false);
check('disabled header kept', $dis['header']['avatar']['visible'] === false
    && $dis['header']['name']['visible'] === false && $dis['header']['verified']['visible'] === false
    && $dis['header']['balance']['visible'] === false
    && $dis['header']['customItems'][0]['visible'] === false);
check('disabled round trip stable', normalizePrimoraCustomization(json_encode($dis)) === $dis);

// Default/template Order layout: socials before Category/Service unless
// admin explicitly reordered (orderCustomized=true).
$templateOrder = ['header','category','service','orderForm','news','socials','topServices','verify'];
$mkOrder = function ($types, $customized) {
    $blocks = [];
    foreach ($types as $t) $blocks[] = ['id' => 'order-' . $t, 'type' => $t];
    return normalizePrimoraCustomization(['layout' => [
        'orderCustomized' => $customized,
        'pages' => ['order' => $blocks],
    ]]);
};
$canonical = ['header','news','verify','socials','category','service','orderForm','topServices'];
check('template order normalized social before category',
    typesOf($mkOrder($templateOrder, false)['layout']['pages']['order']) === $canonical
    && $mkOrder($templateOrder, false)['layout']['orderCustomized'] === false);
check('explicit admin order kept',
    typesOf($mkOrder($templateOrder, true)['layout']['pages']['order']) === $templateOrder
    && $mkOrder($templateOrder, true)['layout']['orderCustomized'] === true);
check('explicit order round trip',
    normalizePrimoraCustomization(json_encode($mkOrder($templateOrder, true))) === $mkOrder($templateOrder, true));


// Shape + History templates per variant, invalid values fall back.
$shapeHist = normalizePrimoraCustomization([
    'shapes' => ['social'=>'hexagon','header'=>'diamond','tab'=>'squircle','button'=>'blob','card'=>'arch'],
    'historyTemplate' => 'timeline',
    'appearance' => ['mode'=>'system',
        'dark' => ['shapes'=>['social'=>'square'],'historyTemplate'=>'compact'],
        'light' => ['shapes'=>['social'=>'bogus'],'historyTemplate'=>'bogus']],
]);
check('shapes/history kept', $shapeHist['shapes']['social'] === 'hexagon'
    && $shapeHist['shapes']['card'] === 'arch' && $shapeHist['historyTemplate'] === 'timeline');
check('shape/history canonical both modes', $shapeHist['appearance']['dark']['shapes']['social'] === 'square'
    && $shapeHist['appearance']['light']['shapes']['social'] === 'square'
    && $shapeHist['appearance']['dark']['historyTemplate'] === 'compact'
    && $shapeHist['appearance']['light']['historyTemplate'] === 'compact');
check('shape/history round trip', normalizePrimoraCustomization(json_encode($shapeHist)) === $shapeHist);
$originalPanel = normalizePrimoraCustomization([
    'historyTemplate' => 'original-panel',
    'appearance' => ['mode'=>'system','canonicalMode'=>'dark',
        'dark' => ['historyTemplate'=>'original-panel'], 'light' => []],
]);
check('original panel history canonical both modes',
    $originalPanel['historyTemplate'] === 'original-panel'
    && $originalPanel['appearance']['dark']['historyTemplate'] === 'original-panel'
    && $originalPanel['appearance']['light']['historyTemplate'] === 'original-panel');
check('original panel history round trip',
    normalizePrimoraCustomization(json_encode($originalPanel)) === $originalPanel);

// History colours: explicit canonical both modes, empty = theme-derived.
$histColors = normalizePrimoraCustomization([
    'historyColors' => ['orderId'=>'#123456','charge'=>'#654321','cardBg'=>'#101827',
        'statusCancelled'=>'#ff0000','service'=>'bogus'],
    'appearance' => ['mode'=>'system','canonicalMode'=>'dark',
        'dark' => ['historyColors'=>['orderId'=>'#123456','charge'=>'#654321','cardBg'=>'#101827','statusCancelled'=>'#ff0000']],
        'light' => []],
]);
check('history colors explicit kept, invalid empty',
    $histColors['appearance']['dark']['historyColors']['orderId'] === '#123456'
    && $histColors['appearance']['dark']['historyColors']['service'] === '');
check('history colors canonical light surface only',
    $histColors['appearance']['light']['historyColors']['orderId'] === '#123456'
    && $histColors['appearance']['light']['historyColors']['charge'] === '#654321'
    && $histColors['appearance']['light']['historyColors']['cardBg'] === '#ffffff'
    && $histColors['appearance']['light']['historyColors']['statusProcessing'] === '');
check('history colors round trip', normalizePrimoraCustomization(json_encode($histColors)) === $histColors);

// NEWS display types: all modes kept per variant, legacy hidden -> disabled,
// invalid falls back to scrolling.
foreach (['scrolling','static','fade','typewriter','pulse','card','minimal','disabled'] as $m) {
    $n = normalizePrimoraCustomization(['news' => ['mode' => $m, 'label' => 'NEWS', 'text' => 'Hi', 'speed' => 18]]);
    check("news mode $m kept", $n['news']['mode'] === $m);
}
check('news legacy hidden maps disabled',
    normalizePrimoraCustomization(['news' => ['mode' => 'hidden']])['news']['mode'] === 'disabled');
check('news invalid mode falls back scrolling',
    normalizePrimoraCustomization(['news' => ['mode' => 'bogus']])['news']['mode'] === 'scrolling');
$newsVar = normalizePrimoraCustomization(['appearance' => ['mode' => 'system',
    'dark' => ['news' => ['mode' => 'typewriter']],
    'light' => ['news' => ['mode' => 'card']]]]);
check('news mode canonical both modes', $newsVar['appearance']['dark']['news']['mode'] === 'typewriter'
    && $newsVar['appearance']['light']['news']['mode'] === 'typewriter');
check('news mode round trip', normalizePrimoraCustomization(json_encode($newsVar)) === $newsVar);


// Theme block: forced visible in core + both variants even when stored
// hidden (live dark variant had visible:false, hiding Light/Black choice),
// and restored when omitted.
$themeForced = normalizePrimoraCustomization([
    'layout' => ['pages' => ['more' => [['id' => 'more-theme', 'type' => 'theme', 'visible' => false]]]],
    'appearance' => ['mode' => 'system',
        'dark' => ['layout' => ['pages' => ['more' => [['id' => 'more-theme', 'type' => 'theme', 'visible' => false]]]]],
        'light' => ['layout' => ['pages' => ['more' => [['id' => 'more-theme', 'type' => 'theme', 'visible' => false]]]]]],
]);
$themeVisible = function ($blocks) {
    foreach ($blocks as $b) if ($b['type'] === 'theme') return $b['visible'];
    return null;
};
check('theme forced visible core', $themeVisible($themeForced['layout']['pages']['more']) === true);
check('theme forced visible dark', $themeVisible($themeForced['appearance']['dark']['layout']['pages']['more']) === true);
check('theme forced visible light', $themeVisible($themeForced['appearance']['light']['layout']['pages']['more']) === true);
check('theme forced round trip', normalizePrimoraCustomization(json_encode($themeForced)) === $themeForced);


// Canonical night mode: custom Black (square, 4 socials, no Add Funds /
// bell / search / NEWS) wins over untouched Light default. Light keeps
// the exact structure, only surfaces become light.
$visibleSocials = function ($v) {
    return array_values(array_map(function ($x) { return $x['id']; },
        array_filter($v['socials'], function ($x) { return $x['visible']; })));
};
$photo = normalizePrimoraCustomization([
    'appearance' => ['mode' => 'system',
        'dark' => [
            'brandPrimaryColor' => '#111111', 'brandSecondaryColor' => '#ffffff',
            'socials' => [
                ['id' => 'telegram', 'label' => 'Telegram', 'icon' => 'telegram', 'visible' => true, 'bgColor' => '#000000', 'iconColor' => '#ffffff', 'textColor' => '#ffffff'],
                ['id' => 'tiktok', 'label' => 'TikTok', 'icon' => 'tiktok', 'visible' => true, 'bgColor' => '#000000', 'iconColor' => '#ffffff', 'textColor' => '#ffffff'],
                ['id' => 'youtube', 'label' => 'YouTube', 'icon' => 'youtube', 'visible' => true, 'bgColor' => '#000000', 'iconColor' => '#ffffff', 'textColor' => '#ffffff'],
                ['id' => 'instagram', 'label' => 'Instagram', 'icon' => 'instagram', 'visible' => true, 'bgColor' => '#000000', 'iconColor' => '#ffffff', 'textColor' => '#ffffff'],
                ['id' => 'top', 'label' => 'Top', 'icon' => 'top', 'visible' => false],
                ['id' => 'facebook', 'label' => 'Facebook', 'icon' => 'facebook', 'visible' => false],
                ['id' => 'twitter', 'label' => 'Twitter/X', 'icon' => 'twitter', 'visible' => false],
                ['id' => 'other', 'label' => 'Other', 'icon' => 'other', 'visible' => false],
            ],
            'shapes' => ['social' => 'square', 'header' => 'square', 'tab' => 'square', 'button' => 'square', 'card' => 'square'],
            'news' => ['mode' => 'disabled', 'label' => 'NEWS', 'text' => '', 'speed' => 18],
            'profileButton' => ['visible' => false],
            'features' => ['notifications' => false, 'search' => false],
            'layout' => ['pageStyles' => ['order' => ['bg' => '#000000', 'text' => '#ffffff', 'padding' => 0, 'gap' => 8]]],
        ],
        'light' => [
            'brandPrimaryColor' => '#b45309', 'brandSecondaryColor' => '#0f766e',
            'shapes' => ['social' => 'circle'],
            'layout' => ['pageStyles' => ['order' => ['bg' => '#fff7ed', 'text' => '#1c1917', 'padding' => 0, 'gap' => 0]]],
        ],
    ],
]);
check('photo canonical mode dark', $photo['appearance']['canonicalMode'] === 'dark');
check('photo social count/order both modes',
    $visibleSocials($photo['appearance']['dark']) === ['telegram', 'tiktok', 'youtube', 'instagram']
    && $visibleSocials($photo['appearance']['light']) === ['telegram', 'tiktok', 'youtube', 'instagram']);
check('photo square both modes', $photo['appearance']['light']['shapes']['social'] === 'square');
check('photo hidden elements both modes',
    $photo['appearance']['light']['profileButton']['visible'] === false
    && $photo['appearance']['light']['features']['notifications'] === false
    && $photo['appearance']['light']['features']['search'] === false
    && $photo['appearance']['light']['news']['mode'] === 'disabled');
check('photo light surface light, dark black kept',
    primoraIsLightHex($photo['appearance']['light']['layout']['pageStyles']['order']['bg'])
    && $photo['appearance']['dark']['layout']['pageStyles']['order']['bg'] === '#000000'
    && primoraIsLightHex($photo['appearance']['light']['socials'][0]['bgColor']));
check('photo brand shared', $photo['appearance']['light']['brandPrimaryColor'] === '#111111');
check('photo canonical round trip', normalizePrimoraCustomization(json_encode($photo)) === $photo);

// Both customised: core-matching variant is canonical (last edited slot).
$coreMatch = normalizePrimoraCustomization([
    'news' => ['mode' => 'card', 'label' => 'NEWS', 'text' => '', 'speed' => 18],
    'appearance' => ['mode' => 'system',
        'dark' => ['news' => ['mode' => 'typewriter']],
        'light' => ['news' => ['mode' => 'card'],
            'layout' => ['pageStyles' => ['order' => ['bg' => '#fff7ed', 'text' => '#1c1917']]]],
    ],
]);
check('core matching light canonical', $coreMatch['appearance']['canonicalMode'] === 'light'
    && $coreMatch['appearance']['dark']['news']['mode'] === 'card'
    && $coreMatch['appearance']['light']['news']['mode'] === 'card');
check('core match round trip', normalizePrimoraCustomization(json_encode($coreMatch)) === $coreMatch);


// Every button editable/disableable + amount presets + text/photo blocks.
$buttons = normalizePrimoraCustomization([
    'profileButton' => ['visible' => false, 'label' => 'Top Up', 'action' => 'deposit',
        'url' => '', 'icon' => 'wallet', 'imageUrl' => 'https://example.com/a.png'],
    'depositPresets' => [
        ['id' => 'a', 'amount' => 1000, 'label' => '1K', 'visible' => true],
        ['id' => 'b', 'amount' => 100, 'label' => '', 'visible' => true],
        ['id' => 'c', 'amount' => 250, 'label' => '', 'visible' => false],
        ['id' => 'd', 'amount' => 500, 'label' => 'Half K', 'visible' => true],
        ['id' => 'e', 'amount' => 999999, 'label' => 'x', 'visible' => true],
    ],
    'depositPresetStyle' => ['textColor' => '#111111', 'bgColor' => '#ffffff',
        'activeBgColor' => '#ffd700', 'radius' => 12, 'font' => 14, 'padding' => 8],
    'controls' => [
        'placeOrder' => ['visible' => false, 'label' => 'Buy now', 'icon' => 'bolt',
            'imageUrl' => 'javascript:bad', 'bgColor' => '#123456', 'radius' => 9],
        'depositPayButton' => ['visible' => true, 'label' => 'Pay',
            'imageUrl' => 'data:image/png;base64,iVBORw0KGgo='],
        'notAButton' => ['visible' => false],
    ],
    'layout' => ['pages' => [
        'order' => [['id' => 'ph1', 'type' => 'photo', 'label' => 'Promo', 'text' => 'Caption',
            'url' => 'https://example.com', 'imageUrl' => 'https://example.com/p.jpg',
            'visible' => true, 'width' => 100, 'height' => 200, 'align' => 'center']],
        'more' => [['id' => 'tx1', 'type' => 'text', 'label' => 'Hello', 'text' => 'World', 'visible' => true]],
    ]],
]);
check('add funds disabled preserved', $buttons['profileButton']['visible'] === false
    && $buttons['profileButton']['imageUrl'] === 'https://example.com/a.png');
check('presets order, disabled kept, oversize dropped',
    array_column($buttons['depositPresets'], 'amount') === [1000, 100, 250, 500]
    && $buttons['depositPresets'][2]['visible'] === false);
check('preset style kept', $buttons['depositPresetStyle']['activeBgColor'] === '#ffd700'
    && $buttons['depositPresetStyle']['radius'] === 12);
check('control disabled + label kept, bad image rejected',
    $buttons['controls']['placeOrder']['visible'] === false
    && $buttons['controls']['placeOrder']['label'] === 'Buy now'
    && $buttons['controls']['placeOrder']['imageUrl'] === '');
check('control data photo accepted, unknown control dropped',
    str_starts_with($buttons['controls']['depositPayButton']['imageUrl'], 'data:image/png')
    && !isset($buttons['controls']['notAButton']));
$photoBlock = null;
foreach ($buttons['layout']['pages']['order'] as $b) if ($b['type'] === 'photo') $photoBlock = $b;
check('photo block preserved', $photoBlock !== null
    && $photoBlock['imageUrl'] === 'https://example.com/p.jpg' && $photoBlock['text'] === 'Caption');
check('buttons canonical both modes',
    $buttons['appearance']['light']['profileButton']['visible'] === false
    && $buttons['appearance']['dark']['controls']['placeOrder']['visible'] === false
    && array_column($buttons['appearance']['light']['depositPresets'], 'amount') === [1000, 100, 250, 500]);
check('buttons round trip', normalizePrimoraCustomization(json_encode($buttons)) === $buttons);

// Reset/default = standard users design in both modes.
$reset = normalizePrimoraCustomization(null);
check('reset standard design', $reset['historyTemplate'] === 'original-panel'
    && $reset['shapes']['social'] === 'rounded'
    && $reset['news']['mode'] === 'scrolling' && $reset['profileButton']['visible'] === true
    && $reset['invite']['enabled'] === true
    && count(array_filter($reset['socials'], function ($x) { return $x['visible']; })) === 8
    && array_column($reset['depositPresets'], 'amount') === [10, 100, 1000, 10000]
    && $reset['appearance']['dark']['brandPrimaryColor'] === '#2481cc'
    && $reset['appearance']['light']['brandPrimaryColor'] === '#2481cc'
    && $reset['appearance']['dark']['layout']['pageStyles']['order']['bg'] === '#181824'
    && $reset['appearance']['light']['layout']['pageStyles']['order']['bg'] === '#f4f4f6'
    && $reset['appearance']['dark']['tabs'][0]['activeColor'] === '#2481cc'
    && $reset['appearance']['light']['tabs'][0]['activeColor'] === '#2481cc'
    && $reset['appearance']['dark']['tabs'][0]['height'] === 56);

echo "All customization tests passed\n";
