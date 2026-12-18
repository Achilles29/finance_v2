SET NAMES utf8mb4;

START TRANSACTION;

ALTER TABLE mst_purchase_catalog
  ADD COLUMN online_eligible TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active;

CREATE TABLE IF NOT EXISTS pur_purchase_online_offer (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  catalog_id BIGINT UNSIGNED NOT NULL,
  shop_name VARCHAR(100) NOT NULL,
  listing_title VARCHAR(180) DEFAULT NULL,
  product_url VARCHAR(1000) NOT NULL,
  price DECIMAL(18,2) NOT NULL,
  shipping_fee DECIMAL(18,2) NOT NULL DEFAULT 0,
  package_content_qty DECIMAL(18,4) NOT NULL DEFAULT 1,
  notes VARCHAR(255) DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pur_purchase_online_offer_catalog (catalog_id,is_active),
  CONSTRAINT fk_pur_purchase_online_offer_catalog
    FOREIGN KEY (catalog_id) REFERENCES mst_purchase_catalog(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO sys_page (page_code,page_name,module,description,is_active)
VALUES ('purchase.material.purchase_database.index','Database Purchase','PURCHASE',
  'Spreadsheet pembanding harga vendor purchase dan penawaran online per barang.',1)
ON DUPLICATE KEY UPDATE page_name=VALUES(page_name),module=VALUES(module),description=VALUES(description),is_active=1,updated_at=CURRENT_TIMESTAMP;

INSERT INTO sys_menu (menu_code,menu_label,icon,url,page_id,sort_order,is_active,sidebar_type,parent_id)
SELECT 'purchase.material.purchase_database','Database Purchase','ri ri-database-2-line','/purchase/database',p.id,7,1,'MAIN',parent.id
FROM sys_page p JOIN sys_menu parent ON parent.menu_code='grp.purchase' AND parent.is_active=1
WHERE p.page_code='purchase.material.purchase_database.index'
ON DUPLICATE KEY UPDATE menu_label=VALUES(menu_label),icon=VALUES(icon),url=VALUES(url),page_id=VALUES(page_id),
 parent_id=VALUES(parent_id),sort_order=VALUES(sort_order),is_active=1,updated_at=CURRENT_TIMESTAMP;

UPDATE sys_menu menu
JOIN sys_menu parent ON parent.id=menu.parent_id AND parent.menu_code='grp.purchase'
SET menu.sort_order=CASE menu.menu_code
  WHEN 'purchase.material.price_history' THEN 5
  WHEN 'purchase.material.price_monitor' THEN 6
  WHEN 'purchase.material.purchase_database' THEN 7
  WHEN 'purchase.report' THEN 8
  WHEN 'purchase.order.log' THEN 9
  WHEN 'purchase.reclassify-profile-domain' THEN 10
  WHEN 'purchase.rebuild.impact' THEN 11
  ELSE menu.sort_order END,
  menu.updated_at=CURRENT_TIMESTAMP
WHERE menu.menu_code IN ('purchase.material.price_history','purchase.material.price_monitor',
 'purchase.material.purchase_database','purchase.report','purchase.order.log',
 'purchase.reclassify-profile-domain','purchase.rebuild.impact');

INSERT INTO auth_role_permission (role_id,page_id,can_view,can_create,can_edit,can_delete,can_export,created_at)
SELECT rp.role_id,target.id,rp.can_view,rp.can_create,rp.can_edit,rp.can_delete,rp.can_export,NOW()
FROM auth_role_permission rp
JOIN sys_page source ON source.id=rp.page_id AND source.page_code='purchase.order.index'
JOIN sys_page target ON target.page_code='purchase.material.purchase_database.index'
ON DUPLICATE KEY UPDATE can_view=VALUES(can_view),can_create=VALUES(can_create),can_edit=VALUES(can_edit),
 can_delete=VALUES(can_delete),can_export=VALUES(can_export),updated_at=CURRENT_TIMESTAMP;

COMMIT;
