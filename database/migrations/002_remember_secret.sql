-- BKmail 002 — "keep me signed in" (SPEC §5): the mail password of a remembered
-- device, encrypted with a key derived from the device's cookie token and the
-- application key. Neither the database nor the cookie alone can decrypt it.

ALTER TABLE {prefix}remember_tokens ADD COLUMN secret TEXT NULL AFTER token_hash;
