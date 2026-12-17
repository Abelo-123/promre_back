<?php
/**
 * Admin Routes — Primora Admin Backend (PHP)
 * Complete feature suite for Primora Admin Panel
 */

global $pdo, $requestData, $route;

function syncActiveHolidayToSettings($pdo) {
    // Delegates to the holiday/broadcast helper: scoped settings keys plus
    // legacy holiday_name/discount_percent for primore, cleared on
    // deactivation so the app banner/discount disappears immediately.
    try {
        primoraHbEnsureSchema($pdo);
        primoraHbSyncHolidaySettings($pdo, primoraHbResellerId());
    } catch (Throwable $e) {
        error_log('[syncActiveHolidayToSettings] Error: ' . $e->getMessage());
    }
}

// Stored admin_password is a password_hash after a change. Before any
// change it may be legacy plain text, or absent (env/default fallback),
// so existing login keeps working until the admin changes it. Once a
// hash is saved, the old/default/fallback password no longer matches.
function getStoredAdminPassword($pdo) {
    try {
        $stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'admin_password' LIMIT 1");
        $row = $stmt->fetch();
        if ($row && !empty($row['setting_value'])) {
            return (string)$row['setting_value'];
        }
    } catch (Exception $e) {}
    return '';
}
function verifyAdminPasswordValue($pdo, $provided) {
    $provided = (string)$provided;
    if ($provided === '') return false;
    $stored = getStoredAdminPassword($pdo);
    if ($stored !== '') {
        $info = password_get_info($stored);
        if (!empty($info['algo'])) return password_verify($provided, $stored);
        return hash_equals($stored, $provided);
    }
    return hash_equals((string)(getenv('ADMIN_PASSWORD') ?: 'primora2026'), $provided);
}
function providedAdminPasswordFromHeader() {
    $headers = getallheaders();
    $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    $providedPass = '';
    if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        $providedPass = trim($matches[1]);
        if (strpos($providedPass, ':') !== false) {
            $parts = explode(':', $providedPass, 2);
            if (count($parts) >= 2) $providedPass = $parts[1];
        }
    }
    return $providedPass;
}

function verifyAdminAuth($pdo) {
    $providedPass = providedAdminPasswordFromHeader();
    if (!verifyAdminPasswordValue($pdo, $providedPass)) {
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
}


function primoraEnvVar($key, $default = '') {
    $val = getenv($key);
    if ($val === false) {
        $val = $_ENV[$key] ?? $_SERVER[$key] ?? $default;
    }
    return (string)$val;
}

function ensureResellerDepositsTable($pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS reseller_deposits (
            id INT AUTO_INCREMENT PRIMARY KEY,
            amount DECIMAL(10, 2) NOT NULL,
            tx_ref VARCHAR(255) NOT NULL UNIQUE,
            status VARCHAR(50) DEFAULT 'pending',
            chapa_tx_ref VARCHAR(255) DEFAULT NULL,
            chapa_response TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            completed_at DATETIME DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
}

// Shared Chapa reseller top-up verification for the public callback and the
// admin verify polling route. Credits ONLY the canonical reseller balance
// (reseller_balance_primore) and never increases withdrawable total_deposit:
// a reseller top-up is working capital, not customer deposit money.
// Idempotent: the deposit row is locked and credited at most once.
function processResellerChapaDeposit($pdo, $requestData) {
    $txRef = isset($requestData['trx_ref']) ? trim((string)$requestData['trx_ref'])
        : (isset($requestData['tx_ref']) ? trim((string)$requestData['tx_ref']) : '');
    if ($txRef === '') {
        return [400, ['success' => false, 'message' => 'Missing tx_ref']];
    }

    // Env var takes precedence; legacy fallback unchanged until owner-approved rotation.
    $chapaSecretKey = primoraEnvVar('CHAPA_SECRET_KEY', 'CHASECK-WGUq6JVPIxSmjVSWTebh5UOOcshNscEd');
    $chapaBaseUrl = rtrim(primoraEnvVar('CHAPA_BASE_URL', 'https://api.chapa.co/v1'), '/');

    try {
        ensureResellerDepositsTable($pdo);
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT status, amount FROM reseller_deposits WHERE tx_ref = :tx_ref FOR UPDATE');
        $stmt->execute(['tx_ref' => $txRef]);
        $deposit = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$deposit) {
            $pdo->rollBack();
            return [404, ['success' => false, 'message' => 'Deposit not found']];
        }
        if ($deposit['status'] === 'success') {
            $balance = fetchPrimaryResellerBalance($pdo, false);
            $pdo->rollBack();
            return [200, [
                'success' => true,
                'message' => 'Already processed',
                'reseller_balance' => (float)number_format($balance, 2, '.', ''),
                'reseller_balance_primore' => (float)number_format($balance, 2, '.', '')
            ]];
        }

        $url = "{$chapaBaseUrl}/transaction/verify/" . urlencode($txRef) . "?_t=" . time();
        $res = function_exists('curlRequest')
            ? curlRequest('GET', $url, [
                "Authorization: Bearer {$chapaSecretKey}",
                "Cache-Control: no-cache"
            ], null, 20)
            : ['code' => 0, 'body' => ''];

        $verifyData = json_decode($res['body'] ?? '', true);
        $data = is_array($verifyData['data'] ?? null) ? $verifyData['data'] : [];
        $chapaStatus = strtolower((string)($data['status'] ?? ''));
        $isSuccess = ($res['code'] ?? 0) === 200 && in_array($chapaStatus, ['success', 'paid'], true);

        if (!$isSuccess) {
            $isFailed = in_array($chapaStatus, ['failed', 'cancelled', 'canceled', 'rejected'], true)
                || strpos($chapaStatus, 'reject') !== false
                || strpos($chapaStatus, 'cancel') !== false;
            if ($isFailed) {
                $stmt = $pdo->prepare("UPDATE reseller_deposits SET status = 'failed' WHERE tx_ref = :tx_ref AND status <> 'success'");
                $stmt->execute(['tx_ref' => $txRef]);
            }
            $pdo->commit();
            return [200, [
                'success' => false,
                'message' => $isFailed ? 'failed' : 'pending',
                'error' => $isFailed
                    ? 'Payment was declined or cancelled by user.'
                    : 'Payment verification pending. Please complete transaction on your phone.'
            ]];
        }

        // Verify the paid transaction is exactly this deposit: same tx_ref,
        // ETB currency, and the amount recorded at init. No credit on mismatch.
        $verifiedTxRef = (string)($data['tx_ref'] ?? $data['trx_ref'] ?? '');
        $verifiedCurrency = strtoupper((string)($data['currency'] ?? ''));
        $verifiedAmount = isset($data['amount']) ? (float)$data['amount'] : null;
        $expectedAmount = (float)$deposit['amount'];
        if (($verifiedTxRef !== '' && $verifiedTxRef !== $txRef)
            || $verifiedCurrency !== 'ETB'
            || $verifiedAmount === null
            || abs($verifiedAmount - $expectedAmount) > 0.01) {
            $pdo->rollBack();
            error_log('[reseller-deposit] Chapa verify mismatch for tx_ref ' . $txRef);
            return [400, ['success' => false, 'message' => 'Payment verification mismatch']];
        }

        $chapaRef = (string)($data['reference'] ?? '');
        $stmt = $pdo->prepare("UPDATE reseller_deposits SET status = 'success', chapa_tx_ref = :chapa_ref, chapa_response = :resp, completed_at = NOW() WHERE tx_ref = :tx_ref AND status <> 'success'");
        $stmt->execute(['chapa_ref' => $chapaRef, 'resp' => json_encode($verifyData), 'tx_ref' => $txRef]);
        if ($stmt->rowCount() !== 1) {
            $balance = fetchPrimaryResellerBalance($pdo, false);
            $pdo->rollBack();
            return [200, ['success' => true, 'message' => 'Already processed',
                'reseller_balance' => (float)number_format($balance, 2, '.', ''),
                'reseller_balance_primore' => (float)number_format($balance, 2, '.', '')]];
        }

        $currentBalance = fetchPrimaryResellerBalance($pdo, true);
        $newBalance = (float)normalizePrimaryResellerBalanceValue($currentBalance + $expectedAmount);
        $canonicalKey = getPrimaryResellerBalanceKey();
        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value, created_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$canonicalKey, normalizePrimaryResellerBalanceValue($newBalance), normalizePrimaryResellerBalanceValue($newBalance)]);
        // Keep the legacy generic key in sync with the canonical value so no
        // reader sees a stale, separately-credited balance.
        if ($canonicalKey !== 'reseller_balance') {
            $stmt->execute(['reseller_balance', normalizePrimaryResellerBalanceValue($newBalance), normalizePrimaryResellerBalanceValue($newBalance)]);
        }
        auditPrimaryResellerBalanceChange($pdo, $currentBalance, $newBalance, 'chapa_reseller_deposit:' . $txRef);
        $pdo->commit();
        if (function_exists('primoraLowBalanceCheck')) {
            primoraLowBalanceCheck($pdo, $currentBalance, $newBalance, 'chapa_topup');
        }

        require_once __DIR__ . '/../helpers/paxyoo_notify.php';
        notifyPaxyooAdminBalanceChange($pdo);

        return [200, [
            'success' => true,
            'message' => 'Deposit credited successfully',
            'reseller_balance' => (float)number_format($newBalance, 2, '.', ''),
            'reseller_balance_primore' => (float)number_format($newBalance, 2, '.', '')
        ]];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[reseller-deposit] ' . $e->getMessage());
        return [500, ['success' => false, 'message' => 'System error']];
    }
}

function normalizeWithdrawalMethod($raw) {
    $key = preg_replace('/[^a-z]/', '', strtolower(trim((string)$raw)));
    $map = [
        'telebirr' => 'Telebirr',
        'cbebirr' => 'CBE Birr',
        'cbe' => 'CBE Birr',
        'mpesa' => 'M-Pesa',
    ];
    return $map[$key] ?? null;
}

