<?php

declare(strict_types=1);
function commentsTestDatabase(string $dsn='sqlite::memory:'):PDO
{
    $db=new PDO($dsn,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$db->exec('PRAGMA foreign_keys=ON');
    $db->exec("CREATE TABLE android_comment_conversations(id TEXT PRIMARY KEY,credential_hash TEXT,nickname TEXT,blocked INTEGER NOT NULL DEFAULT 0,status TEXT NOT NULL DEFAULT 'open',created_at_utc TEXT NOT NULL,updated_at_utc TEXT NOT NULL,last_user_id INTEGER NOT NULL DEFAULT 0,last_admin_id INTEGER NOT NULL DEFAULT 0,last_message_id INTEGER NOT NULL DEFAULT 0,admin_read_through INTEGER NOT NULL DEFAULT 0,user_read_through INTEGER NOT NULL DEFAULT 0,history_revision INTEGER NOT NULL DEFAULT 0,notifications_enabled INTEGER NOT NULL DEFAULT 0,fcm_token TEXT,fcm_token_hash TEXT UNIQUE);
    CREATE TABLE android_comment_messages(id INTEGER PRIMARY KEY AUTOINCREMENT,conversation_id TEXT NOT NULL REFERENCES android_comment_conversations(id) ON DELETE CASCADE,client_message_id TEXT NOT NULL,author TEXT NOT NULL,body TEXT NOT NULL,payload_hash TEXT,created_at_utc TEXT NOT NULL,redacted INTEGER NOT NULL DEFAULT 0,fcm_status TEXT,fcm_attempts INTEGER NOT NULL DEFAULT 0,fcm_next_attempt INTEGER NOT NULL DEFAULT 0,UNIQUE(conversation_id,client_message_id));
    CREATE TABLE android_comment_technical(message_id INTEGER PRIMARY KEY REFERENCES android_comment_messages(id) ON DELETE CASCADE,technical_json TEXT NOT NULL)");
    $db->exec("CREATE TABLE android_service_state(id INTEGER PRIMARY KEY,config_revision INTEGER,notices_revision INTEGER);
    INSERT INTO android_service_state VALUES(1,1,0);
    CREATE TABLE android_config_revisions(revision INTEGER PRIMARY KEY,issued_at_utc TEXT,settings_json TEXT,restored_from INTEGER)");
    $db->prepare('INSERT INTO android_config_revisions VALUES(1,?,?,NULL)')->execute(['2026-11-01T00:00:00Z',json_encode([
        'compatibility'=>['min_version_code'=>1], 'weather'=>['mode'=>'direct','automatic_proxy_fallback'=>true], 'play_review'=>['enabled'=>false]
    ])]);
    return $db;
}
