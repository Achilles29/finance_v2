CREATE TABLE IF NOT EXISTS web_traffic_daily (
  metric_date DATE NOT NULL,
  dimension VARCHAR(24) NOT NULL,
  bucket VARCHAR(80) NOT NULL,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  visitor_estimate INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY(metric_date,dimension,bucket)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS web_traffic_refresh (
  id INT NOT NULL PRIMARY KEY,
  refreshed_at DATETIME NOT NULL,
  first_date DATE NULL,
  last_date DATE NULL
) ENGINE=InnoDB;
START TRANSACTION;
INSERT INTO sys_page(page_code,page_name,module,matrix_group,description,is_active)
VALUES ('website.analytics','Statistik Pengunjung','WEBSITE','WEBSITE','Statistik trafik publik Namua dan Roastery.',1)
ON DUPLICATE KEY UPDATE page_name=VALUES(page_name),is_active=1;
INSERT INTO sys_menu(parent_id,menu_code,menu_label,icon,url,page_id,sort_order,is_active,sidebar_type)
SELECT m.parent_id,'website.analytics','Statistik Pengunjung','ri-bar-chart-grouped-line','/landing-page/analytics',p.id,m.sort_order+1,1,'MAIN'
FROM sys_menu m JOIN sys_page p ON p.page_code='website.analytics'
WHERE m.menu_code='website.landing_page'
ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),url=VALUES(url),page_id=VALUES(page_id),is_active=1;
INSERT IGNORE INTO auth_role_permission(role_id,page_id,can_view,can_create,can_edit,can_delete,can_export,created_at)
SELECT rp.role_id,p.id,rp.can_view,0,0,0,0,NOW()
FROM auth_role_permission rp JOIN sys_page old ON old.id=rp.page_id AND old.page_code='landing_page.index'
JOIN sys_page p ON p.page_code='website.analytics';
COMMIT;
