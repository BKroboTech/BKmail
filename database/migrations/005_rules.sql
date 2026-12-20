-- BKmail 005 — mail rules (SPEC §9C).

CREATE TABLE IF NOT EXISTS {prefix}rules (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(191) NOT NULL,
    name        VARCHAR(80)  NOT NULL,
    enabled     TINYINT(1)   NOT NULL DEFAULT 1,
    position    INT UNSIGNED NOT NULL DEFAULT 0,
    match_mode  VARCHAR(3)   NOT NULL DEFAULT 'all',
    conditions  TEXT         NOT NULL,
    actions     TEXT         NOT NULL,
    stop        TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL,
    updated_at  DATETIME     NOT NULL,
    KEY idx_rules_email (email, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}rule_state (
    email         VARCHAR(191) NOT NULL PRIMARY KEY,
    next_uid      INT UNSIGNED NOT NULL,
    updated_at    DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
