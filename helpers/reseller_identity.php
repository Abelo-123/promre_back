<?php
// Per-reseller identity and customization scoping.
//
// One backend instance serves one reseller admin (RESELLER_ID, default
// "primore"). Only the customer-facing customization settings are scoped
// per reseller:
//   app_customization:{id}
//   brand_primary_color:{id}
//   brand_secondary_color:{id}
// Reads use the scoped key first and fall back to the legacy global key
// only for primore, which is who the legacy values belong to. Writes from
// the admin settings route always go to the server reseller's scoped key,
// so one reseller can never overwrite another reseller or the legacy
// values. Every other setting (profit, discount, balances, ...) keeps its
// existing global key and behaviour.
//
// Customer app settings may ask for another reseller's customization with
// ?reseller_id= or the x-reseller-id header, but only when that id is in
// the allowlist: the server RESELLER_ID plus the comma-separated
// RESELLER_IDS env var. Anything else resolves to the server reseller, so
// an unknown id neither leaks another theme nor changes anything.
// RESELLER_NAME optionally names the server reseller for display.

function primoraResellerScopedSettingKeys() {
    return ['app_customization', 'brand_primary_color', 'brand_secondary_color'];
}

function primoraIsResellerScopedSettingKey($key) {
    return is_string($key) && in_array($key, primoraResellerScopedSettingKeys(), true);
}

// True for a raw scoped storage key such as "app_customization:other".
// Admin writes to such keys are refused: the server decides the scope.
function primoraIsRawScopedSettingKey($key) {
    if (!is_string($key)) return false;
    foreach (primoraResellerScopedSettingKeys() as $base) {
        if (strpos($key, $base . ':') === 0) return true;
    }
    return false;
}

function primoraNormalizeResellerId($value, $fallback = 'primore') {
    if (!is_scalar($value)) return $fallback;
    $id = strtolower(trim((string)$value));
    return preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $id) ? $id : $fallback;
}

function primoraResellerEnvValue($env, $key, $default = '') {
    if (is_array($env)) {
        return isset($env[$key]) && is_scalar($env[$key]) ? trim((string)$env[$key]) : $default;
    }
    $val = getenv($key);
    if ($val === false) $val = $_ENV[$key] ?? $_SERVER[$key] ?? $default;
    return is_scalar($val) ? trim((string)$val) : $default;
}

function primoraServerResellerId($env = null) {
    return primoraNormalizeResellerId(primoraResellerEnvValue($env, 'RESELLER_ID', 'primore'), 'primore');
}

function primoraAllowedResellerIds($env = null) {
    $ids = [primoraServerResellerId($env)];
    foreach (explode(',', primoraResellerEnvValue($env, 'RESELLER_IDS', '')) as $part) {
        $id = primoraNormalizeResellerId($part, '');
        if ($id !== '' && !in_array($id, $ids, true)) $ids[] = $id;
    }
    return $ids;
}

function primoraResellerNameFor($resellerId, $env = null) {
    $id = primoraNormalizeResellerId($resellerId, 'primore');
    if ($id === primoraServerResellerId($env)) {
        $name = primoraResellerEnvValue($env, 'RESELLER_NAME', '');
        if ($name !== '') return function_exists('mb_substr') ? mb_substr($name, 0, 80) : substr($name, 0, 80);
    }
    if ($id === 'primore') return 'Primora';
    return ucwords(str_replace(['-', '_'], ' ', $id));
}

function primoraResellerIdentity($env = null) {
    $id = primoraServerResellerId($env);
    return [
        'reseller_id' => $id,
        'reseller_name' => primoraResellerNameFor($id, $env),
        'reseller_ids' => primoraAllowedResellerIds($env),
    ];
}

// Resolve a customer-requested reseller id against the allowlist. Unknown,
// malformed or missing ids resolve to the server reseller.
function primoraResolveRequestedResellerId($requested, $env = null) {
    $id = primoraNormalizeResellerId($requested, '');
    if ($id !== '' && in_array($id, primoraAllowedResellerIds($env), true)) return $id;
    return primoraServerResellerId($env);
}

// x-reseller-id header wins over ?reseller_id= (the header is the client
// build's own identity; the query is a convenience override).
function primoraRequestedResellerId($requestData, $headers = null) {
    if ($headers === null) {
        $headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
    }
    $headers = array_change_key_case(is_array($headers) ? $headers : [], CASE_LOWER);
    $headerId = $headers['x-reseller-id'] ?? ($_SERVER['HTTP_X_RESELLER_ID'] ?? '');
    if (is_scalar($headerId) && trim((string)$headerId) !== '') return trim((string)$headerId);
    if (is_array($requestData) && isset($requestData['reseller_id']) && is_scalar($requestData['reseller_id'])) {
        return trim((string)$requestData['reseller_id']);
    }
    return '';
}

function primoraScopedSettingKey($baseKey, $resellerId) {
    if (!primoraIsResellerScopedSettingKey($baseKey)) return $baseKey;
    return $baseKey . ':' . primoraNormalizeResellerId($resellerId, 'primore');
}

// Read one scoped setting from an assoc map of raw setting rows. Scoped
// value first; legacy global value only for primore.
function primoraResolveScopedSettingValue($rows, $baseKey, $resellerId) {
    if (!is_array($rows) || !primoraIsResellerScopedSettingKey($baseKey)) return null;
    $id = primoraNormalizeResellerId($resellerId, 'primore');
    $scopedKey = primoraScopedSettingKey($baseKey, $id);
    if (array_key_exists($scopedKey, $rows)) return $rows[$scopedKey];
    if ($id === 'primore' && array_key_exists($baseKey, $rows)) return $rows[$baseKey];
    return null;
}

function primoraScopedSettingsFromRows($rows, $resellerId) {
    $out = [];
    foreach (primoraResellerScopedSettingKeys() as $baseKey) {
        $out[$baseKey] = primoraResolveScopedSettingValue($rows, $baseKey, $resellerId);
    }
    return $out;
}

// Compact theme/customization summary so px (main admin) and clients can
// tell resellers apart without shipping the full layout in history rows.
function primoraCustomizationSummary($customization, $brandPrimaryColor, $brandSecondaryColor) {
    $customization = is_array($customization) ? $customization : [];
    $pagesIn = (isset($customization['layout']['pages']) && is_array($customization['layout']['pages']))
        ? $customization['layout']['pages'] : [];
    $customTypes = ['text', 'button', 'banner', 'spacer', 'divider'];
    $pages = [];
    $totalBlocks = 0;
    $visibleBlocks = 0;
    $customBlocks = 0;
    foreach ($pagesIn as $page => $blocks) {
        if (!is_array($blocks)) continue;
        $visible = 0;
        foreach ($blocks as $block) {
            if (!is_array($block)) continue;
            if (!empty($block['visible'])) $visible++;
            if (isset($block['type']) && in_array($block['type'], $customTypes, true)) $customBlocks++;
        }
        $pages[(string)$page] = ['blocks' => count($blocks), 'visible' => $visible];
        $totalBlocks += count($blocks);
        $visibleBlocks += $visible;
    }
    $version = isset($customization['version']) && is_numeric($customization['version'])
        ? (int)$customization['version'] : 2;
    return [
        'brand_primary_color' => (string)$brandPrimaryColor,
        'brand_secondary_color' => (string)$brandSecondaryColor,
        'customization_version' => $version,
        'layout' => [
            'pages' => $pages,
            'total_blocks' => $totalBlocks,
            'visible_blocks' => $visibleBlocks,
            'custom_blocks' => $customBlocks,
        ],
    ];
}
