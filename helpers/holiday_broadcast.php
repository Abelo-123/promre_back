<?php
// Holiday Calendar + Broadcasting for Primora (px copy, adapted).
//
// Scope: one backend instance serves one reseller admin. The authoritative
// reseller is always the server RESELLER_ID (primoraServerResellerId);
// a reseller_id in a request body/query is never trusted for admin writes.
// Rows carry reseller_id; legacy rows (NULL/''/'primore') belong to primore.
//
// Times: stored in UTC DATETIME. Admin input is Africa/Addis_Ababa unless
// a timezone field says otherwise; date-only end dates mean end of that
// day in Addis. Responses carry *_utc and *_eat forms.
//
// Sending: Telegram only through the BOT_TOKEN environment variable.
// There is deliberately NO hardcoded fallback token here: when BOT_TOKEN
// is not set, sending fails closed with error_code bot_token_missing and
// the broadcast is kept as 'blocked' so it can be retried later. Dry-run
// and audience preview never send and never write a broadcast row.
//
// Discount: holiday discount_percent is real percent off the gross customer price,
// capped at profit (see calculatePrimoraPrice); it can never push price below base.

function primoraHbEnv($key, $default = '') {
    $val = getenv($key);
    if ($val === false) $val = $_ENV[$key] ?? $_SERVER[$key] ?? $default;
    return is_scalar($val) ? trim((string)$val) : $default;
}

function primoraHbResellerId() {
    if (function_exists('primoraServerResellerId')) return primoraServerResellerId();
    $id = strtolower(primoraHbEnv('RESELLER_ID', 'primore'));
    return preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $id) ? $id : 'primore';
}

function primoraHbBotToken($env = null) {
    // Env only. Never fall back to any token baked into config.php.
    if (is_array($env)) {
        $token = isset($env['BOT_TOKEN']) && is_scalar($env['BOT_TOKEN']) ? trim((string)$env['BOT_TOKEN']) : '';
    } else {
        $token = primoraHbEnv('BOT_TOKEN', '');
    }
    return preg_match('/^\d+:[A-Za-z0-9_-]{20,}$/', $token) ? $token : '';
}

function primoraHbBotConfigured($env = null) {
    return primoraHbBotToken($env) !== '';
}

function primoraHbBool($value, $fallback = false) {
    if (is_bool($value)) return $value;
    if (is_int($value) || is_float($value)) return $value != 0;
    if (is_string($value)) {
        $v = strtolower(trim($value));
        if (in_array($v, ['1', 'true', 'yes', 'on'], true)) return true;
        if (in_array($v, ['0', 'false', 'no', 'off', ''], true)) return false;
    }
    return $fallback;
}

function primoraHbCleanText($value, $max = 500) {
    if (!is_scalar($value)) return '';
    $v = trim((string)$value);
    return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
}

function primoraHbTimezone($name = null) {
    $name = is_string($name) && trim($name) !== '' ? trim($name) : 'Africa/Addis_Ababa';
    try {
        return new DateTimeZone($name);
    } catch (Exception $e) {
        return new DateTimeZone('Africa/Addis_Ababa');
    }
}

function primoraHbNowUtc() {
    return gmdate('Y-m-d H:i:s');
}

// Parse admin date/datetime input to UTC 'Y-m-d H:i:s'.
// Date-only start = 00:00 local, date-only end = 23:59:59 local.
// Returns null for empty, false for invalid.
function primoraHbParseDateTime($value, $isEnd = false, $tzName = null) {
    if ($value === null || $value === '') return null;
    if (!is_scalar($value)) return false;
    $v = trim((string)$value);
    if ($v === '' || strtolower($v) === 'null') return null;
    $tz = primoraHbTimezone($tzName);
    try {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            $dt = new DateTime($v . ($isEnd ? ' 23:59:59' : ' 00:00:00'), $tz);
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $v)) {
            $dt = new DateTime(str_replace('T', ' ', $v), $tz);
        } else {
            // ISO with offset/Z, or anything DateTime understands.
            $dt = new DateTime($v);
            if (!preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', $v)) {
                $dt = new DateTime($v, $tz);
            }
        }
    } catch (Exception $e) {
        return false;
    }
    $dt->setTimezone(new DateTimeZone('UTC'));
    return $dt->format('Y-m-d H:i:s');
}

function primoraHbFormatTimes($utcValue) {
    if (!$utcValue) return ['utc' => null, 'eat' => null, 'iso' => null];
    try {
        $dt = new DateTime((string)$utcValue, new DateTimeZone('UTC'));
    } catch (Exception $e) {
        return ['utc' => $utcValue, 'eat' => $utcValue, 'iso' => $utcValue];
    }
    $iso = $dt->format('Y-m-d\TH:i:s\Z');
    $dt->setTimezone(new DateTimeZone('Africa/Addis_Ababa'));
    return ['utc' => $utcValue, 'eat' => $dt->format('Y-m-d H:i:s'), 'iso' => $iso];
}

function primoraHbNormalizeAudience($value) {
    $v = strtolower(trim((string)($value ?? 'all')));
    $map = [
        'all' => 'all', 'all_users' => 'all', 'everyone' => 'all',
        'paying' => 'paying', 'paying_users' => 'paying', 'paid' => 'paying',
        'new' => 'new', 'new_users' => 'new', 'never_paid' => 'new', 'unpaid' => 'new',
        'single' => 'single', 'single_person' => 'single', 'one' => 'single', 'person' => 'single',
    ];
    return $map[$v] ?? null;
}

function primoraHbAudienceLabel($audience) {
    return ['all' => 'All users', 'paying' => 'Paying users',
        'new' => 'New users', 'single' => 'Single person'][$audience] ?? $audience;
}

function primoraHbValidateHttpsUrl($value) {
    if (!is_scalar($value)) return false;
    $v = trim((string)$value);
    if ($v === '' || strlen($v) > 2048) return false;
    if (!preg_match('#^https://[^\s<>"\']+$#i', $v)) return false;
    $host = parse_url($v, PHP_URL_HOST);
    if (!$host) return false;
    $host = strtolower($host);
    if ($host === 'localhost' || substr($host, -6) === '.local') return false;
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        // No private/reserved literal hosts (SSRF / internal targets).
        if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    }
    return true;
}

// Button is shown only when BOTH text and link are filled (px rule).
// Returns [text, url, error].
function primoraHbValidateButton($text, $url) {
    $text = primoraHbCleanText($text, 64);
    $url = is_scalar($url) ? trim((string)$url) : '';
    if ($text === '' && $url === '') return ['', '', null];
    if ($text === '' || $url === '') {
        return ['', '', 'Button text and button link must both be filled, or both left empty'];
    }
    if (!primoraHbValidateHttpsUrl($url)) {
        return ['', '', 'Button link must be a valid https:// URL'];
    }
    return [$text, $url, null];
}

function primoraHbBroadcastVariables($recipient) {
    $first = trim((string)($recipient['first_name'] ?? ''));
    $last = trim((string)($recipient['last_name'] ?? ''));
    $username = ltrim(trim((string)($recipient['username'] ?? '')), '@');
    $full = trim($first . ' ' . $last);
    if ($full === '') $full = $username !== '' ? $username : 'friend';
    if ($first === '') $first = $full;
    $balanceRaw = $recipient['balance_snapshot'] ?? $recipient['balance'] ?? null;
    $balance = is_numeric($balanceRaw) ? (float)$balanceRaw : 0.0;
    return [
        'name' => $full,
        'first_name' => $first,
        'last_name' => $last,
        'username' => $username !== '' ? '@' . $username : '',
        'balance' => number_format($balance, 2, '.', ',') . ' ETB',
    ];
}

function primoraHbEscapeVariable($value, $parseMode) {
    $mode = strtoupper((string)$parseMode);
    if ($mode === 'HTML') return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    if ($mode === 'MARKDOWNV2') {
        return preg_replace('/([_\*\[\]()~`>#+=|{}.!\\-])/', '\\$1', (string)$value);
    }
    if ($mode === 'MARKDOWN') {
        return preg_replace('/([_\*`\[\\])/', '\\$1', (string)$value);
    }
    return (string)$value;
}

// Replace only known personal variables. Unknown {variables} stay plain,
// exactly as the admin typed them. Values are escaped for the Telegram
// parse mode; button text passes NONE because inline-button text is plain.
function primoraHbPersonalize($message, $recipient, $parseMode = 'HTML') {
    $vars = primoraHbBroadcastVariables(is_array($recipient) ? $recipient : []);
    return preg_replace_callback('/\{(name|first_name|last_name|username|balance)\}/',
        function ($m) use ($vars, $parseMode) {
            return primoraHbEscapeVariable($vars[$m[1]] ?? '', $parseMode);
        }, (string)$message);
}

function primoraHbRenderBroadcastForRecipient($broadcast, $recipient) {
    $parseMode = $broadcast['parse_mode'] ?? 'HTML';
    $message = primoraHbPersonalize($broadcast['message'] ?? '', $recipient, $parseMode);
    $btnText = trim(primoraHbPersonalize($broadcast['btn_text'] ?? '', $recipient, 'NONE'));
    if (function_exists('mb_substr')) $btnText = mb_substr($btnText, 0, 64, 'UTF-8');
    else $btnText = substr($btnText, 0, 64);
    return ['message' => $message, 'btn_text' => $btnText];
}

function primoraHbDiscountLabel($discountPercent) {
    $d = max(0.0, min(100.0, (float)$discountPercent));
    $text = rtrim(rtrim(number_format($d, 2, '.', ''), '0'), '.');
    return $text . '% OFF';
}

function primoraHbBannerText($holiday) {
    if (!is_array($holiday)) return '';
    $custom = trim((string)($holiday['marquee_text'] ?? ''));
    if ($custom !== '') return $custom;
    $name = trim((string)($holiday['name'] ?? ''));
    if ($name === '') return '';
    $discount = isset($holiday['effective_discount_percent'])
        ? (float)$holiday['effective_discount_percent']
        : (float)($holiday['discount_percent'] ?? 0);
    if ($discount > 0) {
        return $name . ' — ' . primoraHbDiscountLabel($discount);
    }
    return $name;
}

