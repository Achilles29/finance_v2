CREATE TABLE IF NOT EXISTS menu_book_manual_page (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 division_id BIGINT UNSIGNED NULL,
 category_id BIGINT UNSIGNED NULL,
 sort_order INT NOT NULL DEFAULT 0,
 title VARCHAR(120) NOT NULL,
 design_json LONGTEXT NOT NULL,
 items_json LONGTEXT NOT NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 updated_by BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_manual_menu_order (sort_order,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS menu_book_manual_seed (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 seeded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO sys_page (page_code,page_name,module,matrix_group,description,is_active)
VALUES ('menu_book.manual.index','Buku Menu Studio','MENU_BOOK','MASTER','Editor buku menu dan ekspor PDF setiap halaman.',1)
ON DUPLICATE KEY UPDATE page_name=VALUES(page_name),is_active=1;
INSERT INTO sys_menu (parent_id,menu_code,menu_label,icon,url,page_id,sort_order,is_active,sidebar_type)
SELECT m.id,'menu_book.manual','Buku Menu Studio','ri-layout-masonry-line','/menu-book/studio',p.id,2,1,'MAIN' FROM sys_menu m JOIN sys_page p ON p.page_code='menu_book.manual.index' WHERE m.menu_code='grp.menu_book'
ON DUPLICATE KEY UPDATE menu_label=VALUES(menu_label),url=VALUES(url),page_id=VALUES(page_id),parent_id=VALUES(parent_id),is_active=1;
INSERT IGNORE INTO auth_role_permission (role_id,page_id,can_view,can_create,can_edit,can_delete,can_export,created_at)
SELECT a.role_id,p.id,a.can_view,a.can_create,a.can_edit,a.can_delete,a.can_export,NOW() FROM auth_role_permission a JOIN sys_page old ON old.id=a.page_id AND old.page_code='menu_book.index' JOIN sys_page p ON p.page_code='menu_book.manual.index';
UPDATE auth_role r JOIN auth_role_permission a ON a.role_id=r.id JOIN sys_page p ON p.id=a.page_id SET r.permissions_updated_at=NOW() WHERE p.page_code='menu_book.manual.index';
