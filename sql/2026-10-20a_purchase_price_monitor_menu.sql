SET NAMES utf8mb4;

START TRANSACTION;

INSERT INTO sys_page (page_code, page_name, module, description, is_active)
VALUES (
  'purchase.material.price_monitor',
  'Pantau Perubahan Harga',
  'PURCHASE',
  'Membandingkan harga purchase terbaru dengan transaksi sebelumnya dan rerata lima pembelian terakhir.',
  1
)
ON DUPLICATE KEY UPDATE
  page_name = VALUES(page_name),
  module = VALUES(module),
  description = VALUES(description),
  is_active = VALUES(is_active),
  updated_at = CURRENT_TIMESTAMP;

INSERT INTO sys_menu (menu_code, menu_label, icon, url, page_id, sort_order, is_active, sidebar_type, parent_id)
SELECT
  'purchase.material.price_monitor',
  'Pantau Perubahan Harga',
  'ri-line-chart-line',
  '/purchase/item-price-monitor',
  page.id,
  6,
  1,
  'MAIN',
  parent.id
FROM sys_page page
JOIN sys_menu parent ON parent.menu_code = 'grp.purchase' AND parent.is_active = 1
WHERE page.page_code = 'purchase.material.price_monitor'
ON DUPLICATE KEY UPDATE
  menu_label = VALUES(menu_label),
  icon = VALUES(icon),
  url = VALUES(url),
  page_id = VALUES(page_id),
  parent_id = VALUES(parent_id),
  sort_order = VALUES(sort_order),
  is_active = VALUES(is_active),
  updated_at = CURRENT_TIMESTAMP;

INSERT INTO auth_role_permission (
  role_id, page_id, can_view, can_create, can_edit, can_delete, can_export, created_at
)
SELECT
  rp.role_id, target.id, rp.can_view, 0, 0, 0, rp.can_export, NOW()
FROM auth_role_permission rp
JOIN sys_page source ON source.id = rp.page_id AND source.page_code = 'purchase.material.price_history'
JOIN sys_page target ON target.page_code = 'purchase.material.price_monitor'
ON DUPLICATE KEY UPDATE
  can_view = VALUES(can_view),
  can_export = VALUES(can_export),
  updated_at = CURRENT_TIMESTAMP;

UPDATE sys_menu menu
JOIN sys_menu parent ON parent.id = menu.parent_id AND parent.menu_code = 'grp.purchase'
SET menu.sort_order = CASE menu.menu_code
      WHEN 'purchase.material.price_history' THEN 5
      WHEN 'purchase.material.price_monitor' THEN 6
      WHEN 'purchase.report' THEN 7
      WHEN 'purchase.order.log' THEN 8
      WHEN 'purchase.reclassify-profile-domain' THEN 9
      WHEN 'purchase.rebuild.impact' THEN 10
      ELSE menu.sort_order
    END,
    menu.updated_at = CURRENT_TIMESTAMP
WHERE menu.menu_code IN (
  'purchase.material.price_history', 'purchase.material.price_monitor',
  'purchase.report', 'purchase.order.log', 'purchase.reclassify-profile-domain',
  'purchase.rebuild.impact'
);

COMMIT;

SELECT page.page_code, menu.menu_label, menu.url, menu.sort_order
FROM sys_page page
JOIN sys_menu menu ON menu.page_id = page.id
WHERE page.page_code = 'purchase.material.price_monitor';
