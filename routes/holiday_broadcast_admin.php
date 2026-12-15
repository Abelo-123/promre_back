<?php
/**
 * Admin Holiday Calendar + Broadcasting routes (px copy, adapted).
 * Included from routes/admin.php AFTER verifyAdminAuth(), so every route
 * here is admin-protected. Reseller scope is always the server
 * RESELLER_ID; any reseller_id in the request is ignored for writes.
 */

global $pdo, $requestData, $route;
$method = $_SERVER['REQUEST_METHOD'];
$resellerId = primoraHbResellerId();

function hbJson($payload, $code = 200) {
    http_response_code($code);
    echo json_encode($payload);
    exit;
}
function hbError($message, $code = 400, $extra = []) {
    hbJson(array_merge(['success' => false, 'error' => $message], $extra), $code);
}

try {
    primoraHbEnsureSchema($pdo);
} catch (Throwable $e) {
    error_log('[holiday-broadcast] ensure: ' . $e->getMessage());
}

// ─── Holidays ──────────────────────────────────────────────────────────

function hbHolidayInput($requestData, $existing = null) {
    $get = function ($keys, $fallback = null) use ($requestData, $existing) {
        foreach ((array)$keys as $key) {
            if (array_key_exists($key, $requestData) && $requestData[$key] !== null) {
                return $requestData[$key];
            }
        }
        if ($existing) {
            foreach ((array)$keys as $key) {
                if (isset($existing[$key])) return $existing[$key];
            }
        }
        return $fallback;
    };
    $name = primoraHbCleanText($get('name', ''), 255);
    if ($name === '') return [null, 'Holiday name is required'];
    $discountRaw = $get('discount_percent', 0);
    if (!is_numeric($discountRaw) || (float)$discountRaw < 0 || (float)$discountRaw > 100) {
        return [null, 'Discount percent must be between 0 and 100 (real percent off gross customer price, capped at profit)'];
    }
    $category = strtolower(primoraHbCleanText($get('category', 'custom'), 32));
    if (!in_array($category, ['ethiopian', 'international', 'muslim', 'christian', 'shopping', 'custom'], true)) {
        return [null, 'Category must be ethiopian, international, muslim, christian, shopping or custom'];
    }
    $tagsRaw = $get('tags', null);
    if (is_array($tagsRaw)) $tags = implode(',', array_map(function ($t) { return strtolower(trim((string)$t)); }, $tagsRaw));
    elseif (is_string($tagsRaw) && trim($tagsRaw) !== '') $tags = implode(',', array_map(function ($t) { return strtolower(trim($t)); }, explode(',', $tagsRaw)));
    else $tags = $category;
    $tz = $requestData['timezone'] ?? null;
    $startRaw = $requestData['start_date'] ?? $requestData['start_at'] ?? null;
    $endRaw = $requestData['end_date'] ?? $requestData['end_at'] ?? null;
    $start = $startRaw !== null && $startRaw !== ''
        ? primoraHbParseDateTime($startRaw, false, $tz)
        : ($existing['start_date'] ?? null);
    $end = $endRaw !== null && $endRaw !== ''
        ? primoraHbParseDateTime($endRaw, true, $tz)
        : ($existing['end_date'] ?? null);
    if ($start === false || $end === false) return [null, 'Start/end date is not valid'];
    if ($start && $end && $end < $start) return [null, 'End date must be after start date'];
    $audience = primoraHbNormalizeAudience($get('audience', 'all'));
    if ($audience === null) return [null, 'Audience must be all, paying, new or single'];
    [$btnText, $btnUrl, $btnError] = primoraHbValidateButton(
        $get(['button_text', 'btn_text', 'btnText'], ''),
        $get(['button_url', 'btn_url', 'btnUrl'], '')
    );
    if ($btnError) return [null, $btnError];
    $imageUrl = trim((string)$get(['image_url', 'imageUrl', 'photo_url'], ''));
    if ($imageUrl !== '' && !primoraHbValidateHttpsUrl($imageUrl)) {
        return [null, 'Photo must be a valid https:// image URL'];
    }
    $status = strtolower(primoraHbCleanText($get('status', 'inactive'), 32));
    if (!in_array($status, ['active', 'inactive', 'scheduled', 'expired'], true)) $status = 'inactive';
    return [[
        'name' => $name,
        'emoji' => primoraHbCleanText($get('emoji', ''), 16) ?: null,
        'discount_percent' => (float)$discountRaw,
        'status' => $status,
        'start_date' => $start,
        'end_date' => $end,
        'category' => $category,
        'tags' => $tags,
        'is_recurring' => primoraHbBool($get('is_recurring', 1), true) ? 1 : 0,
        'description' => primoraHbCleanText($get('description', ''), 2000) ?: null,
        'quote' => primoraHbCleanText($get('quote', ''), 1000) ?: null,
        'marquee_text' => primoraHbCleanText($get(['marquee_text', 'marquee', 'ticker_text'], ''), 500) ?: null,
        'notification_message' => primoraHbCleanText($get(['notification_message', 'message', 'broadcast_message'], ''), 4096) ?: null,
        'notify_broadcast' => primoraHbBool($get(['notify_broadcast', 'notify', 'broadcast'], 0)) ? 1 : 0,
        'audience' => $audience,
        'button_text' => $btnText ?: null,
        'button_url' => $btnUrl ?: null,
        'image_url' => $imageUrl ?: null,
    ], null];
}

function hbSaveHoliday($pdo, $resellerId, $fields, $id = null) {
    $columns = ['name', 'emoji', 'discount_percent', 'status', 'start_date', 'end_date',
        'category', 'tags', 'is_recurring', 'description', 'quote', 'marquee_text',
        'notification_message', 'notify_broadcast', 'audience', 'button_text',
        'button_url', 'image_url'];
    $values = [];
    foreach ($columns as $column) $values[] = $fields[$column] ?? null;
    if ($id) {
        $sets = implode(', ', array_map(function ($c) { return "{$c} = ?"; }, $columns));
        $stmt = $pdo->prepare("UPDATE holidays SET {$sets} WHERE id = ?");
        $stmt->execute(array_merge($values, [(int)$id]));
        return (int)$id;
    }
    $slug = strtolower(preg_replace('/[^a-z0-9]+/', '-', $fields['name']));
    $slug = trim(substr($slug, 0, 60), '-') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
    $stmt = $pdo->prepare(
        'INSERT INTO holidays (reseller_id, slug, ' . implode(', ', $columns) . ')
         VALUES (?, ?, ' . implode(', ', array_fill(0, count($columns), '?')) . ')'
    );
    $stmt->execute(array_merge([$resellerId, $slug], $values));
    return (int)$pdo->lastInsertId();
}

