<?php
declare(strict_types=1);
// Reuses only a disposable notification-test database, never application credentials.
if (PHP_SAPI!=='cli') exit(1);
$socket=$argv[1]??'';
if (!preg_match('~^/var/lib/finance-notification-test-[a-f0-9]{16}/db\.sock$~D',$socket)) throw new RuntimeException('Disposable test socket required.');
$root=dirname(__DIR__,2);define('BASEPATH',$root.'/system/');define('APPPATH',$root.'/application/');define('ENVIRONMENT','testing');
date_default_timezone_set('Asia/Jakarta');
function log_message($l,$m):void{if($l==='error')fwrite(STDERR,$m."\n");}
function is_php($v):bool{return version_compare(PHP_VERSION,$v,'>=');}
function show_error($m='',...$args):void{throw new RuntimeException((string)$m);}
function site_url($p=''):string{return 'https://fixture.invalid/'.$p;}
$ci=new stdClass();function &get_instance(){return $GLOBALS['ci'];}
$ci->load=new class{public function library($n){}public function model($n){}};
$ci->feature_gate=new class{public function decision($f,$c){return ['allowed'=>true];}};
require BASEPATH.'core/Model.php';require BASEPATH.'database/DB.php';
require APPPATH.'models/Module_notification_model.php';
require $root.'/tools/install/portable/PortableDatabase.php';
$pdo=new PDO('mysql:unix_socket='.$socket.';dbname=notification_fixture','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
foreach(['2026-10-07c_module_notification_report_scan_state.sql','2026-10-07d_notification_delivery_policy.sql','2026-10-20c_notification_purchase_suggestion_time.sql','2026-10-20f_notification_daily_schedule_all_events.sql','2026-10-31a_upsell_multi_schedule.sql','2026-10-31b_notification_event_code_length.sql'] as $file){
    foreach(PortableDatabase::statements(file_get_contents($root.'/sql/'.$file)) as $statement){$q=$pdo->query($statement);do{if($q->columnCount())$q->fetchAll();}while($q->nextRowset());$q->closeCursor();}
}
$ci->db=DB(['dbdriver'=>'mysqli','hostname'=>$socket,'username'=>'root','password'=>'','database'=>'notification_fixture','db_debug'=>false,'char_set'=>'utf8mb4'],true);
$model=new Module_notification_model();$checks=0;
$check=static function($ok,$label)use(&$checks){if(!$ok)throw new RuntimeException('FAIL '.$label);$checks++;echo 'PASS: '.$label."\n";};
$check($model->ready(),'migrated schema ready');
$pdo->exec("INSERT IGNORE INTO wa_group_map (id,group_key,group_name,group_jid,is_active) VALUES (1,'MULTI','Synthetic group','1200001@g.us',0)");
$input=[];
foreach(['WA','TELEGRAM'] as $channel)foreach(Module_notification::events($channel) as $event=>$name){
    $input[$channel][$event]=['mode'=>'REALTIME','interval'=>15,'send_at_times'=>['20:00'],'targets'=>[]];
}
$input['WA']['UPSELL_PRIORITY']=['enabled'=>'1','mode'=>'SCHEDULED','interval'=>1440,'send_at_times'=>['23:59','00:00','00:00'],'targets'=>['group:1']];
$model->save_center_settings($input,0);
$rule=$model->rules('WA')['UPSELL_PRIORITY'];
$check(Module_notification::rule_times($rule)===['00:00','23:59'],'multi-time settings persist sorted without duplicates');
$check($rule['send_at_time']==='00:00:00','legacy first time retained');
$check(empty($model->rules('TELEGRAM')['UPSELL_PRIORITY']['is_enabled']),'channels remain independent');
$before=$pdo->query('CHECKSUM TABLE app_notification_rule EXTENDED')->fetchAll();
$bad=$input;$bad['WA']['UPSELL_PRIORITY']['send_at_times']=['25:00'];
try{$model->save_center_settings($bad,0);throw new LogicException('Invalid time accepted');}catch(InvalidArgumentException $e){}
$check($before===$pdo->query('CHECKSUM TABLE app_notification_rule EXTENDED')->fetchAll(),'invalid settings leave database untouched');
$enqueue=new ReflectionMethod($model,'enqueue_report');$enqueue->setAccessible(true);
$id=(int)date('Ymd');$revision='fixture-'.bin2hex(random_bytes(4));
$check($enqueue->invoke($model,'WA','UPSELL_PRIORITY',$id,$revision,'Synthetic recommendation')===1,'report enqueues once for due slot');
$check($enqueue->invoke($model,'WA','UPSELL_PRIORITY',$id,$revision,'Synthetic recommendation')===0,'replay of same slot deduplicated by database');
$now=new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta'));
$alternate=$now->modify('-1 minute')->format('H:i');
if($alternate>'00:00' && $now->format('H:i')<'23:59'){
    $input['WA']['UPSELL_PRIORITY']['send_at_times']=['00:00',$alternate];$model->save_center_settings($input,0);
    $check($enqueue->invoke($model,'WA','UPSELL_PRIORITY',$id,$revision,'Synthetic recommendation')===1,'same report allowed at a different daily slot');
}
$rule=$model->rules('WA')['UPSELL_PRIORITY'];
$queue=$pdo->query("SELECT scheduled_at FROM app_notification_queue WHERE event_code='UPSELL_PRIORITY' ORDER BY id DESC LIMIT 1")->fetch();
$check($queue['scheduled_at']===null,'due report is not deferred to tomorrow');
$input['WA']['SELF_ORDER']=['enabled'=>'1','mode'=>'SCHEDULED','interval'=>1440,'send_at_times'=>['00:00','23:59'],'targets'=>['group:1']];$model->save_center_settings($input,0);
$direct=new ReflectionMethod($model,'enqueue');$direct->setAccessible(true);
$direct->invoke($model,'WA','SELF_ORDER',987654,'group:1',['destination'=>'1200001@g.us','label'=>'Fixture'],'Synthetic transaction',0,$revision);
$queue=$pdo->query("SELECT scheduled_at FROM app_notification_queue WHERE event_code='SELF_ORDER' AND source_id=987654 ORDER BY id DESC LIMIT 1")->fetch();
$check($queue['scheduled_at']===Module_notification::next_scheduled_at($model->rules('WA')['SELF_ORDER'],$now),'transaction queued for next configured time');
$check((int)$pdo->query("SELECT COUNT(*) FROM app_notification_queue WHERE status='SENT'")->fetchColumn()===0,'no synthetic messages dispatched');
echo "OK: $checks database checks; disposable only, no network sends.\n";
