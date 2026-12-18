-- Allow any notification to use a daily send time in addition to realtime or interval mode.
ALTER TABLE app_notification_rule
  MODIFY COLUMN delivery_mode ENUM('REALTIME','PERIODIC','SCHEDULED') NOT NULL DEFAULT 'REALTIME';

UPDATE app_notification_rule
SET send_at_time = '20:00:00'
WHERE send_at_time IS NULL;

-- Preserve the existing purchase suggestion daily-time behavior under the shared mode.
UPDATE app_notification_rule
SET delivery_mode = 'SCHEDULED', interval_minutes = 1440
WHERE event_code = 'PURCHASE_SUGGESTION'
  AND delivery_mode = 'PERIODIC'
  AND interval_minutes = 1440;
