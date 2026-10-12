-- Attendance matrix uses the existing attendance.daily.index permission.
INSERT INTO sys_menu (parent_id,menu_code,menu_label,icon,url,page_id,sort_order,is_active,sidebar_type)
SELECT parent.id,'hr.attendance-matrix','Rekap Kehadiran Bulanan','ri-calendar-check-line','/attendance/recap',page.id,1,1,'MAIN'
FROM sys_menu parent
JOIN sys_page page ON page.page_code='attendance.daily.index'
WHERE parent.menu_code='attend.report'
ON DUPLICATE KEY UPDATE menu_label=VALUES(menu_label),icon=VALUES(icon),url=VALUES(url),page_id=VALUES(page_id),is_active=1;
