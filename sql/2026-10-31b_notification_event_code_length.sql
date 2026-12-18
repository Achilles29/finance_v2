-- Existing monthly attendance event has 35 characters. Keep its full identity.
ALTER TABLE app_notification_rule MODIFY COLUMN event_code VARCHAR(64) NOT NULL;
ALTER TABLE app_notification_queue MODIFY COLUMN event_code VARCHAR(64) NOT NULL;

-- Non-strict installations may have truncated the old event. Preserve its settings
-- only when no correctly named rule already exists; never overwrite a newer rule.
UPDATE app_notification_rule old
LEFT JOIN app_notification_rule full_rule
  ON full_rule.channel=old.channel AND full_rule.event_code='ATTENDANCE_MISSING_CHECKOUT_MONTHLY'
SET old.event_code='ATTENDANCE_MISSING_CHECKOUT_MONTHLY'
WHERE old.event_code='ATTENDANCE_MISSING_CHECKOUT_MONT' AND full_rule.channel IS NULL;
UPDATE app_notification_queue
SET event_code='ATTENDANCE_MISSING_CHECKOUT_MONTHLY'
WHERE event_code='ATTENDANCE_MISSING_CHECKOUT_MONT';