if (strpos($route, '/admin/holidays') === 0) {
    // Opportunistic due check so the admin list is never stale; the cron
    // endpoint does the same on a schedule. Idempotent + locked.
    if ($method === 'GET') {
        try { primoraHbRunDue($pdo, $resellerId, 50); } catch (Throwable $e) {}
    }

    if ($route === '/admin/holidays' && $method === 'GET') {
        try {
            [$scope, $params] = primoraHbScopeSql('holidays', $resellerId);
            $presetStmt = $pdo->prepare("SELECT COUNT(*) FROM holidays WHERE is_preset = 1 AND {$scope}");
            $presetStmt->execute($params);
            if ((int)$presetStmt->fetchColumn() === 0 || primoraHbBool($requestData['seed'] ?? false)) {
                primoraHbSeedPresets($pdo, $resellerId);
            }
            $where = [$scope];
            $whereParams = $params;
            if (!empty($requestData['category']) && $requestData['category'] !== 'all') {
                $where[] = '(category = ? OR FIND_IN_SET(?, tags))';
                $whereParams[] = $requestData['category'];
                $whereParams[] = $requestData['category'];
            }
            if (!empty($requestData['status'])) {
                $where[] = 'status = ?';
                $whereParams[] = $requestData['status'];
            }
            $stmt = $pdo->prepare(
                'SELECT * FROM holidays WHERE ' . implode(' AND ', $where)
                . ' ORDER BY is_preset DESC, sort_order ASC, start_date ASC, id DESC'
            );
            $stmt->execute($whereParams);
            $holidays = array_map('primoraHbShapeHoliday', $stmt->fetchAll(PDO::FETCH_ASSOC));
            hbJson(['success' => true, 'holidays' => $holidays,
                'active_holiday' => primoraHbActiveHoliday($pdo, $resellerId),
                'reseller_id' => $resellerId,
                'categories' => ['all', 'shopping', 'international', 'ethiopian', 'muslim', 'christian', 'custom'],
                'bot_configured' => primoraHbBotConfigured(),
                'discount_label' => 'Discount % off customer price']);
        } catch (Throwable $e) {
            error_log('[holidays] list: ' . $e->getMessage());
            hbError('Failed to load holidays', 500);
        }
    }

    if ($route === '/admin/holidays/seed-presets' && $method === 'POST') {
        try {
            $result = primoraHbSeedPresets($pdo, $resellerId);
            hbJson(['success' => true, 'added' => $result['added'], 'updated' => $result['updated'],
                'total_presets' => $result['total_presets'], 'reseller_id' => $resellerId,
                'message' => 'Holiday calendar ready: ' . $result['total_presets'] . ' preset cards.']);
        } catch (Throwable $e) {
            error_log('[holidays] seed: ' . $e->getMessage());
            hbError('Failed to seed presets', 500);
        }
    }

    if ($route === '/admin/holidays/run-due' && $method === 'POST') {
        hbJson(array_merge(['success' => true], primoraHbRunDue($pdo, $resellerId,
            isset($requestData['batch_limit']) ? (int)$requestData['batch_limit'] : 200)));
    }

    if ($route === '/admin/holidays/active' && $method === 'GET') {
        $active = primoraHbActiveHoliday($pdo, $resellerId);
        hbJson(['success' => true, 'active' => $active !== null, 'active_holiday' => $active,
            'holiday' => $active, 'reseller_id' => $resellerId,
            'banner_text' => $active['banner_text'] ?? '',
            'discount_percent' => $active['discount_percent'] ?? 0,
            'effective_discount_percent' => $active['effective_discount_percent'] ?? ($active['discount_percent'] ?? 0),
            'max_discount_percent' => $active['max_discount_percent'] ?? null,
            'discount_capped' => $active['discount_capped'] ?? false,
            'discount_label' => 'Discount % off customer price']);
    }

    if ($route === '/admin/holidays' && $method === 'POST') {
        try {
            $id = !empty($requestData['id']) ? (int)$requestData['id'] : null;
            $existing = $id ? primoraHbFetchHoliday($pdo, $id, $resellerId) : null;
            if ($id && !$existing) hbError('Holiday not found', 404);
            [$fields, $error] = hbHolidayInput($requestData, $existing);
            if ($error) hbError($error, 422);
            $status = $fields['status'];
            if ($status === 'scheduled' && !$fields['start_date']) {
                hbError('Scheduled holiday needs a start date/time', 422);
            }
            $fields['status'] = $status === 'active' ? 'inactive' : $status;
            $savedId = hbSaveHoliday($pdo, $resellerId, $fields, $id);
            if ($status === 'active') {
                $result = primoraHbActivateHoliday($pdo, $savedId, $resellerId, [
                    'start_date' => $fields['start_date'] && $fields['start_date'] <= primoraHbNowUtc()
                        ? $fields['start_date'] : null,
                    'end_date' => $fields['end_date'],
                    'duration_hours' => $requestData['duration_hours'] ?? 24,
                ]);
                hbJson(array_merge(['success' => true, 'id' => $savedId], $result));
            }
            if ($status === 'scheduled') {
                $start = $fields['start_date'];
                $pdo->prepare("UPDATE holidays SET status = 'scheduled', scheduled_at = ? WHERE id = ?")
                    ->execute([$start, $savedId]);
            }
            primoraHbSyncHolidaySettings($pdo, $resellerId);
            hbJson(['success' => true, 'id' => $savedId,
                'holiday' => primoraHbShapeHoliday(primoraHbFetchHoliday($pdo, $savedId, $resellerId)),
                'active_holiday' => primoraHbActiveHoliday($pdo, $resellerId),
                'reseller_id' => $resellerId]);
        } catch (Throwable $e) {
            error_log('[holidays] save: ' . $e->getMessage());
            hbError('Failed to save holiday', 500);
        }
    }

    if (preg_match('#^/admin/holidays/(\d+)$#', $route, $m)) {
        $id = (int)$m[1];
        $existing = primoraHbFetchHoliday($pdo, $id, $resellerId);
        if (!$existing) hbError('Holiday not found', 404);
        if ($method === 'GET') {
            hbJson(['success' => true, 'holiday' => primoraHbShapeHoliday($existing),
                'reseller_id' => $resellerId]);
        }
        if ($method === 'PUT' || $method === 'PATCH' || $method === 'POST') {
            [$fields, $error] = hbHolidayInput($requestData, $existing);
            if ($error) hbError($error, 422);
            $status = $fields['status'];
            if ($status === 'scheduled' && !$fields['start_date']) {
                hbError('Scheduled holiday needs a start date/time', 422);
            }
            $fields['status'] = $status === 'active' ? 'inactive' : $status;
            hbSaveHoliday($pdo, $resellerId, $fields, $id);
            if ($status === 'active') {
                $result = primoraHbActivateHoliday($pdo, $id, $resellerId, [
                    'end_date' => $fields['end_date'],
                    'duration_hours' => $requestData['duration_hours'] ?? 24,
                ]);
                hbJson(array_merge(['success' => true, 'id' => $id], $result));
            }
            if ($status === 'scheduled' && $fields['start_date']) {
                $pdo->prepare("UPDATE holidays SET status = 'scheduled', scheduled_at = ? WHERE id = ?")
                    ->execute([$fields['start_date'], $id]);
            }
            primoraHbSyncHolidaySettings($pdo, $resellerId);
            hbJson(['success' => true, 'id' => $id,
                'holiday' => primoraHbShapeHoliday(primoraHbFetchHoliday($pdo, $id, $resellerId)),
                'active_holiday' => primoraHbActiveHoliday($pdo, $resellerId)]);
        }
        if ($method === 'DELETE') {
            if (($existing['status'] ?? '') === 'active') {
                primoraHbDeactivateHoliday($pdo, $id, $resellerId);
            }
            $pdo->prepare('DELETE FROM holidays WHERE id = ?')->execute([$id]);
            $active = primoraHbSyncHolidaySettings($pdo, $resellerId);
            hbJson(['success' => true, 'deleted' => true, 'id' => $id, 'active_holiday' => $active]);
        }
    }

    if (preg_match('#^/admin/holidays/(\d+)/(activate|deactivate|schedule|toggle|broadcast)$#', $route, $m)
        && $method === 'POST') {
        $id = (int)$m[1];
        $action = $m[2];
        $existing = primoraHbFetchHoliday($pdo, $id, $resellerId);
        if (!$existing) hbError('Holiday not found', 404);
        try {
            if ($action === 'deactivate') {
                hbJson(array_merge(['success' => true], primoraHbDeactivateHoliday($pdo, $id, $resellerId)));
            }
            if ($action === 'toggle' && ($existing['status'] ?? '') === 'active') {
                $result = primoraHbDeactivateHoliday($pdo, $id, $resellerId);
                hbJson(array_merge(['success' => true, 'status' => 'inactive'], $result));
            }
            // Editable confirm-popup fields are saved before the action.
            $hasEdits = false;
            foreach (['name', 'discount_percent', 'message', 'notification_message', 'marquee_text',
                      'audience', 'button_text', 'button_url', 'image_url', 'notify_broadcast'] as $key) {
                if (array_key_exists($key, $requestData)) { $hasEdits = true; break; }
            }
            if ($hasEdits) {
                [$fields, $error] = hbHolidayInput(array_merge($existing, $requestData), $existing);
                if ($error) hbError($error, 422);
                $fields['status'] = $existing['status'] === 'active' ? 'active' : 'inactive';
                // Keep the stored window unless new dates were supplied.
                if (empty($requestData['start_date']) && empty($requestData['start_at'])) $fields['start_date'] = $existing['start_date'];
                if (empty($requestData['end_date']) && empty($requestData['end_at'])) $fields['end_date'] = $existing['end_date'];
                hbSaveHoliday($pdo, $resellerId, $fields, $id);
                $existing = primoraHbFetchHoliday($pdo, $id, $resellerId);
            }
            if ($action === 'schedule') {
                $tz = $requestData['timezone'] ?? null;
                $startRaw = $requestData['start_date'] ?? $requestData['start_at'] ?? $requestData['scheduled_at'] ?? null;
                $endRaw = $requestData['end_date'] ?? $requestData['end_at'] ?? null;
                $start = $startRaw ? primoraHbParseDateTime($startRaw, false, $tz) : ($existing['start_date'] ?? null);
                $end = $endRaw ? primoraHbParseDateTime($endRaw, true, $tz) : ($existing['end_date'] ?? null);
                if ($start === false || $end === false || !$start) {
                    hbError('Schedule needs a valid start date/time', 422);
                }
                if (!$end) {
                    $hours = isset($requestData['duration_hours']) ? max(1, (int)$requestData['duration_hours']) : 24;
                    $end = gmdate('Y-m-d H:i:s', strtotime($start) + $hours * 3600);
                }
                if ($end < $start) hbError('End date must be after start date', 422);
                if ($start <= primoraHbNowUtc() && primoraHbBool($requestData['activate_if_due'] ?? true, true)) {
                    $result = primoraHbActivateHoliday($pdo, $id, $resellerId,
                        ['start_date' => $start, 'end_date' => $end]);
                    hbJson(array_merge(['success' => true, 'status' => 'active'], $result));
                }
                $pdo->prepare(
                    "UPDATE holidays SET status = 'scheduled', start_date = ?, end_date = ?,
                            scheduled_at = ?, notified_at = NULL WHERE id = ?"
                )->execute([$start, $end, $start, $id]);
                hbJson(['success' => true, 'status' => 'scheduled',
                    'holiday' => primoraHbShapeHoliday(primoraHbFetchHoliday($pdo, $id, $resellerId)),
                    'active_holiday' => primoraHbActiveHoliday($pdo, $resellerId),
                    'reseller_id' => $resellerId]);
            }
            if ($action === 'broadcast') {
                $message = trim((string)($requestData['message'] ?? $existing['notification_message'] ?? ''));
                if ($message === '') $message = primoraHbBannerText($existing);
                $input = array_merge($requestData, [
                    'message' => $message,
                    'audience' => $requestData['audience'] ?? $existing['audience'] ?? 'all',
                    'image_url' => $requestData['image_url'] ?? $existing['image_url'] ?? '',
                    'button_text' => $requestData['button_text'] ?? $existing['button_text'] ?? '',
                    'button_url' => $requestData['button_url'] ?? $existing['button_url'] ?? '',
                    'holiday_id' => $id,
                ]);
                [$fields, $error, $code] = primoraHbValidateBroadcastInput($pdo, $input);
                if ($error) hbError($error, $code);
                if (primoraHbBool($requestData['dry_run'] ?? false)) {
                    $recipients = primoraHbAudienceRecipients($pdo, $fields['audience'], $input);
                    hbJson(['success' => true, 'dry_run' => true, 'sent' => false,
                        'audience' => $fields['audience'], 'recipient_count' => count($recipients),
                        'bot_configured' => primoraHbBotConfigured(), 'reseller_id' => $resellerId]);
                }
                $scheduledAt = $fields['scheduled_at'];
                $fields['status'] = $scheduledAt && $scheduledAt > primoraHbNowUtc() ? 'scheduled' : 'queued';
                [$broadcastId] = primoraHbCreateBroadcast($pdo, $resellerId, $fields);
                if ($fields['status'] === 'scheduled') {
                    hbJson(['success' => true, 'status' => 'scheduled', 'broadcast_id' => $broadcastId,
                        'reseller_id' => $resellerId]);
                }
                $send = primoraHbProcessBroadcast($pdo, $broadcastId, $resellerId);
                hbJson(array_merge(['success' => !empty($send['ok']), 'broadcast_id' => $broadcastId,
                    'reseller_id' => $resellerId], $send), !empty($send['ok']) ? 200 : (int)($send['http'] ?? 500));
            }
            // activate / toggle-on
            $tz = $requestData['timezone'] ?? null;
            $startRaw = $requestData['start_date'] ?? $requestData['start_at'] ?? null;
            $endRaw = $requestData['end_date'] ?? $requestData['end_at'] ?? null;
            $start = $startRaw ? primoraHbParseDateTime($startRaw, false, $tz) : null;
            $end = $endRaw ? primoraHbParseDateTime($endRaw, true, $tz) : null;
            if ($start === false || $end === false) hbError('Start/end date is not valid', 422);
            if ($start && $start > primoraHbNowUtc()
                && !primoraHbBool($requestData['activate_now'] ?? false)) {
                // Future start from the confirm popup means schedule it.
                if (!$end) {
                    $hours = isset($requestData['duration_hours']) ? max(1, (int)$requestData['duration_hours']) : 24;
                    $end = gmdate('Y-m-d H:i:s', strtotime($start) + $hours * 3600);
                }
                $pdo->prepare(
                    "UPDATE holidays SET status = 'scheduled', start_date = ?, end_date = ?,
                            scheduled_at = ?, notified_at = NULL WHERE id = ?"
                )->execute([$start, $end, $start, $id]);
                hbJson(['success' => true, 'status' => 'scheduled',
                    'holiday' => primoraHbShapeHoliday(primoraHbFetchHoliday($pdo, $id, $resellerId)),
                    'active_holiday' => primoraHbActiveHoliday($pdo, $resellerId)]);
            }
            if (!$end && !empty($existing['end_date']) && $existing['end_date'] > primoraHbNowUtc()
                && primoraHbBool($requestData['keep_window'] ?? false)) {
                $end = $existing['end_date'];
            }
            $result = primoraHbActivateHoliday($pdo, $id, $resellerId, [
                'start_date' => $start && $start <= primoraHbNowUtc() ? $start : null,
                'end_date' => $end,
                'duration_hours' => $requestData['duration_hours'] ?? 24,
            ]);
            hbJson(array_merge(['success' => true, 'status' => 'active', 'reseller_id' => $resellerId], $result));
        } catch (Throwable $e) {
            error_log('[holidays] action: ' . $e->getMessage());
            hbError('Holiday action failed', 500);
        }
    }
    hbError('Holiday endpoint not found', 404);
}

