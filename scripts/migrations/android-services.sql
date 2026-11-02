CREATE TABLE IF NOT EXISTS android_service_state (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    config_revision INT UNSIGNED NOT NULL DEFAULT 0,
    notices_revision INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO android_service_state (id) VALUES (1) ON DUPLICATE KEY UPDATE id = id;

CREATE TABLE IF NOT EXISTS android_config_revisions (
    revision INT UNSIGNED NOT NULL PRIMARY KEY,
    issued_at_utc VARCHAR(20) CHARACTER SET ascii NOT NULL,
    settings_json TEXT NOT NULL,
    restored_from INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS android_notices (
    id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    notice_json TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
