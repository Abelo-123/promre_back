<?php
/**
 * Telegram signature validation utility
 */

require_once __DIR__ . '/config.php';

function getCurrentBotId($requestBotId = null) {
    global $primaryBotId;
    return $primaryBotId ?: '8958935808';
}

function getTelegramUser($initData) {
    global $botTokens, $botToken, $primaryBotId;
    
    if (empty($initData) || !is_string($initData)) {
        return null;
    }

    try {
        parse_str($initData, $params);
        
        $hash      = isset($params['hash'])      ? $params['hash']             : null;
        $signature = isset($params['signature']) ? $params['signature']        : null; // saved BEFORE unset
        $userStr   = isset($params['user'])      ? $params['user']             : null;
        $userData  = $userStr                    ? json_decode($userStr, true) : null;

        if (!$hash || !$userData || empty($userData['id'])) {
            return null;
        }

        // Bot-token hash check: exclude hash only. The signature field stays
        // in the data-check string (excluding it made HMAC always fail and
        // forced the old soft-auth bypass).
        unset($params['hash']);
        ksort($params);
        $dataCheckArr = [];
        foreach ($params as $key => $val) {
            $dataCheckArr[] = "{$key}={$val}";
        }
        $dataCheckString = implode("\n", $dataCheckArr);

        // Verify signature against all configured bot tokens
        $isValid = false;
        foreach ($botTokens as $botId => $token) {
            $secret = hash_hmac('sha256', trim($token), 'WebAppData', true);
            $calc   = hash_hmac('sha256', $dataCheckString, $secret);
            if (hash_equals($calc, $hash)) {
                $isValid = true;
                if (session_status() === PHP_SESSION_NONE) {
                    @session_start();
                }
                $_SESSION['bot_id'] = $botId;
                break;
            }
        }

        if ($isValid) {
            return $userData;
        }

        // ── Ed25519 signature validation (Telegram third-party) ─────────────
        // The configured fallback bot token is invalid (getMe 401) and
        // BOT_TOKEN env is not set on this service, so the HMAC hash check
        // above can never pass for the real Primora444 bot. Telegram also
        // signs initData with its own Ed25519 key in the `signature` field;
        // verifying it needs only the bot_id, no bot token. This is strict
        // cryptographic validation, not the old soft-auth bypass.
        if ($signature) {
            $authDate = isset($params['auth_date']) ? (int)$params['auth_date'] : 0;
            $now = time();
            if ($authDate > 0 && ($now - $authDate) < 86400 && ($authDate - $now) < 300) {
                $sigParams = $params;
                unset($sigParams['signature']);
                ksort($sigParams);
                $sigArr = [];
                foreach ($sigParams as $key => $val) {
                    $sigArr[] = "{$key}={$val}";
                }
                $sigCheckBase = implode("\n", $sigArr);

                $sigBin = base64_decode(strtr($signature, '-_', '+/'), true);
                // Telegram production Ed25519 public key (hex), per
                // core.telegram.org/bots/webapps third-party validation.
                $tgPublicKey = hex2bin('e7bf03a2fa4602af4580703d88dda5bb59f32ed8b02a56c187fe7d34caed242d');

                // Candidate bot ids: env override, Primora444_bot (verified
                // via getMe), and the configured primary id. The signature
                // is bound to the bot_id in the data-check-string, so only
                // the bot that issued this initData can pass.
                $candidateBotIds = [];
                $envBotId = getenv('PRIMORA_BOT_ID') ?: getenv('BOT_ID');
                if ($envBotId) $candidateBotIds[] = trim($envBotId);
                $candidateBotIds[] = '8590320768'; // Primora444_bot
                if (!empty($primaryBotId)) $candidateBotIds[] = (string)$primaryBotId;
                $candidateBotIds = array_unique($candidateBotIds);

                if ($sigBin !== false && strlen($sigBin) === 64 && $tgPublicKey !== false) {
                    foreach ($candidateBotIds as $candidateBotId) {
                        $dataCheckString = $candidateBotId . ":WebAppData\n" . $sigCheckBase;
                        try {
                            $sigOk = false;
                            if (function_exists('sodium_crypto_sign_verify_detached')) {
                                $sigOk = sodium_crypto_sign_verify_detached($sigBin, $dataCheckString, $tgPublicKey);
                            } elseif (function_exists('openssl_verify')) {
                                // Ed25519 SPKI DER prefix + raw public key.
                                $der = hex2bin('302a300506032b6570032100') . $tgPublicKey;
                                $pem = "-----BEGIN PUBLIC KEY-----\n"
                                     . chunk_split(base64_encode($der), 64, "\n")
                                     . "-----END PUBLIC KEY-----\n";
                                $sigOk = openssl_verify($dataCheckString, $sigBin, $pem, 0) === 1;
                            }
                            if ($sigOk) {
                                if (session_status() === PHP_SESSION_NONE) {
                                    @session_start();
                                }
                                $_SESSION['bot_id'] = $candidateBotId;
                                return $userData;
                            }
                        } catch (Throwable $e) {
                            // try next candidate
                        }
                    }
                }
            }
        }

        return null;
    } catch (Exception $e) {
        return null;
    }
}

function getTelegramUserId($initData) {
    $user = getTelegramUser($initData);
    return $user && isset($user['id']) ? (string)$user['id'] : null;
}