// ─── Broadcasts ────────────────────────────────────────────────────────

if (strpos($route, '/admin/broadcasts') === 0) {
    if ($route === '/admin/broadcasts/audience-counts' || $route === '/admin/broadcasts/audiences') {
        if ($method !== 'GET') hbError('Method not allowed', 405);
        $counts = primoraHbAudienceCounts($pdo);
        hbJson(['success' => true, 'reseller_id' => $resellerId,
            'audiences' => [
                ['id' => 'all', 'label' => 'All users', 'count' => $counts['all']],
                ['id' => 'paying', 'label' => 'Paying users', 'count' => $counts['paying']],
                ['id' => 'new', 'label' => 'New users', 'count' => $counts['new']],
                ['id' => 'single', 'label' => 'Single person', 'count' => null],
            ],
            'counts' => $counts,
            'bot_configured' => primoraHbBotConfigured(),
            'bot_blocker' => primoraHbBotConfigured() ? null
                : 'BOT_TOKEN env is not set; sending is blocked (no fallback token).']);
    }

    if (in_array($route, ['/admin/broadcasts/dry-run', '/admin/broadcasts/preview'], true)) {
        if (!in_array($method, ['GET', 'POST'], true)) hbError('Method not allowed', 405);
        [$fields, $error, $code] = primoraHbValidateBroadcastInput($pdo, $requestData);
        if ($error) hbError($error, $code);
        try {
            $recipients = primoraHbAudienceRecipients($pdo, $fields['audience'], array_merge($requestData, ['target_tg_id' => $fields['target_tg_id'] ?? '', 'target_username' => $fields['target_username'] ?? '']));
        } catch (Throwable $e) {
            hbError('Failed to resolve audience', 500);
        }
        $sample = array_slice(array_map(function ($r) use ($fields) {
            $rendered = primoraHbRenderBroadcastForRecipient($fields, $r);
            return ['tg_id' => (string)$r['tg_id'], 'username' => $r['username'] ?? null,
                'first_name' => $r['first_name'] ?? null,
                'last_name' => $r['last_name'] ?? null,
                'balance' => isset($r['balance']) && is_numeric($r['balance']) ? (float)$r['balance'] : null,
                'rendered_message' => $rendered['message'],
                'rendered_btn_text' => $rendered['btn_text'],
                'found_in_auth' => !empty($r['found_in_auth'])];
        }, $recipients), 0, 20);
        $identity = primoraHbBotConfigured() ? primoraHbVerifyBotIdentity() : ['ok' => false, 'error_code' => 'bot_token_missing', 'error' => 'BOT_TOKEN env is not set; a real send would be blocked.'];
        hbJson(['success' => true, 'dry_run' => true, 'sent' => false, 'created' => false,
            'bot_username' => $identity['bot_username'] ?? null,
            'bot_identity_ok' => !empty($identity['ok']),
            'reseller_id' => $resellerId,
            'audience' => $fields['audience'],
            'audience_label' => primoraHbAudienceLabel($fields['audience']),
            'recipient_count' => count($recipients),
            'counts' => primoraHbAudienceCounts($pdo),
            'sample_recipients' => $sample, 'sample' => $sample,
            'sample_preview' => $sample[0] ?? null,
            'message' => $fields['message'], 'image_url' => $fields['image_url'],
            'btn_text' => $fields['btn_text'], 'btn_url' => $fields['btn_url'],
            'button_shown' => $fields['btn_text'] !== '' && $fields['btn_url'] !== '',
            'scheduled_at_utc' => $fields['scheduled_at']
                ? primoraHbFormatTimes($fields['scheduled_at'])['iso'] : null,
            'bot_configured' => primoraHbBotConfigured(),
            'bot_blocker' => !empty($identity['ok']) ? null : ($identity['error'] ?? 'Bot token not verified.')]);
    }

    if (in_array($route, ['/admin/broadcasts/photo', '/admin/broadcasts/upload-photo'], true)) {
        if ($method !== 'POST') hbError('Method not allowed', 405);
        $file = $_FILES['photo'] ?? $_FILES['image'] ?? $_FILES['file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            hbError('Photo upload is required (multipart field: photo)', 422);
        }
        if ((int)($file['size'] ?? 0) <= 0 || (int)$file['size'] > 10 * 1024 * 1024) {
            hbError('Photo must be between 1 byte and 10 MB', 422);
        }
        $mime = function_exists('mime_content_type') ? mime_content_type($file['tmp_name']) : '';
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png',
            'image/webp' => 'webp', 'image/gif' => 'gif'];
        if (!isset($extensions[$mime])) {
            hbError('Photo must be a JPEG, PNG, WebP or GIF image', 422);
        }
        $dir = __DIR__ . '/../uploads/broadcasts/' . $resellerId;
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) hbError('Failed to store photo', 500);
        $filename = gmdate('YmdHis') . '-' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
            hbError('Failed to store photo', 500);
        }
        $base = rtrim(primoraHbEnv('SITE_URL', ''), '/');
        if ($base === '' || !primoraHbValidateHttpsUrl($base)) {
            $host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? '';
            $base = 'https://' . preg_replace('/[^A-Za-z0-9.\-:]/', '', (string)$host);
        }
        $url = $base . '/uploads/broadcasts/' . $resellerId . '/' . $filename;
        hbJson(['success' => true, 'image_url' => $url, 'photo_url' => $url,
            'reseller_id' => $resellerId,
            'note' => 'Uploaded photos live on this service filesystem; send soon after upload.']);
    }

    if ($route === '/admin/broadcasts/run-due' && $method === 'POST') {
        hbJson(array_merge(['success' => true], primoraHbRunDue($pdo, $resellerId,
            isset($requestData['batch_limit']) ? (int)$requestData['batch_limit'] : 200)));
    }

    if ($route === '/admin/broadcasts' && $method === 'GET') {
        try { primoraHbRunDue($pdo, $resellerId, 50); } catch (Throwable $e) {}
        [$scope, $params] = primoraHbScopeSql('b', $resellerId);
        $where = [$scope];
        if (!empty($requestData['status'])) { $where[] = 'b.status = ?'; $params[] = $requestData['status']; }
        if (!empty($requestData['audience'])) { $where[] = 'b.audience = ?'; $params[] = $requestData['audience']; }
        $page = max(1, (int)($requestData['page'] ?? 1));
        $limit = max(1, min(200, (int)($requestData['limit'] ?? 50)));
        $offset = ($page - 1) * $limit;
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM broadcasts b WHERE ' . implode(' AND ', $where));
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();
        $stmt = $pdo->prepare(
            "SELECT b.*,
                    (SELECT COUNT(*) FROM broadcast_messages bm WHERE bm.broadcast_id = b.id AND bm.status = 'sent' AND bm.telegram_message_id IS NOT NULL AND bm.telegram_message_id > 0) AS sent_count,
                    (SELECT COUNT(*) FROM broadcast_messages bm WHERE bm.broadcast_id = b.id AND bm.status = 'failed') AS failed_count
             FROM broadcasts b WHERE " . implode(' AND ', $where)
            . " ORDER BY b.id DESC LIMIT {$limit} OFFSET {$offset}"
        );
        $stmt->execute($params);
        $rows = array_map('primoraHbShapeBroadcast', $stmt->fetchAll(PDO::FETCH_ASSOC));
        if (($requestData['format'] ?? '') === 'object' || isset($requestData['page'])) {
            hbJson(['success' => true, 'broadcasts' => $rows, 'history' => $rows,
                'total' => $total, 'page' => $page, 'limit' => $limit,
                'reseller_id' => $resellerId, 'bot_configured' => primoraHbBotConfigured(),
                'counts' => primoraHbAudienceCounts($pdo)]);
        }
        hbJson($rows); // legacy admin frontend expects a bare array
    }

    if ($route === '/admin/broadcasts' && $method === 'POST') {
        [$fields, $error, $code] = primoraHbValidateBroadcastInput($pdo, $requestData);
        if ($error) hbError($error, $code);
        if (primoraHbBool($requestData['dry_run'] ?? false)) {
            $recipients = primoraHbAudienceRecipients($pdo, $fields['audience'], array_merge($requestData, ['target_tg_id' => $fields['target_tg_id'] ?? '', 'target_username' => $fields['target_username'] ?? '']));
            $sample = array_slice(array_map(function ($r) use ($fields) {
                $rendered = primoraHbRenderBroadcastForRecipient($fields, $r);
                return ['tg_id' => (string)$r['tg_id'], 'username' => $r['username'] ?? null,
                    'first_name' => $r['first_name'] ?? null, 'last_name' => $r['last_name'] ?? null,
                    'balance' => isset($r['balance']) && is_numeric($r['balance']) ? (float)$r['balance'] : null,
                    'rendered_message' => $rendered['message'], 'rendered_btn_text' => $rendered['btn_text']];
            }, $recipients), 0, 20);
            hbJson(['success' => true, 'dry_run' => true, 'sent' => false, 'created' => false,
                'audience' => $fields['audience'], 'recipient_count' => count($recipients),
                'sample_recipients' => $sample, 'sample' => $sample,
                'sample_preview' => $sample[0] ?? null,
                'bot_configured' => primoraHbBotConfigured(), 'reseller_id' => $resellerId]);
        }
        $sendNow = !array_key_exists('send_now', $requestData)
            || primoraHbBool($requestData['send_now'], true);
        if (primoraHbBool($requestData['draft'] ?? false)) $sendNow = false;
        $scheduledAt = $fields['scheduled_at'];
        if ($scheduledAt && $scheduledAt > primoraHbNowUtc()) {
            $fields['status'] = 'scheduled';
            [$broadcastId, $reused] = primoraHbCreateBroadcast($pdo, $resellerId, $fields);
            hbJson(['success' => true, 'status' => 'scheduled', 'broadcast_id' => $broadcastId,
                'reused' => $reused, 'sent_count' => 0, 'failed_count' => 0,
                'scheduled_at_utc' => primoraHbFormatTimes($scheduledAt)['iso'],
                'bot_configured' => primoraHbBotConfigured(), 'reseller_id' => $resellerId]);
        }
        $fields['status'] = $sendNow ? 'queued' : 'draft';
        $fields['scheduled_at'] = null;
        [$broadcastId, $reused] = primoraHbCreateBroadcast($pdo, $resellerId, $fields);
        if (!$sendNow) {
            hbJson(['success' => true, 'status' => 'draft', 'broadcast_id' => $broadcastId,
                'reused' => $reused, 'sent_count' => 0, 'failed_count' => 0,
                'reseller_id' => $resellerId]);
        }
        $send = primoraHbProcessBroadcast($pdo, $broadcastId, $resellerId,
            isset($requestData['batch_limit']) ? (int)$requestData['batch_limit'] : 500);
        hbJson(array_merge(['success' => !empty($send['ok']), 'broadcast_id' => $broadcastId,
            'reused' => $reused, 'reseller_id' => $resellerId], $send),
            !empty($send['ok']) ? 200 : (int)($send['http'] ?? 500));
    }

    // Single recipient-message edit/delete (legacy admin UI).
    if (preg_match('#^/admin/broadcasts/messages/(\d+)$#', $route, $m)) {
        $messageId = (int)$m[1];
        $stmt = $pdo->prepare(
            'SELECT bm.*, b.message AS broadcast_message, b.image_url, b.btn_text, b.btn_url, b.parse_mode, a.last_name AS auth_last_name, a.balance AS auth_balance
             FROM broadcast_messages bm JOIN broadcasts b ON b.id = bm.broadcast_id
             LEFT JOIN auth a ON bm.tg_id = a.tg_id
             WHERE bm.id = ? AND (bm.reseller_id = ? OR b.reseller_id = ?) LIMIT 1'
        );
        $stmt->execute([$messageId, $resellerId, $resellerId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) hbError('Broadcast message not found', 404);
        if ($method === 'DELETE') {
            if (!empty($row['telegram_message_id'])) {
                $result = primoraHbTelegramCall('deleteMessage', [
                    'chat_id' => (string)$row['tg_id'],
                    'message_id' => (int)$row['telegram_message_id'],
                ]);
                if (empty($result['ok']) && ($result['error_code'] ?? '') === 'bot_token_missing') {
                    hbError($result['error'], 503, ['error_code' => 'bot_token_missing']);
                }
            }
            $pdo->prepare('DELETE FROM broadcast_messages WHERE id = ?')->execute([$messageId]);
            primoraHbRefreshBroadcastCounts($pdo, (int)$row['broadcast_id']);
            hbJson(['success' => true, 'deleted' => true, 'id' => $messageId]);
        }
        if ($method === 'PUT' || $method === 'PATCH' || $method === 'POST') {
            $message = trim((string)($requestData['message'] ?? ''));
            $recipientForRender = $row;
            if (empty($recipientForRender['last_name']) && !empty($row['auth_last_name'])) $recipientForRender['last_name'] = $row['auth_last_name'];
            if (!isset($recipientForRender['balance_snapshot']) || $recipientForRender['balance_snapshot'] === null) $recipientForRender['balance'] = $row['auth_balance'] ?? null;
            $renderedMessage = primoraHbPersonalize($message, $recipientForRender, $row['parse_mode'] ?? 'HTML');
            $imageUrl = trim((string)($requestData['imageUrl'] ?? $requestData['image_url'] ?? $row['image_url'] ?? ''));
            if ($message === '' && $imageUrl === '') hbError('Message or photo is required', 422);
            if ($imageUrl !== '' && !primoraHbValidateHttpsUrl($imageUrl)) {
                hbError('Photo must be a valid https:// image URL', 422);
            }
            if (!empty($row['telegram_message_id'])) {
                $params = ['chat_id' => (string)$row['tg_id'],
                    'message_id' => (int)$row['telegram_message_id']];
                if (($row['parse_mode'] ?? 'HTML') === 'HTML') $params['parse_mode'] = 'HTML';
                if ($imageUrl !== '') {
                    $params['media'] = ['type' => 'photo', 'media' => $imageUrl, 'caption' => $renderedMessage];
                    if (($row['parse_mode'] ?? 'HTML') === 'HTML') $params['media']['parse_mode'] = 'HTML';
                    $result = primoraHbTelegramCall('editMessageMedia', $params);
                } else {
                    $params['text'] = $renderedMessage;
                    $result = primoraHbTelegramCall('editMessageText', $params);
                }
                if (empty($result['ok'])) {
                    hbError($result['error'] ?? 'Telegram edit failed',
                        ($result['error_code'] ?? '') === 'bot_token_missing' ? 503 : 502,
                        ['error_code' => $result['error_code'] ?? 'telegram_error']);
                }
            }
            $pdo->prepare('UPDATE broadcast_messages SET custom_message = ?, rendered_message = ? WHERE id = ?')
                ->execute([$message, $renderedMessage, $messageId]);
            hbJson(['success' => true, 'id' => $messageId]);
        }
        hbError('Method not allowed', 405);
    }

    if (preg_match('#^/admin/broadcasts/(\d+)/messages$#', $route, $m) && $method === 'GET') {
        $broadcast = primoraHbFetchBroadcast($pdo, (int)$m[1], $resellerId);
        if (!$broadcast) hbError('Broadcast not found', 404);
        $limit = max(1, min(500, (int)($requestData['limit'] ?? 200)));
        $page = max(1, (int)($requestData['page'] ?? 1));
        $offset = ($page - 1) * $limit;
        $stmt = $pdo->prepare(
            "SELECT bm.*, COALESCE(bm.first_name, a.first_name) AS first_name,
                    COALESCE(bm.last_name, a.last_name) AS last_name,
                    COALESCE(bm.username, a.username) AS username,
                    COALESCE(bm.balance_snapshot, a.balance) AS balance_snapshot,
                    b.message AS broadcast_message, b.btn_text AS broadcast_btn_text,
                    b.parse_mode AS broadcast_parse_mode
             FROM broadcast_messages bm
             LEFT JOIN auth a ON bm.tg_id = a.tg_id
             JOIN broadcasts b ON b.id = bm.broadcast_id
             WHERE bm.broadcast_id = ? ORDER BY bm.id DESC LIMIT {$limit} OFFSET {$offset}"
        );
        $stmt->execute([(int)$m[1]]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['id'] = (int)$row['id'];
            $row['broadcast_id'] = (int)$row['broadcast_id'];
            $row['tg_id'] = (string)$row['tg_id'];
            $row['delivered'] = ($row['status'] ?? '') === 'sent' && (int)($row['telegram_message_id'] ?? 0) > 0;
            if (empty($row['rendered_message'])) {
                $fallback = primoraHbRenderBroadcastForRecipient([
                    'message' => $row['custom_message'] ?? $row['broadcast_message'] ?? '',
                    'btn_text' => $row['broadcast_btn_text'] ?? '',
                    'parse_mode' => $row['broadcast_parse_mode'] ?? 'HTML',
                ], $row);
                $row['rendered_message'] = $fallback['message'];
                if (empty($row['rendered_btn_text'])) $row['rendered_btn_text'] = $fallback['btn_text'];
            }
        }
        if (($requestData['format'] ?? '') === 'object' || isset($requestData['page'])) {
            $counts = primoraHbRefreshBroadcastCounts($pdo, (int)$m[1]);
            hbJson(['success' => true, 'messages' => $rows, 'broadcast' => primoraHbShapeBroadcast($broadcast),
                'sent_count' => $counts['sent'], 'delivered_count' => $counts['sent'],
                'failed_count' => $counts['failed'], 'total_recipients' => $counts['total'],
                'reseller_id' => $resellerId]);
        }
        hbJson($rows);
    }

    if (preg_match('#^/admin/broadcasts/(\d+)/(cancel|send|retry)$#', $route, $m) && $method === 'POST') {
        $broadcast = primoraHbFetchBroadcast($pdo, (int)$m[1], $resellerId);
        if (!$broadcast) hbError('Broadcast not found', 404);
        if ($m[2] === 'cancel') {
            if (!in_array($broadcast['status'], ['scheduled', 'draft', 'queued', 'blocked'], true)) {
                hbError('Only a scheduled, draft, queued or blocked broadcast can be cancelled', 409,
                    ['status' => $broadcast['status']]);
            }
            $pdo->prepare(
                "UPDATE broadcasts SET status = 'cancelled', cancelled_at = UTC_TIMESTAMP(),
                        lock_token = NULL, locked_at = NULL WHERE id = ?"
            )->execute([(int)$m[1]]);
            hbJson(['success' => true, 'status' => 'cancelled', 'broadcast_id' => (int)$m[1],
                'reseller_id' => $resellerId]);
        }
        if (in_array($broadcast['status'], ['cancelled'], true)) {
            hbError('Cancelled broadcast cannot be sent; create a new one', 409);
        }
        $send = primoraHbProcessBroadcast($pdo, (int)$m[1], $resellerId,
            isset($requestData['batch_limit']) ? (int)$requestData['batch_limit'] : 500,
            $m[2] === 'retry');
        hbJson(array_merge(['success' => !empty($send['ok']), 'broadcast_id' => (int)$m[1],
            'reseller_id' => $resellerId], $send),
            !empty($send['ok']) ? 200 : (int)($send['http'] ?? 500));
    }

    if (preg_match('#^/admin/broadcasts/(\d+)$#', $route, $m)) {
        $id = (int)$m[1];
        $broadcast = primoraHbFetchBroadcast($pdo, $id, $resellerId);
        if (!$broadcast) hbError('Broadcast not found', 404);
        if ($method === 'GET') {
            hbJson(['success' => true, 'broadcast' => primoraHbShapeBroadcast($broadcast),
                'reseller_id' => $resellerId, 'bot_configured' => primoraHbBotConfigured()]);
        }
        if ($method === 'DELETE') {
            if (in_array($broadcast['status'], ['scheduled', 'draft', 'queued', 'blocked'], true)) {
                $pdo->prepare(
                    "UPDATE broadcasts SET status = 'cancelled', cancelled_at = UTC_TIMESTAMP() WHERE id = ?"
                )->execute([$id]);
                hbJson(['success' => true, 'status' => 'cancelled', 'deleted_count' => 0,
                    'failed_count' => 0, 'broadcast_id' => $id, 'reseller_id' => $resellerId]);
            }
            $stmt = $pdo->prepare(
                "SELECT * FROM broadcast_messages WHERE broadcast_id = ? AND status = 'sent'
                 AND telegram_message_id IS NOT NULL"
            );
            $stmt->execute([$id]);
            $sentRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($sentRows && !primoraHbBotConfigured()) {
                hbError('BOT_TOKEN env is not set; cannot delete sent Telegram messages. History kept.',
                    503, ['error_code' => 'bot_token_missing']);
            }
            $deleted = 0;
            $failed = 0;
            foreach ($sentRows as $row) {
                $result = primoraHbTelegramCall('deleteMessage', [
                    'chat_id' => (string)$row['tg_id'],
                    'message_id' => (int)$row['telegram_message_id'],
                ]);
                if (!empty($result['ok'])) $deleted++; else $failed++;
                usleep(40000);
            }
            $pdo->prepare('DELETE FROM broadcast_messages WHERE broadcast_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM broadcasts WHERE id = ?')->execute([$id]);
            hbJson(['success' => true, 'deleted' => true, 'deleted_count' => $deleted,
                'failed_count' => $failed, 'broadcast_id' => $id, 'reseller_id' => $resellerId]);
        }
        if ($method === 'PUT' || $method === 'PATCH' || $method === 'POST') {
            $input = array_merge([
                'message' => $broadcast['message'] ?? '',
                'image_url' => $broadcast['image_url'] ?? '',
                'btn_text' => $broadcast['btn_text'] ?? '',
                'btn_url' => $broadcast['btn_url'] ?? '',
                'audience' => $broadcast['audience'] ?? 'all',
                'target_tg_id' => $broadcast['target_tg_id'] ?? '',
                'target_username' => $broadcast['target_username'] ?? '',
            ], $requestData);
            [$fields, $error, $code] = primoraHbValidateBroadcastInput($pdo, $input);
            if ($error) hbError($error, $code);
            $isSent = in_array($broadcast['status'], ['sent', 'failed', 'sending'], true);
            $pdo->prepare(
                'UPDATE broadcasts SET message = ?, image_url = ?, btn_text = ?, btn_url = ?,
                        parse_mode = ?, scheduled_at = COALESCE(?, scheduled_at) WHERE id = ?'
            )->execute([$fields['message'], $fields['image_url'], $fields['btn_text'],
                $fields['btn_url'], $fields['parse_mode'], $fields['scheduled_at'], $id]);
            if (!$isSent) {
                hbJson(['success' => true, 'updated_count' => 0, 'failed_count' => 0,
                    'broadcast' => primoraHbShapeBroadcast(primoraHbFetchBroadcast($pdo, $id, $resellerId))]);
            }
            $stmt = $pdo->prepare(
                "SELECT bm.*, a.last_name AS auth_last_name, a.balance AS auth_balance
                 FROM broadcast_messages bm LEFT JOIN auth a ON bm.tg_id = a.tg_id
                 WHERE bm.broadcast_id = ? AND bm.status = 'sent'
                 AND bm.telegram_message_id IS NOT NULL"
            );
            $stmt->execute([$id]);
            $updated = 0;
            $failed = 0;
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $params = ['chat_id' => (string)$row['tg_id'],
                    'message_id' => (int)$row['telegram_message_id']];
                if (empty($row['last_name']) && !empty($row['auth_last_name'])) $row['last_name'] = $row['auth_last_name'];
                if (!isset($row['balance_snapshot']) || $row['balance_snapshot'] === null) $row['balance'] = $row['auth_balance'] ?? null;
                $rendered = primoraHbRenderBroadcastForRecipient($fields, $row);
                $text = $rendered['message'];
                if ($rendered['btn_text'] !== '' && $fields['btn_url'] !== '') {
                    $params['reply_markup'] = ['inline_keyboard' => [[
                        ['text' => $rendered['btn_text'], 'url' => $fields['btn_url']]]]];
                }
                if ($fields['image_url']) {
                    $params['media'] = ['type' => 'photo', 'media' => $fields['image_url'],
                        'caption' => $text];
                    if ($fields['parse_mode'] === 'HTML') $params['media']['parse_mode'] = 'HTML';
                    $result = primoraHbTelegramCall('editMessageMedia', $params);
                } else {
                    $params['text'] = $text;
                    if ($fields['parse_mode'] === 'HTML') $params['parse_mode'] = 'HTML';
                    $result = primoraHbTelegramCall('editMessageText', $params);
                }
                if (!empty($result['ok'])) {
                    $updated++;
                    $pdo->prepare('UPDATE broadcast_messages SET rendered_message = ?, rendered_btn_text = ? WHERE id = ?')
                        ->execute([$text, $rendered['btn_text'], (int)$row['id']]);
                } else $failed++;
                usleep(40000);
            }
            hbJson(['success' => true, 'updated_count' => $updated, 'failed_count' => $failed,
                'broadcast' => primoraHbShapeBroadcast(primoraHbFetchBroadcast($pdo, $id, $resellerId))]);
        }
        hbError('Method not allowed', 405);
    }
    hbError('Broadcast endpoint not found', 404);
}

hbError('Endpoint not found', 404);