$method = $_SERVER['REQUEST_METHOD'];

// Public route: /admin/login
if ($route === '/admin/login' && $method === 'POST') {
    $password = (string)($requestData['password'] ?? '');
    if (verifyAdminPasswordValue($pdo, $password)) {
        // Token stays the password the admin typed (existing client
        // behavior). After a password change the old token stops working.
        echo json_encode(['success' => true, 'token' => $password]);
        exit;
    } else {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Invalid password']);
        exit;
    }
}


// Public route: Chapa reseller-deposit callback. No admin password: crediting
// requires server-side Chapa verification of tx_ref, amount and currency.
if ($route === '/admin/reseller/deposit/callback' && in_array($method, ['GET', 'POST'], true)) {
    header('Content-Type: application/json');
    if ($method === 'POST') {
        $headers = array_change_key_case(getallheaders() ?: [], CASE_LOWER);
        $signature = $headers['chapa-signature'] ?? null;
        if ($signature) {
            $secret = primoraEnvVar('CHAPA_SECRET_KEY', 'CHASECK-WGUq6JVPIxSmjVSWTebh5UOOcshNscEd');
            $rawPost = file_get_contents('php://input');
            if ($secret === '' || !hash_equals(hash_hmac('sha256', $rawPost, $secret), (string)$signature)) {
                http_response_code(401);
                echo json_encode(['success' => false, 'message' => 'Invalid signature']);
                exit;
            }
        }
    }
    [$code, $payload] = processResellerChapaDeposit($pdo, $requestData);
    http_response_code($code);
    echo json_encode($payload);
    exit;
}

// Main-admin withdrawal callback (mark sent / declined). Authenticated with
// the shared JOADMIN_API_KEY (x-api-key header or api_key field), fail closed
// when the key is not configured. Idempotent; decline refunds total_deposit
// exactly once, sent never refunds.
if ($route === '/admin/reseller/withdrawal/callback' && $method === 'POST') {
    header('Content-Type: application/json');
    $expectedKey = primoraEnvVar('JOADMIN_API_KEY', '');
    if ($expectedKey === '') {
        $expectedKey = primoraEnvVar('WITHDRAWAL_CALLBACK_API_KEY', '');
    }
    $headers = array_change_key_case(getallheaders() ?: [], CASE_LOWER);
    $providedKey = (string)($headers['x-api-key'] ?? $requestData['api_key'] ?? '');
    if ($expectedKey === '') {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'Withdrawal callback not configured']);
        exit;
    }
    if ($providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }

    $localId = (int)($requestData['local_id'] ?? $requestData['id'] ?? 0);
    $joadminId = (int)($requestData['joadmin_request_id'] ?? $requestData['request_id'] ?? 0);
    $statusRaw = strtolower(trim((string)($requestData['status'] ?? '')));
    $statusMap = [
        'sent' => 'sent', 'done' => 'sent', 'completed' => 'sent', 'paid' => 'sent', 'approved' => 'sent',
        'declined' => 'declined', 'rejected' => 'declined', 'failed' => 'declined', 'cancelled' => 'declined', 'canceled' => 'declined',
    ];
    $newStatus = $statusMap[$statusRaw] ?? null;
    if ($newStatus === null || ($localId <= 0 && $joadminId <= 0)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'local_id or request_id and a valid status are required']);
        exit;
    }

    try {
        $pdo->beginTransaction();
        if ($localId > 0) {
            $stmt = $pdo->prepare('SELECT id, amount, status FROM admin_withdrawals WHERE id = ? FOR UPDATE');
            $stmt->execute([$localId]);
        } else {
            $stmt = $pdo->prepare('SELECT id, amount, status FROM admin_withdrawals WHERE joadmin_request_id = ? FOR UPDATE');
            $stmt->execute([$joadminId]);
        }
        $withdrawal = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$withdrawal) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Withdrawal not found']);
            exit;
        }
        if (in_array($withdrawal['status'], ['sent', 'done', 'declined', 'rejected'], true)) {
            $pdo->rollBack();
            echo json_encode(['success' => true, 'message' => 'Already processed', 'status' => $withdrawal['status'], 'local_id' => (int)$withdrawal['id']]);
            exit;
        }

        $stmt = $pdo->prepare('UPDATE admin_withdrawals SET status = ? WHERE id = ?');
        $stmt->execute([$newStatus, (int)$withdrawal['id']]);

        if ($newStatus === 'declined') {
            $pdo->exec("INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('total_deposit', '0')");
            $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'total_deposit' FOR UPDATE");
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $totalDeposit = $row ? (float)$row['setting_value'] : 0.0;
            $stmt = $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'total_deposit'");
            $stmt->execute([number_format($totalDeposit + (float)$withdrawal['amount'], 2, '.', '')]);
        }
        $pdo->commit();
        echo json_encode(['success' => true, 'status' => $newStatus, 'local_id' => (int)$withdrawal['id']]);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[withdrawal-callback] ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'System error']);
        exit;
    }
}


// ─── JOADMIN (px main admin) read endpoints ───────────────────────────
// Authenticated with shared JOADMIN_API_KEY via x-joadmin-api-key header
// (x-api-key also accepted), timing-safe compare, fail closed when the
// key is not configured. Read-only: px shows customer data so the owner
// can send Telebirr/CBE Birr/M-Pesa manually, then mark paid in px.
// Existing admin-password routes below are unchanged; the three legacy
// history paths also accept the JOADMIN key when the header is present.
function joadminProvidedKey($requestData) {
    $headers = array_change_key_case(getallheaders() ?: [], CASE_LOWER);
    $key = (string)($headers['x-joadmin-api-key'] ?? $headers['x-api-key'] ?? '');
    if ($key === '' && isset($_SERVER['HTTP_X_JOADMIN_API_KEY'])) $key = (string)$_SERVER['HTTP_X_JOADMIN_API_KEY'];
    if ($key === '' && isset($_SERVER['HTTP_X_API_KEY'])) $key = (string)$_SERVER['HTTP_X_API_KEY'];
    return trim($key);
}
function joadminKeyPresent($requestData) {
    return joadminProvidedKey($requestData) !== '';
}
function requireJoadminApiKey($requestData) {
    $expected = primoraEnvVar('JOADMIN_API_KEY', '');
    if ($expected === '') $expected = primoraEnvVar('WITHDRAWAL_CALLBACK_API_KEY', '');
    if ($expected === '') {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'JOADMIN access not configured']);
        exit;
    }
    $provided = joadminProvidedKey($requestData);
    if ($provided === '' || !hash_equals($expected, $provided)) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
}
function joadminLimit($requestData) {
    $limit = isset($requestData['limit']) ? (int)$requestData['limit'] : 50;
    return max(1, min(200, $limit));
}
function joadminResellerSettings($pdo) {
    // Identity/theme are always this server's reseller (RESELLER_ID), never
    // a query-supplied id, so px can tell reseller backends apart and a
    // history row can never be labelled with another reseller's theme.
    $identity = primoraResellerIdentity();
    $resellerId = $identity['reseller_id'];
    $keys = ['total_deposit', 'min_rate_multiplier', 'rate_multiplier', 'profit_percent', 'discount_percent'];
    foreach (primoraResellerScopedSettingKeys() as $baseKey) {
        $keys[] = $baseKey; // legacy fallback, primore only (helper enforces)
        $keys[] = primoraScopedSettingKey($baseKey, $resellerId);
    }
    $placeholders = implode(',', array_fill(0, count($keys), '?'));
    $stmt = $pdo->prepare("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ({$placeholders})");
    $stmt->execute($keys);
    $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $mult = resolvePrimoraMultipliers($rows['rate_multiplier'] ?? null, $rows['min_rate_multiplier'] ?? null);
    $profit = isset($rows['profit_percent']) && is_numeric($rows['profit_percent']) ? (float)$rows['profit_percent'] : $mult['profit_percent'];
    $storedDiscount = isset($rows['discount_percent']) && is_numeric($rows['discount_percent']) ? (float)$rows['discount_percent'] : 0.0;
    $requestedDiscount = function_exists('primoraHbEffectiveDiscount') ? primoraHbEffectiveDiscount($pdo, $storedDiscount, $resellerId) : $storedDiscount;
    $scoped = primoraScopedSettingsFromRows($rows, $resellerId);
    $brandPrimary = normalizeBrandColor($scoped['brand_primary_color'] ?? '#2481cc', '#2481cc');
    $brandSecondary = normalizeBrandColor($scoped['brand_secondary_color'] ?? '#5b8def', '#5b8def');
    $customization = normalizePrimoraCustomization($scoped['app_customization'] ?? null);
    $summary = primoraCustomizationSummary($customization, $brandPrimary, $brandSecondary);
    return [
        'reseller_id' => $resellerId,
        'reseller_name' => $identity['reseller_name'],
        'total_deposit' => (float)($rows['total_deposit'] ?? 0),
        'profit_percent' => $profit,
        'discount_percent' => $requestedDiscount,
        'effective_discount_percent' => primoraEffectiveCustomerDiscountPercent($profit, $requestedDiscount),
        'max_discount_percent' => primoraMaxCustomerDiscountPercent($profit),
        'discount_label' => 'Discount % off customer price',
        'base_cost_multiplier' => $mult['base_cost_multiplier'],
        'sell_multiplier' => $mult['sell_multiplier'],
        'brand_primary_color' => $brandPrimary,
        'brand_secondary_color' => $brandSecondary,
        'customization_version' => $summary['customization_version'],
        'customization_summary' => $summary,
        'theme' => $summary,
    ];
}
function joadminNormalizeWithdrawalStatus($status) {
    $v = strtolower(trim((string)($status ?? '')));
    $v = str_replace([' ', '-'], '_', $v);
    if (in_array($v, ['pending','requested','waiting','processing','in_progress','new'], true)) return 'pending';
    if (in_array($v, ['sent','paid','done','completed','complete','success','successful','approved'], true)) return 'sent';
    if (in_array($v, ['declined','rejected','failed','cancelled','canceled','refunded'], true)) return 'declined';
    return $v !== '' ? $v : 'unknown';
}
function joadminIsPendingWithdrawal($w) {
    return joadminNormalizeWithdrawalStatus($w['status'] ?? null) === 'pending';
}
function joadminShapeAdminWithdrawal($w) {
    unset($w['chapa_response']);
    $w['id'] = (int)$w['id'];
    $w['local_id'] = (int)$w['id'];
    $w['amount'] = (float)$w['amount'];
    $w['method'] = $w['bank_name'] ?? null;
    $w['customer_name'] = $w['account_name'] ?? null;
    $w['date'] = $w['created_at'] ?? null;
    $w['raw_status'] = $w['status'] ?? null;
    $w['status'] = joadminNormalizeWithdrawalStatus($w['status'] ?? null);
    $w['type'] = 'reseller';
    return $w;
}
function joadminShapeCustomerWithdrawal($w) {
    $w['id'] = (int)$w['id'];
    $w['amount'] = (float)$w['amount'];
    $w['method'] = $w['bank_name'] ?? null;
    $w['account_name'] = $w['full_name'] ?? null;
    $name = trim(($w['first_name'] ?? '') . ' ' . ($w['last_name'] ?? ''));
    $w['customer_name'] = $name !== '' ? $name : ($w['full_name'] ?? null);
    $w['date'] = $w['created_at'] ?? null;
    $w['raw_status'] = $w['status'] ?? null;
    $w['status'] = joadminNormalizeWithdrawalStatus($w['status'] ?? null);
    $w['type'] = 'customer';
    return $w;
}
function joadminFetchAdminWithdrawals($pdo, $limit, $pendingOnly) {
    // True pending only: historical sent/done/declined rows are never
    // relabelled pending. Status aliases are normalized in PHP so px and
    // Primora admin agree even if old rows use requested/waiting/success.
    $fetchLimit = $pendingOnly ? max((int)$limit, 1000) : (int)$limit;
    $sql = "SELECT * FROM admin_withdrawals ORDER BY id DESC LIMIT " . $fetchLimit;
    $rows = array_map('joadminShapeAdminWithdrawal', $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC));
    if ($pendingOnly) $rows = array_values(array_filter($rows, 'joadminIsPendingWithdrawal'));
    return array_slice($rows, 0, (int)$limit);
}
function joadminFetchCustomerWithdrawals($pdo, $limit, $pendingOnly) {
    $fetchLimit = $pendingOnly ? max((int)$limit, 1000) : (int)$limit;
    $sql = "SELECT w.*, a.username, a.first_name, a.last_name FROM withdrawals w LEFT JOIN auth a ON w.user_id = a.tg_id"
        . " ORDER BY w.id DESC LIMIT " . $fetchLimit;
    $rows = array_map('joadminShapeCustomerWithdrawal', $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC));
    if ($pendingOnly) $rows = array_values(array_filter($rows, 'joadminIsPendingWithdrawal'));
    return array_slice($rows, 0, (int)$limit);
}
function joadminFetchResellerDeposits($pdo, $limit) {
    ensureResellerDepositsTable($pdo);
    $rows = $pdo->query("SELECT id, amount, tx_ref, chapa_tx_ref, status, created_at, completed_at FROM reseller_deposits ORDER BY id DESC LIMIT " . (int)$limit)->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$d) { $d['id'] = (int)$d['id']; $d['amount'] = (float)$d['amount']; $d['date'] = $d['created_at'] ?? null; $d['method'] = 'Chapa'; $d['type'] = 'reseller'; }
    return $rows;
}
function joadminFetchCustomerDeposits($pdo, $limit) {
    $rows = $pdo->query("SELECT d.id, d.user_id, d.amount, d.tx_ref, d.status, d.created_at, a.username, a.first_name, a.last_name FROM deposits d LEFT JOIN auth a ON d.user_id = a.tg_id ORDER BY d.id DESC LIMIT " . (int)$limit)->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$d) {
        $d['id'] = (int)$d['id']; $d['amount'] = (float)$d['amount'];
        $name = trim(($d['first_name'] ?? '') . ' ' . ($d['last_name'] ?? ''));
        $d['customer_name'] = $name !== '' ? $name : ($d['username'] ?? null);
        $d['date'] = $d['created_at'] ?? null; $d['method'] = 'Chapa'; $d['type'] = 'customer';
    }
    return $rows;
}

