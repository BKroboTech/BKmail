-- BKmail 004 — background work (SPEC §9B): push subscriptions, background access,
-- the outbox for delayed sending, the undo delay and the privacy mode of notifications.

ALTER TABLE {prefix}user_prefs
    ADD COLUMN undo_delay SMALLINT UNSIGNED NOT NULL DEFAULT 5 AFTER session_epoch,
    ADD COLUMN push_privacy TINYINT(1) NOT NULL DEFAULT 0 AFTER undo_delay;

CREATE TABLE IF NOT EXISTS {prefix}push_subscriptions (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email          VARCHAR(191) NOT NULL,
    endpoint_hash  CHAR(64)     NOT NULL,
    endpoint       TEXT         NOT NULL,
    p256dh         VARCHAR(255) NOT NULL,
    auth           VARCHAR(64)  NOT NULL,
    label          VARCHAR(120) NULL,
    created_at     DATETIME     NOT NULL,
    last_ok_at     DATETIME     NULL,
    UNIQUE KEY uq_push_endpoint (endpoint_hash),
    KEY idx_push_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}push_accounts (
    email         VARCHAR(191) NOT NULL PRIMARY KEY,
    secret        TEXT         NOT NULL,
    enabled       TINYINT(1)   NOT NULL DEFAULT 1,
    last_uidnext  INT UNSIGNED NULL,
    fail_count    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    last_check_at DATETIME     NULL,
    created_at    DATETIME     NOT NULL,
    updated_at    DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}outbox (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(191) NOT NULL,
    token       CHAR(32)     NOT NULL,
    payload     LONGTEXT     NOT NULL,
    subject     VARCHAR(255) NOT NULL DEFAULT '',
    recipients  VARCHAR(500) NOT NULL DEFAULT '',
    send_at     DATETIME     NOT NULL,
    status      VARCHAR(10)  NOT NULL DEFAULT 'pending',
    error       VARCHAR(40)  NULL,
    created_at  DATETIME     NOT NULL,
    sent_at     DATETIME     NULL,
    UNIQUE KEY uq_outbox_token (token),
    KEY idx_outbox_due (status, send_at),
    KEY idx_outbox_email (email, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
