<?php
// CLI synthetic tests only; .htaccess denies test_*.php on the web.
// No database, no Telegram send: pure validation/preset/propagation logic.
require_once __DIR__ . '/helpers/pricing.php';
require_once __DIR__ . '/helpers/holiday_broadcast.php';

function checkHb($name, $cond) {
    if (!$cond) { fwrite(STDERR, "$name FAILED\n"); exit(1); }
    echo "$name OK\n";
}

// 23 px cards, unique slugs, all px filter categories represented.
$presets = primoraHbHolidayPresets();
checkHb('23 preset cards', count($presets) === 23);
$slugs = array_column($presets, 'slug');
checkHb('unique slugs', count(array_unique($slugs)) === 23);
$tagSet = [];
foreach ($presets as $preset) {
    checkHb('preset fields ' . $preset['slug'],
        !empty($preset['name']) && !empty($preset['emoji']) && !empty($preset['quote'])
        && $preset['discount_percent'] >= 0 && $preset['discount_percent'] <= 100);
    foreach ($preset['tags'] as $tag) $tagSet[$tag] = true;
}
foreach (['ethiopian', 'international', 'muslim', 'christian', 'shopping'] as $tag) {
    checkHb("category {$tag} present", isset($tagSet[$tag]));
}
checkHb('px additions present', count(array_intersect(
    ['12-12-sale', 'christmas-eve-sale', 'black-friday', 'cyber-monday', 'mawlid', 'ramadan-start'],
    $slugs)) === 6);

// Bot token: env only, no hardcoded fallback.
checkHb('missing BOT_TOKEN blocks', primoraHbBotToken([]) === '' && !primoraHbBotConfigured([]));
checkHb('malformed BOT_TOKEN blocks', primoraHbBotToken(['BOT_TOKEN' => 'not-a-token']) === '');
checkHb('valid BOT_TOKEN accepted',
    primoraHbBotToken(['BOT_TOKEN' => '123456789:AAEexampleTokenValue1234567890']) !== '');

// Audiences.
checkHb('audience aliases', primoraHbNormalizeAudience('All users') === null
    && primoraHbNormalizeAudience('paying_users') === 'paying'
    && primoraHbNormalizeAudience('new') === 'new'
    && primoraHbNormalizeAudience('single_person') === 'single'
    && primoraHbNormalizeAudience('bogus') === null);

// Button: both or neither, https only.
checkHb('button empty ok', primoraHbValidateButton('', '') === ['', '', null]);
checkHb('button both ok', primoraHbValidateButton('Open', 'https://example.com/app')[2] === null);
checkHb('button text only rejected', primoraHbValidateButton('Open', '')[2] !== null);
checkHb('button link only rejected', primoraHbValidateButton('', 'https://example.com')[2] !== null);
checkHb('button http rejected', primoraHbValidateButton('Open', 'http://example.com')[2] !== null);
checkHb('photo private host rejected', !primoraHbValidateHttpsUrl('https://127.0.0.1/x.jpg'));
checkHb('photo https ok', primoraHbValidateHttpsUrl('https://example.com/x.jpg'));

// Dates: Addis input stored UTC; date-only end is end of day.
checkHb('datetime EAT to UTC',
    primoraHbParseDateTime('2026-12-25 09:00:00') === '2026-12-25 06:00:00');
checkHb('date-only start', primoraHbParseDateTime('2026-12-25') === '2026-12-24 21:00:00');
checkHb('date-only end', primoraHbParseDateTime('2026-12-25', true) === '2026-12-25 20:59:59');
checkHb('invalid date', primoraHbParseDateTime('not a date at all ##') === false);
checkHb('empty date', primoraHbParseDateTime('') === null);

// Banner propagation text (what /app/settings puts in marquee/NEWS).
$banner = primoraHbBannerText(['name' => 'New Year Global Sale 🎆', 'discount_percent' => 50]);
checkHb('banner name + real discount',
    strpos($banner, 'New Year Global Sale') === 0
    && strpos($banner, '50% OFF') !== false
    && strpos($banner, 'profit only') === false);
$cappedBanner = primoraHbBannerText(['name' => 'Sale', 'discount_percent' => 50, 'effective_discount_percent' => 16.67]);
checkHb('banner capped effective discount', strpos($cappedBanner, '16.67% OFF') !== false);
checkHb('banner custom marquee wins',
    primoraHbBannerText(['name' => 'X', 'discount_percent' => 10, 'marquee_text' => 'Custom sale']) === 'Custom sale');
checkHb('banner empty when no holiday', primoraHbBannerText(['name' => '']) === '');

// Discount is real percent off gross, capped at profit, floor base cost.
$price = calculatePrimoraPrice(220, 100, 50); // base 220, gross 440, 50% off gross
checkHb('holiday discount real percent off gross', abs($price['customer_price'] - 220) < 0.000001);
checkHb('holiday discount profit zero at cap', abs($price['profit_after_discount']) < 0.000001);
$price20 = calculatePrimoraPrice(5, 20, 50); // gross 6, capped final base 5
checkHb('holiday discount capped by low profit', abs($price20['customer_price'] - 5) < 0.000001
    && abs($price20['effective_discount_percent'] - 16.6666666667) < 0.000001);