$joadminRoutes = [
    '/admin/reseller/joadmin/status',
    '/admin/reseller/joadmin/deposit-history',
    '/admin/reseller/joadmin/withdrawal-history',
    '/admin/reseller/joadmin/withdrawal-requests',
    '/admin/reseller/joadmin/customer-withdrawals',
    '/admin/reseller/joadmin/customer-deposits',
    '/admin/reseller/joadmin/history',
    '/admin/reseller/joadmin/holiday-broadcast-summary',
];
$joadminLegacyRoutes = [
    '/admin/reseller/deposit/history',
    '/admin/reseller/withdrawal-history',
    '/admin/reseller/withdrawal-requests',
    '/admin/withdrawals',
];
if ($method === 'GET' && (in_array($route, $joadminRoutes, true)
    || (in_array($route, $joadminLegacyRoutes, true) && joadminKeyPresent($requestData)))) {
    header('Content-Type: application/json');
    requireJoadminApiKey($requestData);
    try {
        $limit = joadminLimit($requestData);
        $settings = joadminResellerSettings($pdo);
        $balance = (float)number_format(fetchPrimaryResellerBalance($pdo, false), 2, '.', '');
        $base = array_merge([
            'success' => true,
            'reseller_balance' => $balance,
            'reseller_balance_primore' => $balance,
        ], $settings);

        if ($route === '/admin/reseller/joadmin/holiday-broadcast-summary') {
            // Read-only px summary: active/next holiday, broadcast counts,
            // audience counts, bot blocker. No message content or secrets.
            echo json_encode(array_merge($base, [
                'holiday_broadcast' => primoraHbSummary($pdo, primoraHbResellerId()),
            ]));
        } elseif ($route === '/admin/reseller/joadmin/status') {
            echo json_encode($base);
        } elseif ($route === '/admin/reseller/joadmin/deposit-history' || $route === '/admin/reseller/deposit/history') {
            echo json_encode(array_merge($base, [
                'deposits' => joadminFetchResellerDeposits($pdo, $limit),
                'customer_deposits' => joadminFetchCustomerDeposits($pdo, $limit),
            ]));
        } elseif ($route === '/admin/reseller/joadmin/customer-deposits') {
            echo json_encode(array_merge($base, ['deposits' => joadminFetchCustomerDeposits($pdo, $limit)]));
        } elseif ($route === '/admin/reseller/joadmin/withdrawal-history' || $route === '/admin/reseller/withdrawal-history') {
            echo json_encode(array_merge($base, [
                'withdrawals' => joadminFetchAdminWithdrawals($pdo, $limit, false),
                'customer_withdrawals' => joadminFetchCustomerWithdrawals($pdo, $limit, false),
            ]));
        } elseif ($route === '/admin/reseller/joadmin/customer-withdrawals' || $route === '/admin/withdrawals') {
            $pendingOnly = isset($requestData['status']) && $requestData['status'] === 'pending';
            echo json_encode(array_merge($base, ['withdrawals' => joadminFetchCustomerWithdrawals($pdo, $limit, $pendingOnly)]));
        } elseif ($route === '/admin/reseller/joadmin/withdrawal-requests' || $route === '/admin/reseller/withdrawal-requests') {
            $resellerPending = joadminFetchAdminWithdrawals($pdo, $limit, true);
            $customerPending = joadminFetchCustomerWithdrawals($pdo, $limit, true);
            echo json_encode(array_merge($base, [
                'withdrawal_requests' => $resellerPending,
                'withdrawals' => $resellerPending,
                'customer_withdrawal_requests' => $customerPending,
                'pending_count' => count($resellerPending),
                'pending_total' => array_sum(array_column($resellerPending, 'amount')),
                'customer_pending_count' => count($customerPending),
                'customer_pending_total' => array_sum(array_column($customerPending, 'amount')),
            ]));
        } else { // joadmin/history combined
            echo json_encode(array_merge($base, [
                'deposits' => joadminFetchResellerDeposits($pdo, $limit),
                'customer_deposits' => joadminFetchCustomerDeposits($pdo, $limit),
                'withdrawals' => joadminFetchAdminWithdrawals($pdo, $limit, false),
                'customer_withdrawals' => joadminFetchCustomerWithdrawals($pdo, $limit, false),
                'withdrawal_requests' => joadminFetchAdminWithdrawals($pdo, $limit, true),
                'customer_withdrawal_requests' => joadminFetchCustomerWithdrawals($pdo, $limit, true),
            ]));
        }
    } catch (Throwable $e) {
        error_log('[joadmin-history] ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to load JOADMIN history']);
    }
    exit;
}


// Scheduler due check: admin password OR scheduler secret header
// (SCHEDULER_SECRET / CRON_SECRET env). Fail closed when neither matches;
// an external cron can hit this every minute. Idempotent + locked, so a
// repeated call never double-activates or double-sends.
if ($route === '/admin/scheduler/run-due' && $method === 'POST') {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    $headers = array_change_key_case(getallheaders() ?: [], CASE_LOWER);
    $schedulerSecret = primoraEnvVar('SCHEDULER_SECRET', '');
    if ($schedulerSecret === '') $schedulerSecret = primoraEnvVar('CRON_SECRET', '');
    $providedSecret = (string)($headers['x-scheduler-secret'] ?? $headers['x-cron-secret'] ?? '');
    $authHeader = (string)($headers['authorization'] ?? '');
    $providedPass = '';
    if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        $providedPass = trim($matches[1]);
        if (strpos($providedPass, ':') !== false) $providedPass = explode(':', $providedPass)[1];
    }
    $secretOk = $schedulerSecret !== '' && $providedSecret !== ''
        && hash_equals($schedulerSecret, $providedSecret);
    $adminOk = verifyAdminPasswordValue($pdo, $providedPass);
    if (!$secretOk && !$adminOk) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    try {
        echo json_encode(array_merge(['success' => true],
            primoraHbRunDue($pdo, primoraHbResellerId(),
                isset($requestData['batch_limit']) ? (int)$requestData['batch_limit'] : 200)));
    } catch (Throwable $e) {
        error_log('[scheduler] ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Scheduler run failed']);
    }
    exit;
}

