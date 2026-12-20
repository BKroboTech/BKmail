-- BKmail 007 — labels, contacts, snooze, auto-reply (SPEC §9E).

CREATE TABLE IF NOT EXISTS {prefix}labels (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(191) NOT NULL,
    name        VARCHAR(40)  NOT NULL,
    color       TINYINT UNSIGNED NOT NULL DEFAULT 1,
    KEY idx_labels_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}contacts (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(191) NOT NULL,
    name        VARCHAR(80)  NOT NULL,
    address     VARCHAR(190) NOT NULL,
    note        VARCHAR(200) NOT NULL DEFAULT '',
    KEY idx_contacts_email (email, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}snooze (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(191) NOT NULL,
    message_id  VARCHAR(255) NOT NULL,
    folder      VARCHAR(255) NOT NULL,
    due_at      DATETIME     NOT NULL,
    KEY idx_snooze_due (email, due_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}autoreply (
    email       VARCHAR(191) NOT NULL PRIMARY KEY,
    enabled     TINYINT(1)   NOT NULL DEFAULT 0,
    starts_on   DATE NULL,
    ends_on     DATE NULL,
    subject     VARCHAR(150) NOT NULL DEFAULT '',
    body        TEXT         NOT NULL,
    updated_at  DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}autoreply_log (
    email       VARCHAR(191) NOT NULL,
    sender_hash CHAR(64)     NOT NULL,
    replied_at  DATETIME     NOT NULL,
    PRIMARY KEY (email, sender_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
