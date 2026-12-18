-- Add the scheduled shift roster to the existing WhatsApp report scheduler.
ALTER TABLE wa_report_schedule
  MODIFY COLUMN report_type ENUM(
    'OMZET_TODAY','PURCHASE_TODAY','ADJUSTMENT_TODAY','PO_SR_TODAY','SHIFT_TODAY'
  ) NOT NULL;

INSERT INTO wa_report_schedule
  (name, report_type, template_id, group_id, send_time, date_offset_days, is_active, notes, created_by)
SELECT
  'Jadwal Shift Pegawai Hari Ini',
  'SHIFT_TODAY',
  t.id,
  g.id,
  '06:00:00',
  0,
  1,
  'Ringkasan jadwal shift hari ini; dikirim pukul 06.00 WIB.',
  0
FROM wa_template t
JOIN wa_group_map g ON g.is_active=1
  AND g.group_jid IS NOT NULL AND g.group_jid<>''
  AND LOWER(g.group_name) LIKE '%lapor%'
WHERE t.template_code='REPORT_DEFAULT' AND t.is_active=1
  AND NOT EXISTS (
    SELECT 1 FROM wa_report_schedule s
    WHERE s.report_type='SHIFT_TODAY'
      AND s.name='Jadwal Shift Pegawai Hari Ini'
      AND s.group_id=g.id
  )
ORDER BY g.id
LIMIT 1;