// All remaining /admin/ routes require auth
verifyAdminAuth($pdo);

// Holiday Calendar + Broadcasting (px copy): admin-protected, reseller
// scope is the server RESELLER_ID. See routes/holiday_broadcast_admin.php.
if (strpos($route, '/admin/holidays') === 0 || strpos($route, '/admin/broadcasts') === 0) {
    header('Cache-Control: no-store, no-cache, must-revalidate');
    require_once __DIR__ . '/holiday_broadcast_admin.php';
    exit;
}

// ─── Dashboard ────────────────────────────────────────────────────────
if ($route === '/admin/dashboard' && $method === 'GET') {
    try {
        $uStmt = $pdo->query("SELECT COUNT(*) as total FROM auth");
        $totalUsers = (int)($uStmt->fetch()['total'] ?? 0);

        $oStmt = $pdo->query("SELECT COUNT(*) as total FROM orders");
        $totalOrders = (int)($oStmt->fetch()['total'] ?? 0);

        $dStmt = $pdo->query("SELECT COUNT(*) as total FROM deposits WHERE status IN ('completed', 'success')");
        $totalDeposits = (int)($dStmt->fetch()['total'] ?? 0);

        $rStmt = $pdo->query("SELECT COALESCE(SUM(amount), 0) as total FROM deposits WHERE status IN ('completed', 'success')");
        $totalRevenue = (float)($rStmt->fetch()['total'] ?? 0);

        $roStmt = $pdo->query("
            SELECT o.*, a.username, a.first_name 
            FROM orders o 
            LEFT JOIN auth a ON o.user_id = a.tg_id 
            ORDER BY o.created_at DESC LIMIT 10
        ");
        $recentOrders = $roStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($recentOrders as &$o) {
            $o['id'] = (int)$o['id'];
            $o['quantity'] = (int)$o['quantity'];
            $o['charge'] = (float)($o['charge'] ?? 0);
            $o['cost'] = (float)($o['cost'] ?? $o['charge'] ?? 0);
        }

        $rdStmt = $pdo->query("
            SELECT d.*, a.username, a.first_name 
            FROM deposits d 
            LEFT JOIN auth a ON d.user_id = a.tg_id 
            ORDER BY d.created_at DESC LIMIT 10
        ");
        $recentDeposits = $rdStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($recentDeposits as &$d) {
            $d['id'] = (int)$d['id'];
            $d['amount'] = (float)$d['amount'];
        }

        echo json_encode([
            'totalUsers' => $totalUsers,
            'totalOrders' => $totalOrders,
            'totalDeposits' => $totalDeposits,
            'totalRevenue' => $totalRevenue,
            'recentOrders' => $recentOrders,
            'recentDeposits' => $recentDeposits
        ]);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to load dashboard: ' . $e->getMessage()]);
        exit;
    }
}

// ─── Settings ──────────────────────────────────────────────────────────
// Customization settings are scoped to this server's reseller
// (RESELLER_ID) regardless of any query/body reseller_id, so an admin can
// never read or overwrite another reseller's theme from here.
if ($route === '/admin/settings' && $method === 'GET') {
    try {
        $identity = primoraResellerIdentity();
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $rawSettings = [];
        foreach ($rows as $r) {
            $rawSettings[$r['setting_key']] = $r['setting_value'];
        }
        $scoped = primoraScopedSettingsFromRows($rawSettings, $identity['reseller_id']);
        $settings = $rawSettings;
        // Never expose raw scoped keys (own or another reseller's); the
        // resolved values are returned under their plain names below.
        foreach (array_keys($settings) as $existingKey) {
            if (primoraIsRawScopedSettingKey($existingKey)) unset($settings[$existingKey]);
            // Scoped holiday keys are resolved below under plain names.
            if (preg_match('/^(holiday_|discount_source)/', $existingKey)
                && strpos($existingKey, ':') !== false) unset($settings[$existingKey]);
            if (strpos($existingKey, 'low_balance_alert_') === 0
                && strpos($existingKey, ':') !== false) unset($settings[$existingKey]);
        }
        unset($settings['discount_source']);
        unset($settings['admin_password']); // never send password or hash to the browser
        try {
            $activeHoliday = primoraHbActiveHoliday($pdo, $identity['reseller_id']);
            $settings['holiday_active'] = $activeHoliday !== null;
            $settings['active_holiday'] = $activeHoliday;
            $settings['holiday_banner_text'] = $activeHoliday['banner_text'] ?? '';
            if ($activeHoliday) {
                $settings['holiday_name'] = $activeHoliday['name'];
                $settings['discount_percent'] = (string)$activeHoliday['discount_percent'];
            }
        } catch (Throwable $e) {}
        // Normalize corrupted/below-minimum multiplier (live: 1e-23) to main sell value.
        $mult = resolvePrimoraMultipliers($settings['rate_multiplier'] ?? null, $settings['min_rate_multiplier'] ?? null);
        $settings['rate_multiplier'] = (string)$mult['rate_multiplier'];
        $settings['sell_multiplier'] = (string)$mult['sell_multiplier'];
        $settings['min_rate_multiplier'] = (string)$mult['min_rate_multiplier'];
        $settings['base_cost_multiplier'] = (string)$mult['base_cost_multiplier'];
        $settings['profit_percent'] = (string)$mult['profit_percent'];
        $settings['admin_margin_percent'] = (string)$mult['admin_margin_percent'];
        $settings['profit_label'] = 'Profit %';
        $settings['discount_label'] = 'Discount % off customer price';
        if (!isset($settings['discount_percent'])) $settings['discount_percent'] = '0';
        $settings['max_discount_percent'] = (string)primoraMaxCustomerDiscountPercent((float)$settings['profit_percent']);
        $settings['effective_discount_percent'] = (string)primoraEffectiveCustomerDiscountPercent((float)$settings['profit_percent'], (float)$settings['discount_percent']);
        $settings['discount_capped'] = (float)$settings['effective_discount_percent'] < (float)$settings['discount_percent'] - 0.000000001;
        if (!isset($settings['holiday_name'])) $settings['holiday_name'] = '';
        if (!isset($settings['maintenance_mode'])) $settings['maintenance_mode'] = '0';
        if (!isset($settings['user_can_order'])) $settings['user_can_order'] = '1';
        if (!isset($settings['marquee_text'])) $settings['marquee_text'] = 'Welcome to Primora!';
        if (!isset($settings['top_services_ids'])) $settings['top_services_ids'] = '';
        $settings['brand_primary_color'] = normalizeBrandColor($scoped['brand_primary_color'] ?? '#2481cc', '#2481cc');
        $settings['brand_secondary_color'] = normalizeBrandColor($scoped['brand_secondary_color'] ?? '#5b8def', '#5b8def');
        $settings['customization'] = normalizePrimoraCustomization($scoped['app_customization'] ?? null);
        unset($settings['app_customization']);
        $settings['reseller_id'] = $identity['reseller_id'];
        $settings['reseller_name'] = $identity['reseller_name'];
        $settings['theme'] = primoraCustomizationSummary(
            $settings['customization'],
            $settings['brand_primary_color'],
            $settings['brand_secondary_color']
        );
        $settings['customization_summary'] = $settings['theme'];
        $lowBalance = primoraLowBalanceConfig($pdo);
        $settings['low_balance_alert_enabled'] = $lowBalance['enabled'] ? '1' : '0';
        $settings['low_balance_alert_threshold'] = (string)$lowBalance['threshold'];
        $settings['low_balance_alert_telegram_id'] = $lowBalance['telegram_id'];
        $settings['low_balance_alert_bot_configured'] = $lowBalance['bot_configured'];

        echo json_encode($settings);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to fetch settings']);
        exit;
    }
}

if ($route === '/admin/settings' && $method === 'POST') {
    try {
        // Scope is decided by the server (RESELLER_ID) only. A reseller_id
        // in the query/body is ignored for writes, and raw scoped keys
        // (app_customization:other, ...) are refused outright, so this
        // admin can never overwrite another reseller or the legacy keys.
        $identity = primoraResellerIdentity();
        $key = $requestData['key'] ?? $requestData['setting_key'] ?? null;
        $val = $requestData['value'] ?? $requestData['setting_value'] ?? '';
        if (primoraIsRawScopedSettingKey($key)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Scoped customization keys are managed by the server reseller scope',
                'reseller_id' => $identity['reseller_id'], 'reseller_name' => $identity['reseller_name']]);
            exit;
        }
        if ($key === 'admin_password') {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Use Settings, Change Admin Password, with your current password.']);
            exit;
        }
        if ($key === 'brand_primary_color' || $key === 'brand_secondary_color') {
            $color = strtolower(trim((string)$val));
            if (!preg_match('/^#[0-9a-f]{6}$/', $color)) {
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => 'Brand color must be a hex color like #2481cc',
                    'reseller_id' => $identity['reseller_id'], 'reseller_name' => $identity['reseller_name']]);
                exit;
            }
            $scopedKey = primoraScopedSettingKey($key, $identity['reseller_id']);
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$scopedKey, $color, $color]);
            echo json_encode(['success' => true, $key => $color,
                'reseller_id' => $identity['reseller_id'], 'reseller_name' => $identity['reseller_name']]);
            exit;
        }
        if ($key === 'app_customization') {
            $customization = normalizePrimoraCustomization(is_array($val) ? $val : (string)$val);
            $json = json_encode($customization);
            $scopedKey = primoraScopedSettingKey('app_customization', $identity['reseller_id']);
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$scopedKey, $json, $json]);
            // No marquee_text sync: that key is global, and the customer
            // app already prefers customization.news.text over it, so
            // syncing would leak one reseller's news to every other.
            echo json_encode(['success' => true, 'customization' => $customization,
                'reseller_id' => $identity['reseller_id'], 'reseller_name' => $identity['reseller_name']]);
            exit;
        }
        if (in_array($key, primoraLowBalanceKeys(), true)) {
            if ($key === 'low_balance_alert_threshold') {
                if (!is_numeric($val) || (float)$val < 0 || (float)$val > 1000000) {
                    http_response_code(422);
                    echo json_encode(['success' => false, 'error' => 'Alert minimum must be between 0 and 1000000 ETB']);
                    exit;
                }
                $val = (string)(float)$val;
            } elseif ($key === 'low_balance_alert_enabled') {
                $val = in_array(strtolower(trim((string)$val)), ['1', 'true', 'yes', 'on'], true) ? '1' : '0';
            } else {
                $val = trim((string)$val);
                if ($val !== '' && !preg_match('/^-?\d{5,20}$/', $val)) {
                    http_response_code(422);
                    echo json_encode(['success' => false, 'error' => 'Telegram ID must be numbers only, for example 779060335']);
                    exit;
                }
            }
            primoraLowBalanceWriteSetting($pdo, $key, $val);
            // If balance is already below the minimum, alert now (deduped).
            $balanceNow = fetchPrimaryResellerBalance($pdo, false);
            primoraLowBalanceCheck($pdo, $balanceNow, $balanceNow, 'alert_settings_saved');
            echo json_encode(['success' => true, $key => $val,
                'reseller_id' => $identity['reseller_id'], 'reseller_name' => $identity['reseller_name']]);
            exit;
        }
        if ($key === 'min_rate_multiplier') {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Minimum multiplier is controlled by the main admin']);
            exit;
        }
        // Percent-first: reseller sets profit_percent (0..1000). Store it and
        // derive legacy rate_multiplier = base 220 * (1 + percent/100).
        if ($key === 'profit_percent' || $key === 'admin_margin_percent' || $key === 'profit_margin_percent') {
            if (!is_numeric($val) || (float)$val < 0 || (float)$val > 1000) {
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => 'Profit percent must be between 0 and 1000']);
                exit;
            }
            $minStmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'min_rate_multiplier' LIMIT 1");
            $minRow = $minStmt->fetch(PDO::FETCH_ASSOC);
            $minMultiplier = $minRow && is_numeric($minRow['setting_value']) && (float)$minRow['setting_value'] > 0 ? (float)$minRow['setting_value'] : 220.0;
            $profitPercent = (float)$val;
            $sellMultiplier = primoraSellMultiplierFromProfitPercent($minMultiplier, $profitPercent);
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute(['profit_percent', (string)$profitPercent, (string)$profitPercent]);
            $stmt->execute(['rate_multiplier', (string)$sellMultiplier, (string)$sellMultiplier]);
            echo json_encode(['success' => true, 'profit_percent' => $profitPercent, 'base_cost_multiplier' => $minMultiplier, 'sell_multiplier' => $sellMultiplier, 'rate_multiplier' => $sellMultiplier,
                'reseller_id' => $identity['reseller_id'], 'reseller_name' => $identity['reseller_name']]);
            exit;
        }
        if ($key === 'rate_multiplier') {
            $minStmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'min_rate_multiplier' LIMIT 1");
            $minRow = $minStmt->fetch(PDO::FETCH_ASSOC);
            $minMultiplier = $minRow && is_numeric($minRow['setting_value']) ? (float)$minRow['setting_value'] : 220.0;
            if (!is_numeric($val) || (float)$val < $minMultiplier) {
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => 'Rate multiplier cannot be below the minimum ' . rtrim(rtrim(number_format($minMultiplier, 2, '.', ''), '0'), '.')]);
                exit;
            }
            $profitPercent = ((float)$val / $minMultiplier - 1) * 100;
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute(['profit_percent', (string)$profitPercent, (string)$profitPercent]);
        }
        if ($key) {
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$key, (string)$val, (string)$val]);
            if ($key === 'discount_percent') {
                // Manual discount: survives holiday deactivation, unlike a
                // holiday discount which clears with the holiday.
                $stmt->execute(['discount_source', 'manual', 'manual']);
            }
        }
        $pricing = [];
        if (in_array($key, ['discount_percent', 'profit_percent', 'rate_multiplier'], true)) {
            $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('profit_percent','rate_multiplier','min_rate_multiplier','discount_percent','discount_source')");
            $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            $mult = resolvePrimoraMultipliers($rows['rate_multiplier'] ?? null, $rows['min_rate_multiplier'] ?? null);
            $profit = isset($rows['profit_percent']) && is_numeric($rows['profit_percent']) ? (float)$rows['profit_percent'] : $mult['profit_percent'];
            $manualDiscount = isset($rows['discount_percent']) && is_numeric($rows['discount_percent']) ? (float)$rows['discount_percent'] : 0.0;
            $requestedDiscount = function_exists('primoraHbEffectiveDiscount') ? primoraHbEffectiveDiscount($pdo, $manualDiscount, $identity['reseller_id']) : $manualDiscount;
            $pricing = [
                'profit_percent' => $profit,
                'manual_discount_percent' => $manualDiscount,
                'discount_percent' => $requestedDiscount,
                'effective_discount_percent' => primoraEffectiveCustomerDiscountPercent($profit, $requestedDiscount),
                'max_discount_percent' => primoraMaxCustomerDiscountPercent($profit),
                'discount_capped' => primoraEffectiveCustomerDiscountPercent($profit, $requestedDiscount) < $requestedDiscount - 0.000000001,
                'discount_source' => $rows['discount_source'] ?? 'manual',
            ];
        }
        echo json_encode(array_merge(['success' => true], $pricing, [
            'reseller_id' => $identity['reseller_id'], 'reseller_name' => $identity['reseller_name']]));
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to update setting']);
        exit;
    }
}

