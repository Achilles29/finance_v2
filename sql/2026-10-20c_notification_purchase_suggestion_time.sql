-- Configurable daily dispatch time for the purchase suggestion notification.
ALTER TABLE app_notification_rule
  ADD COLUMN IF NOT EXISTS send_at_time TIME NULL AFTER interval_minutes;

UPDATE app_notification_rule
SET send_at_time = '20:00:00'
WHERE event_code = 'PURCHASE_SUGGESTION' AND send_at_time IS NULL;
