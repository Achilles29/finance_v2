-- Reuse the existing online-order notification destinations as the starting
-- configuration. Existing Roastery rules are never overwritten.
INSERT IGNORE INTO app_notification_rule
  (channel, event_code, is_enabled, order_start_id, targets_json, delivery_mode, interval_minutes, send_at_time, send_at_times_json, updated_by, updated_at)
SELECT channel, 'ROASTERY_ORDER', is_enabled,
       (SELECT COALESCE(MAX(id), 0) FROM shop_roastery_order),
       targets_json, delivery_mode, interval_minutes, send_at_time, send_at_times_json, updated_by, NOW()
FROM app_notification_rule WHERE event_code = 'ONLINE_ORDER';