// ─── Low balance alert test (admin-auth: below verifyAdminAuth) ──────
if ($route === '/admin/reseller/low-balance-alert/test' && $method === 'POST') {
    $config = primoraLowBalanceConfig($pdo);
    $balanceNow = fetchPrimaryResellerBalance($pdo, false);
    $result = primoraLowBalanceSend($pdo, $balanceNow, $config['threshold'], true);
    if (empty($result['ok'])) {
        http_response_code(($result['error_code'] ?? '') === 'bot_token_missing' ? 503 : 422);
        echo json_encode(['success' => false, 'error' => $result['error'] ?? 'Telegram send failed',
            'error_code' => $result['error_code'] ?? 'telegram_error']);
        exit;
    }
    echo json_encode(['success' => true, 'message' => 'Test alert sent to your Telegram']);
    exit;
}

// ─── Change Password ──────────────────────────────────────────────────
if ($route === '/admin/change-password' && $method === 'POST') {
    // Admin auth already checked above (verifyAdminAuth). Current
    // password is checked again here. Only a hash is saved.
    try {
        $currentPass = (string)($requestData['currentPassword'] ?? '');
        $newPass = (string)($requestData['newPassword'] ?? '');
        $confirmPass = (string)($requestData['confirmPassword'] ?? '');
        if ($currentPass === '' || $newPass === '' || $confirmPass === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Enter current password, new password, and confirm new password.']);
            exit;
        }
        if (!verifyAdminPasswordValue($pdo, $currentPass)) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Current password is wrong. Password was not changed.']);
            exit;
        }
        if (strlen($newPass) < 8) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'New password must be at least 8 characters.']);
            exit;
        }
        if (!hash_equals($newPass, $confirmPass)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'New password and confirm password do not match.']);
            exit;
        }
        if (hash_equals($newPass, $currentPass)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'New password must be different from current password.']);
            exit;
        }
        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('admin_password', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$hash, $hash]);
        echo json_encode(['success' => true, 'message' => 'Admin password changed. Use the new password next time you log in.']);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to change password. Password was not changed.']);
        exit;
    }
}

// ─── Reseller Management ──────────────────────────────────────────────
if ($route === '/admin/reseller/status' && $method === 'GET') {
    try {
        $primaryResellerKey = getPrimaryResellerBalanceKey();
        $resellerBalance = fetchPrimaryResellerBalance($pdo, false);
        $resellerBalance = (float)number_format($resellerBalance, 2, '.', '');

        $stmt = $pdo->query(
            "SELECT setting_key, setting_value
               FROM settings
              WHERE setting_key IN (
                  'total_deposit',
                  'min_rate_multiplier',
                  'rate_multiplier',
                  'profit_percent',
                  'discount_percent',
                  'discount_source'
              )"
        );

        $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

        $mult = resolvePrimoraMultipliers($rows['rate_multiplier'] ?? null, $rows['min_rate_multiplier'] ?? null);
        $profitPercent = isset($rows['profit_percent']) && is_numeric($rows['profit_percent']) ? (float)$rows['profit_percent'] : $mult['profit_percent'];
        $manualDiscount = isset($rows['discount_percent']) && is_numeric($rows['discount_percent']) ? (float)$rows['discount_percent'] : 0.0;
        $requestedDiscount = function_exists('primoraHbEffectiveDiscount')
            ? primoraHbEffectiveDiscount($pdo, $manualDiscount, primoraHbResellerId())
            : $manualDiscount;
        echo json_encode([
            'success' => true,
            'reseller_balance' => $resellerBalance,
            'reseller_balance_primore' => $resellerBalance,
            'primary_reseller_balance_key' => $primaryResellerKey,
            'total_deposit' => (float)($rows['total_deposit'] ?? 0),
            'min_rate_multiplier' => $mult['min_rate_multiplier'],
            'base_cost_multiplier' => $mult['base_cost_multiplier'],
            'rate_multiplier' => $mult['rate_multiplier'],
            'sell_multiplier' => $mult['sell_multiplier'],
            'profit_percent' => $profitPercent,
            'admin_margin_percent' => $profitPercent,
            'profit_label' => 'Profit %',
            'manual_discount_percent' => $manualDiscount,
            'discount_percent' => $requestedDiscount,
            'effective_discount_percent' => primoraEffectiveCustomerDiscountPercent($profitPercent, $requestedDiscount),
            'max_discount_percent' => primoraMaxCustomerDiscountPercent($profitPercent),
            'discount_capped' => primoraEffectiveCustomerDiscountPercent($profitPercent, $requestedDiscount) < $requestedDiscount - 0.000000001,
            'discount_source' => $requestedDiscount !== $manualDiscount ? 'holiday' : ($rows['discount_source'] ?? 'manual'),
            'discount_label' => 'Discount % off customer price'
        ]);

        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Failed to load reseller status'
        ]);
        exit;
    }
}