$floor = calculatePrimoraPrice(220, 100, 100);
checkHb('discount floor is base cost', abs($floor['customer_price'] - 220) < 0.000001);

// Personalization uses first_name and escapes HTML.
$msg = primoraHbPersonalize('Hi {name} {username}',
    ['first_name' => '<Abel>', 'username' => 'Paxyo'], 'HTML');
checkHb('personalize + escape', $msg === 'Hi &lt;Abel&gt; @Paxyo');
$person = ['first_name' => 'Abel', 'last_name' => 'Abate', 'username' => '@Paxyo', 'balance' => 973.63];
checkHb('personalize all variables',
    primoraHbPersonalize('Hi {name}, {first_name} {last_name} {username}, balance {balance}', $person, 'HTML')
    === 'Hi Abel Abate, Abel Abate @Paxyo, balance 973.63 ETB');
checkHb('personalize unknown variable plain',
    primoraHbPersonalize('Hi {name} {unknown}', $person, 'HTML') === 'Hi Abel Abate {unknown}');
checkHb('personalize markdownv2 escape',
    primoraHbPersonalize('Hi {name}', ['first_name' => 'A_B!', 'username' => 'x'], 'MarkdownV2')
    === 'Hi A\\_B\\!');
$rendered = primoraHbRenderBroadcastForRecipient(
    ['message' => 'Photo hi {first_name}', 'btn_text' => 'Open, {first_name}', 'parse_mode' => 'HTML'], $person);
checkHb('render caption and button', $rendered === ['message' => 'Photo hi Abel', 'btn_text' => 'Open, Abel']);

// Shape: active in window, tags, days badge fields.
$shaped = primoraHbShapeHoliday([
    'id' => 7, 'reseller_id' => 'primore', 'slug' => '12-12-sale',
    'name' => '12.12 Sale', 'emoji' => '🎉', 'discount_percent' => '20.00',
    'status' => 'active', 'start_date' => gmdate('Y-m-d H:i:s', time() - 3600),
    'end_date' => gmdate('Y-m-d H:i:s', time() + 3600),
    'category' => 'shopping', 'tags' => 'shopping', 'month_day' => '12-12',
]);
checkHb('shape active', $shaped['is_active'] === true && $shaped['discount_percent'] === 20.0
    && $shaped['tags'] === ['shopping'] && $shaped['banner_text'] !== '');
$inactive = primoraHbShapeHoliday([
    'id' => 8, 'name' => 'Old', 'discount_percent' => 10, 'status' => 'inactive',
    'start_date' => null, 'end_date' => null, 'category' => 'custom', 'tags' => '',
]);
checkHb('shape inactive', $inactive['is_active'] === false);

// Single-person target: admin picker field names, @username, masked display.
checkHb('single recipient_tg_id accepted',
    primoraHbSingleTargetInput(['recipient_tg_id' => 779060335, 'recipient_username' => '@Paxyo'])
        === ['779060335', 'Paxyo']);
checkHb('single target fields accepted',
    primoraHbSingleTargetInput(['target_tg_id' => ' 779060335 ', 'target_username' => '@paxyo'])
        === ['779060335', 'paxyo']);
checkHb('single masked id falls back to username',
    primoraHbSingleTargetInput(['recipient_tg_id' => '7790***335', 'username' => '@Paxyo'])
        === ['', 'Paxyo']);
checkHb('single username in id field',
    primoraHbSingleTargetInput(['tg_id' => '@Paxyo']) === ['', 'Paxyo']);

// Delivery truth: ok without message_id is not delivered.
checkHb('delivery needs message_id', !primoraHbDeliveryConfirmed(['ok' => true, 'result' => []], '779060335'));
checkHb('delivery confirmed matching chat', primoraHbDeliveryConfirmed(
    ['ok' => true, 'result' => ['message_id' => 42, 'chat' => ['id' => 779060335]]], '779060335'));
checkHb('delivery wrong chat rejected', !primoraHbDeliveryConfirmed(
    ['ok' => true, 'result' => ['message_id' => 42, 'chat' => ['id' => 111]]], '779060335'));
checkHb('final status all failed', primoraHbFinalBroadcastStatus(0, 1, 1) === 'failed');
checkHb('final status partial', primoraHbFinalBroadcastStatus(1, 1, 2) === 'partial');
checkHb('final status sent', primoraHbFinalBroadcastStatus(1, 0, 1) === 'sent');
checkHb('blocked classified', primoraHbClassifyTelegramError('Forbidden: bot was blocked by the user', 403)['error_code'] === 'recipient_blocked_bot');
checkHb('not started classified', primoraHbClassifyTelegramError("Bad Request: bot can't initiate conversation with a user", 400)['error_code'] === 'recipient_not_started');
checkHb('expected bot', primoraHbExpectedBotUsername() === 'Primora444_bot' && primoraHbExpectedBotId() === '8590320768');

echo "All holiday/broadcast tests passed\n";
