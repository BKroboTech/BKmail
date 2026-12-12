-- BKmail 001 — initial schema (SPEC §7). Table names use the {prefix} placeholder.
-- Idempotent: safe to run again on a database that already has these tables.

CREATE TABLE IF NOT EXISTS {prefix}settings (
    name        VARCHAR(64)  NOT NULL PRIMARY KEY,
    value       TEXT         NULL,
    updated_at  DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}user_prefs (
    email                VARCHAR(191) NOT NULL PRIMARY KEY,
    lang                 VARCHAR(5)   NOT NULL DEFAULT 'tr',
    theme                VARCHAR(5)   NOT NULL DEFAULT 'auto',
    signature_html       MEDIUMTEXT   NULL,
    page_size            SMALLINT UNSIGNED NOT NULL DEFAULT 50,
    show_images_senders  JSON         NULL,
    created_at           DATETIME     NOT NULL,
    updated_at           DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}login_attempts (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ip            VARCHAR(45)  NOT NULL,
    email         VARCHAR(191) NOT NULL,
    attempted_at  DATETIME     NOT NULL,
    success       TINYINT(1)   NOT NULL DEFAULT 0,
    KEY idx_login_ip_time (ip, attempted_at),
    KEY idx_login_email_time (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}remember_tokens (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email         VARCHAR(191) NOT NULL,
    token_hash    CHAR(64)     NOT NULL,
    device_label  VARCHAR(120) NULL,
    expires_at    DATETIME     NOT NULL,
    last_used_at  DATETIME     NULL,
    created_at    DATETIME     NOT NULL,
    UNIQUE KEY uq_remember_token (token_hash),
    KEY idx_remember_email (email),
    KEY idx_remember_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}audit_log (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(191) NULL,
    event       VARCHAR(64)  NOT NULL,
    ip          VARCHAR(45)  NOT NULL,
    user_agent  VARCHAR(255) NULL,
    created_at  DATETIME     NOT NULL,
    KEY idx_audit_email_time (email, created_at),
    KEY idx_audit_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
