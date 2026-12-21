-- BKmail 008 — own name for a trusted device (SPEC §6, §9G).

ALTER TABLE {prefix}remember_tokens ADD COLUMN name VARCHAR(60) NULL AFTER device_label;