if ($route === '/admin/reseller/add-balance' && $method === 'POST') {
    try {
        $amount = (float)($requestData['amount'] ?? 0);

        if ($amount <= 0) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'error' => 'Amount must be greater than zero'
            ]);
            exit;
        }

        $newBalance = adjustPrimaryResellerBalance($pdo, $amount, 'admin_add_balance');

        echo json_encode([
            'success' => true,
            'new_balance' => (float)number_format($newBalance, 2, '.', ''),
            'reseller_balance' => (float)number_format($newBalance, 2, '.', ''),
            'reseller_balance_primore' => (float)number_format($newBalance, 2, '.', ''),
            'primary_reseller_balance_key' => getPrimaryResellerBalanceKey()
        ]);

        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Failed to add reseller balance'
        ]);
        exit;
    }
}

if ($route === '/admin/reseller/adjust-balance' && $method === 'POST') {
    try {
        $delta = (float)($requestData['delta'] ?? $requestData['amount'] ?? 0);
        $reason = trim((string)($requestData['reason'] ?? 'admin_adjust_balance'));

        if ($reason === '') {
            $reason = 'admin_adjust_balance';
        }

        if ($delta == 0.0) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'error' => 'Delta must not be zero'
            ]);
            exit;
        }

        $newBalance = adjustPrimaryResellerBalance($pdo, $delta, $reason);

        echo json_encode([
            'success' => true,
            'new_balance' => (float)number_format($newBalance, 2, '.', ''),
            'reseller_balance' => (float)number_format($newBalance, 2, '.', ''),
            'reseller_balance_primore' => (float)number_format($newBalance, 2, '.', ''),
            'primary_reseller_balance_key' => getPrimaryResellerBalanceKey()
        ]);

        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Failed to adjust reseller balance'
        ]);
        exit;
    }
}

if ($route === '/admin/reseller/withdraw-deposit' && $method === 'POST') {
    header('Content-Type: application/json');

    $amount = isset($requestData['amount']) ? (float)$requestData['amount'] : 0.0;
    $bankName = isset($requestData['bank_name']) ? trim((string)$requestData['bank_name']) : '';
    $accountNumber = isset($requestData['account_number']) ? trim((string)$requestData['account_number']) : '';
    $accountName = isset($requestData['account_name']) && trim((string)$requestData['account_name']) !== ''
        ? trim((string)$requestData['account_name'])
        : 'Admin';

    if ($amount <= 0 || $bankName === '' || $accountNumber === '') {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'amount, bank_name, and account_number are required'
        ]);
        exit;
    }

    $bankName = normalizeWithdrawalMethod($bankName);
    if ($bankName === null) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'error' => 'Withdrawal method must be Telebirr, CBE Birr, or M-Pesa'
        ]);
        exit;
    }

    $env = function (string $key, string $default = ''): string {
        $value = getenv($key);

        if ($value === false) {
            $value = $_ENV[$key] ?? $_SERVER[$key] ?? $default;
        }

        return (string)$value;
    };

    $httpJson = function (string $method, string $url, array $headers, string $body, int $timeout = 10): array {
        if (!function_exists('curl_init')) {
            return [
                'code' => 0,
                'body' => '',
                'error' => 'cURL is not available'
            ];
        }

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);

        if ($method === 'POST' && $body !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $responseBody = curl_exec($ch);
        $statusCode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);

        curl_close($ch);

        return [
            'code' => $statusCode,
            'body' => $responseBody === false ? '' : (string)$responseBody,
            'error' => $error
        ];
    };

    try {
        $pdo->exec("INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('total_deposit', '0')");

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'total_deposit' FOR UPDATE");
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $totalDeposit = $row && isset($row['setting_value']) ? (float)$row['setting_value'] : 0.0;

        if ($totalDeposit < $amount) {
            $pdo->rollBack();

            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => "Withdrawal amount ({$amount} ETB) exceeds available Total Deposit balance (" . number_format($totalDeposit, 2) . " ETB)"
            ]);
            exit;
        }

        $newTotal = max(0.0, $totalDeposit - $amount);

        $stmt = $pdo->prepare("UPDATE settings SET setting_value = :new_total WHERE setting_key = 'total_deposit'");
        $stmt->execute([
            'new_total' => number_format($newTotal, 2, '.', '')
        ]);

        $stmt = $pdo->prepare("INSERT INTO admin_withdrawals (amount, bank_name, account_number, account_name, status) VALUES (:amount, :bank_name, :account_number, :account_name, 'pending')");
        $stmt->execute([
            'amount' => $amount,
            'bank_name' => $bankName,
            'account_number' => $accountNumber,
            'account_name' => $accountName
        ]);

        $localId = (int)$pdo->lastInsertId();

        $pdo->commit();
    } catch (Exception $txErr) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Failed to process withdrawal: ' . $txErr->getMessage()
        ]);
        exit;
    }

    $joadminRequestId = null;

    try {
        $joadminUrl = rtrim($env('JOADMIN_SERVER_URL', 'https://padmin121-1.onrender.com'), '/');
        $joadminApiKey = $env('JOADMIN_API_KEY', '');
        $resellerId = $env('RESELLER_ID', 'primore');
        $siteUrl = $env('SITE_URL', 'https://promre-back-neh2.onrender.com');
        $baseUrl = strpos($siteUrl, 'http') === 0 ? $siteUrl : "https://{$siteUrl}";
        $callbackUrl = "{$baseUrl}/api/admin/reseller/withdrawal/callback";

        if ($joadminApiKey !== '') {
            $payload = json_encode([
                'reseller_id' => $resellerId,
                'local_id' => $localId,
                'amount' => $amount,
                'bank_name' => $bankName,
                'account_number' => $accountNumber,
                'account_name' => $accountName,
                'callback_url' => $callbackUrl
            ]);

            $fwRes = $httpJson(
                'POST',
                "{$joadminUrl}/api/admin/reseller/withdrawal-request",
                [
                    'x-api-key: ' . $joadminApiKey,
                    'Content-Type: application/json'
                ],
                $payload,
                10
            );

            if ($fwRes['code'] === 200) {
                $fwData = json_decode($fwRes['body'], true);

                if (is_array($fwData) && isset($fwData['request_id'])) {
                    $joadminRequestId = (int)$fwData['request_id'];

                    $stmt = $pdo->prepare("UPDATE admin_withdrawals SET joadmin_request_id = :joadmin_request_id WHERE id = :id");
                    $stmt->execute([
                        'joadmin_request_id' => $joadminRequestId,
                        'id' => $localId
                    ]);
                }
            }
        }
    } catch (Exception $forwardErr) {
    }

    try {
        $withdrawBotToken = $env('WITHDRAWAL_BOT_TOKEN', '');

        if ($withdrawBotToken !== '') {
            $adminChatIds = [5928771903, 779060335, 460529558];
            $currentTime = date('Y-m-d H:i:s');

            $msg = "💸 <b>New Reseller Withdrawal Request</b>\n"
                . "👤 Reseller: <b>" . htmlspecialchars($accountName, ENT_QUOTES, 'UTF-8') . "</b>\n"
                . "💵 Amount: <b>" . number_format($amount, 2, '.', '') . " ETB</b>\n"
                . "🏦 Bank: <b>" . htmlspecialchars($bankName, ENT_QUOTES, 'UTF-8') . "</b>\n"
                . "🔢 Account Number: <code>" . htmlspecialchars($accountNumber, ENT_QUOTES, 'UTF-8') . "</code>\n"
                . "🆔 Local Request ID: <code>#" . $localId . "</code>\n"
                . "🕒 Time: " . $currentTime;

            foreach ($adminChatIds as $chatId) {
                $httpJson(
                    'POST',
                    "https://api.telegram.org/bot{$withdrawBotToken}/sendMessage",
                    [
                        'Content-Type: application/json'
                    ],
                    json_encode([
                        'chat_id' => $chatId,
                        'text' => $msg,
                        'parse_mode' => 'HTML'
                    ]),
                    5
                );
            }
        }
    } catch (Exception $tgErr) {
    }

    echo json_encode([
        'success' => true,
        'new_total_deposit' => (float)$newTotal,
        'local_id' => $localId,
        'joadmin_request_id' => $joadminRequestId,
        'status' => 'pending',
        'message' => 'Withdrawal request submitted. Awaiting joadmin confirmation.'
    ]);

    exit;
}

// Ensure reseller_deposits table exists (Auto-migration safety net)
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS reseller_deposits (
            id INT AUTO_INCREMENT PRIMARY KEY,
            amount DECIMAL(10, 2) NOT NULL,
            tx_ref VARCHAR(255) NOT NULL UNIQUE,
            status VARCHAR(50) DEFAULT 'pending',
            chapa_tx_ref VARCHAR(255) DEFAULT NULL,
            chapa_response TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            completed_at DATETIME DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Exception $e) {
    // Log error but do not block execution if table already exists
}

// ─── ROUTE: /admin/reseller/deposit/test-init (GET) ──────────────────
if ($route === '/admin/reseller/deposit/test-init' && $method === 'GET') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'message' => "Reseller deposit router is fully active!"]);
    exit;
}

