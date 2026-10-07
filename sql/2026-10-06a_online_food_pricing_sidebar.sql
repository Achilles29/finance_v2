-- Register the marketplace price calculator as a separate POS sidebar page.
-- Existing standalone Online Food settings/order permissions remain untouched.
INSERT INTO sys_page (page_code,page_name,module,matrix_group,description,is_active)
VALUES ('pos.online_food.pricing','Harga Ideal Online Food','POS','POS',
        'Kalkulasi harga marketplace, estimasi pencairan dan harga aman berbasis HPP live',1)
ON DUPLICATE KEY UPDATE page_name=VALUES(page_name),module=VALUES(module),
  matrix_group=VALUES(matrix_group),description=VALUES(description),is_active=1;

INSERT INTO sys_menu (parent_id,menu_code,menu_label,icon,url,page_id,sort_order,is_active,sidebar_type)
SELECT parent.id,'pos.online_food.pricing','Harga Ideal Online Food','ri-price-tag-3-line',
       '/pos/online-food/pricing',page.id,5,1,'MAIN'
FROM sys_menu parent JOIN sys_page page ON page.page_code='pos.online_food.pricing'
WHERE parent.menu_code='pos.group.channel'
ON DUPLICATE KEY UPDATE menu_label=VALUES(menu_label),icon=VALUES(icon),
  url=VALUES(url),page_id=VALUES(page_id),sort_order=VALUES(sort_order),
  is_active=1,sidebar_type='MAIN',parent_id=VALUES(parent_id);

-- Keep access aligned with each role's existing Online Food visibility/edit access.
INSERT INTO auth_role_permission (role_id,page_id,can_view,can_create,can_edit,can_delete,can_export)
SELECT permission.role_id,new_page.id,permission.can_view,0,permission.can_edit,0,permission.can_export
FROM auth_role_permission permission
JOIN sys_page old_page ON old_page.id=permission.page_id AND old_page.page_code='pos.online_food.index'
JOIN sys_page new_page ON new_page.page_code='pos.online_food.pricing'
WHERE NOT EXISTS (
  SELECT 1 FROM auth_role_permission existing
  WHERE existing.role_id=permission.role_id AND existing.page_id=new_page.id
);

INSERT INTO auth_role_permission (role_id,page_id,can_view,can_create,can_edit,can_delete,can_export)
SELECT role.id,page.id,1,0,1,0,0 FROM auth_role role
JOIN sys_page page ON page.page_code='pos.online_food.pricing'
WHERE role.role_code='SUPERADMIN'
ON DUPLICATE KEY UPDATE can_view=1,can_edit=1;

UPDATE auth_role role
JOIN auth_role_permission permission ON permission.role_id=role.id
JOIN sys_page page ON page.id=permission.page_id AND page.page_code='pos.online_food.pricing'
SET role.permissions_updated_at=CURRENT_TIMESTAMP;
