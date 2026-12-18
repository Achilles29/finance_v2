-- Online shop journey records are informational; real order/payment state stays in shop_roastery_order.
CREATE TABLE IF NOT EXISTS shop_online_visit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 token_hash CHAR(64) NOT NULL,
 ip_address VARCHAR(45) NOT NULL DEFAULT '',
 customer_name VARCHAR(100) NOT NULL DEFAULT '',
 order_id BIGINT UNSIGNED NULL,
 last_event VARCHAR(32) NOT NULL DEFAULT 'PAGE_VIEW',
 cart_json TEXT NULL,
 first_seen DATETIME NOT NULL,
 last_seen DATETIME NOT NULL,
 PRIMARY KEY(id), UNIQUE KEY uq_shop_visit_token(token_hash),
 UNIQUE KEY uq_shop_visit_order(order_id), KEY idx_shop_visit_seen(last_seen,id),
 CONSTRAINT fk_shop_visit_order FOREIGN KEY(order_id) REFERENCES shop_roastery_order(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS shop_online_visit_event (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 visit_id BIGINT UNSIGNED NOT NULL,
 event_code VARCHAR(32) NOT NULL,
 product_id BIGINT UNSIGNED NULL,
 cart_json TEXT NULL,
 created_at DATETIME NOT NULL,
 PRIMARY KEY(id), KEY idx_shop_event_visit(visit_id,id),
 CONSTRAINT fk_shop_event_visit FOREIGN KEY(visit_id) REFERENCES shop_online_visit(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO sys_page (page_code,page_name,module,matrix_group,description,is_active)
VALUES ('pos.online_shop.index','Online Shop','POS','POS','Pemantauan kunjungan dan pesanan online shop',1)
ON DUPLICATE KEY UPDATE page_name=VALUES(page_name),is_active=1;
INSERT INTO sys_menu (parent_id,menu_code,menu_label,icon,url,page_id,sort_order,is_active,sidebar_type)
SELECT parent.id,'pos.online_shop.index','Online Shop','ri-shopping-bag-3-line','/pos/online-shop',page.id,4,1,'MAIN'
FROM sys_menu parent JOIN sys_page page ON page.page_code='pos.online_shop.index'
WHERE parent.menu_code='pos.group.channel'
ON DUPLICATE KEY UPDATE menu_label=VALUES(menu_label),icon=VALUES(icon),url=VALUES(url),page_id=VALUES(page_id),is_active=1,parent_id=VALUES(parent_id);
INSERT INTO auth_role_permission (role_id,page_id,can_view,can_create,can_edit,can_delete,can_export)
SELECT p.role_id,n.id,p.can_view,0,p.can_edit,0,0 FROM auth_role_permission p
JOIN sys_page old ON old.id=p.page_id AND old.page_code='pos.online_food.index'
JOIN sys_page n ON n.page_code='pos.online_shop.index'
WHERE NOT EXISTS (SELECT 1 FROM auth_role_permission e WHERE e.role_id=p.role_id AND e.page_id=n.id);
INSERT INTO auth_role_permission (role_id,page_id,can_view,can_create,can_edit,can_delete,can_export)
SELECT r.id,p.id,1,0,1,0,0 FROM auth_role r JOIN sys_page p ON p.page_code='pos.online_shop.index' WHERE r.role_code='SUPERADMIN'
ON DUPLICATE KEY UPDATE can_view=1,can_edit=1;
UPDATE auth_role r JOIN auth_role_permission p ON p.role_id=r.id JOIN sys_page s ON s.id=p.page_id AND s.page_code='pos.online_shop.index' SET r.permissions_updated_at=CURRENT_TIMESTAMP;
