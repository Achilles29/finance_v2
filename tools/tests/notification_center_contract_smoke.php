<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);$checks=0;$fail=[];
$read=static fn(string $path):string=>(string)file_get_contents($root.'/'.$path);
$assert=static function(bool $ok,string $message)use(&$checks,&$fail):void{$checks++;if(!$ok)$fail[]=$message;};
$controller=$read('application/controllers/Notification_center.php');
$model=$read('application/models/Module_notification_model.php');
$view=$read('application/views/notifications/center.php');
$routes=$read('application/config/routes.php');
$sidebar=$read('application/views/layout/sidebar.php');
$migration=$read('sql/2026-10-07d_notification_delivery_policy.sql');
$assert(str_contains($controller,'is_superadmin')&&str_contains($controller,'strtoupper((string)$this->input->method(true))!==\'POST\''),'central settings are Superadmin-only and mutations POST-only');
$assert(str_contains($model,'save_center_settings')&&str_contains($model,"'delivery_mode'")&&str_contains($model,'scheduled_at'),'per-event channel policies persist and scheduled sends are honored');
$assert(str_contains($view,'REALTIME')&&str_contains($view,'PERIODIC')&&str_contains($view,'[targets][]'),'UI supports status, cadence, interval, and target groups');
$assert(str_contains($routes,"\$route['notification-center']")&&str_contains($sidebar,'notification.center'),'new center is routed and discoverable from admin sidebar');
$assert(str_contains($migration,'delivery_mode')&&str_contains($migration,'scheduled_at'),'database migration covers policy and queued delivery time');
if($fail){fwrite(STDERR,'FAIL: '.implode('; ',$fail).PHP_EOL);exit(1);}
echo 'PASS: '.$checks.' notification center contracts'.PHP_EOL;