// ─── ROUTE: /admin/reseller/deposit/init (POST) ──────────────────────
if ($route === '/admin/reseller/deposit/init' && $method === 'POST') {
    header('Content-Type: application/json');
    $rawAmount = isset($requestData['amount']) ? $requestData['amount'] : 0;
    $amount = (float)$rawAmount;

    $envGetter = function (string $key, string $default = ''): string {
        $val = getenv($key);
        if ($val === false) {
            $val = $_ENV[$key] ?? $_SERVER[$key] ?? $default;
        }
        return (string)$val;
    };

    $minDep = (int)$envGetter('MIN_DEPOSIT', '10');
    $maxDep = (int)$envGetter('MAX_DEPOSIT', '100000');

    if ($amount < $minDep) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => "Minimum deposit is {$minDep} ETB"]);
        exit;
    }
    if ($amount > $maxDep) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => "Maximum deposit is " . number_format($maxDep) . " ETB"]);
        exit;
    }

    $txRef = "RADM-" . time() . "-" . bin2hex(random_bytes(4));

    try {
        $stmt = $pdo->prepare("INSERT INTO reseller_deposits (amount, tx_ref, status) VALUES (:amount, :tx_ref, 'pending')");
        $stmt->execute(['amount' => $amount, 'tx_ref' => $txRef]);

        $chapaSecretKey = $envGetter('CHAPA_SECRET_KEY', 'CHASECK-WGUq6JVPIxSmjVSWTebh5UOOcshNscEd');
        $chapaBaseUrl = rtrim($envGetter('CHAPA_BASE_URL', 'https://api.chapa.co/v1'), '/');
        $siteUrl = $envGetter('SITE_URL', 'https://promre-back-neh2.onrender.com');
        $baseUrl = (strpos($siteUrl, 'http') === 0) ? $siteUrl : "https://{$siteUrl}";

        $chapaCallbackUrl = "{$baseUrl}/api/admin/reseller/deposit/callback";
        $chapaReturnUrl = isset($requestData['return_url']) ? $requestData['return_url'] : "{$baseUrl}/api/admin/reseller/deposit/callback?tx_ref={$txRef}";

        $payload = [
            'amount'        => $amount,
            'currency'      => 'ETB',
            'email'         => 'admin@primore.com',
            'first_name'    => 'Admin',
            'last_name'     => 'Reseller',
            'tx_ref'        => $txRef,
            'callback_url'  => $chapaCallbackUrl,
            'return_url'    => $chapaReturnUrl,
            'customization' => [
                'title'       => 'Primore Topup',
                'description' => 'Admin balance deposit'
            ]
        ];

        $res = function_exists('curlRequest')
            ? curlRequest('POST', "{$chapaBaseUrl}/transaction/initialize", [
                "Authorization: Bearer {$chapaSecretKey}",
                "Content-Type: application/json"
            ], json_encode($payload), 20)
            : ['code' => 0, 'body' => ''];

        $chapaData = json_decode($res['body'], true);
        $success = $res['code'] === 200 && isset($chapaData['status']) && $chapaData['status'] === 'success';

        if ($success && isset($chapaData['data']['checkout_url'])) {
            $checkoutUrl = $chapaData['data']['checkout_url'];
            $stmt = $pdo->prepare("UPDATE reseller_deposits SET status = 'initiated' WHERE tx_ref = :tx_ref");
            $stmt->execute(['tx_ref' => $txRef]);
            echo json_encode([
                'success'      => true,
                'checkout_url' => $checkoutUrl,
                'tx_ref'       => $txRef
            ]);
        } else {
            $stmt = $pdo->prepare("DELETE FROM reseller_deposits WHERE tx_ref = :tx_ref");
            $stmt->execute(['tx_ref' => $txRef]);
            http_response_code(400);
            $errMsg = 'Failed to initialize Chapa payment';
            if (isset($chapaData['message'])) {
                $errMsg = is_array($chapaData['message']) ? json_encode($chapaData['message']) : (string)$chapaData['message'];
            }
            if (empty($errMsg) && isset($chapaData['error'])) {
                $errMsg = is_array($chapaData['error']) ? json_encode($chapaData['error']) : (string)$chapaData['error'];
            }
            echo json_encode([
                'success' => false,
                'error' => "Chapa Error: {$errMsg}",
                'debug' => isset($res['body']) ? $res['body'] : ''
            ]);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'System error: ' . $e->getMessage()]);
    }
    exit;
}

// ─── ROUTE: /admin/reseller/deposit/verify (POST / GET, admin auth) ───
// Same idempotent crediting as the public Chapa callback.
if ($route === '/admin/reseller/deposit/verify' && ($method === 'POST' || $method === 'GET')) {
    header('Content-Type: application/json');
    [$code, $payload] = processResellerChapaDeposit($pdo, $requestData);
    http_response_code($code);
    echo json_encode($payload);
    exit;
}

if ($route === '/admin/reseller/deposit/history' && $method === 'GET') {
    try {
        $stmt = $pdo->query("SELECT * FROM reseller_deposits ORDER BY id DESC LIMIT 50");
        $deposits = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($deposits as &$d) {
            $d['id'] = (int)$d['id'];
            $d['amount'] = (float)$d['amount'];
        }
        echo json_encode(['success' => true, 'deposits' => $deposits]);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to load deposit history']);
        exit;
    }
}

if ($route === '/admin/reseller/withdrawal-history' && $method === 'GET') {
    try {
        $stmt = $pdo->query("SELECT * FROM admin_withdrawals ORDER BY id DESC LIMIT 50");
        $withdrawals = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($withdrawals as &$w) {
            $w['id'] = (int)$w['id'];
            $w['amount'] = (float)$w['amount'];
        }
        echo json_encode(['success' => true, 'withdrawals' => $withdrawals]);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to load withdrawal history']);
        exit;
    }
}

// Broadcasts: handled in routes/holiday_broadcast_admin.php (above).

