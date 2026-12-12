<?php
// CLI synthetic tests only; .htaccess denies test_*.php on the web.
require_once __DIR__ . '/helpers/customization.php';
require_once __DIR__ . '/helpers/reseller_identity.php';

function checkScope($name, $cond) {
    if (!$cond) { fwrite(STDERR, "$name FAILED\n"); exit(1); }
    echo "$name OK\n";
}

// Identity: defaults, env override, allowlist parsing, name handling.
checkScope('default identity', primoraResellerIdentity([]) ===
    ['reseller_id' => 'primore', 'reseller_name' => 'Primora', 'reseller_ids' => ['primore']]);
$env = ['RESELLER_ID' => 'Shop-One', 'RESELLER_IDS' => 'primore, shop-two,,BAD ID!,shop-one', 'RESELLER_NAME' => 'Shop One SMM'];
checkScope('env identity + allowlist', primoraResellerIdentity($env) ===
    ['reseller_id' => 'shop-one', 'reseller_name' => 'Shop One SMM',
     'reseller_ids' => ['shop-one', 'primore', 'shop-two']]);
checkScope('invalid env id falls back', primoraServerResellerId(['RESELLER_ID' => '!!']) === 'primore');
checkScope('other reseller name derived, not server name',
    primoraResellerNameFor('shop-two', $env) === 'Shop Two'
    && primoraResellerNameFor('primore', $env) === 'Primora');

// Requested id: allowlisted only, unknown/malformed/missing -> server id.
checkScope('allowlisted requested', primoraResolveRequestedResellerId('shop-two', $env) === 'shop-two');
checkScope('unknown requested -> default', primoraResolveRequestedResellerId('evil', $env) === 'shop-one');
checkScope('malformed requested -> default', primoraResolveRequestedResellerId('../primore', $env) === 'shop-one');
checkScope('missing requested -> default', primoraResolveRequestedResellerId('', $env) === 'shop-one'
    && primoraResolveRequestedResellerId(null, $env) === 'shop-one');
checkScope('header wins over query',
    primoraRequestedResellerId(['reseller_id' => 'primore'], ['X-Reseller-Id' => 'shop-two']) === 'shop-two');
checkScope('query used without header',
    primoraRequestedResellerId(['reseller_id' => 'primore'], []) === 'primore');

// Scoped keys: only the three customization settings are scoped.
checkScope('scoped keys', primoraScopedSettingKey('app_customization', 'primore') === 'app_customization:primore'
    && primoraScopedSettingKey('brand_primary_color', 'shop-two') === 'brand_primary_color:shop-two'
    && primoraScopedSettingKey('brand_secondary_color', 'shop-two') === 'brand_secondary_color:shop-two');
checkScope('profit/discount never scoped', primoraScopedSettingKey('profit_percent', 'shop-two') === 'profit_percent'
    && primoraScopedSettingKey('discount_percent', 'shop-two') === 'discount_percent');
checkScope('raw scoped key detection', primoraIsRawScopedSettingKey('app_customization:other') === true
    && primoraIsRawScopedSettingKey('brand_primary_color:primore') === true
    && primoraIsRawScopedSettingKey('app_customization') === false
    && primoraIsRawScopedSettingKey('profit_percent') === false);

// Reads: scoped first, legacy fallback for primore only, no cross-leak.
$rows = [
    'app_customization' => '{"legacy":true}',
    'brand_primary_color' => '#0000ff',
    'brand_secondary_color' => '#00ff04',
    'app_customization:shop-two' => '{"shop":2}',
    'brand_primary_color:shop-two' => '#123456',
];
checkScope('primore legacy fallback', primoraScopedSettingsFromRows($rows, 'primore') === [
    'app_customization' => '{"legacy":true}',
    'brand_primary_color' => '#0000ff',
    'brand_secondary_color' => '#00ff04',
]);
checkScope('other reseller own scope only', primoraScopedSettingsFromRows($rows, 'shop-two') === [
    'app_customization' => '{"shop":2}',
    'brand_primary_color' => '#123456',
    'brand_secondary_color' => null, // no legacy leak
]);
checkScope('unknown reseller gets nothing', primoraScopedSettingsFromRows($rows, 'evil') === [
    'app_customization' => null, 'brand_primary_color' => null, 'brand_secondary_color' => null,
]);
$rows['app_customization:primore'] = '{"scoped":true}';
$rows['brand_primary_color:primore'] = '#abcdef';
checkScope('scoped beats legacy for primore',
    primoraResolveScopedSettingValue($rows, 'app_customization', 'primore') === '{"scoped":true}'
    && primoraResolveScopedSettingValue($rows, 'brand_primary_color', 'primore') === '#abcdef'
    && primoraResolveScopedSettingValue($rows, 'brand_secondary_color', 'primore') === '#00ff04');

// Summary: version, colors, per-page block counts, custom blocks.
$customization = normalizePrimoraCustomization([
    'layout' => ['pages' => ['order' => [
        ['id' => 'cta', 'type' => 'button', 'text' => 'Go', 'visible' => true],
        ['id' => 'note', 'type' => 'text', 'text' => 'Hi', 'visible' => false],
    ]]],
]);
$summary = primoraCustomizationSummary($customization, '#0000ff', '#00ff04');
checkScope('summary colors/version', $summary['brand_primary_color'] === '#0000ff'
    && $summary['brand_secondary_color'] === '#00ff04'
    && $summary['customization_version'] === 2);
checkScope('summary layout counts', $summary['layout']['custom_blocks'] === 2
    && $summary['layout']['pages']['order']['blocks'] === 10
    && $summary['layout']['total_blocks'] === 33
    && $summary['layout']['visible_blocks'] > 0
    && $summary['layout']['visible_blocks'] < $summary['layout']['total_blocks']);

echo "All reseller scope tests passed\n";
