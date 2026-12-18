-- Read-only reporting module; no inventory or transaction changes.
START TRANSACTION;
INSERT INTO sys_page (page_code,page_name,module,description,is_active)
VALUES ('inventory.shrinkage.index','Analisa Penyusutan','INVENTORY','Rasio spoil/waste/koreksi minus terhadap pembelian, produksi, penerimaan dan pemakaian.',1)
ON DUPLICATE KEY UPDATE page_name=VALUES(page_name),description=VALUES(description);
INSERT INTO sys_menu (parent_id,menu_code,menu_label,icon,url,page_id,sort_order,is_active,sidebar_type)
SELECT parent.id,'inventory.shrinkage','Analisa Penyusutan','ri-pie-chart-2-line','/inventory/shrinkage',p.id,35,1,'MAIN'
FROM sys_menu parent JOIN sys_page p ON p.page_code='inventory.shrinkage.index'
WHERE parent.menu_code='grp.inventory'
ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),url=VALUES(url),page_id=VALUES(page_id);
INSERT IGNORE INTO auth_role_permission (role_id,page_id,can_view,can_create,can_edit,can_delete,can_export,created_at)
SELECT rp.role_id,p.id,rp.can_view,0,0,0,0,NOW()
FROM auth_role_permission rp JOIN sys_page old ON old.id=rp.page_id AND old.page_code='purchase.stock.division.movement.index'
JOIN sys_page p ON p.page_code='inventory.shrinkage.index';
COMMIT;
