-- Additive and repeat-safe. Does not activate targets, schedules or notifications.
ALTER TABLE tg_target MODIFY target_type ENUM('GROUP','SUPERGROUP','CHANNEL','PRIVATE') NOT NULL;
ALTER TABLE tg_target ADD COLUMN IF NOT EXISTS allow_commands TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE tg_delivery_queue MODIFY report_type VARCHAR(64) NULL;
ALTER TABLE tg_delivery_queue ADD COLUMN IF NOT EXISTS command_text VARCHAR(500) NULL;
ALTER TABLE tg_delivery_queue ADD COLUMN IF NOT EXISTS reply_message_id BIGINT NULL;
ALTER TABLE tg_delivery_queue ADD COLUMN IF NOT EXISTS message_thread_id BIGINT NULL;
CREATE TABLE IF NOT EXISTS tg_chat_candidate (
    chat_id VARCHAR(32) NOT NULL PRIMARY KEY,
    target_type ENUM('GROUP','SUPERGROUP','CHANNEL','PRIVATE') NOT NULL,
    title VARCHAR(150) NOT NULL,
    seen_at DATETIME NOT NULL,
    KEY idx_tg_candidate_seen (seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
