-- Keep scheduled report scans to once daily without conflating them with the
-- per-minute channel worker heartbeat.
ALTER TABLE app_notification_rule
  ADD COLUMN IF NOT EXISTS last_report_scan_at DATETIME NULL AFTER last_worker_at;
