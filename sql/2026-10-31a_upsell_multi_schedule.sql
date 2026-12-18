-- Additive only. Existing recipients, schedules and stock are preserved.
ALTER TABLE app_notification_rule ADD COLUMN IF NOT EXISTS send_at_times_json TEXT NULL AFTER send_at_time;

CREATE TABLE IF NOT EXISTS pos_upsell_rule (
  stock_domain VARCHAR(12) NOT NULL,
  source_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  division_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  trigger_mode VARCHAR(12) NOT NULL DEFAULT 'AUTO',
  age_days INT UNSIGNED NOT NULL DEFAULT 14,
  idle_days INT UNSIGNED NOT NULL DEFAULT 7,
  near_expiry_days INT UNSIGNED NOT NULL DEFAULT 3,
  updated_by BIGINT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (stock_domain,source_id,division_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pos_upsell_rule_audit (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  actor_id BIGINT UNSIGNED NULL,
  before_json LONGTEXT NOT NULL,
  after_json LONGTEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO pos_upsell_rule (stock_domain,source_id,division_id,age_days,idle_days,near_expiry_days)
VALUES ('MATERIAL',0,0,14,7,3),('COMPONENT',0,0,7,3,2);

START TRANSACTION;
INSERT INTO sys_page (page_code,page_name,module,description,is_active)
VALUES ('pos.upsell.index','Prioritas Upsell','POS','Rekomendasi penawaran berdasarkan lot bahan utama/component tersisa per divisi.',1)
ON DUPLICATE KEY UPDATE page_name=VALUES(page_name),description=VALUES(description);
INSERT INTO sys_menu (parent_id,menu_code,menu_label,icon,url,page_id,sort_order,is_active,sidebar_type)
SELECT parent.id,'pos.upsell','Prioritas Upsell','ri-focus-3-line','/pos/upsell',p.id,5,1,'MAIN'
FROM sys_menu parent JOIN sys_page p ON p.page_code='pos.upsell.index'
WHERE parent.menu_code='grp.pos'
ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),url=VALUES(url),page_id=VALUES(page_id);
-- Initially inherit view access only. Editing rules is explicitly assigned via RBAC.
INSERT IGNORE INTO auth_role_permission (role_id,page_id,can_view,can_create,can_edit,can_delete,can_export,created_at)
SELECT rp.role_id,p.id,rp.can_view,0,0,0,0,NOW()
FROM auth_role_permission rp JOIN sys_page old ON old.id=rp.page_id AND old.page_code='pos.stock.live.index'
JOIN sys_page p ON p.page_code='pos.upsell.index';
-- Do not opt existing channels into broadcasts automatically.
INSERT IGNORE INTO app_notification_rule (channel,event_code,is_enabled,order_start_id,targets_json,delivery_mode,interval_minutes,send_at_time,send_at_times_json,updated_at)
VALUES ('WA','UPSELL_PRIORITY',0,0,'{}','SCHEDULED',1440,'10:00:00','["10:00","17:00"]',NOW()),
       ('TELEGRAM','UPSELL_PRIORITY',0,0,'{}','SCHEDULED',1440,'10:00:00','["10:00","17:00"]',NOW());
COMMIT;
