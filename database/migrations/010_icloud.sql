-- BKmail 010 — iCloud calendars over CalDAV (SPEC §9I). New tables only.

CREATE TABLE IF NOT EXISTS {prefix}icloud_accounts (
    email           VARCHAR(191) NOT NULL PRIMARY KEY,
    apple_id        TEXT         NOT NULL,
    password        TEXT         NOT NULL,
    needs_reconnect TINYINT      NOT NULL DEFAULT 0,
    last_sync       BIGINT       NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}cal_objects (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(191) NOT NULL,
    calendar_id BIGINT UNSIGNED NOT NULL,
    event_id    VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    href        VARCHAR(700) NOT NULL,
    etag        VARCHAR(100) NOT NULL DEFAULT '',
    ics         MEDIUMTEXT   NOT NULL,
    UNIQUE KEY uq_cal_object (calendar_id, event_id),
    KEY idx_cal_objects_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