// 23 px cards: Ethiopian / Christian / Muslim / International / Shopping.
// month_day = fixed yearly date; date = next known/approx date for movable
// feasts (approx=1, moon-sighting / calendar dependent). Discounts are
// editable defaults, real percent off gross customer price, capped at profit.
function primoraHbHolidayPresets() {
    return [
        ['slug' => 'enkutatash', 'name' => 'Enkutatash (Ethiopian New Year)', 'emoji' => '🌼', 'category' => 'ethiopian', 'tags' => ['ethiopian'], 'month_day' => '09-11', 'discount_percent' => 20, 'quote' => 'Happy Ethiopian New Year! Fresh year, fresh prices.'],
        ['slug' => 'meskel', 'name' => 'Meskel Celebration', 'emoji' => '✝️', 'category' => 'ethiopian', 'tags' => ['ethiopian', 'christian'], 'month_day' => '09-27', 'discount_percent' => 15, 'quote' => 'Celebrate the Finding of the True Cross.'],
        ['slug' => 'genna', 'name' => 'Genna (Ethiopian Christmas)', 'emoji' => '🎄', 'category' => 'ethiopian', 'tags' => ['ethiopian', 'christian'], 'month_day' => '01-07', 'discount_percent' => 25, 'quote' => 'Merry Genna! Holiday special pricing is on.'],
        ['slug' => 'timket', 'name' => 'Timket (Epiphany)', 'emoji' => '🕊️', 'category' => 'ethiopian', 'tags' => ['ethiopian', 'christian'], 'month_day' => '01-19', 'discount_percent' => 20, 'quote' => 'Blessed Timket! Boost for less.'],
        ['slug' => 'fasika', 'name' => 'Fasika (Ethiopian Easter)', 'emoji' => '🐣', 'category' => 'ethiopian', 'tags' => ['ethiopian', 'christian'], 'date' => '2027-05-02', 'approx' => 1, 'discount_percent' => 20, 'quote' => 'Happy Fasika! Special holiday discount unlocked.'],
        ['slug' => 'adwa-victory-day', 'name' => 'Adwa Victory Day', 'emoji' => '🇪🇹', 'category' => 'ethiopian', 'tags' => ['ethiopian'], 'month_day' => '03-02', 'discount_percent' => 15, 'quote' => 'Victory of Adwa. Proudly Ethiopian.'],
        ['slug' => 'ethiopian-patriots-day', 'name' => 'Ethiopian Patriots Day', 'emoji' => '⭐', 'category' => 'ethiopian', 'tags' => ['ethiopian'], 'month_day' => '05-05', 'discount_percent' => 15, 'quote' => 'Honouring our patriots.'],
        ['slug' => 'christmas-day', 'name' => 'Christmas Day', 'emoji' => '🎅', 'category' => 'christian', 'tags' => ['christian', 'international'], 'month_day' => '12-25', 'discount_percent' => 20, 'quote' => 'Merry Christmas! Enjoy the holiday sale.'],
        ['slug' => 'christmas-eve-sale', 'name' => 'Christmas Eve Sale', 'emoji' => '🎁', 'category' => 'shopping', 'tags' => ['shopping', 'christian'], 'month_day' => '12-24', 'discount_percent' => 20, 'quote' => 'One day only: Christmas Eve deals.'],
        ['slug' => 'good-friday', 'name' => 'Good Friday', 'emoji' => '🕯️', 'category' => 'christian', 'tags' => ['christian'], 'date' => '2027-04-30', 'approx' => 1, 'discount_percent' => 15, 'quote' => 'A blessed Good Friday to you.'],
        ['slug' => 'palm-sunday', 'name' => 'Palm Sunday', 'emoji' => '🌿', 'category' => 'christian', 'tags' => ['christian'], 'date' => '2027-04-25', 'approx' => 1, 'discount_percent' => 15, 'quote' => 'Hosanna! Palm Sunday blessings.'],
        ['slug' => 'eid-al-fitr', 'name' => 'Eid al-Fitr', 'emoji' => '🌙', 'category' => 'muslim', 'tags' => ['muslim'], 'date' => '2027-03-20', 'approx' => 1, 'discount_percent' => 20, 'quote' => 'Eid Mubarak! Celebrate with exclusive rates.'],
        ['slug' => 'eid-al-adha', 'name' => 'Eid al-Adha', 'emoji' => '🕌', 'category' => 'muslim', 'tags' => ['muslim'], 'date' => '2027-05-27', 'approx' => 1, 'discount_percent' => 20, 'quote' => 'Blessed Eid al-Adha! Enjoy discounted packages.'],
        ['slug' => 'mawlid', 'name' => 'Mawlid', 'emoji' => '☪️', 'category' => 'muslim', 'tags' => ['muslim'], 'date' => '2027-08-15', 'approx' => 1, 'discount_percent' => 15, 'quote' => 'Mawlid Mubarak (approx. date, moon sighting).'],
        ['slug' => 'ramadan-start', 'name' => 'Ramadan Start', 'emoji' => '🌙', 'category' => 'muslim', 'tags' => ['muslim'], 'date' => '2027-02-18', 'approx' => 1, 'discount_percent' => 15, 'quote' => 'Ramadan Mubarak (approx. date, moon sighting).'],
        ['slug' => 'new-year-day', 'name' => 'New Year Day', 'emoji' => '🎆', 'category' => 'international', 'tags' => ['international', 'shopping'], 'month_day' => '01-01', 'discount_percent' => 15, 'quote' => 'Welcome the New Year with reduced rates.'],
        ['slug' => 'valentines-day', 'name' => "Valentine's Day", 'emoji' => '❤️', 'category' => 'international', 'tags' => ['international', 'shopping'], 'month_day' => '02-14', 'discount_percent' => 15, 'quote' => 'Share the love, boost for less.'],
        ['slug' => 'international-womens-day', 'name' => "International Women's Day", 'emoji' => '🌸', 'category' => 'international', 'tags' => ['international'], 'month_day' => '03-08', 'discount_percent' => 15, 'quote' => 'Celebrating women everywhere.'],
        ['slug' => 'labour-day', 'name' => 'Labour Day', 'emoji' => '🛠️', 'category' => 'international', 'tags' => ['international', 'ethiopian'], 'month_day' => '05-01', 'discount_percent' => 15, 'quote' => 'Happy Labour Day!'],
        ['slug' => 'singles-day-11-11', 'name' => '11.11 Singles Day Sale', 'emoji' => '🛍️', 'category' => 'shopping', 'tags' => ['shopping'], 'month_day' => '11-11', 'discount_percent' => 25, 'quote' => '11.11 mega sale is here.'],
        ['slug' => 'black-friday', 'name' => 'Black Friday', 'emoji' => '🖤', 'category' => 'shopping', 'tags' => ['shopping'], 'date' => '2027-11-26', 'approx' => 1, 'discount_percent' => 30, 'quote' => 'Biggest discount of the year. Limited time only.'],
        ['slug' => 'cyber-monday', 'name' => 'Cyber Monday', 'emoji' => '💻', 'category' => 'shopping', 'tags' => ['shopping'], 'date' => '2027-11-29', 'approx' => 1, 'discount_percent' => 25, 'quote' => 'Cyber Monday online deals.'],
        ['slug' => '12-12-sale', 'name' => '12.12 Sale', 'emoji' => '🎉', 'category' => 'shopping', 'tags' => ['shopping'], 'month_day' => '12-12', 'discount_percent' => 20, 'quote' => '12.12 sale: one day of special rates.'],
    ];
}

function primoraHbPresetNextDate($preset, $todayEat = null) {
    $tz = new DateTimeZone('Africa/Addis_Ababa');
    $today = $todayEat ? new DateTime($todayEat, $tz) : new DateTime('now', $tz);
    if (!empty($preset['month_day'])) {
        $candidate = new DateTime($today->format('Y') . '-' . $preset['month_day'], $tz);
        // Keep showing this year's card on the day itself and a week after.
        if ($candidate < (clone $today)->modify('-7 days')) {
            $candidate->modify('+1 year');
        }
        return $candidate->format('Y-m-d');
    }
    return $preset['date'] ?? null;
}

// ─── Schema (idempotent runtime migration) ─────────────────────────────

function primoraHbTableColumns($pdo, $table) {
    static $cache = [];
    if (isset($cache[$table])) return $cache[$table];
    try {
        $stmt = $pdo->prepare(
            "SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
        );
        $stmt->execute([$table]);
        $cols = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cols[$row['COLUMN_NAME']] = strtolower((string)$row['DATA_TYPE']);
        }
        $cache[$table] = $cols;
        return $cols;
    } catch (Throwable $e) {
        return [];
    }
}

