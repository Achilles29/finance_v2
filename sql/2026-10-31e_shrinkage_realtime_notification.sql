-- Realtime per newly posted division document, no historical replay.
ALTER TABLE app_notification_rule ADD COLUMN IF NOT EXISTS event_start_at DATETIME NULL AFTER order_start_id;
START TRANSACTION;
INSERT IGNORE INTO app_notification_rule
    (channel,event_code,is_enabled,order_start_id,event_start_at,targets_json,delivery_mode,interval_minutes,send_at_time,updated_at)
SELECT channel,'SHRINKAGE_POSTED',IF(is_enabled=1 AND JSON_VALID(targets_json) AND JSON_LENGTH(targets_json)>0,1,0),
    0,NOW(),targets_json,'REALTIME',5,'20:00:00',NOW()
FROM app_notification_rule WHERE event_code='STOCK_ADJUSTMENT_POSTED';
INSERT IGNORE INTO app_notification_rule
    (channel,event_code,is_enabled,order_start_id,event_start_at,targets_json,delivery_mode,interval_minutes,send_at_time,updated_at)
VALUES ('WA','SHRINKAGE_POSTED',0,0,NOW(),'{}','REALTIME',5,'20:00:00',NOW()),
       ('TELEGRAM','SHRINKAGE_POSTED',0,0,NOW(),'{}','REALTIME',5,'20:00:00',NOW());
COMMIT;
