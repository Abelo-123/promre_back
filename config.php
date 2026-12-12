<?php
require_once __DIR__ . '/helpers/reseller_balance_primary.php';
require_once __DIR__ . '/helpers/reseller_balance.php';

/**
 * Global Configuration & Database Connection Helper
 */

// Simple dotenv parser
function loadEnv($dir) {
    $paths = [
        $dir . '/.env',
        $dir . '/../.env',
        $dir . '/../server/.env'
    ];
    foreach ($paths as $path) {
        if (file_exists($path)) {
            $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                if (strpos(trim($line), '#') === 0) continue;
                list($name, $value) = explode('=', $line, 2);
                $name = trim($name);
                $value = trim($value);
                
                // Strip quotes if present
                if (preg_match('/^"(.*)"$/', $value, $matches)) {
                    $value = $matches[1];
                } elseif (preg_match('/^\'(.*)\'$/', $value, $matches)) {
                    $value = $matches[1];
                }
                
                if (!array_key_exists($name, $_SERVER) && !array_key_exists($name, $_ENV)) {
                    putenv("{$name}={$value}");
                    $_ENV[$name] = $value;
                    $_SERVER[$name] = $value;
                }
            }
            break; // Load first found .env
        }
    }
}

loadEnv(__DIR__);

// Helper to get environment variables reliably
function getEnvVar($key, $default = null) {
    if (getenv($key) !== false) return getenv($key);
    if (isset($_ENV[$key])) return $_ENV[$key];
    if (isset($_SERVER[$key])) return $_SERVER[$key];
    return $default;
}

// DB Credentials
$dbHost = 'localhost';
$dbPort = '3306';
$dbUser = 'paxyocom_newRender';
$dbPass = '_[xgm!h,PT0MUx,y';
$dbName = 'paxyocom_paxyov3';

// Override DB credentials from environment variables if specified
$dbHost = getEnvVar('DB_HOST', $dbHost);
$dbPort = getEnvVar('DB_PORT', $dbPort);
$dbUser = getEnvVar('DB_USER', $dbUser);
$dbPass = getEnvVar('DB_PASS', $dbPass);
$dbName = getEnvVar('DB_NAME', $dbName);

try {
    $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
    

} catch (PDOException $e) {
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database connection failed', 'details' => $e->getMessage()]);
    exit;
}

// Global configurations
$botTokens = [];
$rawTokens = getEnvVar('BOT_TOKENS');
if ($rawTokens) {
    $pairs = explode(',', $rawTokens);
    foreach ($pairs as $pair) {
        $trimmed = trim($pair);
        if (empty($trimmed)) continue;
        if (strpos($trimmed, ':') !== false) {
            $parts = explode(':', $trimmed);
            $botId = trim($parts[0]);
            $botTokens[$botId] = $trimmed;
        }
    }
}

$botToken = getEnvVar('BOT_TOKEN');
if ($botToken && strpos($botToken, ':') !== false) {
    $parts = explode(':', $botToken);
    $primaryBotId = trim($parts[0]);
    if (!isset($botTokens[$primaryBotId])) {
        $botTokens[$primaryBotId] = $botToken;
    }
} else {
    $primaryBotId = '8958935808';
    $botToken = '8958935808:AAHIKPlmSFX5YhSMvIQuTUba9QC6QUes5xk';
    if (!isset($botTokens[$primaryBotId])) {
        $botTokens[$primaryBotId] = $botToken;
    }
}

$gopApiKey = getEnvVar('GODOFPANEL_API_KEY');
if (empty($gopApiKey) || $gopApiKey === '1ab105b132d1426faf94ad6e4eb64e35' || $gopApiKey === '8951b5e44c5779244a9abccb36f33074') {
    $gopApiKey = '5a9b9d878be6f89f85489975efe48751';
}
$smmProviderUrl = getEnvVar('SMM_PROVIDER_URL', getEnvVar('PROVIDER_API_URL', 'https://godofpanel.com/api/v2'));

$chapaSecretKey = getEnvVar('CHAPA_SECRET_KEY');
if (!$chapaSecretKey || strpos($chapaSecretKey, 'tEs') !== false || strpos($chapaSecretKey, 'Mg2Kc') !== false) {
    $chapaSecretKey = 'CHASECK-WGUq6JVPIxSmjVSWTebh5UOOcshNscEd';
}
$chapaBaseUrl = getEnvVar('CHAPA_BASE_URL', 'https://api.chapa.co/v1');
$siteUrl = getEnvVar('SITE_URL', 'https://paxyo.com');
$minDeposit = (int)(getEnvVar('MIN_DEPOSIT', 10));
$maxDeposit = (int)(getEnvVar('MAX_DEPOSIT', 100000));
$smsApiKey = getEnvVar('SMS_API_KEY', 'PEQBNQ8X1P6MBJH76701ZUGIX5DP7UOZ:1098');
$smsApiUrl = 'https://smsethiopia.com/api/sms/send';

// Helper for HTTP requests (replacing fetch)
function curlRequest($method, $url, $headers = [], $body = null, $timeout = 30) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Keep simple for shared hosting cert trust issues
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
    
    $defaultHeaders = [];
    if (strtoupper($method) === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($body) {
            $formattedBody = is_array($body) ? http_build_query($body) : $body;
            curl_setopt($ch, CURLOPT_POSTFIELDS, $formattedBody);
            if (is_array($body)) {
                $defaultHeaders[] = 'Content-Type: application/x-www-form-urlencoded';
            }
        }
    } elseif (strtoupper($method) === 'GET' && $body) {
        $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($body);
        curl_setopt($ch, CURLOPT_URL, $url);
    }
    
    $finalHeaders = array_merge($defaultHeaders, $headers);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $finalHeaders);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    return [
        'code' => $httpCode,
        'body' => $response,
        'error' => $error
    ];
}

