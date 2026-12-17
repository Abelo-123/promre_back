<?php
/**
 * Application Core routes (/app/*)
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../notify.php';

// Route: /app/heartbeat (GET)
if ($route === '/app/heartbeat') {
    echo json_encode(['ok' => 1]);
    exit;
}

// Route: /app/wake (GET/POST)
if ($route === '/app/wake') {
    echo json_encode(['status' => 'online', 'timestamp' => time()]);
    exit;
}

// Route: /app/log-init-data (POST)
if ($route === '/app/log-init-data') {
    echo json_encode(['success' => true]);
    exit;
}

// Route: /app/settings (GET)
// Customization (layout + brand colors) is per reseller: the client may
// ask for an allowlisted reseller via ?reseller_id= or x-reseller-id and
// loads only that reseller's scoped settings; unknown ids fall back to
// this server's reseller. All other settings stay global as before.
if ($route === '/app/settings') {
    // Holiday activation/deactivation must show on reopen/refresh, never
    // from a cached settings payload.
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    $resellerId = primoraResolveRequestedResellerId(primoraRequestedResellerId($requestData ?? []));
    $resellerName = primoraResellerNameFor($resellerId);
    try {
        $stmt = $pdo->query('SELECT setting_key, setting_value FROM settings');
        $rows = $stmt->fetchAll();
        $rawSettings = [];
        foreach ($rows as $row) $rawSettings[$row['setting_key']] = $row['setting_value'];
        $scoped = primoraScopedSettingsFromRows($rawSettings, $resellerId);

        $settings = [
            'rateMultiplier' => 1.0,
            'adminMargin' => 90.0,
            'holidayName' => '',
            'holiday_name' => '',
            'holidayText' => '',
            'holidayActive' => false,
            'holiday_active' => false,
            'holidayBannerText' => '',
            'bannerText' => '',
            'holiday' => null,
            'activeHoliday' => null,
            'discountPercent' => 0.0,
            'maintenanceMode' => false,
            'userCanOrder' => true,
            'marqueeText' => 'Welcome to Primora SMM!',
            'topServicesIds' => '',
            'botUsername' => 'Primora444_bot',
            'brandPrimaryColor' => '#2481cc',
            'brand_secondary_color' => '#5b8def',
            'brandSecondaryColor' => '#5b8def',
            'brand_primary_color' => '#2481cc',
            'customization' => primoraCustomizationDefaults(),
            'reseller_id' => $resellerId,
            'resellerId' => $resellerId,
            'reseller_name' => $resellerName,
            'resellerName' => $resellerName
        ];
        
        $rawAdminMargin = 90.0;
        $rawResellerMultiplier = 200.0;
        
        foreach ($rows as $row) {
            $key = $row['setting_key'];
            $val = $row['setting_value'];
            
            if ($key === 'rate_multiplier' && !empty($val)) {
                $rawAdminMargin = (float)$val;
            }
            if ($key === 'min_rate_multiplier' && !empty($val)) {
                $rawResellerMultiplier = (float)$val;
            }
            if ($key === 'holiday_name') $settings['holidayName'] = $val;
            if ($key === 'maintenance_mode') $settings['maintenanceMode'] = ($val === '1' || $val === 'true');
            if ($key === 'user_can_order') $settings['userCanOrder'] = ($val === '1' || $val === 'true');
            if ($key === 'marquee_text' && !empty($val)) $settings['marqueeText'] = $val;
            if ($key === 'top_services_ids' && !empty($val)) $settings['topServicesIds'] = $val;
            if ($key === 'bot_username' && !empty($val)) $settings['botUsername'] = $val;
            if ($key === 'discount_percent') $settings['discountPercent'] = max(0.0, min(100.0, (float)$val));
            // brand colors + app_customization are scoped per reseller and
            // applied below from $scoped, never from the raw global rows.
        }

        if ($scoped['brand_primary_color'] !== null) {
            $settings['brand_primary_color'] = normalizeBrandColor($scoped['brand_primary_color'], '#2481cc');
            $settings['brandPrimaryColor'] = $settings['brand_primary_color'];
        }
        if ($scoped['brand_secondary_color'] !== null) {
            $settings['brand_secondary_color'] = normalizeBrandColor($scoped['brand_secondary_color'], '#5b8def');
            $settings['brandSecondaryColor'] = $settings['brand_secondary_color'];
        }
        if ($scoped['app_customization'] !== null) {
            $settings['customization'] = normalizePrimoraCustomization($scoped['app_customization']);
        }
        $settings['theme'] = primoraCustomizationSummary(
            $settings['customization'],
            $settings['brand_primary_color'],
            $settings['brand_secondary_color']
        );

        // rate_multiplier is sell multiplier (420); client pricing expects margin %.
        $mult = resolvePrimoraMultipliers($rawAdminMargin, $rawResellerMultiplier);
        $settings['adminMargin'] = $mult['admin_margin_percent'];
        $settings['profitPercent'] = $mult['profit_percent'];
        $settings['profit_percent'] = $mult['profit_percent'];
        $settings['profitLabel'] = 'Profit %';
        $settings['discountLabel'] = 'Discount % off customer price';
        $settings['sellMultiplier'] = $mult['rate_multiplier'];
        $settings['baseCostMultiplier'] = $mult['base_cost_multiplier'];
        $settings['resellerMultiplier'] = $mult['min_rate_multiplier'];
        $settings['rateMultiplier'] = $mult['min_rate_multiplier'];
        
        // Holiday propagation: derived from the holidays table on every
        // request (per reseller, inside its window), so Activate shows on
        // the next reopen/refresh and Deactivate clears name, banner,
        // marquee/NEWS and discount immediately. The banner overrides the
        // welcome marquee/news text in this response only; stored
        // customization is never rewritten.
        if (!empty($settings['customization']['news']['text'])) {
            $settings['marqueeText'] = $settings['customization']['news']['text'];
        }
        try {
            // A scheduled holiday whose start has passed (or an active one
            // past its end) transitions here on reopen; the locked due
            // check only runs when such a row actually exists.
            $hbCols = primoraHbTableColumns($pdo, 'holidays');
            if (isset($hbCols['reseller_id'])) {
                [$hbScope, $hbParams] = primoraHbScopeSql('holidays', $resellerId);
                $dueStmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM holidays WHERE {$hbScope} AND (
                        (status = 'scheduled' AND COALESCE(scheduled_at, start_date) <= UTC_TIMESTAMP())
                        OR (status = 'active' AND activated_at IS NOT NULL AND end_date IS NOT NULL AND end_date < UTC_TIMESTAMP())
                     )"
                );
                $dueStmt->execute($hbParams);
                if ((int)$dueStmt->fetchColumn() > 0) {
                    primoraHbRunDue($pdo, $resellerId, 50);
                }
            }
            $activeHoliday = primoraHbActiveHoliday($pdo, $resellerId);
            $manualDiscount = (float)($settings['discountPercent'] ?? 0);
            $settings['discountPercent'] = primoraHbEffectiveDiscount($pdo, $manualDiscount, $resellerId);
            $settings['discount_percent'] = $settings['discountPercent'];
            $settings['maxDiscountPercent'] = primoraMaxCustomerDiscountPercent($settings['profitPercent']);
            $settings['max_discount_percent'] = $settings['maxDiscountPercent'];
            $settings['effectiveDiscountPercent'] = primoraEffectiveCustomerDiscountPercent($settings['profitPercent'], $settings['discountPercent']);
            $settings['effective_discount_percent'] = $settings['effectiveDiscountPercent'];
            $settings['discountCapped'] = $settings['effectiveDiscountPercent'] < $settings['discountPercent'] - 0.000000001;
            $settings['discount_capped'] = $settings['discountCapped'];
            $holidayPromoOn = ($settings['customization']['features']['holidayPromo'] ?? true) !== false;
            if ($activeHoliday && $holidayPromoOn) {
                $banner = $activeHoliday['banner_text'];
                $settings['holidayName'] = $activeHoliday['name'];
                $settings['holiday_name'] = $activeHoliday['name'];
                $settings['holidayText'] = $banner;
                $settings['holidayActive'] = true;
                $settings['holiday_active'] = true;
                $settings['holidayBannerText'] = $banner;
                $settings['bannerText'] = $banner;
                $settings['holiday'] = $activeHoliday;
                $settings['activeHoliday'] = $activeHoliday;
                $settings['holidayNotificationText'] = $activeHoliday['notification_message'] ?: $banner;
                $settings['marqueeText'] = $banner;
                if (!isset($settings['customization']['news']) || !is_array($settings['customization']['news'])) {
                    $settings['customization']['news'] = ['mode' => 'scrolling', 'label' => 'SALE', 'text' => $banner, 'speed' => 18];
                } else {
                    $settings['customization']['news']['text'] = $banner;
                    $settings['customization']['news']['label'] = 'SALE';
                    if (($settings['customization']['news']['mode'] ?? '') === 'hidden') {
                        $settings['customization']['news']['mode'] = 'scrolling';
                    }
                }
            } else {
                // No active holiday (or promo feature off): clear every
                // holiday field so a stale holiday_name setting can never
                // keep showing after deactivation.
                $settings['holidayName'] = '';
                $settings['holiday_name'] = '';
                $settings['holidayText'] = '';
                $settings['holidayActive'] = false;
                $settings['holiday_active'] = false;
                $settings['holidayBannerText'] = '';
                $settings['bannerText'] = '';
                $settings['holiday'] = null;
                $settings['activeHoliday'] = null;
                $settings['holidayNotificationText'] = '';
            }
        } catch (Throwable $hErr) {
            error_log('[app/settings] holiday: ' . $hErr->getMessage());
        }

        echo json_encode($settings);
    } catch (Exception $e) {
        echo json_encode([
            'customization' => primoraCustomizationDefaults(),
            'rateMultiplier' => 400.0,
            'holidayName' => '',
            'holiday_name' => '',
            'holidayText' => '',
            'holidayActive' => false,
            'holiday_active' => false,
            'holidayBannerText' => '',
            'bannerText' => '',
            'holiday' => null,
            'activeHoliday' => null,
            'discountPercent' => 0.0,
            'maintenanceMode' => false,
            'userCanOrder' => true,
            'marqueeText' => '',
            'topServicesIds' => '',
            'botUsername' => 'Primora444_bot',
            'brandPrimaryColor' => '#2481cc',
            'brand_primary_color' => '#2481cc',
            'brandSecondaryColor' => '#5b8def',
            'brand_secondary_color' => '#5b8def',
            'reseller_id' => $resellerId,
            'resellerId' => $resellerId,
            'reseller_name' => $resellerName,
            'resellerName' => $resellerName,
            'theme' => primoraCustomizationSummary(primoraCustomizationDefaults(), '#2481cc', '#5b8def')
        ]);
    }
    exit;
}

// Route: /app/recommended (GET)
if ($route === '/app/recommended') {
    try {
        $stmt = $pdo->query('SELECT service_id FROM recommended_services');
        $rows = $stmt->fetchAll();
        $ids = [];
        foreach ($rows as $r) {
            $ids[] = (int)$r['service_id'];
        }
        echo json_encode($ids);
    } catch (Exception $e) {
        echo json_encode([]);
    }
    exit;
}

// Route: /app/alerts (POST)
if ($route === '/app/alerts') {
    $initData = isset($requestData['initData']) ? $requestData['initData'] : '';
    $tgId = getTelegramUserId($initData);
    
    if (!$tgId) {
        echo json_encode(['success' => false, 'unreadCount' => 0, 'alerts' => []]);
        exit;
    }
    
    try {
        $stmt = $pdo->prepare('SELECT * FROM alerts WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 50');
        $stmt->execute(['user_id' => $tgId]);
        $alerts = $stmt->fetchAll();
        
        $unreadCount = 0;
        foreach ($alerts as &$a) {
            // Normalize columns to match javascript frontend expectations
            $a['id'] = (int)$a['id'];
            $a['is_read'] = (int)$a['is_read'];
            if ($a['is_read'] === 0) {
                $unreadCount++;
            }
        }
        
        echo json_encode(['success' => true, 'unreadCount' => $unreadCount, 'alerts' => $alerts]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'unreadCount' => 0, 'alerts' => []]);
    }
    exit;
}

// Route: /app/alerts/mark-read (POST)
if ($route === '/app/alerts/mark-read') {
    $initData = isset($requestData['initData']) ? $requestData['initData'] : '';
    $tgId = getTelegramUserId($initData);
    
    if (!$tgId) {
        echo json_encode(['success' => false]);
        exit;
    }
    
    try {
        $stmt = $pdo->prepare('UPDATE alerts SET is_read = 1 WHERE user_id = :user_id');
        $stmt->execute(['user_id' => $tgId]);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false]);
    }
    exit;
}

// Route: /app/auth (POST)
if ($route === '/app/auth') {
    $initData = isset($requestData['initData']) ? $requestData['initData'] : '';

    $tgUser = getTelegramUser($initData);
    $tgId = $tgUser && isset($tgUser['id']) ? (string)$tgUser['id'] : null;

    if (!$tgId) {
        // Never fall back to a dummy Local account: that hid real users'
        // name/balance when Telegram validation failed. Client keeps the
        // Telegram-provided name and cached balance on auth failure.
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Not authenticated']);
        exit;
    }

    $firstName = isset($tgUser['first_name']) ? $tgUser['first_name'] : 'User';
    $lastName = isset($tgUser['last_name']) ? $tgUser['last_name'] : '';
    $username = isset($tgUser['username']) ? $tgUser['username'] : '';
    $photoUrl = $tgUser && isset($tgUser['photo_url']) ? $tgUser['photo_url'] : '';
    
    error_log("[DEBUG Auth] Starting auth request. tgId: {$tgId}, firstName: {$firstName}, username: {$username}");
    
    try {
        // Look up user
        $stmt = $pdo->prepare('SELECT * FROM auth WHERE tg_id = :tg_id');
        $stmt->execute(['tg_id' => $tgId]);
        $user = $stmt->fetch();
        
        if (!$user) {
            error_log("[DEBUG Auth] User NOT found in DB. Initiating new registration...");
            // Generate a fresh unique referral code
            $randomHex = strtoupper(bin2hex(random_bytes(3)));
            $idSuffix = substr($tgId, -3);
            $newRefCode = "REF{$randomHex}{$idSuffix}";
            
            error_log("[DEBUG Auth] Inserting new user into auth table with referral code: {$newRefCode}");
            $stmt = $pdo->prepare("
                INSERT INTO auth (tg_id, username, first_name, last_name, photo_url, balance, auth_provider, last_login, referral_code) 
                VALUES (:tg_id, :username, :first_name, :last_name, :photo_url, 0.00, 'telegram', NOW(), :referral_code)
            ");
            $stmt->execute([
                'tg_id'         => $tgId,
                'username'      => $username,
                'first_name'    => $firstName,
                'last_name'     => $lastName,
                'photo_url'     => $photoUrl,
                'referral_code' => $newRefCode
            ]);
            
            error_log("[DEBUG Auth] Database insert complete. Triggering notifyNewUser...");
            // Notify Admin Bot Async/Parallel
            try {
                notifyNewUser($tgId, $firstName);
                error_log("[DEBUG Auth] notifyNewUser called successfully");
            } catch (Exception $e) {
                error_log("[DEBUG Auth ERROR] notifyNewUser failed: " . $e->getMessage());
            }
            
            // Fetch newly created user
            $stmt = $pdo->prepare('SELECT * FROM auth WHERE tg_id = :tg_id');
            $stmt->execute(['tg_id' => $tgId]);
            $user = $stmt->fetch();
        } else {
            error_log("[DEBUG Auth] User already exists in DB. Last login was: " . ($user['last_login'] ?? 'unknown'));
            // User exists, update referral code if missing
            $refCode = isset($user['referral_code']) ? $user['referral_code'] : null;
            if (empty($refCode)) {
                $randomHex = strtoupper(bin2hex(random_bytes(3)));
                $idSuffix = substr($tgId, -3);
                $refCode = "REF{$randomHex}{$idSuffix}";
                
                $stmt = $pdo->prepare('UPDATE auth SET referral_code = :ref_code WHERE tg_id = :tg_id');
                $stmt->execute(['ref_code' => $refCode, 'tg_id' => $tgId]);
            }
            
            // Update last login details
            $stmt = $pdo->prepare('
                UPDATE auth 
                SET username = :username, first_name = :first_name, last_name = :last_name, photo_url = :photo_url, last_login = NOW() 
                WHERE tg_id = :tg_id
            ');
            $stmt->execute([
                'username'   => $username,
                'first_name' => $firstName,
                'last_name'  => $lastName,
                'photo_url'  => $photoUrl,
                'tg_id'      => $tgId
            ]);
            
            // Re-fetch updated user
            $stmt = $pdo->prepare('SELECT * FROM auth WHERE tg_id = :tg_id');
            $stmt->execute(['tg_id' => $tgId]);
            $user = $stmt->fetch();
        }
        
        $refers = [];
        if (!empty($user['refers'])) {
            $refers = is_string($user['refers']) ? json_decode($user['refers'], true) : $user['refers'];
            if (!is_array($refers)) $refers = [];
        }
        
        // Debugging info
        $debugInfo = [
            'input_user_id' => $tgId,
            'db_user_found' => !empty($user),
            'db_user_balance' => !empty($user) ? (float)$user['balance'] : null,
            'is_telegram_payload' => !empty($tgUser),
            'raw_first_name' => $firstName,
            'raw_username' => $username,
        ];
        
        echo json_encode([
            'success' => true,
            'user' => [
                'id'             => $user['tg_id'],
                'tg_id'          => $user['tg_id'],
                'username'       => !empty($user['username']) ? $user['username'] : $username,
                'first_name'     => !empty($user['first_name']) ? $user['first_name'] : $firstName,
                'last_name'      => !empty($user['last_name']) ? $user['last_name'] : $lastName,
                'photo_url'      => !empty($user['photo_url']) ? $user['photo_url'] : $photoUrl,
                'balance'        => (float)$user['balance'],
                'role'           => isset($user['role']) ? $user['role'] : 'user',
                'phone_number'   => isset($user['phone_number']) ? $user['phone_number'] : null,
                'phone_verified' => !empty($user['phone_verified']),
                'referral_code'  => $user['referral_code'],
                'referred_by'    => isset($user['referred_by']) ? $user['referred_by'] : null,
                'refers'         => $refers
            ],
            'debug' => $debugInfo
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}
