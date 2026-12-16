-- BKmail 003 — settings screen (SPEC §8.6): per-mailbox idle timeout in minutes and
-- the session epoch that "sign out everywhere" increments.

ALTER TABLE {prefix}user_prefs
    ADD COLUMN session_timeout SMALLINT UNSIGNED NOT NULL DEFAULT 30 AFTER page_size,
    ADD COLUMN session_epoch INT UNSIGNED NOT NULL DEFAULT 0 AFTER session_timeout;
