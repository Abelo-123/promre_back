<?php
// Low reseller-balance Telegram alert.
//
// When the reseller balance is used (order deduction, manual adjustment)
// and falls below the admin-set minimum (default 100 ETB), one Telegram
// message is sent to the admin chat. It does not repeat while the balance
// stays below the minimum; once the balance rises back to/above the
// minimum the alert resets and can fire again on the next drop.
//
// Settings (scoped per reseller as "key:{reseller_id}", legacy plain key
// read as fallback for primore):
//   low_balance_alert_enabled        '1'/'0' (default on)
//   low_balance_alert_threshold      ETB amount (default 100)
//   low_balance_alert_telegram_id    recipient chat/user ID (admin sets
//                                    their own; env ADMIN_TELEGRAM_ID or
//                                    LOW_BALANCE_ALERT_TELEGRAM_ID is the
//                                    fallback when the setting is empty)
// State: low_balance_alert_state:{id} JSON {alerted,last_attempt_at,...}
//
// Sending uses the BOT_TOKEN environment variable only, through
// primoraHbTelegramCall(). No token or no recipient: fail closed, log,
// and retry at most once per hour so orders are never spammed or slowed
// repeatedly. Checks run AFTER the balance transaction commits.

function primoraLowBalanceKeys() {
    return ['low_balance_alert_enabled', 'low_balance_alert_threshold',
        'low_balance_alert_telegram_id'];
}

function primoraLowBalanceScopedKey($baseKey, $resellerId = null) {
    $id = $resellerId !== null ? $resellerId
        : (function_exists('primoraServerResellerId') ? primoraServerResellerId() : 'primore');
    return $baseKey . ':' . $id;
}

function primoraLowBalanceReadSetting($pdo, $baseKey) {
    $id = function_exists('primoraServerResellerId') ? primoraServerResellerId() : 'primore';
    $keys = [primoraLowBalanceScopedKey($baseKey, $id)];
    if ($id === 'primore') $keys[] = $baseKey;
    $placeholders = implode(',', array_fill(0, count($keys), '?'));
    $stmt = $pdo->prepare(
        "SELECT setting_key, setting_value FROM settings WHERE setting_key IN ({$placeholders})"
    );
    $stmt->execute($keys);
    $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($keys as $key) {
        if (isset($rows[$key]) && trim((string)$rows[$key]) !== '') return trim((string)$rows[$key]);
    }
    return null;
}

function primoraLowBalanceWriteSetting($pdo, $baseKey, $value) {
    $key = primoraLowBalanceScopedKey($baseKey);
    $stmt = $pdo->prepare(
        "INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = ?"
    );
    $stmt->execute([$key, (string)$value, (string)$value]);
}

function primoraLowBalanceEnv($key) {
    $val = getenv($key);
    if ($val === false) $val = $_ENV[$key] ?? $_SERVER[$key] ?? '';
    return is_scalar($val) ? trim((string)$val) : '';
}

// Pure decision, unit-testable: returns 'alert', 'reset', 'cooldown' or 'none'.
function primoraLowBalanceDecision($enabled, $threshold, $newBalance, $state, $now = null) {
    if (!$enabled || $threshold <= 0) return 'none';
    $now = $now === null ? time() : (int)$now;
    if ($newBalance >= $threshold) {
        return !empty($state['alerted']) ? 'reset' : 'none';
    }
    if (!empty($state['alerted'])) return 'none';
    $lastAttempt = (int)($state['last_attempt_at'] ?? 0);
    if ($lastAttempt > 0 && ($now - $lastAttempt) < 3600) return 'cooldown';
    return 'alert';
}

function primoraLowBalanceConfig($pdo) {
    $enabledRaw = primoraLowBalanceReadSetting($pdo, 'low_balance_alert_enabled');
    $thresholdRaw = primoraLowBalanceReadSetting($pdo, 'low_balance_alert_threshold');
    $recipient = primoraLowBalanceReadSetting($pdo, 'low_balance_alert_telegram_id');
    if ($recipient === null || $recipient === '') {
        $recipient = primoraLowBalanceEnv('LOW_BALANCE_ALERT_TELEGRAM_ID');
        if ($recipient === '') $recipient = primoraLowBalanceEnv('ADMIN_TELEGRAM_ID');
    }
    $threshold = ($thresholdRaw !== null && is_numeric($thresholdRaw))
        ? (float)$thresholdRaw : 100.0;
    return [
        'enabled' => $enabledRaw === null ? true
            : in_array(strtolower($enabledRaw), ['1', 'true', 'yes', 'on'], true),
        'threshold' => max(0.0, $threshold),
        'telegram_id' => preg_match('/^-?\d{5,20}$/', (string)$recipient) ? (string)$recipient : '',
        'bot_configured' => function_exists('primoraHbBotConfigured') && primoraHbBotConfigured(),
    ];
}

