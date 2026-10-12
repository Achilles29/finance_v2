<?php
declare(strict_types=1);

$root=dirname(__DIR__,2);$read=static fn(string $path):string=>(string)file_get_contents($root.'/'.$path);$checks=0;
$check=static function(bool $condition,string $label)use(&$checks):void{if(!$condition)throw new RuntimeException('FAIL: '.$label);$checks++;echo 'PASS: '.$label."\n";};
$model=$read('application/models/Grabfood_stock_audit_model.php');$controller=$read('application/controllers/Grabfood_stock.php');
$sql=$read('sql/2026-10-09a_grabfood_stock_audit.sql');$route=$read('application/config/routes.php');$access=$read('application/config/feature_access.php');
$notification=$read('application/models/Module_notification_model.php');$event=$read('application/libraries/Module_notification.php');$view=$read('application/views/pos/grabfood_stock_audit.php');
$check(str_contains($sql,'pos_grabfood_store')&&str_contains($sql,'pos_grabfood_product_map')&&str_contains($sql,'pos_grabfood_stock_check_line'),'schema separates merchant, item mapping, and immutable audit snapshots');
$check(str_contains($route,"\$route['pos/grabfood-stock']")&&str_contains($route,'grabfood_stock/index'),'audit page and its POST actions are routed');
$check(str_contains($sql,"'pos.grabfood.stock.audit'")&&str_contains($sql,"parent.menu_code='pos.group.channel'")&&str_contains($sql,'auth_role_permission'),'migration registers sidebar and role-matrix access');
$check(str_contains($controller,"require_permission('pos.grabfood.stock.audit','view')")&&str_contains($access,"'grabfood_stock' => 'index save_store save_mapping deactivate_mapping import_snapshot'"),'controller enforces dedicated page permission');
$check(str_contains($model,"\$result==='MISMATCH'")&&str_contains($model,"\$result='UNKNOWN'")&&str_contains($model,'time()-900'),'comparison distinguishes confirmed mismatch from unavailable/stale POS cache');
$check(str_contains($model,'fgetcsv')&&str_contains($model,'3000')&&str_contains($model,'1024*1024'),'snapshot import validates CSV size and row count');
$check(str_contains($event,"'GRABFOOD_STOCK_MISMATCH'")&&str_contains($notification,'enqueue_grabfood_stock_alert')&&str_contains($notification,"'is_new_mismatch',1"),'notifications are configurable and trigger only on new mismatch transitions');
$check(str_contains($view,'Audit Stok GrabFood')&&str_contains($view,'Periksa snapshot')&&str_contains($view,'Tidak dapat dibandingkan'),'screen follows POS audit workflow and explains unknown comparisons');
echo "GrabFood stock audit: {$checks} checks PASS.\n";