function primoraHbEnsureSchema($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS holidays (
            id INT AUTO_INCREMENT PRIMARY KEY,
            reseller_id VARCHAR(64) NOT NULL DEFAULT 'primore',
            slug VARCHAR(80) NULL,
            name VARCHAR(255) NOT NULL,
            emoji VARCHAR(16) NULL,
            discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
            status VARCHAR(32) NOT NULL DEFAULT 'inactive',
            start_date DATETIME NULL,
            end_date DATETIME NULL,
            category VARCHAR(32) NOT NULL DEFAULT 'custom',
            tags VARCHAR(255) NULL,
            month_day VARCHAR(5) NULL,
            approx TINYINT NOT NULL DEFAULT 0,
            is_recurring TINYINT NOT NULL DEFAULT 1,
            is_preset TINYINT NOT NULL DEFAULT 0,
            sort_order INT NOT NULL DEFAULT 0,
            description TEXT NULL,
            quote TEXT NULL,
            marquee_text VARCHAR(500) NULL,
            notification_message TEXT NULL,
            notify_broadcast TINYINT NOT NULL DEFAULT 0,
            audience VARCHAR(32) NOT NULL DEFAULT 'all',
            button_text VARCHAR(64) NULL,
            button_url VARCHAR(2048) NULL,
            image_url TEXT NULL,
            scheduled_at DATETIME NULL,
            activated_at DATETIME NULL,
            deactivated_at DATETIME NULL,
            notified_at DATETIME NULL,
            broadcast_id INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_holiday_reseller_slug (reseller_id, slug),
            KEY idx_holiday_reseller_status (reseller_id, status, start_date, end_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS broadcasts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            reseller_id VARCHAR(64) NOT NULL DEFAULT 'primore',
            holiday_id INT NULL,
            audience VARCHAR(32) NOT NULL DEFAULT 'all',
            target_tg_id VARCHAR(32) NULL,
            target_username VARCHAR(64) NULL,
            message TEXT NULL,
            image_url TEXT NULL,
            btn_text VARCHAR(64) NULL,
            btn_url VARCHAR(2048) NULL,
            parse_mode VARCHAR(16) NOT NULL DEFAULT 'HTML',
            status VARCHAR(32) NOT NULL DEFAULT 'draft',
            scheduled_at DATETIME NULL,
            started_at DATETIME NULL,
            completed_at DATETIME NULL,
            cancelled_at DATETIME NULL,
            total_recipients INT NOT NULL DEFAULT 0,
            delivered_count INT NOT NULL DEFAULT 0,
            failed_count INT NOT NULL DEFAULT 0,
            dry_run TINYINT NOT NULL DEFAULT 0,
            idempotency_key VARCHAR(128) NULL,
            lock_token VARCHAR(64) NULL,
            locked_at DATETIME NULL,
            last_error TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_broadcast_idempotency (reseller_id, idempotency_key),
            KEY idx_broadcast_reseller_status (reseller_id, status, scheduled_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS broadcast_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            broadcast_id INT NOT NULL,
            reseller_id VARCHAR(64) NOT NULL DEFAULT 'primore',
            tg_id VARCHAR(32) NOT NULL,
            username VARCHAR(64) NULL,
            first_name VARCHAR(128) NULL,
            last_name VARCHAR(128) NULL,
            balance_snapshot DECIMAL(14,2) NULL,
            rendered_message TEXT NULL,
            rendered_btn_text VARCHAR(64) NULL,
            telegram_message_id BIGINT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            error_message TEXT NULL,
            custom_message TEXT NULL,
            attempt_count INT NOT NULL DEFAULT 0,
            sent_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_broadcast_recipient (broadcast_id, tg_id),
            KEY idx_broadcast_messages_status (broadcast_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $additions = [
            'holidays' => [
                'reseller_id' => "VARCHAR(64) NOT NULL DEFAULT 'primore'",
                'slug' => 'VARCHAR(80) NULL', 'emoji' => 'VARCHAR(16) NULL',
                'tags' => 'VARCHAR(255) NULL', 'month_day' => 'VARCHAR(5) NULL',
                'approx' => 'TINYINT NOT NULL DEFAULT 0',
                'is_preset' => 'TINYINT NOT NULL DEFAULT 0',
                'sort_order' => 'INT NOT NULL DEFAULT 0',
                'quote' => 'TEXT NULL', 'marquee_text' => 'VARCHAR(500) NULL',
                'notification_message' => 'TEXT NULL',
                'notify_broadcast' => 'TINYINT NOT NULL DEFAULT 0',
                'audience' => "VARCHAR(32) NOT NULL DEFAULT 'all'",
                'button_text' => 'VARCHAR(64) NULL',
                'button_url' => 'VARCHAR(2048) NULL', 'image_url' => 'TEXT NULL',
                'scheduled_at' => 'DATETIME NULL', 'activated_at' => 'DATETIME NULL',
                'deactivated_at' => 'DATETIME NULL', 'notified_at' => 'DATETIME NULL',
                'broadcast_id' => 'INT NULL',
                'created_at' => 'DATETIME DEFAULT CURRENT_TIMESTAMP',
                'updated_at' => 'DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            ],
            'broadcasts' => [
                'reseller_id' => "VARCHAR(64) NOT NULL DEFAULT 'primore'",
                'holiday_id' => 'INT NULL',
                'audience' => "VARCHAR(32) NOT NULL DEFAULT 'all'",
                'target_tg_id' => 'VARCHAR(32) NULL',
                'target_username' => 'VARCHAR(64) NULL',
                'parse_mode' => "VARCHAR(16) NOT NULL DEFAULT 'HTML'",
                // Legacy rows were already-sent history; new rows set status explicitly.
                'status' => "VARCHAR(32) NOT NULL DEFAULT 'sent'",
                'scheduled_at' => 'DATETIME NULL', 'started_at' => 'DATETIME NULL',
                'completed_at' => 'DATETIME NULL', 'cancelled_at' => 'DATETIME NULL',
                'total_recipients' => 'INT NOT NULL DEFAULT 0',
                'delivered_count' => 'INT NOT NULL DEFAULT 0',
                'failed_count' => 'INT NOT NULL DEFAULT 0',
                'dry_run' => 'TINYINT NOT NULL DEFAULT 0',
                'idempotency_key' => 'VARCHAR(128) NULL',
                'lock_token' => 'VARCHAR(64) NULL', 'locked_at' => 'DATETIME NULL',
                'last_error' => 'TEXT NULL',
                'created_at' => 'DATETIME DEFAULT CURRENT_TIMESTAMP',
                'updated_at' => 'DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            ],
            'broadcast_messages' => [
                'reseller_id' => "VARCHAR(64) NOT NULL DEFAULT 'primore'",
                'username' => 'VARCHAR(64) NULL', 'first_name' => 'VARCHAR(128) NULL',
                'last_name' => 'VARCHAR(128) NULL',
                'balance_snapshot' => 'DECIMAL(14,2) NULL',
                'rendered_message' => 'TEXT NULL',
                'rendered_btn_text' => 'VARCHAR(64) NULL',
                'attempt_count' => 'INT NOT NULL DEFAULT 0',
                'sent_at' => 'DATETIME NULL',
                'created_at' => 'DATETIME DEFAULT CURRENT_TIMESTAMP',
                'updated_at' => 'DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            ],
        ];
        foreach ($additions as $table => $columns) {
            $existing = primoraHbTableColumns($pdo, $table);
            foreach ($columns as $column => $definition) {
                if (!isset($existing[$column])) {
                    try {
                        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
                    } catch (Throwable $e) {
                        error_log("[holiday-broadcast] add {$table}.{$column}: " . $e->getMessage());
                    }
                }
            }
        }
        // Widen legacy DATE/INT columns so schedules keep their time and
        // fractional discount percents survive.
        $holidayCols = primoraHbTableColumns($pdo, 'holidays');
        foreach (['start_date', 'end_date'] as $column) {
            if (($holidayCols[$column] ?? '') === 'date') {
                try { $pdo->exec("ALTER TABLE holidays MODIFY `{$column}` DATETIME NULL"); } catch (Throwable $e) {}
            }
        }
        if (in_array($holidayCols['discount_percent'] ?? '', ['int', 'tinyint', 'smallint'], true)) {
            try { $pdo->exec("ALTER TABLE holidays MODIFY discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
        }
        if (in_array($holidayCols['status'] ?? '', ['tinyint'], true)) {
            try { $pdo->exec("ALTER TABLE holidays MODIFY status VARCHAR(32) NOT NULL DEFAULT 'inactive'"); } catch (Throwable $e) {}
        }
        $indexes = [
            'holidays' => [
                'uq_holiday_reseller_slug' => 'UNIQUE KEY uq_holiday_reseller_slug (reseller_id, slug)',
                'idx_holiday_reseller_status' => 'KEY idx_holiday_reseller_status (reseller_id, status, start_date, end_date)',
            ],
            'broadcasts' => [
                'uq_broadcast_idempotency' => 'UNIQUE KEY uq_broadcast_idempotency (reseller_id, idempotency_key)',
                'idx_broadcast_reseller_status' => 'KEY idx_broadcast_reseller_status (reseller_id, status, scheduled_at)',
            ],
            'broadcast_messages' => [
                'uq_broadcast_recipient' => 'UNIQUE KEY uq_broadcast_recipient (broadcast_id, tg_id)',
                'idx_broadcast_messages_status' => 'KEY idx_broadcast_messages_status (broadcast_id, status)',
            ],
        ];
        foreach ($indexes as $table => $defs) {
            try {
                $stmt = $pdo->prepare(
                    "SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
                );
                $stmt->execute([$table]);
                $existingIdx = $stmt->fetchAll(PDO::FETCH_COLUMN);
                foreach ($defs as $name => $definition) {
                    if (!in_array($name, $existingIdx, true)) {
                        try { $pdo->exec("ALTER TABLE `{$table}` ADD {$definition}"); }
                        catch (Throwable $e) { error_log("[holiday-broadcast] index {$name}: " . $e->getMessage()); }
                    }
                }
            } catch (Throwable $e) {}
        }
        // Legacy rows belong to primore.
        foreach (['holidays', 'broadcasts', 'broadcast_messages'] as $table) {
            try {
                $pdo->exec("UPDATE `{$table}` SET reseller_id = 'primore'
                            WHERE reseller_id IS NULL OR reseller_id = ''");
            } catch (Throwable $e) {}
        }
    } catch (Throwable $e) {
        error_log('[holiday-broadcast] schema: ' . $e->getMessage());
    }
}

// Scope predicate for a reseller: own rows, plus legacy rows for primore.
function primoraHbScopeSql($alias, $resellerId) {
    if ($resellerId === 'primore') {
        return ["({$alias}.reseller_id = ? OR {$alias}.reseller_id IS NULL OR {$alias}.reseller_id = '')", [$resellerId]];
    }
    return ["{$alias}.reseller_id = ?", [$resellerId]];
}

function primoraHbSeedPresets($pdo, $resellerId) {
    primoraHbEnsureSchema($pdo);
    $added = 0;
    $updated = 0;
    $sort = 0;
    foreach (primoraHbHolidayPresets() as $preset) {
        $sort++;
        $nextDate = primoraHbPresetNextDate($preset);
        $start = $nextDate ? primoraHbParseDateTime($nextDate, false) : null;
        $end = $nextDate ? primoraHbParseDateTime($nextDate, true) : null;
        $stmt = $pdo->prepare('SELECT id, status FROM holidays WHERE reseller_id = ? AND slug = ? LIMIT 1');
        $stmt->execute([$resellerId, $preset['slug']]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            // Refresh card metadata only; never touch status/discount/window
            // an admin may have edited, and never reactivate anything.
            $upd = $pdo->prepare(
                'UPDATE holidays SET emoji = ?, category = ?, tags = ?, month_day = ?,
                        approx = ?, is_preset = 1, sort_order = ?,
                        quote = COALESCE(NULLIF(quote, \'\'), ?)
                 WHERE id = ?'
            );
            $upd->execute([$preset['emoji'], $preset['category'], implode(',', $preset['tags']),
                $preset['month_day'] ?? null, (int)($preset['approx'] ?? 0), $sort,
                $preset['quote'], (int)$existing['id']]);
            $updated++;
            continue;
        }
        // A legacy row with the same name (pre-slug seed) is adopted, not duplicated.
        $stmt = $pdo->prepare(
            "SELECT id FROM holidays WHERE (slug IS NULL OR slug = '')
             AND (reseller_id = ? OR reseller_id IS NULL OR reseller_id = '')
             AND name LIKE ? LIMIT 1"
        );
        $aliases = ['new-year-day' => 'New Year', 'christmas-day' => 'Christmas Day'];
        $searchName = $aliases[$preset['slug']] ?? explode(' (', $preset['name'])[0];
        $stmt->execute([$resellerId, '%' . $searchName . '%']);
        $legacy = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($legacy) {
            $upd = $pdo->prepare(
                'UPDATE holidays SET reseller_id = ?, slug = ?, emoji = ?, category = ?,
                        tags = ?, month_day = ?, approx = ?, is_preset = 1, sort_order = ?,
                        quote = COALESCE(NULLIF(quote, \'\'), ?)
                 WHERE id = ?'
            );
            $upd->execute([$resellerId, $preset['slug'], $preset['emoji'], $preset['category'],
                implode(',', $preset['tags']), $preset['month_day'] ?? null,
                (int)($preset['approx'] ?? 0), $sort, $preset['quote'], (int)$legacy['id']]);
            $updated++;
            continue;
        }
        $ins = $pdo->prepare(
            "INSERT INTO holidays (reseller_id, slug, name, emoji, discount_percent, status,
                start_date, end_date, category, tags, month_day, approx, is_recurring,
                is_preset, sort_order, description, quote)
             VALUES (?, ?, ?, ?, ?, 'inactive', ?, ?, ?, ?, ?, ?, 1, 1, ?, ?, ?)"
        );
        $ins->execute([$resellerId, $preset['slug'], $preset['name'], $preset['emoji'],
            $preset['discount_percent'], $start, $end, $preset['category'],
            implode(',', $preset['tags']), $preset['month_day'] ?? null,
            (int)($preset['approx'] ?? 0), $sort, $preset['quote'], $preset['quote']]);
        $added++;
    }
    return ['added' => $added, 'updated' => $updated, 'total_presets' => count(primoraHbHolidayPresets())];
}

function primoraHbShapeHoliday($row, $profitPercent = null) {
    if (!is_array($row)) return null;
    $start = primoraHbFormatTimes($row['start_date'] ?? null);
    $end = primoraHbFormatTimes($row['end_date'] ?? null);
    $scheduled = primoraHbFormatTimes($row['scheduled_at'] ?? null);
    $tags = array_values(array_filter(array_map('trim', explode(',', (string)($row['tags'] ?? '')))));
    if (!$tags && !empty($row['category'])) $tags = [(string)$row['category']];
    $discount = max(0.0, min(100.0, (float)($row['discount_percent'] ?? 0)));
    $hasProfit = $profitPercent !== null && is_numeric($profitPercent);
    $maxDiscount = $hasProfit && function_exists('primoraMaxCustomerDiscountPercent')
        ? primoraMaxCustomerDiscountPercent((float)$profitPercent) : null;
    $effectiveDiscount = $maxDiscount !== null ? min($discount, $maxDiscount) : $discount;
    $bannerRow = $row;
    $bannerRow['effective_discount_percent'] = $effectiveDiscount;
    $now = primoraHbNowUtc();
    // Legacy active rows (activated before activated_at existed) are
    // authoritative until deactivated, whatever their old preset dates say.
    $inWindow = empty($row['activated_at'])
        || ((empty($row['start_date']) || $row['start_date'] <= $now)
            && (empty($row['end_date']) || $row['end_date'] >= $now));
    $nextDate = null;
    $daysUntil = null;
    if (!empty($row['month_day'])) {
        $nextDate = primoraHbPresetNextDate(['month_day' => $row['month_day']]);
    } elseif (!empty($row['start_date'])) {
        $nextDate = substr((string)$start['eat'], 0, 10);
    }
    if ($nextDate) {
        $tz = new DateTimeZone('Africa/Addis_Ababa');
        $today = new DateTime('today', $tz);
        $target = new DateTime($nextDate, $tz);
        $daysUntil = (int)$today->diff($target)->format('%r%a');
    }
    return [
        'id' => (int)$row['id'],
        'reseller_id' => (string)($row['reseller_id'] ?? 'primore'),
        'slug' => $row['slug'] ?? null,
        'name' => (string)$row['name'],
        'emoji' => $row['emoji'] ?? null,
        'discount_percent' => $discount,
        'effective_discount_percent' => $effectiveDiscount,
        'max_discount_percent' => $maxDiscount,
        'discount_capped' => $effectiveDiscount < $discount - 0.000000001,
        'discount_label' => primoraHbDiscountLabel($effectiveDiscount),
        'status' => (string)($row['status'] ?? 'inactive'),
        'is_active' => (($row['status'] ?? '') === 'active' && $inWindow),
        'start_date' => $start['eat'],
        'end_date' => $end['eat'],
        'start_at_utc' => $start['iso'],
        'end_at_utc' => $end['iso'],
        'scheduled_at' => $scheduled['eat'],
        'scheduled_at_utc' => $scheduled['iso'],
        'category' => (string)($row['category'] ?? 'custom'),
        'tags' => $tags,
        'month_day' => $row['month_day'] ?? null,
        'next_date' => $nextDate,
        'days_until' => $daysUntil,
        'approx' => (int)($row['approx'] ?? 0),
        'is_recurring' => (int)($row['is_recurring'] ?? 1),
        'is_preset' => (int)($row['is_preset'] ?? 0),
        'description' => $row['description'] ?? null,
        'quote' => $row['quote'] ?? ($row['description'] ?? null),
        'marquee_text' => $row['marquee_text'] ?? null,
        'banner_text' => primoraHbBannerText($bannerRow),
        'notification_message' => $row['notification_message'] ?? null,
        'notify_broadcast' => (int)($row['notify_broadcast'] ?? 0),
        'audience' => (string)($row['audience'] ?? 'all'),
        'button_text' => $row['button_text'] ?? null,
        'button_url' => $row['button_url'] ?? null,
        'image_url' => $row['image_url'] ?? null,
        'activated_at' => $row['activated_at'] ?? null,
        'deactivated_at' => $row['deactivated_at'] ?? null,
        'notified_at' => $row['notified_at'] ?? null,
        'broadcast_id' => isset($row['broadcast_id']) && $row['broadcast_id'] !== null ? (int)$row['broadcast_id'] : null,
        'created_at' => $row['created_at'] ?? null,
        'updated_at' => $row['updated_at'] ?? null,
    ];
}

function primoraHbCurrentProfitPercent($pdo) {
    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('profit_percent','rate_multiplier','min_rate_multiplier')");
        $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        if (isset($rows['profit_percent']) && is_numeric($rows['profit_percent'])) {
            return max(0.0, min(1000.0, (float)$rows['profit_percent']));
        }
        if (function_exists('resolvePrimoraMultipliers')) {
            $mult = resolvePrimoraMultipliers($rows['rate_multiplier'] ?? null, $rows['min_rate_multiplier'] ?? null);
            return (float)($mult['profit_percent'] ?? 0);
        }
    } catch (Throwable $e) {}
    return null;
}

// Active holiday in its window for a reseller. Works before the schema
// migration has run (legacy columns) so app/settings never breaks.
function primoraHbActiveHoliday($pdo, $resellerId = null) {
    $resellerId = $resellerId ?: primoraHbResellerId();
    try {
        $cols = primoraHbTableColumns($pdo, 'holidays');
        if (!$cols) return null;
        $now = primoraHbNowUtc();
        if (isset($cols['reseller_id'])) {
            [$scope, $params] = primoraHbScopeSql('holidays', $resellerId);
            $window = isset($cols['activated_at'])
                ? "AND (activated_at IS NULL OR ((start_date IS NULL OR start_date <= ?)
                        AND (end_date IS NULL OR end_date >= ?)))"
                : "AND (start_date IS NULL OR start_date <= ?)
                   AND (end_date IS NULL OR end_date >= ?)";
            $stmt = $pdo->prepare(
                "SELECT * FROM holidays WHERE status = 'active' AND {$scope} {$window}
                 ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute(array_merge($params, [$now, $now]));
        } else {
            if ($resellerId !== 'primore') return null;
            $stmt = $pdo->prepare(
                "SELECT * FROM holidays WHERE status = 'active'
                 AND (start_date IS NULL OR start_date <= ?)
                 AND (end_date IS NULL OR end_date >= ?)
                 ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute([$now, $now]);
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? primoraHbShapeHoliday($row, primoraHbCurrentProfitPercent($pdo)) : null;
    } catch (Throwable $e) {
        return null;
    }
}

function primoraHbSetting($pdo, $key) {
    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
        $stmt->execute([$key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? (string)$row['setting_value'] : null;
    } catch (Throwable $e) {
        return null;
    }
}

function primoraHbWriteSetting($pdo, $key, $value) {
    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = ?'
    );
    $stmt->execute([$key, (string)$value, (string)$value]);
}

// Mirror the active holiday into settings so every reader (app settings,
// services, orders, JOADMIN) sees the same state immediately. Scoped keys
// always; legacy global keys only for primore, whose values they are.
function primoraHbSyncHolidaySettings($pdo, $resellerId = null) {
    $resellerId = $resellerId ?: primoraHbResellerId();
    $active = primoraHbActiveHoliday($pdo, $resellerId);
    try {
        if ($active) {
            primoraHbWriteSetting($pdo, 'holiday_name:' . $resellerId, $active['name']);
            primoraHbWriteSetting($pdo, 'holiday_discount_percent:' . $resellerId, (string)$active['discount_percent']);
            primoraHbWriteSetting($pdo, 'holiday_id:' . $resellerId, (string)$active['id']);
            primoraHbWriteSetting($pdo, 'holiday_active:' . $resellerId, '1');
            primoraHbWriteSetting($pdo, 'holiday_banner_text:' . $resellerId, $active['banner_text']);
            primoraHbWriteSetting($pdo, 'holiday_ends_at:' . $resellerId, (string)($active['end_at_utc'] ?? ''));
            if ($resellerId === 'primore') {
                primoraHbWriteSetting($pdo, 'holiday_name', $active['name']);
                primoraHbWriteSetting($pdo, 'discount_percent', (string)$active['discount_percent']);
                primoraHbWriteSetting($pdo, 'discount_source', 'holiday');
            }
        } else {
            primoraHbWriteSetting($pdo, 'holiday_name:' . $resellerId, '');
            primoraHbWriteSetting($pdo, 'holiday_discount_percent:' . $resellerId, '0');
            primoraHbWriteSetting($pdo, 'holiday_id:' . $resellerId, '');
            primoraHbWriteSetting($pdo, 'holiday_active:' . $resellerId, '0');
            primoraHbWriteSetting($pdo, 'holiday_banner_text:' . $resellerId, '');
            primoraHbWriteSetting($pdo, 'holiday_ends_at:' . $resellerId, '');
            if ($resellerId === 'primore') {
                primoraHbWriteSetting($pdo, 'holiday_name', '');
                // Only clear the shared discount if a holiday put it there;
                // a manual admin discount survives holiday deactivation.
                if (primoraHbSetting($pdo, 'discount_source') === 'holiday') {
                    primoraHbWriteSetting($pdo, 'discount_percent', '0');
                    primoraHbWriteSetting($pdo, 'discount_source', '');
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[holiday-broadcast] sync settings: ' . $e->getMessage());
    }
    return $active;
}

// Effective discount for pricing: active holiday wins; a stale holiday
// discount left in settings never applies after deactivation/expiry.
function primoraHbEffectiveDiscount($pdo, $manualDiscount, $resellerId = null) {
    $resellerId = $resellerId ?: primoraHbResellerId();
    $active = primoraHbActiveHoliday($pdo, $resellerId);
    if ($active) return (float)$active['discount_percent'];
    if ($resellerId === 'primore'
        && primoraHbSetting($pdo, 'discount_source') === 'holiday') {
        return 0.0;
    }
    return max(0.0, min(100.0, (float)$manualDiscount));
}

// ─── Audience ──────────────────────────────────────────────────────────
// Paying = a successful customer deposit, or a non-cancelled order with a
// charge. New = registered and never paid (px definition). Recipients are
// always auth.tg_id + auth.first_name (the px recipient bug was reading
// tgid/name fields that do not exist).

function primoraHbPayingSql() {
    return "(EXISTS (SELECT 1 FROM deposits d WHERE d.user_id = a.tg_id
                     AND d.status IN ('completed', 'success') AND d.amount > 0)
             OR EXISTS (SELECT 1 FROM orders o WHERE o.user_id = a.tg_id
                        AND COALESCE(o.charge, 0) > 0
                        AND LOWER(COALESCE(o.status, '')) NOT IN
                            ('cancelled', 'canceled', 'refunded', 'failed')))";
}

// Normalize every field name the admin picker / older clients may send.
// Display masking (7790***335) must never be treated as the real ID: a
// masked value is dropped and the username is used to resolve the user.
function primoraHbSingleTargetInput($requestData) {
    $pick = function ($keys) use ($requestData) {
        foreach ($keys as $key) {
            if (isset($requestData[$key]) && is_scalar($requestData[$key])) {
                $value = trim((string)$requestData[$key]);
                if ($value !== '') return $value;
            }
        }
        return '';
    };
    $tgId = $pick(['target_tg_id', 'recipient_tg_id', 'tg_id', 'recipient_id', 'user_id']);
    $username = $pick(['target_username', 'recipient_username', 'username']);
    if ($tgId !== '' && $tgId[0] === '@') {
        if ($username === '') $username = $tgId;
        $tgId = '';
    }
    $tgId = preg_replace('/[\s-]/', '', $tgId);
    if (!preg_match('/^\d{3,20}$/', $tgId)) $tgId = '';
    $username = ltrim($username, '@');
    if (!preg_match('/^[A-Za-z0-9_]{3,64}$/', $username)) $username = '';
    return [$tgId, $username];
}

function primoraHbResolveSingle($pdo, $requestData) {
    [$tgId, $username] = primoraHbSingleTargetInput($requestData);
    $row = null;
    try {
        if ($tgId !== '') {
            $stmt = $pdo->prepare('SELECT tg_id, username, first_name, last_name, balance FROM auth WHERE CAST(tg_id AS CHAR) = ? LIMIT 1');
            $stmt->execute([$tgId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (!$row && $username !== '') {
            $stmt = $pdo->prepare(
                "SELECT tg_id, username, first_name, last_name, balance FROM auth
                 WHERE LOWER(REPLACE(COALESCE(username, ''), '@', '')) = LOWER(?) LIMIT 1"
            );
            $stmt->execute([$username]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (!$row) {
            if ($tgId === '') return null;
            // Explicit numeric tg_id is allowed even if not a registered
            // customer yet (admin-authenticated route); username is not.
            return ['tg_id' => $tgId, 'username' => $username ?: null,
                'first_name' => primoraHbCleanText($requestData['first_name'] ?? '', 128) ?: null,
                'found_in_auth' => false];
        }
    } catch (Throwable $e) {
        return null;
    }
    $row['tg_id'] = (string)$row['tg_id'];
    if (!empty($row['username'])) $row['username'] = ltrim((string)$row['username'], '@');
    $row['found_in_auth'] = true;
    return $row;
}

function primoraHbAudienceRecipients($pdo, $audience, $requestData = [], $limit = null, $offset = 0) {
    if ($audience === 'single') {
        $single = primoraHbResolveSingle($pdo, $requestData);
        return $single ? [$single] : [];
    }
    $where = "a.tg_id IS NOT NULL AND a.tg_id <> '' AND a.tg_id REGEXP '^[0-9]+$'";
    if ($audience === 'paying') $where .= ' AND ' . primoraHbPayingSql();
    if ($audience === 'new') $where .= ' AND NOT ' . primoraHbPayingSql();
    $sql = "SELECT a.tg_id, a.username, a.first_name, a.last_name, a.balance FROM auth a
            WHERE {$where} ORDER BY a.tg_id ASC";
    if ($limit !== null) $sql .= ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset;
    try {
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // deposits/orders table shape differs: fall back to all-registered
        // only for 'all'; paying/new must not silently widen.
        if ($audience !== 'all') throw $e;
        $rows = $pdo->query(
            "SELECT tg_id, username, first_name, last_name, balance FROM auth
             WHERE tg_id REGEXP '^[0-9]+$' ORDER BY tg_id ASC"
            . ($limit !== null ? ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset : '')
        )->fetchAll(PDO::FETCH_ASSOC);
    }
    $seen = [];
    $out = [];
    foreach ($rows as $row) {
        $tgId = (string)$row['tg_id'];
        if (isset($seen[$tgId])) continue;
        $seen[$tgId] = true;
        $row['tg_id'] = $tgId;
        $row['found_in_auth'] = true;
        $out[] = $row;
    }
    return $out;
}

// Refresh name/balance from auth at send time (scheduled broadcasts use
// the balance when they actually go out), preserving stored snapshots.
function primoraHbEnrichBroadcastRecipient($pdo, $recipient) {
    if (!is_array($recipient) || empty($recipient['tg_id'])) return $recipient;
    try {
        $stmt = $pdo->prepare('SELECT username, first_name, last_name, balance FROM auth WHERE CAST(tg_id AS CHAR) = ? LIMIT 1');
        $stmt->execute([(string)$recipient['tg_id']]);
        $auth = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($auth) {
            foreach (['username', 'first_name', 'last_name'] as $key) {
                if (!empty($auth[$key])) $recipient[$key] = $auth[$key];
            }
            if (isset($auth['balance']) && is_numeric($auth['balance'])) {
                $recipient['balance'] = (float)$auth['balance'];
                $recipient['balance_snapshot'] = (float)$auth['balance'];
            }
        }
    } catch (Throwable $e) {}
    return $recipient;
}

function primoraHbAudienceCounts($pdo) {
    $counts = ['all' => 0, 'paying' => 0, 'new' => 0];
    try {
        $paying = primoraHbPayingSql();
        $row = $pdo->query(
            "SELECT COUNT(DISTINCT a.tg_id) AS total,
                    COUNT(DISTINCT CASE WHEN {$paying} THEN a.tg_id END) AS paying
             FROM auth a WHERE a.tg_id REGEXP '^[0-9]+$'"
        )->fetch(PDO::FETCH_ASSOC);
        $counts['all'] = (int)($row['total'] ?? 0);
        $counts['paying'] = (int)($row['paying'] ?? 0);
        $counts['new'] = max(0, $counts['all'] - $counts['paying']);
    } catch (Throwable $e) {
        error_log('[holiday-broadcast] audience counts: ' . $e->getMessage());
    }
    return $counts;
}

// ─── Telegram sending (env BOT_TOKEN only) ─────────────────────────────

function primoraHbExpectedBotUsername() {
    $name = ltrim(primoraHbEnv('BOT_USERNAME', 'Primora444_bot'), '@');
    return preg_match('/^[A-Za-z0-9_]{5,64}$/', $name) ? $name : 'Primora444_bot';
}

function primoraHbExpectedBotId() {
    $id = primoraHbEnv('BOT_ID', '8590320768');
    return preg_match('/^\d+$/', $id) ? $id : '8590320768';
}

function primoraHbClassifyTelegramError($description, $httpCode = 0) {
    $d = strtolower((string)$description);
    if (strpos($d, 'bot was blocked') !== false || strpos($d, 'blocked by the user') !== false) {
        return ['error_code' => 'recipient_blocked_bot',
            'error' => 'Recipient has blocked @' . primoraHbExpectedBotUsername() . '. Ask them to unblock the bot and press Start, then retry.'];
    }
    if (strpos($d, "bot can't initiate conversation") !== false
        || strpos($d, 'chat not found') !== false
        || strpos($d, 'user is deactivated') !== false) {
        return ['error_code' => 'recipient_not_started',
            'error' => 'Recipient has not started @' . primoraHbExpectedBotUsername() . ' yet (or the chat is unavailable). Ask them to open the bot and press Start, then retry.'];
    }
    if ((int)$httpCode === 401 || strpos($d, 'unauthorized') !== false) {
        return ['error_code' => 'bot_token_invalid',
            'error' => 'BOT_TOKEN is invalid or revoked. Set the @' . primoraHbExpectedBotUsername() . ' token in Render env and retry.'];
    }
    return ['error_code' => 'telegram_error',
        'error' => (string)$description !== '' ? (string)$description : 'Telegram send failed'];
}

function primoraHbDeliveryConfirmed($result, $recipientTgId = '') {
    if (empty($result['ok']) || !is_array($result['result'] ?? null)) return false;
    $messageId = (int)($result['result']['message_id'] ?? 0);
    if ($messageId <= 0) return false;
    $chatId = (string)($result['result']['chat']['id'] ?? '');
    return $chatId === '' || (string)$recipientTgId === '' || $chatId === (string)$recipientTgId;
}

function primoraHbFinalBroadcastStatus($sent, $failed, $total) {
    if ((int)$total === 0 || (int)$sent === 0) return 'failed';
    return (int)$failed > 0 ? 'partial' : 'sent';
}

function primoraHbTelegramRaw($method, $params, $photoFile = null) {
    $token = primoraHbBotToken();
    if ($token === '') {
        return ['ok' => false, 'error_code' => 'bot_token_missing',
            'error' => 'BOT_TOKEN env is not set on this backend; broadcast sending is blocked. Set the @' . primoraHbExpectedBotUsername() . ' token in Render env and retry.'];
    }
    $url = "https://api.telegram.org/bot{$token}/{$method}";
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    if ($photoFile && is_file($photoFile)) {
        $params['photo'] = new CURLFile($photoFile);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $params);
    } else {
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params));
    }
    curl_setopt($ch, CURLOPT_POST, true);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    $data = json_decode((string)$body, true);
    if ($code === 200 && !empty($data['ok'])) {
        return ['ok' => true, 'result' => $data['result'] ?? null];
    }
    $description = is_array($data) ? (string)($data['description'] ?? '') : '';
    $classified = primoraHbClassifyTelegramError(
        $description !== '' ? $description : ($curlError ?: ('Telegram HTTP ' . $code)), $code);
    return ['ok' => false, 'http_code' => $code,
        'error_code' => $classified['error_code'], 'error' => $classified['error'],
        'telegram_description' => $description,
        'retry_after' => (int)($data['parameters']['retry_after'] ?? 0)];
}

function primoraHbVerifyBotIdentity() {
    static $cached = null;
    if ($cached !== null) return $cached;
    $token = primoraHbBotToken();
    if ($token === '') {
        return $cached = ['ok' => false, 'error_code' => 'bot_token_missing',
            'error' => 'BOT_TOKEN env is not set on this backend; broadcast sending is blocked. Set the @' . primoraHbExpectedBotUsername() . ' token in Render env and retry.'];
    }
    $tokenBotId = explode(':', $token, 2)[0];
    if ($tokenBotId !== primoraHbExpectedBotId()) {
        return $cached = ['ok' => false, 'error_code' => 'bot_token_wrong_bot',
            'error' => 'BOT_TOKEN belongs to a different bot, not @' . primoraHbExpectedBotUsername() . '. Broadcast blocked so it does not go to the wrong bot chat. Set the Primora444 bot token in Render env.'];
    }
    $me = primoraHbTelegramRaw('getMe', []);
    if (empty($me['ok']) || !is_array($me['result'] ?? null)) {
        return $cached = ['ok' => false,
            'error_code' => $me['error_code'] ?? 'bot_token_invalid',
            'error' => $me['error'] ?? 'Could not verify BOT_TOKEN with Telegram getMe.'];
    }
    $username = (string)($me['result']['username'] ?? '');
    $botId = (string)($me['result']['id'] ?? '');
    if (strcasecmp($username, primoraHbExpectedBotUsername()) !== 0 || $botId !== primoraHbExpectedBotId()) {
        return $cached = ['ok' => false, 'error_code' => 'bot_token_wrong_bot',
            'bot_username' => $username,
            'error' => 'BOT_TOKEN is @' . ($username !== '' ? $username : 'unknown') . ', not @' . primoraHbExpectedBotUsername() . '. Broadcast blocked so it does not go to the wrong bot chat.'];
    }
    return $cached = ['ok' => true, 'bot_username' => $username, 'bot_id' => $botId];
}

function primoraHbTelegramCall($method, $params, $photoFile = null) {
    if ($method !== 'getMe') {
        $identity = primoraHbVerifyBotIdentity();
        if (empty($identity['ok'])) return $identity;
    }
    return primoraHbTelegramRaw($method, $params, $photoFile);
}

function primoraHbLocalPhotoPath($imageUrl) {
    if (!$imageUrl || !is_string($imageUrl)) return null;
    $path = parse_url($imageUrl, PHP_URL_PATH);
    if (!$path || strpos($path, '/uploads/broadcasts/') === false) return null;
    $relative = substr($path, strpos($path, '/uploads/broadcasts/') + 1);
    $full = realpath(__DIR__ . '/../' . $relative);
    $base = realpath(__DIR__ . '/../uploads/broadcasts');
    if ($full && $base && strpos($full, $base) === 0 && is_file($full)) return $full;
    return null;
}

function primoraHbSendToRecipient($broadcast, $recipient) {
    $rendered = primoraHbRenderBroadcastForRecipient($broadcast, $recipient);
    $message = $rendered['message'];
    $params = ['chat_id' => (string)$recipient['tg_id']];
    $parseMode = strtoupper((string)($broadcast['parse_mode'] ?? 'HTML'));
    if (in_array($parseMode, ['HTML', 'MARKDOWNV2'], true)) {
        $params['parse_mode'] = $parseMode === 'MARKDOWNV2' ? 'MarkdownV2' : 'HTML';
    }
    $btnText = $rendered['btn_text'];
    $btnUrl = trim((string)($broadcast['btn_url'] ?? ''));
    if ($btnText !== '' && $btnUrl !== '') {
        $params['reply_markup'] = ['inline_keyboard' => [[['text' => $btnText, 'url' => $btnUrl]]]];
    }
    $imageUrl = trim((string)($broadcast['image_url'] ?? ''));
    if ($imageUrl !== '') {
        $local = primoraHbLocalPhotoPath($imageUrl);
        if ($local) {
            if ($message !== '') $params['caption'] = $message;
            if (isset($params['reply_markup'])) $params['reply_markup'] = json_encode($params['reply_markup']);
            return primoraHbTelegramCall('sendPhoto', $params, $local);
        }
        $params['photo'] = $imageUrl;
        if ($message !== '') $params['caption'] = $message;
        return primoraHbTelegramCall('sendPhoto', $params);
    }
    $params['text'] = $message;
    return primoraHbTelegramCall('sendMessage', $params);
}

function primoraHbShapeBroadcast($row) {
    if (!is_array($row)) return null;
    $scheduled = primoraHbFormatTimes($row['scheduled_at'] ?? null);
    $created = primoraHbFormatTimes($row['created_at'] ?? null);
    $sent = (int)($row['sent_count'] ?? $row['delivered_count'] ?? 0);
    $failed = (int)($row['failed_count'] ?? 0);
    return [
        'id' => (int)$row['id'],
        'reseller_id' => (string)($row['reseller_id'] ?? 'primore'),
        'holiday_id' => isset($row['holiday_id']) && $row['holiday_id'] !== null ? (int)$row['holiday_id'] : null,
        'audience' => (string)($row['audience'] ?? 'all'),
        'audience_label' => primoraHbAudienceLabel((string)($row['audience'] ?? 'all')),
        'target_tg_id' => $row['target_tg_id'] ?? null,
        'target_username' => $row['target_username'] ?? null,
        'message' => $row['message'] ?? '',
        'image_url' => $row['image_url'] ?? null,
        'photo_url' => $row['image_url'] ?? null,
        'btn_text' => $row['btn_text'] ?? '',
        'btn_url' => $row['btn_url'] ?? '',
        'button_text' => $row['btn_text'] ?? '',
        'button_url' => $row['btn_url'] ?? '',
        'parse_mode' => $row['parse_mode'] ?? 'HTML',
        'status' => (string)($row['status'] ?? 'sent'),
        'scheduled_at' => $scheduled['eat'],
        'scheduled_at_utc' => $scheduled['iso'],
        'started_at' => $row['started_at'] ?? null,
        'completed_at' => $row['completed_at'] ?? null,
        'cancelled_at' => $row['cancelled_at'] ?? null,
        'total_recipients' => (int)($row['total_recipients'] ?? 0),
        'sent_count' => $sent,
        'delivered_count' => $sent,
        'failed_count' => $failed,
        'pending_count' => max(0, (int)($row['total_recipients'] ?? 0) - $sent - $failed),
        'dry_run' => (int)($row['dry_run'] ?? 0),
        'last_error' => $row['last_error'] ?? null,
        'created_at' => $created['eat'] ?? ($row['created_at'] ?? null),
        'created_at_utc' => $created['iso'],
        'updated_at' => $row['updated_at'] ?? null,
    ];
}

function primoraHbFetchBroadcast($pdo, $id, $resellerId) {
    [$scope, $params] = primoraHbScopeSql('b', $resellerId);
    $stmt = $pdo->prepare(
        "SELECT b.*,
                (SELECT COUNT(*) FROM broadcast_messages bm WHERE bm.broadcast_id = b.id AND bm.status = 'sent' AND bm.telegram_message_id IS NOT NULL AND bm.telegram_message_id > 0) AS sent_count,
                (SELECT COUNT(*) FROM broadcast_messages bm WHERE bm.broadcast_id = b.id AND bm.status = 'failed') AS failed_count
         FROM broadcasts b WHERE b.id = ? AND {$scope} LIMIT 1"
    );
    $stmt->execute(array_merge([(int)$id], $params));
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function primoraHbRefreshBroadcastCounts($pdo, $broadcastId) {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS total,
                SUM(status = 'sent' AND telegram_message_id IS NOT NULL AND telegram_message_id > 0) AS sent,
                SUM(status = 'failed') AS failed,
                SUM(status IN ('pending', 'sending')) AS pending
         FROM broadcast_messages WHERE broadcast_id = ?"
    );
    $stmt->execute([(int)$broadcastId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $total = (int)($row['total'] ?? 0);
    $sent = (int)($row['sent'] ?? 0);
    $failed = (int)($row['failed'] ?? 0);
    $pending = (int)($row['pending'] ?? 0);
    $upd = $pdo->prepare(
        'UPDATE broadcasts SET total_recipients = ?, delivered_count = ?, failed_count = ? WHERE id = ?'
    );
    $upd->execute([$total, $sent, $failed, (int)$broadcastId]);
    return ['total' => $total, 'sent' => $sent, 'failed' => $failed, 'pending' => $pending];
}

// Process one broadcast: claim it, materialise recipients once, send a
// bounded batch. Idempotent: sent recipients are never resent; a second
// runner cannot claim a fresh lock; stale locks (>10 min) can resume.
function primoraHbProcessBroadcast($pdo, $broadcastId, $resellerId, $batchLimit = 200, $retryFailed = false) {
    primoraHbEnsureSchema($pdo);
    $broadcast = primoraHbFetchBroadcast($pdo, $broadcastId, $resellerId);
    if (!$broadcast) return ['ok' => false, 'http' => 404, 'error' => 'Broadcast not found'];
    if (in_array($broadcast['status'], ['cancelled', 'sent', 'completed'], true)
        && (int)($broadcast['total_recipients'] ?? 0) > 0 && !$retryFailed) {
        $counts = primoraHbRefreshBroadcastCounts($pdo, $broadcastId);
        if ($counts['sent'] > 0 && $counts['pending'] === 0) {
            return ['ok' => true, 'status' => $broadcast['status'], 'already_processed' => true,
                'sent_count' => $counts['sent'], 'delivered_count' => $counts['sent'],
                'failed_count' => $counts['failed'], 'pending_count' => 0,
                'total_recipients' => $counts['total']];
        }
    }
    $identity = primoraHbVerifyBotIdentity();
    if (empty($identity['ok'])) {
        $upd = $pdo->prepare(
            "UPDATE broadcasts SET status = 'blocked', last_error = ? WHERE id = ?"
        );
        $upd->execute([substr((string)$identity['error'], 0, 1000), (int)$broadcastId]);
        return ['ok' => false, 'http' => 503,
            'error_code' => $identity['error_code'] ?? 'bot_token_missing',
            'error' => $identity['error'],
            'bot_username' => $identity['bot_username'] ?? null,
            'status' => 'blocked', 'broadcast_id' => (int)$broadcastId,
            'sent_count' => 0, 'delivered_count' => 0, 'failed_count' => 0];
    }
    $lockToken = bin2hex(random_bytes(16));
    $claim = $pdo->prepare(
        "UPDATE broadcasts SET status = 'sending', lock_token = ?, locked_at = UTC_TIMESTAMP(),
                started_at = COALESCE(started_at, UTC_TIMESTAMP())
         WHERE id = ? AND (status IN ('draft', 'scheduled', 'blocked', 'queued', 'sent', 'failed', 'partial')
               OR (status = 'sending' AND (locked_at IS NULL OR locked_at < UTC_TIMESTAMP() - INTERVAL 10 MINUTE)))"
    );
    $claim->execute([$lockToken, (int)$broadcastId]);
    if ($claim->rowCount() !== 1) {
        return ['ok' => true, 'status' => 'sending', 'already_processing' => true,
            'broadcast_id' => (int)$broadcastId];
    }
    try {
        $broadcast = primoraHbFetchBroadcast($pdo, $broadcastId, $resellerId);
        // Materialise recipients once.
        $existing = $pdo->prepare('SELECT COUNT(*) FROM broadcast_messages WHERE broadcast_id = ?');
        $existing->execute([(int)$broadcastId]);
        if ((int)$existing->fetchColumn() === 0) {
            $requestData = [
                'target_tg_id' => $broadcast['target_tg_id'] ?? '',
                'target_username' => $broadcast['target_username'] ?? '',
            ];
            $recipients = primoraHbAudienceRecipients($pdo, $broadcast['audience'] ?? 'all', $requestData);
            $ins = $pdo->prepare(
                "INSERT IGNORE INTO broadcast_messages
                    (broadcast_id, reseller_id, tg_id, username, first_name, last_name,
                     balance_snapshot, rendered_message, rendered_btn_text, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
            );
            foreach ($recipients as $recipient) {
                $rendered = primoraHbRenderBroadcastForRecipient($broadcast, $recipient);
                $ins->execute([(int)$broadcastId, $resellerId, (string)$recipient['tg_id'],
                    $recipient['username'] ?? null, $recipient['first_name'] ?? null,
                    $recipient['last_name'] ?? null,
                    isset($recipient['balance']) && is_numeric($recipient['balance']) ? (float)$recipient['balance'] : null,
                    $rendered['message'], $rendered['btn_text']]);
            }
        }
        // Reclaim stale 'sending' recipient rows from a crashed runner.
        $pdo->prepare(
            "UPDATE broadcast_messages SET status = 'pending'
             WHERE broadcast_id = ? AND status = 'sending'
               AND updated_at < UTC_TIMESTAMP() - INTERVAL 10 MINUTE"
        )->execute([(int)$broadcastId]);

        if ($retryFailed) {
            $pdo->prepare(
                "UPDATE broadcast_messages SET status = 'pending', error_message = NULL
                 WHERE broadcast_id = ? AND status = 'failed'"
            )->execute([(int)$broadcastId]);
        }
        $batchLimit = max(1, min(1000, (int)$batchLimit));
        $stmt = $pdo->prepare(
            "SELECT * FROM broadcast_messages WHERE broadcast_id = ? AND status = 'pending'
             ORDER BY id ASC LIMIT {$batchLimit}"
        );
        $stmt->execute([(int)$broadcastId]);
        $pendingRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($pendingRows as $recipientRow) {
            $claimRow = $pdo->prepare(
                "UPDATE broadcast_messages SET status = 'sending', attempt_count = attempt_count + 1
                 WHERE id = ? AND status = 'pending'"
            );
            $claimRow->execute([(int)$recipientRow['id']]);
            if ($claimRow->rowCount() !== 1) continue;
            $recipientRow = primoraHbEnrichBroadcastRecipient($pdo, $recipientRow);
            $rendered = primoraHbRenderBroadcastForRecipient($broadcast, $recipientRow);
            $pdo->prepare(
                "UPDATE broadcast_messages SET username = ?, first_name = ?, last_name = ?,
                        balance_snapshot = ?, rendered_message = ?, rendered_btn_text = ?
                 WHERE id = ?"
            )->execute([
                $recipientRow['username'] ?? null, $recipientRow['first_name'] ?? null,
                $recipientRow['last_name'] ?? null,
                isset($recipientRow['balance_snapshot']) && is_numeric($recipientRow['balance_snapshot'])
                    ? (float)$recipientRow['balance_snapshot'] : null,
                $rendered['message'], $rendered['btn_text'], (int)$recipientRow['id'],
            ]);
            $result = primoraHbSendToRecipient($broadcast, $recipientRow);
            if (primoraHbDeliveryConfirmed($result, $recipientRow['tg_id'] ?? '')) {
                $messageId = (int)$result['result']['message_id'];
                $pdo->prepare(
                    "UPDATE broadcast_messages SET status = 'sent', telegram_message_id = ?,
                            error_message = NULL, sent_at = UTC_TIMESTAMP() WHERE id = ?"
                )->execute([$messageId, (int)$recipientRow['id']]);
            } else {
                $pdo->prepare(
                    "UPDATE broadcast_messages SET status = 'failed', error_message = ? WHERE id = ?"
                )->execute([substr((string)($result['error'] ?? 'Telegram did not confirm delivery with a message_id; not marked sent.'), 0, 1000), (int)$recipientRow['id']]);
                if (!empty($result['retry_after'])) {
                    sleep(min(30, (int)$result['retry_after']));
                }
            }
            usleep(40000); // ~25/s, under Telegram bulk limits
        }
        $counts = primoraHbRefreshBroadcastCounts($pdo, $broadcastId);
        if ($counts['pending'] === 0) {
            $finalStatus = primoraHbFinalBroadcastStatus($counts['sent'], $counts['failed'], $counts['total']);
            $pdo->prepare(
                "UPDATE broadcasts SET status = ?, completed_at = UTC_TIMESTAMP(),
                        lock_token = NULL, locked_at = NULL,
                        last_error = CASE WHEN ? = 'failed' AND total_recipients = 0
                                          THEN 'No recipients matched this audience' ELSE last_error END
                 WHERE id = ? AND lock_token = ?"
            )->execute([$finalStatus, $finalStatus, (int)$broadcastId, $lockToken]);
            if (!empty($broadcast['holiday_id']) && $counts['sent'] > 0) {
                $pdo->prepare(
                    'UPDATE holidays SET notified_at = COALESCE(notified_at, UTC_TIMESTAMP()), broadcast_id = ?
                     WHERE id = ?'
                )->execute([(int)$broadcastId, (int)$broadcast['holiday_id']]);
            }
            $status = $finalStatus;
        } else {
            $pdo->prepare(
                'UPDATE broadcasts SET lock_token = NULL, locked_at = NULL WHERE id = ? AND lock_token = ?'
            )->execute([(int)$broadcastId, $lockToken]);
            $status = 'sending';
        }
        $firstError = null;
        if ($counts['failed'] > 0) {
            $errStmt = $pdo->prepare(
                "SELECT error_message FROM broadcast_messages
                 WHERE broadcast_id = ? AND status = 'failed' AND error_message IS NOT NULL
                 ORDER BY id ASC LIMIT 1"
            );
            $errStmt->execute([(int)$broadcastId]);
            $firstError = $errStmt->fetchColumn() ?: null;
        }
        $deliveredOk = $counts['sent'] > 0;
        return ['ok' => $deliveredOk, 'status' => $status, 'broadcast_id' => (int)$broadcastId,
            'http' => $deliveredOk ? 200 : 502,
            'error_code' => $deliveredOk ? null : 'broadcast_not_delivered',
            'error' => $deliveredOk ? null : ($firstError ?: 'Broadcast was not delivered to anyone.'),
            'bot_username' => $identity['bot_username'] ?? primoraHbExpectedBotUsername(),
            'sent_count' => $counts['sent'], 'delivered_count' => $counts['sent'],
            'failed_count' => $counts['failed'], 'pending_count' => $counts['pending'],
            'total_recipients' => $counts['total']];
    } catch (Throwable $e) {
        error_log('[holiday-broadcast] process: ' . $e->getMessage());
        try {
            $pdo->prepare(
                'UPDATE broadcasts SET lock_token = NULL, locked_at = NULL, last_error = ? WHERE id = ? AND lock_token = ?'
            )->execute([substr($e->getMessage(), 0, 1000), (int)$broadcastId, $lockToken]);
        } catch (Throwable $ignored) {}
        return ['ok' => false, 'http' => 500, 'error' => 'Failed to process broadcast'];
    }
}

// Create (or reuse by idempotency key) a broadcast row from validated input.
function primoraHbCreateBroadcast($pdo, $resellerId, $fields) {
    primoraHbEnsureSchema($pdo);
    $idempotencyKey = primoraHbCleanText($fields['idempotency_key'] ?? '', 128);
    if ($idempotencyKey !== '') {
        [$scope, $params] = primoraHbScopeSql('b', $resellerId);
        $stmt = $pdo->prepare("SELECT b.* FROM broadcasts b WHERE b.idempotency_key = ? AND {$scope} LIMIT 1");
        $stmt->execute(array_merge([$idempotencyKey], $params));
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existing) return [(int)$existing['id'], true];
    }
    $stmt = $pdo->prepare(
        'INSERT INTO broadcasts (reseller_id, holiday_id, audience, target_tg_id, target_username,
            message, image_url, btn_text, btn_url, parse_mode, status, scheduled_at, idempotency_key)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $resellerId,
        !empty($fields['holiday_id']) ? (int)$fields['holiday_id'] : null,
        $fields['audience'] ?? 'all',
        $fields['target_tg_id'] ?? null,
        $fields['target_username'] ?? null,
        $fields['message'] ?? '',
        $fields['image_url'] ?? null,
        $fields['btn_text'] ?? '',
        $fields['btn_url'] ?? '',
        $fields['parse_mode'] ?? 'HTML',
        $fields['status'] ?? 'draft',
        $fields['scheduled_at'] ?? null,
        $idempotencyKey !== '' ? $idempotencyKey : null,
    ]);
    return [(int)$pdo->lastInsertId(), false];
}

// Validate broadcast input shared by dry-run / create / schedule.
// Returns [fields, error, httpCode].
function primoraHbValidateBroadcastInput($pdo, $requestData) {
    $audience = primoraHbNormalizeAudience($requestData['audience'] ?? 'all');
    if ($audience === null) return [null, 'Audience must be all, paying, new or single', 422];
    $message = is_scalar($requestData['message'] ?? null) ? trim((string)$requestData['message']) : '';
    $imageUrl = trim((string)($requestData['imageUrl'] ?? $requestData['image_url'] ?? $requestData['photo_url'] ?? $requestData['photo'] ?? ''));
    if ($imageUrl !== '' && !primoraHbValidateHttpsUrl($imageUrl)) {
        return [null, 'Photo must be a valid https:// image URL (or upload a photo first)', 422];
    }
    if ($message === '' && $imageUrl === '') {
        return [null, 'Message or photo is required', 422];
    }
    if ($imageUrl !== '' && function_exists('mb_strlen') && mb_strlen($message) > 1024) {
        return [null, 'Photo caption must be 1024 characters or less', 422];
    }
    if (function_exists('mb_strlen') && mb_strlen($message) > 4096) {
        return [null, 'Message must be 4096 characters or less', 422];
    }
    [$btnText, $btnUrl, $btnError] = primoraHbValidateButton(
        $requestData['btnText'] ?? $requestData['button_text'] ?? $requestData['btn_text'] ?? '',
        $requestData['btnUrl'] ?? $requestData['button_url'] ?? $requestData['btn_url'] ?? ''
    );
    if ($btnError) return [null, $btnError, 422];
    $parseMode = strtoupper(trim((string)($requestData['parse_mode'] ?? 'HTML')));
    if (!in_array($parseMode, ['HTML', 'MARKDOWNV2', 'NONE', ''], true)) {
        return [null, 'parse_mode must be HTML, MarkdownV2 or none', 422];
    }
    $targetTgId = null;
    $targetUsername = null;
    if ($audience === 'single') {
        $single = primoraHbResolveSingle($pdo, $requestData);
        if (!$single) {
            return [null, 'Pick a person for the Single person broadcast. That user was not found, please search and pick them again.', 422];
        }
        $targetTgId = (string)$single['tg_id'];
        $targetUsername = $single['username'] ?? null;
    }
    $scheduledAt = null;
    $scheduledRaw = $requestData['scheduled_at'] ?? $requestData['schedule_at'] ?? $requestData['send_at'] ?? null;
    if ($scheduledRaw !== null && $scheduledRaw !== '') {
        $scheduledAt = primoraHbParseDateTime($scheduledRaw, false, $requestData['timezone'] ?? null);
        if ($scheduledAt === false) return [null, 'scheduled_at is not a valid date/time', 422];
    }
    return [[
        'audience' => $audience,
        'message' => $message,
        'image_url' => $imageUrl !== '' ? $imageUrl : null,
        'btn_text' => $btnText,
        'btn_url' => $btnUrl,
        'parse_mode' => $parseMode === '' ? 'HTML' : $parseMode,
        'target_tg_id' => $targetTgId,
        'target_username' => $targetUsername,
        'scheduled_at' => $scheduledAt,
        'holiday_id' => !empty($requestData['holiday_id']) ? (int)$requestData['holiday_id'] : null,
        'idempotency_key' => $requestData['idempotency_key'] ?? '',
    ], null, 200];
}

// ─── Holiday activation / scheduling ───────────────────────────────────

function primoraHbFetchHoliday($pdo, $id, $resellerId) {
    [$scope, $params] = primoraHbScopeSql('holidays', $resellerId);
    $stmt = $pdo->prepare("SELECT * FROM holidays WHERE id = ? AND {$scope} LIMIT 1");
    $stmt->execute(array_merge([(int)$id], $params));
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Activate one holiday now (deactivating the reseller's other active
// holiday), sync settings immediately, and create/send the notification
// broadcast when notify_broadcast is on. Returns a result array; a missing
// BOT_TOKEN blocks only the notification, never the discount/banner.
function primoraHbActivateHoliday($pdo, $holidayId, $resellerId, $options = []) {
    primoraHbEnsureSchema($pdo);
    $holiday = primoraHbFetchHoliday($pdo, $holidayId, $resellerId);
    if (!$holiday) return ['ok' => false, 'http' => 404, 'error' => 'Holiday not found'];
    $now = primoraHbNowUtc();
    $start = $options['start_date'] ?? null;
    $end = $options['end_date'] ?? null;
    if (!$start) $start = $now;
    if (!$end) {
        $hours = isset($options['duration_hours']) ? max(1, min(24 * 60, (int)$options['duration_hours'])) : 24;
        $end = gmdate('Y-m-d H:i:s', strtotime($start) + $hours * 3600);
    }
    $pdo->beginTransaction();
    try {
        [$scope, $params] = primoraHbScopeSql('holidays', $resellerId);
        $pdo->prepare(
            "UPDATE holidays SET status = 'inactive', deactivated_at = UTC_TIMESTAMP()
             WHERE status = 'active' AND id <> ? AND {$scope}"
        )->execute(array_merge([(int)$holidayId], $params));
        $pdo->prepare(
            "UPDATE holidays SET status = 'active', start_date = ?, end_date = ?,
                    scheduled_at = NULL, activated_at = UTC_TIMESTAMP(), deactivated_at = NULL
             WHERE id = ?"
        )->execute([$start, $end, (int)$holidayId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    $active = primoraHbSyncHolidaySettings($pdo, $resellerId);
    $holiday = primoraHbFetchHoliday($pdo, $holidayId, $resellerId);
    $notification = ['requested' => (int)($holiday['notify_broadcast'] ?? 0) === 1, 'status' => 'not_requested'];
    if ($notification['requested'] && empty($holiday['notified_at'])) {
        $message = trim((string)($holiday['notification_message'] ?? ''));
        if ($message === '') {
            $message = primoraHbBannerText($holiday);
            if (!empty($holiday['quote'])) $message .= "\n" . $holiday['quote'];
        }
        [$broadcastId, $reused] = primoraHbCreateBroadcast($pdo, $resellerId, [
            'holiday_id' => (int)$holidayId,
            'audience' => primoraHbNormalizeAudience($holiday['audience'] ?? 'all') ?: 'all',
            'message' => $message,
            'image_url' => $holiday['image_url'] ?? null,
            'btn_text' => $holiday['button_text'] ?? '',
            'btn_url' => $holiday['button_url'] ?? '',
            'status' => 'queued',
            'idempotency_key' => 'holiday-' . $resellerId . '-' . (int)$holidayId . '-' . strtotime($start),
        ]);
        $pdo->prepare('UPDATE holidays SET broadcast_id = ? WHERE id = ?')
            ->execute([$broadcastId, (int)$holidayId]);
        $send = primoraHbProcessBroadcast($pdo, $broadcastId, $resellerId,
            isset($options['batch_limit']) ? (int)$options['batch_limit'] : 200);
        $notification = array_merge($notification, $send, ['broadcast_id' => $broadcastId, 'reused' => $reused]);
        if (!empty($send['ok']) && ($send['sent_count'] ?? 0) > 0) {
            $notification['status'] = $send['status'];
        } elseif (($send['error_code'] ?? '') === 'bot_token_missing') {
            $notification['status'] = 'blocked';
        }
    }
    $shapedHoliday = ($active && (int)($active['id'] ?? 0) === (int)($holiday['id'] ?? 0))
        ? $active : primoraHbShapeHoliday($holiday, primoraHbCurrentProfitPercent($pdo));
    return ['ok' => true, 'holiday' => $shapedHoliday,
        'active_holiday' => $active, 'notification' => $notification,
        'banner_text' => $shapedHoliday['banner_text'] ?? primoraHbBannerText($shapedHoliday)];
}

function primoraHbDeactivateHoliday($pdo, $holidayId, $resellerId) {
    primoraHbEnsureSchema($pdo);
    $holiday = primoraHbFetchHoliday($pdo, $holidayId, $resellerId);
    if (!$holiday) return ['ok' => false, 'http' => 404, 'error' => 'Holiday not found'];
    // Legacy activation never set discount_source; if the shared discount
    // equals this holiday's discount, it came from the holiday and must
    // clear with it (a different manual discount is left alone).
    if ($resellerId === 'primore'
        && primoraHbSetting($pdo, 'discount_source') !== 'manual'
        && abs((float)primoraHbSetting($pdo, 'discount_percent')
               - (float)($holiday['discount_percent'] ?? 0)) < 0.001
        && (float)($holiday['discount_percent'] ?? 0) > 0) {
        primoraHbWriteSetting($pdo, 'discount_source', 'holiday');
    }
    $pdo->prepare(
        "UPDATE holidays SET status = 'inactive', scheduled_at = NULL,
                deactivated_at = UTC_TIMESTAMP() WHERE id = ?"
    )->execute([(int)$holidayId]);
    $active = primoraHbSyncHolidaySettings($pdo, $resellerId);
    return ['ok' => true, 'status' => 'inactive',
        'holiday' => primoraHbShapeHoliday(primoraHbFetchHoliday($pdo, $holidayId, $resellerId)),
        'active_holiday' => $active];
}

// Cron-safe due check. MySQL named lock makes concurrent runners safe;
// every transition is conditional so rerunning is a no-op. Safe to call
// from an external cron hitting /admin/scheduler/run-due with the
// scheduler secret, or from admin routes.
function primoraHbRunDue($pdo, $resellerId = null, $batchLimit = 200) {
    $resellerId = $resellerId ?: primoraHbResellerId();
    primoraHbEnsureSchema($pdo);
    $lockName = 'primora_hb_' . preg_replace('/[^a-z0-9_]/', '_', $resellerId);
    $locked = false;
    try {
        $stmt = $pdo->prepare('SELECT GET_LOCK(?, 0)');
        $stmt->execute([$lockName]);
        $locked = (int)$stmt->fetchColumn() === 1;
    } catch (Throwable $e) {}
    if (!$locked) {
        return ['ok' => true, 'skipped' => 'another scheduler run is in progress',
            'reseller_id' => $resellerId];
    }
    $result = ['ok' => true, 'reseller_id' => $resellerId, 'ran_at_utc' => primoraHbNowUtc(),
        'holidays_expired' => 0, 'holidays_activated' => [], 'broadcasts_processed' => []];
    try {
        $now = primoraHbNowUtc();
        [$scope, $params] = primoraHbScopeSql('holidays', $resellerId);
        // Expire finished active/scheduled holidays.
        $expire = $pdo->prepare(
            "UPDATE holidays SET status = 'expired', deactivated_at = UTC_TIMESTAMP()
             WHERE ((status = 'active' AND activated_at IS NOT NULL) OR status = 'scheduled')
               AND end_date IS NOT NULL AND end_date < ? AND {$scope}"
        );
        $expire->execute(array_merge([$now], $params));
        $result['holidays_expired'] = $expire->rowCount();

        // Activate the most recently due scheduled holiday, if any.
        $stmt = $pdo->prepare(
            "SELECT id FROM holidays WHERE status = 'scheduled' AND {$scope}
             AND COALESCE(scheduled_at, start_date) <= ?
             AND (end_date IS NULL OR end_date >= ?)
             ORDER BY COALESCE(scheduled_at, start_date) DESC, id DESC LIMIT 1"
        );
        $stmt->execute(array_merge($params, [$now, $now]));
        $dueId = $stmt->fetchColumn();
        if ($dueId) {
            $holiday = primoraHbFetchHoliday($pdo, (int)$dueId, $resellerId);
            $activation = primoraHbActivateHoliday($pdo, (int)$dueId, $resellerId, [
                'start_date' => $holiday['start_date'] ?: $now,
                'end_date' => $holiday['end_date'] ?: null,
                'batch_limit' => $batchLimit,
            ]);
            $result['holidays_activated'][] = [
                'id' => (int)$dueId, 'ok' => !empty($activation['ok']),
                'notification_status' => $activation['notification']['status'] ?? null,
            ];
            // Older scheduled holidays that were superseded expire quietly.
            $pdo->prepare(
                "UPDATE holidays SET status = 'expired'
                 WHERE status = 'scheduled' AND id <> ? AND {$scope}
                   AND COALESCE(scheduled_at, start_date) <= ?"
            )->execute(array_merge([(int)$dueId], $params, [$now]));
        }
        primoraHbSyncHolidaySettings($pdo, $resellerId);

        // Due broadcasts: scheduled time reached, queued, blocked with a
        // token now present, or a sending run that still has pending rows.
        [$bScope, $bParams] = primoraHbScopeSql('b', $resellerId);
        $stmt = $pdo->prepare(
            "SELECT b.id FROM broadcasts b WHERE {$bScope} AND (
                (b.status = 'scheduled' AND b.scheduled_at IS NOT NULL AND b.scheduled_at <= ?)
                OR b.status IN ('queued', 'blocked')
                OR (b.status = 'sending' AND (b.locked_at IS NULL OR b.locked_at < UTC_TIMESTAMP() - INTERVAL 10 MINUTE))
             ) ORDER BY COALESCE(b.scheduled_at, b.created_at) ASC, b.id ASC LIMIT 10"
        );
        $stmt->execute(array_merge($bParams, [$now]));
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $broadcastId) {
            $processed = primoraHbProcessBroadcast($pdo, (int)$broadcastId, $resellerId, $batchLimit);
            $result['broadcasts_processed'][] = [
                'id' => (int)$broadcastId,
                'ok' => !empty($processed['ok']),
                'status' => $processed['status'] ?? null,
                'sent_count' => $processed['sent_count'] ?? null,
                'failed_count' => $processed['failed_count'] ?? null,
                'error_code' => $processed['error_code'] ?? null,
            ];
            if (($processed['error_code'] ?? '') === 'bot_token_missing') break;
        }
        $result['bot_configured'] = primoraHbBotConfigured();
        $result['active_holiday'] = primoraHbActiveHoliday($pdo, $resellerId);
    } finally {
        try {
            $stmt = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $stmt->execute([$lockName]);
        } catch (Throwable $e) {}
    }
    return $result;
}

function primoraHbSummary($pdo, $resellerId = null) {
    $resellerId = $resellerId ?: primoraHbResellerId();
    primoraHbEnsureSchema($pdo);
    [$scope, $params] = primoraHbScopeSql('holidays', $resellerId);
    $stmt = $pdo->prepare(
        "SELECT status, COUNT(*) AS total FROM holidays WHERE {$scope} GROUP BY status"
    );
    $stmt->execute($params);
    $holidayCounts = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $holidayCounts[$row['status']] = (int)$row['total'];
    [$bScope, $bParams] = primoraHbScopeSql('b', $resellerId);
    $stmt = $pdo->prepare(
        "SELECT status, COUNT(*) AS total, COALESCE(SUM(delivered_count),0) AS delivered,
                COALESCE(SUM(failed_count),0) AS failed
         FROM broadcasts b WHERE {$bScope} GROUP BY status"
    );
    $stmt->execute($bParams);
    $broadcastCounts = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $broadcastCounts[$row['status']] = ['total' => (int)$row['total'],
            'delivered' => (int)$row['delivered'], 'failed' => (int)$row['failed']];
    }
    $stmt = $pdo->prepare(
        "SELECT * FROM holidays WHERE status = 'scheduled' AND {$scope}
         ORDER BY COALESCE(scheduled_at, start_date) ASC LIMIT 1"
    );
    $stmt->execute($params);
    $next = $stmt->fetch(PDO::FETCH_ASSOC);
    $last = null;
    $stmt = $pdo->prepare(
        "SELECT b.* FROM broadcasts b WHERE {$bScope} ORDER BY b.id DESC LIMIT 1"
    );
    $stmt->execute($bParams);
    $lastRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($lastRow) $last = primoraHbShapeBroadcast($lastRow);
    return [
        'reseller_id' => $resellerId,
        'active_holiday' => primoraHbActiveHoliday($pdo, $resellerId),
        'next_scheduled_holiday' => $next ? primoraHbShapeHoliday($next) : null,
        'holiday_counts' => $holidayCounts,
        'broadcast_counts' => $broadcastCounts,
        'last_broadcast' => $last,
        'audience_counts' => primoraHbAudienceCounts($pdo),
        'bot_configured' => primoraHbBotConfigured(),
        'bot_blocker' => primoraHbBotConfigured() ? null
            : 'BOT_TOKEN env is not set; broadcast sending is blocked (no fallback token).',
    ];
}