// ─── Users List & Controls ─────────────────────────────────────────────
if ($route === '/admin/users' && $method === 'GET') {
    try {
        $page = (int)($requestData['page'] ?? 1);
        $limit = (int)($requestData['limit'] ?? 20);
        $offset = ($page - 1) * $limit;
        $search = trim($requestData['search'] ?? '');
        $sortBy = $requestData['sortBy'] ?? 'last_login';
        $sortOrder = strtoupper($requestData['sortOrder'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

        $where = "WHERE 1=1";
        $params = [];
        if ($search !== '') {
            $where .= " AND (tg_id LIKE ? OR username LIKE ? OR first_name LIKE ? OR last_name LIKE ?)";
            $s = "%{$search}%";
            $params = [$s, $s, $s, $s];
        }

        $orderSql = "ORDER BY last_login DESC";
        if ($sortBy === 'big_balance') $orderSql = "ORDER BY balance $sortOrder";
        elseif ($sortBy === 'recent_registration') $orderSql = "ORDER BY tg_id $sortOrder";

        $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM auth $where");
        $countStmt->execute($params);
        $total = (int)($countStmt->fetch()['total'] ?? 0);

        $stmt = $pdo->prepare("SELECT * FROM auth $where $orderSql LIMIT $limit OFFSET $offset");
        $stmt->execute($params);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($users as &$u) {
            $u['balance'] = (float)$u['balance'];
        }

        echo json_encode(['users' => $users, 'total' => $total]);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to load users']);
        exit;
    }
}

if ($route === '/admin/users/balance' && $method === 'POST') {
    try {
        $tgId = $requestData['tg_id'] ?? null;
        $amount = (float)($requestData['amount'] ?? 0);
        if (!$tgId) {
            http_response_code(400);
            echo json_encode(['error' => 'tg_id is required']);
            exit;
        }

        $stmt = $pdo->prepare("UPDATE auth SET balance = balance + ? WHERE tg_id = ?");
        $stmt->execute([$amount, $tgId]);

        $bStmt = $pdo->prepare("SELECT balance FROM auth WHERE tg_id = ?");
        $bStmt->execute([$tgId]);
        $newBal = (float)($bStmt->fetch()['balance'] ?? 0);

        echo json_encode(['success' => true, 'newBalance' => $newBal]);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to update balance']);
        exit;
    }
}

// ─── Orders List ──────────────────────────────────────────────────────
if ($route === '/admin/orders' && $method === 'GET') {
    try {
        $page = (int)($requestData['page'] ?? 1);
        $limit = (int)($requestData['limit'] ?? 20);
        $offset = ($page - 1) * $limit;
        $search = trim($requestData['search'] ?? '');
        $status = trim($requestData['status'] ?? '');

        $where = "WHERE 1=1";
        $params = [];
        if ($search !== '') {
            $where .= " AND (o.id LIKE ? OR o.user_id LIKE ? OR o.link LIKE ?)";
            $s = "%{$search}%";
            $params[] = $s; $params[] = $s; $params[] = $s;
        }
        if ($status !== '') {
            $where .= " AND o.status = ?";
            $params[] = $status;
        }

        $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM orders o $where");
        $countStmt->execute($params);
        $total = (int)($countStmt->fetch()['total'] ?? 0);

        $stmt = $pdo->prepare("
            SELECT o.*, a.username, a.first_name 
            FROM orders o 
            LEFT JOIN auth a ON o.user_id = a.tg_id 
            $where ORDER BY o.created_at DESC LIMIT $limit OFFSET $offset
        ");
        $stmt->execute($params);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($orders as &$o) {
            $o['id'] = (int)$o['id'];
            $o['quantity'] = (int)$o['quantity'];
            $o['charge'] = (float)($o['charge'] ?? 0);
            $o['cost'] = (float)($o['cost'] ?? $o['charge'] ?? 0);
            $o['target_link'] = $o['target_link'] ?? $o['link'] ?? '';
            $o['provider_order_id'] = $o['api_order_id'] ?? '';
        }

        echo json_encode(['orders' => $orders, 'total' => $total]);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to load orders']);
        exit;
    }
}

// ─── Deposits List & Manual Approval ──────────────────────────────────
if ($route === '/admin/deposits' && $method === 'GET') {
    try {
        $page = (int)($requestData['page'] ?? 1);
        $limit = (int)($requestData['limit'] ?? 20);
        $offset = ($page - 1) * $limit;
        $search = trim($requestData['search'] ?? '');
        $status = trim($requestData['status'] ?? '');

        $where = "WHERE 1=1";
        $params = [];
        if ($search !== '') {
            $where .= " AND (d.tx_ref LIKE ? OR d.user_id LIKE ?)";
            $s = "%{$search}%";
            $params[] = $s; $params[] = $s;
        }
        if ($status !== '') {
            $where .= " AND d.status = ?";
            $params[] = $status;
        }

        $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM deposits d $where");
        $countStmt->execute($params);
        $total = (int)($countStmt->fetch()['total'] ?? 0);

        $stmt = $pdo->prepare("
            SELECT d.*, a.username, a.first_name 
            FROM deposits d 
            LEFT JOIN auth a ON d.user_id = a.tg_id 
            $where ORDER BY d.created_at DESC LIMIT $limit OFFSET $offset
        ");
        $stmt->execute($params);
        $deposits = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($deposits as &$d) {
            $d['id'] = (int)$d['id'];
            $d['amount'] = (float)$d['amount'];
        }

        echo json_encode(['deposits' => $deposits, 'total' => $total]);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to load deposits']);
        exit;
    }
}

if ($route === '/admin/deposits/status' && $method === 'POST') {
    try {
        $depId = (int)($requestData['deposit_id'] ?? 0);
        $newStat = $requestData['status'] ?? 'completed';
        $updateBal = !empty($requestData['update_balance']);

        $stmt = $pdo->prepare("SELECT * FROM deposits WHERE id = ?");
        $stmt->execute([$depId]);
        $dep = $stmt->fetch();
        if (!$dep) {
            http_response_code(404);
            echo json_encode(['error' => 'Deposit not found']);
            exit;
        }

        $oldStat = $dep['status'];
        $uStmt = $pdo->prepare("UPDATE deposits SET status = ?, completed_at = NOW() WHERE id = ?");
        $uStmt->execute([$newStat, $depId]);

        $newBal = null;
        if ($updateBal && ($newStat === 'completed' || $newStat === 'success') && $oldStat !== 'completed' && $oldStat !== 'success') {
            $bStmt = $pdo->prepare("UPDATE auth SET balance = balance + ? WHERE tg_id = ?");
            $bStmt->execute([(float)$dep['amount'], $dep['user_id']]);

            $nbStmt = $pdo->prepare("SELECT balance FROM auth WHERE tg_id = ?");
            $nbStmt->execute([$dep['user_id']]);
            $newBal = (float)($nbStmt->fetch()['balance'] ?? 0);
        }

        echo json_encode(['success' => true, 'old_status' => $oldStat, 'new_status' => $newStat, 'new_balance' => $newBal]);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to update deposit status']);
        exit;
    }
}

// ─── Service Custom Pricing & Activity ───────────────────────────────
if ($route === '/admin/services/custom' && $method === 'GET') {
    try {
        $stmt = $pdo->query("SELECT * FROM service_custom");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['service_id'] = (int)$r['service_id'];
            $r['is_enabled'] = (bool)$r['is_enabled'];
            $r['custom_rate'] = $r['custom_rate'] !== null ? (float)$r['custom_rate'] : null;
            $r['profit_margin'] = (float)($r['profit_margin'] ?? 0);
        }
        echo json_encode($rows);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to load custom pricing']);
        exit;
    }
}

if ($route === '/admin/services/custom' && $method === 'POST') {
    try {
        $sId = (int)($requestData['service_id'] ?? 0);
        $cRate = isset($requestData['custom_rate']) && $requestData['custom_rate'] !== null ? (float)$requestData['custom_rate'] : null;
        $margin = isset($requestData['profit_margin']) ? (float)$requestData['profit_margin'] : 0;
        $enabled = isset($requestData['is_enabled']) ? ($requestData['is_enabled'] ? 1 : 0) : 1;

        $stmt = $pdo->prepare("INSERT INTO service_custom (service_id, custom_rate, profit_margin, is_enabled) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE custom_rate = ?, profit_margin = ?, is_enabled = ?");
        $stmt->execute([$sId, $cRate, $margin, $enabled, $cRate, $margin, $enabled]);

        echo json_encode(['success' => true]);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to save custom service settings']);
        exit;
    }
}

if ($route === '/admin/services/activity' && $method === 'GET') {
    try {
        $stmt = $pdo->query("SELECT *, created_at as updated_at FROM service_custom ORDER BY id DESC LIMIT 50");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['service_id'] = (int)$r['service_id'];
            $r['is_enabled'] = (bool)$r['is_enabled'];
            $r['custom_rate'] = $r['custom_rate'] !== null ? (float)$r['custom_rate'] : null;
            $r['profit_margin'] = (float)($r['profit_margin'] ?? 0);
        }
        echo json_encode($rows);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to load service activity']);
        exit;
    }
}

if ($route === '/admin/services/disabled' && $method === 'GET') {
    try {
        $stmt = $pdo->query("SELECT * FROM service_custom WHERE is_enabled = 0");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['service_id'] = (int)$r['service_id'];
            $r['is_enabled'] = false;
        }
        echo json_encode($rows);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to load disabled services']);
        exit;
    }
}

// ─── Withdrawals (User Requests) ──────────────────────────────────────
if ($route === '/admin/withdrawals' && $method === 'GET') {
    try {
        $stmt = $pdo->query("
            SELECT w.*, a.username, a.first_name, a.last_name 
            FROM withdrawals w 
            LEFT JOIN auth a ON w.user_id = a.tg_id 
            ORDER BY w.created_at DESC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id']; $r['amount'] = (float)$r['amount'];
            $r['method'] = $r['bank_name'] ?? null;
            $r['account_name'] = $r['full_name'] ?? null;
            $r['customer_name'] = trim(($r['first_name'] ?? '').' '.($r['last_name'] ?? '')) ?: ($r['full_name'] ?? null);
            $r['date'] = $r['created_at'] ?? null;
        }
        echo json_encode(['success' => true, 'withdrawals' => $rows]);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to load withdrawals']);
        exit;
    }
}

if (($route === '/admin/withdrawals/approve' || $route === '/admin/withdrawals/decline') && $method === 'POST') {
    // Manual payout: admin sends Telebirr/CBE Birr/M-Pesa outside the panel,
    // then marks done here. Pending-only guard prevents double processing;
    // decline refunds referral balance exactly once in the same transaction.
    try {
        $wId = (int)($requestData['id'] ?? 0);
        if (!$wId) { http_response_code(422); echo json_encode(['success'=>false,'error'=>'Missing withdrawal ID']); exit; }
        $decline = ($route === '/admin/withdrawals/decline');
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT * FROM withdrawals WHERE id = ? FOR UPDATE');
        $stmt->execute([$wId]); $w = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$w) { $pdo->rollBack(); http_response_code(404); echo json_encode(['success'=>false,'error'=>'Withdrawal not found']); exit; }
        if ($w['status'] !== 'pending') { $pdo->rollBack(); echo json_encode(['success'=>true,'message'=>'Already processed','status'=>$w['status']]); exit; }
        $newStatus = $decline ? 'declined' : 'done';
        $stmt = $pdo->prepare('UPDATE withdrawals SET status = ? WHERE id = ? AND status = \'pending\'');
        $stmt->execute([$newStatus, $wId]);
        if ($stmt->rowCount() !== 1) { $pdo->rollBack(); echo json_encode(['success'=>true,'message'=>'Already processed']); exit; }
        if ($decline) {
            $stmt = $pdo->prepare('UPDATE auth SET referral_balance = referral_balance + ? WHERE tg_id = ?');
            $stmt->execute([(float)$w['amount'], $w['user_id']]);
        }
        $pdo->commit();
        echo json_encode(['success' => true, 'status' => $newStatus, 'id' => $wId]);
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[admin-withdrawals] '.$e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Failed to process withdrawal']);
        exit;
    }
}

// ─── Finance Stats ────────────────────────────────────────────────────
if ($route === '/admin/finance-stats' && $method === 'GET') {
    try {
        $revStmt = $pdo->query("SELECT COALESCE(SUM(amount), 0) as total FROM deposits WHERE status IN ('completed', 'success')");
        $totalRevenue = (float)($revStmt->fetch()['total'] ?? 0);

        $withStmt = $pdo->query("SELECT COALESCE(SUM(amount), 0) as total FROM withdrawals WHERE status = 'done'");
        $totalWithdrawn = (float)($withStmt->fetch()['total'] ?? 0);

        $pendStmt = $pdo->query("SELECT COALESCE(SUM(amount), 0) as total FROM withdrawals WHERE status = 'pending'");
        $pendingWithdrawn = (float)($pendStmt->fetch()['total'] ?? 0);

        echo json_encode([
            'success' => true,
            'totalRevenue' => $totalRevenue,
            'todayRevenue' => 0,
            'weeklyRevenue' => $totalRevenue,
            'monthlyRevenue' => $totalRevenue,
            'totalWithdrawn' => $totalWithdrawn,
            'todayWithdrawals' => 0,
            'weeklyWithdrawals' => $totalWithdrawn,
            'monthlyWithdrawals' => $totalWithdrawn,
            'withdrawableBalance' => $totalRevenue - $totalWithdrawn,
            'pendingWithdrawals' => $pendingWithdrawn,
            'totalWithdrawals' => $totalWithdrawn,
            'totalWithdrawalsCount' => 0,
            'totalPayingUsers' => 0,
            'providerCosts' => 0,
            'revenueGrowth' => 0
        ]);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to load finance stats']);
        exit;
    }
}

// Holidays: handled in routes/holiday_broadcast_admin.php (above).

// Fallback if route match within /admin not found
http_response_code(404);
echo json_encode(['error' => 'Admin endpoint not found', 'route' => $route]);
