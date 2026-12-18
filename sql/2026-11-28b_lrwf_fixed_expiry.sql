START TRANSACTION;
UPDATE pos_voucher_campaign SET end_date='2026-12-12', valid_day_count=14
WHERE campaign_code IN ('LRWF-50K','LRWF-100K');
UPDATE pos_voucher_issue v
JOIN evt_lrwf_participant p ON p.voucher_issue_id=v.id
JOIN pos_voucher_campaign c ON c.id=v.campaign_id
SET v.expired_at='2026-12-12 23:59:59'
WHERE c.campaign_code IN ('LRWF-50K','LRWF-100K') AND v.voucher_status='OPEN';
COMMIT;
