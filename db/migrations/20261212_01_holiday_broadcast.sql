-- Holiday Calendar + Broadcasting (px copy, adapted for Primora resellers).
-- The backend also applies this idempotently at runtime
-- (primoraHbEnsureSchema in helpers/holiday_broadcast.php), because the
-- live tables predate these columns. This file is the readable record.
-- Times are UTC DATETIME; admin input is Africa/Addis_Ababa.
-- reseller_id: server RESELLER_ID is authoritative; legacy rows = primore.

CREATE TABLE IF NOT EXISTS holidays (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reseller_id VARCHAR(64) NOT NULL DEFAULT 'primore',
    slug VARCHAR(80) NULL,
    name VARCHAR(255) NOT NULL,
    emoji VARCHAR(16) NULL,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0, -- real percent off gross customer price, capped at profit
    status VARCHAR(32) NOT NULL DEFAULT 'inactive',   -- inactive|scheduled|active|expired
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
    audience VARCHAR(32) NOT NULL DEFAULT 'all',      -- all|paying|new|single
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS broadcasts (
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
    -- draft|scheduled|queued|sending|sent|failed|blocked|cancelled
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS broadcast_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    broadcast_id INT NOT NULL,
    reseller_id VARCHAR(64) NOT NULL DEFAULT 'primore',
    tg_id VARCHAR(32) NOT NULL,
    username VARCHAR(64) NULL,
    first_name VARCHAR(128) NULL,
    telegram_message_id BIGINT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'pending', -- pending|sending|sent|failed
    error_message TEXT NULL,
    custom_message TEXT NULL,
    attempt_count INT NOT NULL DEFAULT 0,
    sent_at DATETIME NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_broadcast_recipient (broadcast_id, tg_id),
    KEY idx_broadcast_messages_status (broadcast_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