function primoraLowBalanceState($pdo) {
    $raw = primoraLowBalanceReadSetting($pdo, 'low_balance_alert_state');
    $state = $raw !== null ? json_decode($raw, true) : null;
    return is_array($state) ? $state : [];
}

function primoraLowBalanceSaveState($pdo, $state) {
    primoraLowBalanceWriteSetting($pdo, 'low_balance_alert_state', json_encode($state));
}

function primoraLowBalanceMessage($resellerName, $balance, $threshold, $isTest = false) {
    $tz = new DateTimeZone('Africa/Addis_Ababa');
    $time = (new DateTime('now', $tz))->format('Y-m-d H:i') . ' EAT';
    $lines = [
        $isTest ? '🔔 Low balance alert test' : '⚠️ Low reseller balance',
        '',
        'Reseller: ' . $resellerName,
        'Current balance: ' . number_format((float)$balance, 2) . ' ETB',
        'Alert minimum: ' . number_format((float)$threshold, 2) . ' ETB',
        'Time: ' . $time,
        '',
        $isTest
            ? 'This is only a test. No balance was changed.'
            : 'Please top up your reseller balance so customer orders can continue.',
    ];
    return implode("\n", $lines);
}

function primoraLowBalanceSend($pdo, $balance, $threshold, $isTest = false) {
    $config = primoraLowBalanceConfig($pdo);
    if ($config['telegram_id'] === '') {
        error_log('[low-balance-alert] No recipient Telegram ID set; alert not sent.');
        return ['ok' => false, 'error_code' => 'recipient_missing',
            'error' => 'Set your Telegram ID in Settings first (Low Balance Telegram Alert).'];
    }
    if (!$config['bot_configured'] || !function_exists('primoraHbTelegramCall')) {
        error_log('[low-balance-alert] BOT_TOKEN env is not set; alert not sent.');
        return ['ok' => false, 'error_code' => 'bot_token_missing',
            'error' => 'BOT_TOKEN env is not set on this backend; Telegram alert is blocked. Set BOT_TOKEN (Primora bot) in the service environment and retry.'];
    }
    $identity = function_exists('primoraResellerIdentity') ? primoraResellerIdentity() : [];
    $name = $identity['reseller_name'] ?? 'Primora';
    $result = primoraHbTelegramCall('sendMessage', [
        'chat_id' => $config['telegram_id'],
        'text' => primoraLowBalanceMessage($name, $balance, $threshold, $isTest),
    ]);
    if (empty($result['ok'])) {
        error_log('[low-balance-alert] Telegram send failed: ' . ($result['error'] ?? 'unknown'));
    }
    return $result;
}

// Call after a balance change has committed. Never throws.
function primoraLowBalanceCheck($pdo, $oldBalance, $newBalance, $reason = '') {
    try {
        if ($pdo->inTransaction()) {
            // Defer: sending inside the order transaction would hold locks
            // for the whole Telegram call. Caller flushes after commit.
            $GLOBALS['primora_low_balance_pending'] = [
                'old' => (float)$oldBalance, 'new' => (float)$newBalance, 'reason' => $reason,
            ];
            return ['ok' => true, 'deferred' => true];
        }
        $config = primoraLowBalanceConfig($pdo);
        $state = primoraLowBalanceState($pdo);
        $decision = primoraLowBalanceDecision(
            $config['enabled'], $config['threshold'], (float)$newBalance, $state
        );
        if ($decision === 'reset') {
            primoraLowBalanceSaveState($pdo, ['alerted' => false, 'last_attempt_at' => 0]);
            return ['ok' => true, 'reset' => true];
        }
        if ($decision !== 'alert') return ['ok' => true, 'decision' => $decision];
        $result = primoraLowBalanceSend($pdo, $newBalance, $config['threshold']);
        primoraLowBalanceSaveState($pdo, [
            'alerted' => !empty($result['ok']),
            'last_attempt_at' => time(),
            'last_balance' => (float)$newBalance,
            'threshold' => $config['threshold'],
            'reason' => (string)$reason,
        ]);
        return $result;
    } catch (Throwable $e) {
        error_log('[low-balance-alert] check failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function primoraLowBalanceFlushPending($pdo) {
    $pending = $GLOBALS['primora_low_balance_pending'] ?? null;
    unset($GLOBALS['primora_low_balance_pending']);
    if (is_array($pending) && !$pdo->inTransaction()) {
        return primoraLowBalanceCheck($pdo, $pending['old'], $pending['new'], $pending['reason']);
    }
    return null;
}
