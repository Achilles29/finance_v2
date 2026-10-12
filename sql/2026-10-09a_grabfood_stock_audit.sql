-- Audit-only GrabFood menu availability reconciliation. No platform menu is mutated.
CREATE TABLE IF NOT EXISTS pos_grabfood_store (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  outlet_id BIGINT UNSIGNED NOT NULL,
  merchant_id VARCHAR(100) NULL,
  store_label VARCHAR(150) NOT NULL,
  is_active TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pos_grabfood_store_outlet (outlet_id),
  UNIQUE KEY uq_pos_grabfood_store_merchant (merchant_id),
  CONSTRAINT fk_pos_grabfood_store_outlet FOREIGN KEY (outlet_id) REFERENCES pos_outlet(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pos_grabfood_product_map (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  store_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  grab_item_id VARCHAR(120) NOT NULL,
  grab_item_name VARCHAR(180) NOT NULL,
  is_active TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pos_grabfood_map_remote (store_id,grab_item_id),
  KEY idx_pos_grabfood_map_product (product_id,is_active),
  CONSTRAINT fk_pos_grabfood_map_store FOREIGN KEY (store_id) REFERENCES pos_grabfood_store(id) ON DELETE CASCADE,
  CONSTRAINT fk_pos_grabfood_map_product FOREIGN KEY (product_id) REFERENCES mst_product(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pos_grabfood_stock_check (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  store_id BIGINT UNSIGNED NOT NULL,
  source_type ENUM('MANUAL_CSV','PARTNER_API') NOT NULL DEFAULT 'MANUAL_CSV',
  snapshot_at DATETIME NOT NULL,
  snapshot_hash CHAR(64) NOT NULL,
  row_count INT UNSIGNED NOT NULL DEFAULT 0,
  mismatch_count INT UNSIGNED NOT NULL DEFAULT 0,
  unmapped_count INT UNSIGNED NOT NULL DEFAULT 0,
  imported_by_user_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pos_grabfood_check_store_time (store_id,snapshot_at,id),
  CONSTRAINT fk_pos_grabfood_check_store FOREIGN KEY (store_id) REFERENCES pos_grabfood_store(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pos_grabfood_stock_check_line (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  check_id BIGINT UNSIGNED NOT NULL,
  mapping_id BIGINT UNSIGNED NULL,
  grab_item_id VARCHAR(120) NOT NULL,
  grab_item_name VARCHAR(180) NOT NULL,
  grab_status ENUM('AVAILABLE','OUT_OF_STOCK','UNKNOWN') NOT NULL,
  system_status ENUM('AVAILABLE','OUT_OF_STOCK','UNKNOWN') NOT NULL,
  expected_qty DECIMAL(18,4) NULL,
  result_status ENUM('MATCH','MISMATCH','UNMAPPED','UNKNOWN') NOT NULL,
  is_new_mismatch TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pos_grabfood_check_remote (check_id,grab_item_id),
  KEY idx_pos_grabfood_check_line_result (check_id,result_status),
  CONSTRAINT fk_pos_grabfood_check_line_check FOREIGN KEY (check_id) REFERENCES pos_grabfood_stock_check(id) ON DELETE CASCADE,
  CONSTRAINT fk_pos_grabfood_check_line_mapping FOREIGN KEY (mapping_id) REFERENCES pos_grabfood_product_map(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sys_page (page_code,page_name,module,matrix_group,description,is_active)
VALUES ('pos.grabfood.stock.audit','Audit Stok GrabFood','POS','POS','Pemetaan dan rekonsiliasi status menu GrabFood terhadap availability POS; audit-only.',1)
ON DUPLICATE KEY UPDATE page_name=VALUES(page_name),module=VALUES(module),matrix_group=VALUES(matrix_group),description=VALUES(description),is_active=1;

INSERT INTO sys_menu (parent_id,menu_code,menu_label,icon,url,page_id,sort_order,is_active,sidebar_type)
SELECT parent.id,'pos.grabfood.stock.audit','Audit Stok GrabFood','ri-scales-3-line','/pos/grabfood-stock',page.id,6,1,'MAIN'
FROM sys_menu parent JOIN sys_page page ON page.page_code='pos.grabfood.stock.audit'
WHERE parent.menu_code='pos.group.channel'
ON DUPLICATE KEY UPDATE menu_label=VALUES(menu_label),icon=VALUES(icon),url=VALUES(url),page_id=VALUES(page_id),sort_order=VALUES(sort_order),is_active=1,sidebar_type='MAIN',parent_id=VALUES(parent_id);

INSERT INTO auth_role_permission (role_id,page_id,can_view,can_create,can_edit,can_delete,can_export)
SELECT permission.role_id,new_page.id,permission.can_view,permission.can_create,permission.can_edit,0,permission.can_export
FROM auth_role_permission permission
JOIN sys_page old_page ON old_page.id=permission.page_id AND old_page.page_code='pos.online_food.index'
JOIN sys_page new_page ON new_page.page_code='pos.grabfood.stock.audit'
WHERE NOT EXISTS (SELECT 1 FROM auth_role_permission existing WHERE existing.role_id=permission.role_id AND existing.page_id=new_page.id);

INSERT INTO auth_role_permission (role_id,page_id,can_view,can_create,can_edit,can_delete,can_export)
SELECT role.id,page.id,1,1,1,0,0 FROM auth_role role JOIN sys_page page ON page.page_code='pos.grabfood.stock.audit'
WHERE role.role_code='SUPERADMIN'
ON DUPLICATE KEY UPDATE can_view=1,can_create=1,can_edit=1;

UPDATE auth_role role JOIN auth_role_permission permission ON permission.role_id=role.id
JOIN sys_page page ON page.id=permission.page_id AND page.page_code='pos.grabfood.stock.audit'
SET role.permissions_updated_at=CURRENT_TIMESTAMP;
