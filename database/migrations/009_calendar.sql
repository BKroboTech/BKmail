-- BKmail 009 — Google calendar copy (SPEC §9I). New tables only; the calendar at Google is the original.

CREATE TABLE IF NOT EXISTS {prefix}cal_accounts (
    email           VARCHAR(191) NOT NULL PRIMARY KEY,
    client_id       VARCHAR(255) NOT NULL,
    client_secret   TEXT         NOT NULL,
    refresh_token   TEXT         NULL,
    access_token    TEXT         NULL,
    expires_at      BIGINT       NOT NULL DEFAULT 0,
    needs_reconnect TINYINT      NOT NULL DEFAULT 0,
    last_sync       BIGINT       NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}calendars (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(191) NOT NULL,
    google_id   VARCHAR(255) NOT NULL,
    name        VARCHAR(200) NOT NULL,
    color       TINYINT UNSIGNED NOT NULL DEFAULT 1,
    writable    TINYINT      NOT NULL DEFAULT 0,
    is_primary  TINYINT      NOT NULL DEFAULT 0,
    selected    TINYINT      NOT NULL DEFAULT 1,
    missing     TINYINT      NOT NULL DEFAULT 0,
    sync_token  TEXT         NULL,
    window_key  VARCHAR(24)  NOT NULL DEFAULT '',
    KEY idx_calendars_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}cal_events (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(191) NOT NULL,
    calendar_id BIGINT UNSIGNED NOT NULL,
    event_id    VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    is_instance TINYINT      NOT NULL DEFAULT 0,
    series_id   VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
    recurring   TINYINT      NOT NULL DEFAULT 0,
    title       VARCHAR(500) NOT NULL DEFAULT '',
    location    VARCHAR(500) NOT NULL DEFAULT '',
    description TEXT         NOT NULL,
    all_day     TINYINT      NOT NULL DEFAULT 0,
    start_ts    BIGINT       NOT NULL DEFAULT 0,
    end_ts      BIGINT       NOT NULL DEFAULT 0,
    start_date  CHAR(10)     NOT NULL DEFAULT '',
    end_date    CHAR(10)     NOT NULL DEFAULT '',
    etag        VARCHAR(100) NOT NULL DEFAULT '',
    UNIQUE KEY uq_cal_event (calendar_id, is_instance, event_id),
    KEY idx_cal_events_email (email, start_ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
