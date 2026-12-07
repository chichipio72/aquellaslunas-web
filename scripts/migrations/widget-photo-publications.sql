CREATE TABLE IF NOT EXISTS widget_photo_publications (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 request_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 photo_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 mode ENUM('manual','scheduled') NOT NULL,
 starts_at_utc DATETIME(6) NOT NULL,
 ends_at_utc DATETIME(6) NULL,
 status ENUM('ready','finished','cancelled','invalid','missed') NOT NULL DEFAULT 'ready',
 reason VARCHAR(40) NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 created_at_utc DATETIME(6) NOT NULL,
 updated_at_utc DATETIME(6) NOT NULL,
 CONSTRAINT fk_widget_publication_photo FOREIGN KEY (photo_id) REFERENCES widget_photos(id),
 CONSTRAINT ck_widget_publication_period CHECK (ends_at_utc IS NULL OR ends_at_utc > starts_at_utc),
 KEY idx_widget_publications_due (status,starts_at_utc,ends_at_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS widget_photo_publication_history (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 photo_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 photo_name VARCHAR(200) NOT NULL,
 mode ENUM('automatic','manual','scheduled') NOT NULL,
 publication_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 started_at_utc DATETIME(6) NOT NULL,
 ended_at_utc DATETIME(6) NULL,
 end_reason VARCHAR(40) NULL,
 open_slot TINYINT GENERATED ALWAYS AS (CASE WHEN ended_at_utc IS NULL THEN 1 ELSE NULL END) STORED,
 CONSTRAINT fk_widget_history_photo FOREIGN KEY (photo_id) REFERENCES widget_photos(id),
 CONSTRAINT fk_widget_history_publication FOREIGN KEY (publication_id) REFERENCES widget_photo_publications(id),
 CONSTRAINT ck_widget_history_period CHECK (ended_at_utc IS NULL OR ended_at_utc >= started_at_utc),
 UNIQUE KEY uq_widget_history_open (open_slot),
 KEY idx_widget_history_photo (photo_id,started_at_utc),
 KEY idx_widget_history_dates (started_at_utc,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS widget_photo_publication_state (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 auto_day DATE NULL,
 auto_photo_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 last_reconciled_utc DATETIME(6) NULL,
 CONSTRAINT ck_widget_state_singleton CHECK (id=1),
 CONSTRAINT fk_widget_state_photo FOREIGN KEY (auto_photo_id) REFERENCES widget_photos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO widget_photo_publication_state (id) VALUES (1);
