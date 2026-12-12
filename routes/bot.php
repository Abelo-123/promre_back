<?php
/**
 * Primora customer bot webhook.
 * Handles /start and /help with an Open App button. Generic reply only:
 * no balance/account data is exposed from an unauthenticated webhook call.
 * Set Telegram webhook to https://promre-back-neh2.onrender.com/api/bot/webhook
 * with secret_token matching BOT_WEBHOOK_SECRET when that env is configured.
 */
if ($route === '/bot/webhook') {
    $secret = getenv('BOT_WEBHOOK_SECRET') ?: '';
    if ($secret !== '') {
        $headers = array_change_key_case(getallheaders() ?: [], CASE_LOWER);
        $provided = $headers['x-telegram-bot-api-secret-token'] ?? '';
        if (!hash_equals($secret, (string)$provided)) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }
    }
    $update = $requestData;
    $message = $update['message'] ?? $update['edited_message'] ?? null;
    $chatId = $message['chat']['id'] ?? null;
    $text = trim((string)($message['text'] ?? ''));
    $command = strtolower(preg_split('/[\s@]/', $text)[0] ?? '');
    if ($chatId && in_array($command, ['/start', '/help'], true)) {
        $botToken = getenv('BOT_TOKEN') ?: '';
        if ($botToken === '') {
            // Do not use a hardcoded fallback token for sending. Acknowledge so
            // Telegram does not retry forever; owner must set BOT_TOKEN env.
            error_log('[bot] /start received but BOT_TOKEN env is not set');
            echo json_encode(['success' => true, 'ignored' => 'BOT_TOKEN not configured']);
            exit;
        }
        $appUrl = getenv('PRIMORA_APP_URL') ?: 'https://primora-client.onrender.com/';
        $payload = [
            'chat_id' => $chatId,
            'text' => "Welcome to Primora 444.\nTap Open App to order, deposit, and check history.",
            'reply_markup' => [
                'inline_keyboard' => [[
                    ['text' => 'Open App', 'web_app' => ['url' => $appUrl]],
                ]],
            ],
        ];
        $res = curlRequest('POST', "https://api.telegram.org/bot{$botToken}/sendMessage",
            ['Content-Type: application/json'], json_encode($payload), 10);
        if (($res['code'] ?? 0) !== 200) {
            error_log('[bot] sendMessage failed with HTTP ' . ($res['code'] ?? 0));
        }
    }
    echo json_encode(['success' => true]);
    exit;
}
