CREATE TABLE IF NOT EXISTS android_comment_conversations (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    credential_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    nickname VARCHAR(80) NULL,
    blocked TINYINT(1) NOT NULL DEFAULT 0,
    status VARCHAR(10) NOT NULL DEFAULT 'open',
    created_at_utc VARCHAR(20) CHARACTER SET ascii NOT NULL,
    updated_at_utc VARCHAR(20) CHARACTER SET ascii NOT NULL,
    last_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    last_admin_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    last_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    admin_read_through BIGINT UNSIGNED NOT NULL DEFAULT 0,
    user_read_through BIGINT UNSIGNED NOT NULL DEFAULT 0,
    history_revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    notifications_enabled TINYINT(1) NOT NULL DEFAULT 0,
    fcm_token TEXT NULL,
    fcm_token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    UNIQUE KEY uq_comment_fcm_token (fcm_token_hash),
    KEY idx_comment_activity (updated_at_utc,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS android_comment_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    conversation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    client_message_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    author VARCHAR(5) NOT NULL,
    body TEXT NOT NULL,
    payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at_utc VARCHAR(20) CHARACTER SET ascii NOT NULL,
    redacted TINYINT(1) NOT NULL DEFAULT 0,
    fcm_status VARCHAR(16) NULL,
    fcm_attempts INT UNSIGNED NOT NULL DEFAULT 0,
    fcm_next_attempt BIGINT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_comment_message (conversation_id,client_message_id),
    KEY idx_comment_messages (conversation_id,id),
    KEY idx_comment_fcm (fcm_status,fcm_next_attempt),
    CONSTRAINT fk_comment_conversation FOREIGN KEY (conversation_id) REFERENCES android_comment_conversations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS android_comment_technical (
    message_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    technical_json TEXT NOT NULL,
    CONSTRAINT fk_comment_technical FOREIGN KEY (message_id) REFERENCES android_comment_messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