function getCleanJoadminUrl() {
    $url = getEnvVar('JOADMIN_SERVER_URL', 'https://padmin121-1.onrender.com');
    if (strpos($url, 'padmin121.onrender.com') !== false && strpos($url, 'padmin121-1.onrender.com') === false) {
        $url = str_replace('padmin121.onrender.com', 'padmin121-1.onrender.com', $url);
    }
    return rtrim($url, '/');
}


// Primora pricing semantics (percent-first):
// - min_rate_multiplier is the hidden base-cost multiplier (220).
// - profit_percent is what the reseller sets: customer price =
//   base_cost * (1 + profit_percent / 100). Example: base cost 1 ETB and
//   100% profit => customer pays 2 ETB, reseller balance deducts only the
//   1 ETB base cost, and the 2 ETB customer payment is withdrawable through
//   the customer-deposit flow (total_deposit, counted once at deposit).
// - rate_multiplier is kept only for compatibility as the derived sell
//   multiplier: base 220 at 90.909% profit => sell 420. A corrupted stored
//   value below the minimum (seen live: 1e-23) must never reach pricing.
function getMainSellMultiplier($minMultiplier) {
    $cacheFile = __DIR__ . '/cache/cache_main_sell_multiplier.json';
    if (file_exists($cacheFile)) {
        $c = json_decode(@file_get_contents($cacheFile), true);
        if ($c && isset($c['time'], $c['val']) && (time() - $c['time']) < 60 && (float)$c['val'] >= $minMultiplier) {
            return (float)$c['val'];
        }
    }
    try {
        $res = curlRequest('GET', getCleanJoadminUrl() . '/api/admin/reseller/min-multiplier', [], null, 5);
        if ($res['code'] === 200 && !empty($res['body'])) {
            $data = json_decode($res['body'], true);
            $val = isset($data['rate_multiplier']) ? (float)$data['rate_multiplier'] : 0.0;
            if ($val >= $minMultiplier) {
                @mkdir(dirname($cacheFile), 0755, true);
                @file_put_contents($cacheFile, json_encode(['time' => time(), 'val' => $val]));
                return $val;
            }
        }
    } catch (Exception $e) {}
    return max($minMultiplier, 420.0);
}

function resolvePrimoraMultipliers($storedRate, $storedMin) {
    $min = is_numeric($storedMin) && (float)$storedMin > 0 ? (float)$storedMin : 220.0;
    $stored = is_numeric($storedRate) ? (float)$storedRate : 0.0;
    $sell = $stored >= $min ? $stored : getMainSellMultiplier($min);
    $profitPercent = ($sell / $min - 1) * 100;
    return [
        'min_rate_multiplier' => $min,
        'base_cost_multiplier' => $min,
        'rate_multiplier' => $sell,
        'sell_multiplier' => $sell,
        'stored_rate_multiplier' => $stored,
        'profit_percent' => $profitPercent,
        'admin_margin_percent' => $profitPercent,
    ];
}

function normalizeBrandColor($value, $fallback) {
    $value = strtolower(trim((string)$value));
    return preg_match('/^#[0-9a-f]{6}$/', $value) ? $value : $fallback;
}

require_once __DIR__ . '/helpers/pricing.php';
require_once __DIR__ . '/helpers/customization.php';
require_once __DIR__ . '/helpers/reseller_identity.php';
require_once __DIR__ . '/helpers/holiday_broadcast.php';
require_once __DIR__ . '/helpers/low_balance_alert.php';

// Helper to dynamically fetch joadmin's rate multiplier (with local fast cache)
function getJoadminMultiplier() {
    static $cachedVal = null;
    static $cachedTime = 0;
    
    $isRefresh = isset($_GET['refresh']);
    if ($cachedVal !== null && !$isRefresh && (time() - $cachedTime) < 5) {
        return $cachedVal;
    }
    
    $cacheDir = __DIR__ . '/cache';
    if (!file_exists($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $cacheFile = "{$cacheDir}/cache_joadmin_multiplier.json";
    
    if (file_exists($cacheFile) && !$isRefresh) {
        $cData = json_decode(@file_get_contents($cacheFile), true);
        if ($cData && isset($cData['time']) && (time() - $cData['time']) < 5 && isset($cData['val'])) {
            $cachedVal = (float)$cData['val'];
            $cachedTime = time();
            return $cachedVal;
        }
    }
    
    try {
        $joadminUrl = getCleanJoadminUrl();
        $res = curlRequest('GET', "{$joadminUrl}/api/admin/reseller/min-multiplier", [], null, 5);
        if ($res['code'] === 200 && !empty($res['body'])) {
            $data = json_decode($res['body'], true);
            $val = 55.0;
            if (isset($data['joadmin_multiplier'])) $val = (float)$data['joadmin_multiplier'];
            elseif (isset($data['min_rate_multiplier'])) $val = (float)$data['min_rate_multiplier'];
            elseif (isset($data['rate_multiplier'])) $val = (float)$data['rate_multiplier'];
            
            if ($val > 0) {
                $cachedVal = $val;
                $cachedTime = time();
                @file_put_contents($cacheFile, json_encode(['time' => time(), 'val' => $val]));
                return $val;
            }
        }
    } catch (Exception $e) {}
    
    // Fallback to stale cache if cURL fails
    if (file_exists($cacheFile)) {
        $cData = json_decode(@file_get_contents($cacheFile), true);
        if ($cData && isset($cData['val'])) {
            return (float)$cData['val'];
        }
    }
    
    return 55.0; // Default baseline if unreachable
}
