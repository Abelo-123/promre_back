<?php
// Admin customer Mini App customization: one validated JSON setting.
// Defaults reproduce the pre-customization app exactly.

function primoraCustomizationDefaults() {
    $socials = [];
    foreach ([
        ['top', 'Top'], ['youtube', 'YouTube'], ['tiktok', 'TikTok'],
        ['telegram', 'Telegram'], ['facebook', 'Facebook'],
        ['instagram', 'Instagram'], ['twitter', 'Twitter/X'], ['other', 'Other'],
    ] as $s) {
        $socials[] = ['id' => $s[0], 'label' => $s[1], 'icon' => $s[0], 'visible' => true, 'target' => ''];
    }
    $tabs = [];
    foreach ([
        ['order', 'Order', 'grid'], ['history', 'History', 'clock'],
        ['deposit', 'Deposit', 'card'], ['more', 'More', 'menu'],
    ] as $t) {
        $tabs[] = ['id' => $t[0], 'label' => $t[1], 'icon' => $t[2], 'visible' => true];
    }
    return [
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
    ];
}

function primoraCleanLabel($value, $fallback, $max = 40) {
    $v = trim((string)($value ?? ''));
    if ($v === '') return $fallback;
    return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
}

function primoraCleanUrl($value) {
    $v = trim((string)($value ?? ''));
    if ($v === '') return '';
    // Only https links (Telegram links included); anything else is dropped.
    return preg_match('#^https://[^\s<>"\']+$#i', $v) ? substr($v, 0, 500) : '';
}

function normalizePrimoraCustomization($input) {
    if (is_string($input)) {
        $decoded = json_decode($input, true);
        $input = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($input)) $input = [];
    $defaults = primoraCustomizationDefaults();
    $out = $defaults;

    // Socials: keep only known ids, preserve admin order, append missing.
    if (!empty($input['socials']) && is_array($input['socials'])) {
        $known = [];
        foreach ($defaults['socials'] as $d) $known[$d['id']] = $d;
        $seen = [];
        $list = [];
        foreach ($input['socials'] as $item) {
            if (!is_array($item)) continue;
            $id = (string)($item['id'] ?? '');
            if (!isset($known[$id]) || isset($seen[$id])) continue;
            $seen[$id] = true;
            $icon = (string)($item['icon'] ?? $id);
            if (!isset($known[$icon])) $icon = $id;
            $list[] = [
                'id' => $id,
                'label' => primoraCleanLabel($item['label'] ?? null, $known[$id]['label'], 24),
                'icon' => $icon,
                'visible' => !isset($item['visible']) || (bool)$item['visible'],
                'target' => primoraCleanUrl($item['target'] ?? ''),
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
            $id = (string)($item['id'] ?? '');
            if (!isset($known[$id]) || isset($seen[$id])) continue;
            $seen[$id] = true;
            $icon = (string)($item['icon'] ?? $known[$id]['icon']);
            if (!in_array($icon, $icons, true)) $icon = $known[$id]['icon'];
            $list[] = [
                'id' => $id,
                'label' => primoraCleanLabel($item['label'] ?? null, $known[$id]['label'], 20),
                'icon' => $icon,
                'visible' => $id === 'order' ? true : (!isset($item['visible']) || (bool)$item['visible']),
            ];
        }
        foreach ($defaults['tabs'] as $d) {
            if (!isset($seen[$d['id']])) $list[] = $d;
        }
        $out['tabs'] = $list;
    }

    if (!empty($input['news']) && is_array($input['news'])) {
        $mode = (string)($input['news']['mode'] ?? 'scrolling');
        if (!in_array($mode, ['scrolling', 'static', 'hidden'], true)) $mode = 'scrolling';
        $speed = is_numeric($input['news']['speed'] ?? null) ? (int)$input['news']['speed'] : 18;
        $out['news'] = [
            'mode' => $mode,
            'label' => primoraCleanLabel($input['news']['label'] ?? null, 'NEWS', 16),
            'text' => primoraCleanLabel($input['news']['text'] ?? null, '', 300),
            'speed' => max(5, min(60, $speed)),
        ];
    }

    if (!empty($input['profileButton']) && is_array($input['profileButton'])) {
        $action = (string)($input['profileButton']['action'] ?? 'deposit');
        if (!in_array($action, ['deposit', 'invite', 'url', 'order', 'history', 'more'], true)) $action = 'deposit';
        $icon = (string)($input['profileButton']['icon'] ?? 'plus');
        if (!in_array($icon, ['plus', 'wallet', 'gift', 'star', 'none'], true)) $icon = 'plus';
        $out['profileButton'] = [
            'visible' => !isset($input['profileButton']['visible']) || (bool)$input['profileButton']['visible'],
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
            'enabled' => !isset($input['invite']['enabled']) || (bool)$input['invite']['enabled'],
            'label' => primoraCleanLabel($input['invite']['label'] ?? null, 'Invite Friends', 40),
            'rewardText' => primoraCleanLabel($input['invite']['rewardText'] ?? null, '', 200),
        ];
    }

    if (!empty($input['features']) && is_array($input['features'])) {
        foreach ($defaults['features'] as $key => $def) {
            $out['features'][$key] = isset($input['features'][$key]) ? (bool)$input['features'][$key] : $def;
        }
    }

    return $out;
}
