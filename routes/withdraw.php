<?php
/**
 * Wallet Withdrawal Routes
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

function getWithdrawAuthUserId($requestData) {
    // Money movement must use validated Telegram initData only. Never trust a
    // caller-supplied user_id: that would let anyone drain another balance.
    $initData = isset($requestData['initData']) ? $requestData['initData'] : '';
    return getTelegramUserId($initData);
}

function normalizeCustomerWithdrawalMethod($raw) {
    $key = preg_replace('/[^a-z]/', '', strtolower(trim((string)$raw)));
    $map = ['telebirr'=>'Telebirr','cbebirr'=>'CBE Birr','cbe'=>'CBE Birr','mpesa'=>'M-Pesa'];
    return $map[$key] ?? null;
}

function requireWithdrawAdminAuth($pdo) {
    $stored = '';
    try {
        $stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'admin_password' LIMIT 1");
        $row = $stmt->fetch();
        if ($row && !empty($row['setting_value'])) $stored = (string)$row['setting_value'];
    } catch (Exception $e) {}
    $headers = getallheaders();
    $auth = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    $provided = '';
    if (preg_match('/Bearer\s+(.*)$/i', $auth, $m)) {
        $provided = trim($m[1]);
        if (strpos($provided, ':') !== false) { $parts=explode(':',$provided,2); if(count($parts)>=2) $provided=$parts[1]; }
    }
    $ok = false;
    if ($provided !== '') {
        if ($stored !== '') {
            $info = password_get_info($stored);
            $ok = !empty($info['algo']) ? password_verify($provided, $stored) : hash_equals($stored, $provided);
        } else {
            $ok = hash_equals((string)(getenv('ADMIN_PASSWORD') ?: 'primora2026'), $provided);
        }
    }
    if (!$ok) {
        http_response_code(401);
        echo json_encode(['success'=>false,'error'=>'Unauthorized']);
        exit;
    }
}

function decorateWithdrawalRow($r) {
    $r['id']=(int)$r['id']; $r['amount']=(float)$r['amount'];
    // Stable customer-data aliases for px manual payout.
    $r['method']=$r['bank_name'] ?? null;
    $r['account_name']=$r['full_name'] ?? null;
    $r['customer_name']=trim(($r['first_name'] ?? '').' '.($r['last_name'] ?? '')) ?: ($r['full_name'] ?? null);
    $r['date']=$r['created_at'] ?? null;
    return $r;
}

// ─── ROUTE: /withdraw/request (POST) ──────────────────────────────────────
if ($route === '/withdraw/request') {
    try {
        $rawAmount = isset($requestData['amount']) ? $requestData['amount'] : 0;
        $amount = (float)$rawAmount;
        $fullName = isset($requestData['full_name']) ? trim($requestData['full_name']) : '';
        $bankName = isset($requestData['bank_name']) ? trim($requestData['bank_name']) : '';
        $accountNum = isset($requestData['account_number']) ? trim($requestData['account_number']) : '';
        
        $userId = getWithdrawAuthUserId($requestData);
        if (!$userId) { http_response_code(401); echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
        $bankName = normalizeCustomerWithdrawalMethod($bankName);
        $accountNum = preg_replace('/[\s\-]/', '', $accountNum);
        
        if ($amount <= 0) {
            echo json_encode(['success' => false, 'error' => 'Amount must be greater than zero']);
            exit;
        }
        if (strlen($fullName) < 3 || !$bankName || !preg_match('/^\+?\d{9,15}$/', $accountNum)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Enter full name, method Telebirr/CBE Birr/M-Pesa, and a valid account/phone number']);
            exit;
        }
        $amount = round($amount, 2);
        
        $pdo->beginTransaction();
        try {
            // Lock user auth row to check referral balance safely
            $stmt = $pdo->prepare('SELECT referral_balance FROM auth WHERE tg_id = :user_id FOR UPDATE');
            $stmt->execute(['user_id' => $userId]);
            $user = $stmt->fetch();
            
            if (!$user) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'error' => 'User not found']);
                exit;
            }
            
            $referralBalance = (float)$user['referral_balance'];
            if ($amount > $referralBalance) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'error' => "Insufficient referral commission balance. You have " . number_format($referralBalance, 2) . " ETB."]);
                exit;
            }
            
            // Deduct referral balance
            $stmt = $pdo->prepare('UPDATE auth SET referral_balance = referral_balance - :amount WHERE tg_id = :user_id');
            $stmt->execute(['amount' => $amount, 'user_id' => $userId]);
            
            // Insert into withdrawals
            $stmt = $pdo->prepare('
                INSERT INTO withdrawals (user_id, amount, full_name, bank_name, account_number, status) 
                VALUES (:user_id, :amount, :name, :bank, :account, \'pending\')
            ');
            $stmt->execute([
                'user_id' => $userId,
                'amount'  => $amount,
                'name'    => $fullName,
                'bank'    => $bankName,
                'account' => $accountNum
            ]);
            
            $withdrawalId = (int)$pdo->lastInsertId();
            // Log ledger transaction
            $newReferralBalance = $referralBalance - $amount;
            $stmt = $pdo->prepare('
                INSERT INTO transactions (user_id, type, amount, balance_after, reference_type, description) 
                VALUES (:user_id, \'referral_withdrawal\', :amount, :bal_after, \'withdrawal\', :desc)
            ');
            $stmt->execute([
                'user_id'   => $userId,
                'amount'    => -$amount,
                'bal_after' => $newReferralBalance,
                'desc'      => "Referral withdrawal request to {$bankName}"
            ]);
            
            $pdo->commit();
            
            $wid=$withdrawalId; echo json_encode(['success' => true, 'id'=>$wid, 'status'=>'pending', 'method'=>$bankName, 'account_name'=>$fullName, 'account_number'=>$accountNum, 'amount'=>$amount, 'new_referral_balance' => $newReferralBalance]);
        } catch (Exception $txErr) {
            $pdo->rollBack();
            throw $txErr;
        }
    } catch (Exception $e) {
        error_log('[withdraw] '.$e->getMessage()); http_response_code(500); echo json_encode(['success' => false, 'error' => 'System error']);
    }
    exit;
}

// ─── ROUTE: /withdraw/history (GET) ───────────────────────────────────────
if ($route === '/withdraw/history') {
    try {
        $userId = getWithdrawAuthUserId($requestData);
        if (!$userId) { http_response_code(401); echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
        $stmt = $pdo->prepare('SELECT * FROM withdrawals WHERE user_id = :user_id ORDER BY created_at DESC');
        $stmt->execute(['user_id' => $userId]);
        $rows = $stmt->fetchAll();
        
        // Normalize outputs
        foreach ($rows as &$r) { $r = decorateWithdrawalRow($r); }
        // Fetch current referral balance
        $stmt = $pdo->prepare('SELECT referral_balance FROM auth WHERE tg_id = :user_id');
        $stmt->execute(['user_id' => $userId]);
        $user = $stmt->fetch();
        $referralBalance = $user ? (float)$user['referral_balance'] : 0.0;
        
        echo json_encode(['success' => true, 'history' => $rows, 'referral_balance' => $referralBalance]);
    } catch (Exception $e) {
        error_log('[withdraw] '.$e->getMessage()); http_response_code(500); echo json_encode(['success' => false, 'error' => 'System error']);
    }
    exit;
}

// ─── ROUTE: /withdraw/admin/list (GET admin) ──────────────────────────────
if ($route === '/withdraw/admin/list') {
    requireWithdrawAdminAuth($pdo);
    try {
        $stmt = $pdo->prepare('
            SELECT w.*, a.username, a.first_name, a.last_name 
            FROM withdrawals w 
            LEFT JOIN auth a ON w.user_id = a.tg_id
            ORDER BY w.created_at DESC
        ');
        $stmt->execute();
        $rows = $stmt->fetchAll();
        
        foreach ($rows as &$r) { $r = decorateWithdrawalRow($r); }
        echo json_encode(['success' => true, 'list' => $rows, 'withdrawals' => $rows]);
    } catch (Exception $e) {
        error_log('[withdraw] '.$e->getMessage()); http_response_code(500); echo json_encode(['success' => false, 'error' => 'System error']);
    }
    exit;
}

// ─── ROUTE: /withdraw/admin/approve (POST admin) ──────────────────────────
if ($route === '/withdraw/admin/approve') {
    requireWithdrawAdminAuth($pdo);
    try {
        $id = isset($requestData['id']) ? (int)$requestData['id'] : 0;
        if (!$id) {
            echo json_encode(['success' => false, 'error' => 'Missing withdrawal ID']);
            exit;
        }
        
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM withdrawals WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $id]);
            $w = $stmt->fetch();
            
            if (!$w) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'error' => 'Withdrawal request not found']);
                exit;
            }
            
            if ($w['status'] !== 'pending') {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'error' => 'Withdrawal already processed', 'status' => $w['status']]);
                exit;
            }
            
            // Mark completed
            $stmt = $pdo->prepare('UPDATE withdrawals SET status = \'done\' WHERE id = :id');
            $stmt->execute(['id' => $id]);
            
            // Add user alert notification
            $stmt = $pdo->prepare('
                INSERT INTO alerts (user_id, title, message, type) 
                VALUES (:user_id, \'Withdrawal Done\', :msg, \'success\')
            ');
            $stmt->execute([
                'user_id' => $w['user_id'],
                'msg'     => "Your withdrawal request of " . number_format((float)$w['amount'], 2) . " ETB has been marked as DONE and transferred to your bank account!"
            ]);
            
            $pdo->commit();
            echo json_encode(['success' => true]);
        } catch (Exception $txErr) {
            $pdo->rollBack();
            throw $txErr;
        }
    } catch (Exception $e) {
        error_log('[withdraw] '.$e->getMessage()); http_response_code(500); echo json_encode(['success' => false, 'error' => 'System error']);
    }
    exit;
}
