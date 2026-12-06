CREATE TABLE IF NOT EXISTS assistant_service_state (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    daily_limit INT UNSIGNED NULL,
    draft_daily_limit INT UNSIGNED NOT NULL DEFAULT 5,
    renewal_zone VARCHAR(64) NULL,
    updated_at_utc DATETIME(6) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO assistant_service_state (id,revision,daily_limit,draft_daily_limit,renewal_zone,updated_at_utc)
VALUES (1,1,NULL,5,NULL,UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE id=id;

CREATE TABLE IF NOT EXISTS assistant_daily_quotas (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    installation_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    period_start_utc DATETIME(6) NOT NULL,
    period_end_utc DATETIME(6) NOT NULL,
    used_count INT UNSIGNED NOT NULL DEFAULT 0,
    reserved_count INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_assistant_quota_window (installation_hash,period_start_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assistant_queries (
    request_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    installation_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    channel VARCHAR(16) NOT NULL,
    created_at_utc DATETIME(6) NOT NULL,
    updated_at_utc DATETIME(6) NOT NULL,
    question TEXT NULL,
    question_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    server_text MEDIUMTEXT NULL,
    final_text MEDIUMTEXT NULL,
    final_source VARCHAR(24) NULL,
    category VARCHAR(40) NOT NULL DEFAULT 'unclassified',
    result_status VARCHAR(96) NOT NULL DEFAULT 'processing',
    materialization_status VARCHAR(16) NOT NULL DEFAULT 'pending',
    materialization_revision INT UNSIGNED NOT NULL DEFAULT 0,
    report_expected TINYINT(1) NOT NULL DEFAULT 0,
    manifest_json MEDIUMTEXT NOT NULL,
    metadata_json MEDIUMTEXT NOT NULL,
    continuation_json MEDIUMTEXT NOT NULL,
    quota_bucket_id BIGINT UNSIGNED NULL,
    quota_state VARCHAR(16) NOT NULL DEFAULT 'none',
    reservation_expires_at_utc DATETIME(6) NULL,
    model_id VARCHAR(160) NULL,
    prompt_version BIGINT UNSIGNED NULL,
    input_tokens BIGINT UNSIGNED NULL,
    output_tokens BIGINT UNSIGNED NULL,
    reasoning_tokens BIGINT UNSIGNED NULL,
    cost_nano_usd BIGINT UNSIGNED NULL,
    provider_ms INT UNSIGNED NULL,
    server_ms INT UNSIGNED NULL,
    android_ms INT UNSIGNED NULL,
    redacted_at_utc DATETIME(6) NULL,
    KEY idx_assistant_created (created_at_utc,request_id),
    KEY idx_assistant_category (category,created_at_utc),
    KEY idx_assistant_status (materialization_status,created_at_utc),
    KEY idx_assistant_question_key (question_key),
    KEY idx_assistant_installation (installation_hash,created_at_utc),
    KEY idx_assistant_reservations (quota_state,reservation_expires_at_utc),
    KEY idx_assistant_processing (result_status,reservation_expires_at_utc),
    CONSTRAINT fk_assistant_query_quota FOREIGN KEY (quota_bucket_id) REFERENCES assistant_daily_quotas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assistant_materializations (
    report_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    request_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    revision INT UNSIGNED NOT NULL,
    payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    received_at_utc DATETIME(6) NOT NULL,
    presented_at_utc DATETIME(6) NULL,
    status VARCHAR(16) NOT NULL,
    final_text MEDIUMTEXT NULL,
    report_json MEDIUMTEXT NOT NULL,
    ack_json MEDIUMTEXT NOT NULL,
    UNIQUE KEY uq_assistant_outcome_revision (request_id,revision),
    CONSTRAINT fk_assistant_materialization_query FOREIGN KEY (request_id) REFERENCES assistant_queries(request_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
