-- BKmail 006 — reply templates (SPEC §9D).

CREATE TABLE IF NOT EXISTS {prefix}templates (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(191) NOT NULL,
    name        VARCHAR(80)  NOT NULL,
    body        TEXT         NOT NULL,
    created_at  DATETIME     NOT NULL,
    updated_at  DATETIME     NOT NULL,
    KEY idx_templates_email (email, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
