<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$socket=$argv[1]??'';
if(!preg_match('~^/var/lib/finance-notification-test-[a-f0-9]{16}/db\.sock$~D',$socket))throw new RuntimeException('Disposable socket required');
$root=dirname(__DIR__,2);define('BASEPATH',$root.'/system/');define('APPPATH',$root.'/application/');define('ENVIRONMENT','testing');date_default_timezone_set('Asia/Jakarta');
function log_message($l,$m):void{if($l==='error')fwrite(STDERR,$m."\n");}function is_php($v):bool{return version_compare(PHP_VERSION,$v,'>=');}function show_error($m='',...$a):void{throw new RuntimeException((string)$m);}function site_url($p=''):string{return 'https://fixture.invalid/'.$p;}
$ci=new stdClass();function &get_instance(){return $GLOBALS['ci'];}
require BASEPATH.'core/Model.php';require BASEPATH.'database/DB.php';require APPPATH.'models/Module_notification_model.php';require APPPATH.'libraries/Shrinkage_policy.php';require $root.'/tools/install/portable/PortableDatabase.php';
$pdo=new PDO('mysql:unix_socket='.$socket,'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$name='shrinkage_notify_fixture_'.bin2hex(random_bytes(5));$pdo->exec("CREATE DATABASE `$name`");$pdo->exec("USE `$name`");
try {
    foreach(['app_notification_rule','app_notification_queue','wa_group_map'] as $table)$pdo->exec("CREATE TABLE `$table` LIKE notification_fixture.`$table`");
    $pdo->exec("CREATE TABLE pos_order(id INT PRIMARY KEY,status VARCHAR(30));CREATE TABLE inv_stock_adjustment(id INT PRIMARY KEY,status VARCHAR(20),stock_scope VARCHAR(20),division_id INT,posted_at DATETIME);CREATE TABLE inv_component_adjustment(id INT PRIMARY KEY,status VARCHAR(20),division_id INT,posted_at DATETIME)");
    $pdo->exec("CREATE TABLE inv_stock_adjustment_line(adjustment_id INT,qty_spoil_content DECIMAL(18,4) DEFAULT 0,qty_waste_content DECIMAL(18,4) DEFAULT 0,qty_variance_content DECIMAL(18,4) DEFAULT 0,qty_process_loss_content DECIMAL(18,4) DEFAULT 0);CREATE TABLE inv_component_adjustment_line(adjustment_id INT,qty_spoil DECIMAL(18,4) DEFAULT 0,qty_waste DECIMAL(18,4) DEFAULT 0,qty_adjust_neg DECIMAL(18,4) DEFAULT 0)");
    $pdo->exec("INSERT INTO wa_group_map(id,group_key,group_name,group_jid,is_active) VALUES(1,'TEST','Synthetic group','1200001@g.us',0)");
    $targets=json_encode(['group:1'=>['destination'=>'1200001@g.us','label'=>'Synthetic group']]);
    $st=$pdo->prepare("INSERT INTO app_notification_rule(channel,event_code,is_enabled,order_start_id,targets_json,delivery_mode,interval_minutes,updated_at) VALUES('WA','STOCK_ADJUSTMENT_POSTED',1,0,?,'REALTIME',5,NOW())");$st->execute([$targets]);
    foreach(PortableDatabase::statements(file_get_contents($root.'/sql/2026-10-31e_shrinkage_realtime_notification.sql')) as $s)$pdo->exec($s);
    $checks=0;$check=static function($ok,$label)use(&$checks){if(!$ok)throw new RuntimeException($label);$checks++;echo "PASS: $label\n";};
    $seed=$pdo->query("SELECT * FROM app_notification_rule WHERE channel='WA' AND event_code='SHRINKAGE_POSTED'")->fetch(PDO::FETCH_ASSOC);
    $check($seed['delivery_mode']==='REALTIME' && (int)$seed['is_enabled']===1 && $seed['targets_json']===$targets && $seed['event_start_at']!==null,'migration inherits only existing adjustment recipients in realtime');
    $check((int)$pdo->query("SELECT is_enabled FROM app_notification_rule WHERE channel='TELEGRAM' AND event_code='SHRINKAGE_POSTED'")->fetchColumn()===0,'unconfigured Telegram not activated');
    $pdo->exec("UPDATE app_notification_rule SET is_enabled=0 WHERE event_code<>'SHRINKAGE_POSTED';UPDATE app_notification_rule SET event_start_at='2026-10-01 00:00:00' WHERE event_code='SHRINKAGE_POSTED'");
    $pdo->exec("INSERT INTO inv_stock_adjustment VALUES (1,'POSTED','DIVISION',2,'2026-10-31 10:00:00'),(2,'DRAFT','DIVISION',2,NULL),(3,'POSTED','DIVISION',2,'2026-09-30 10:00:00'),(4,'POSTED','DIVISION',2,'2026-10-31 10:00:00'),(5,'POSTED','WAREHOUSE',2,'2026-10-31 10:00:00'),(6,'VOID','DIVISION',2,'2026-10-31 10:00:00');INSERT INTO inv_component_adjustment VALUES(1,'POSTED',2,'2026-10-31 10:00:00')");
    $pdo->exec("INSERT INTO inv_stock_adjustment_line(adjustment_id,qty_waste_content) VALUES(1,5),(2,5),(3,5),(4,0),(5,5),(6,5);INSERT INTO inv_component_adjustment_line(adjustment_id,qty_spoil) VALUES(1,3)");
    $ci->db=DB(['dbdriver'=>'mysqli','hostname'=>$socket,'username'=>'root','password'=>'','database'=>$name,'db_debug'=>false],true);
    $ci->load=new class{public function library($n){}public function model($n){}};
    $ci->feature_gate=new class{public function decision($f,$c){return ['allowed'=>true];}};
    // Real lot allocation and physical-count matching are covered by the lot and read-only probes.
    $ci->Shrinkage_report_model=new class{
        public int $changes=0;
        public function notification_snapshot($domain,$id){
            $qty=array_fill_keys(array_keys(Shrinkage_policy::LABELS),0.0);$qty['spoil']=3;$qty['purchase']=100;
            return ['domain'=>$domain,'from'=>'2026-10-01','to'=>'2026-10-31','header'=>['adjustment_no'=>'FIXTURE-'.$domain.$id,'adjustment_date'=>'2026-10-31'],
                'rows'=>[['name'=>'MILK '.$this->changes,'division'=>'BAR','location'=>'BAR','unit'=>'ML','qty'=>$qty,'loss'=>3,
                    'received'=>100,'receipt_date'=>'2026-09-25','ratio_received'=>3]],'query'=>['domain'=>$domain,'division'=>2]];
        }
    };
    $m=new Module_notification_model();$discover=new ReflectionMethod($m,'discover_shrinkage');$discover->setAccessible(true);
    $check($discover->invoke($m,'WA')===2,'only newly posted division loss documents discovered; material/component IDs distinct');
    $check((int)$pdo->query("SELECT COUNT(*) FROM app_notification_queue WHERE scheduled_at IS NOT NULL")->fetchColumn()===0,'realtime queue does not wait for report interval');
    $check($discover->invoke($m,'WA')===0,'same document not enqueued twice');
    $ci->Shrinkage_report_model->changes++;
    $check($discover->invoke($m,'WA')===0,'later context change cannot resend document');
    $pdo->exec("UPDATE inv_stock_adjustment SET status='VOID' WHERE id=1");
    $sent=[];$result=$m->run('WA',static function($row)use(&$sent){$sent[]=$row['source_id'];return ['ok'=>true];});
    $check(count($sent)===1 && (int)$sent[0]===3,'worker cancels void-before-send; valid component sent via fake callback only');
    $check($pdo->query("SELECT status FROM app_notification_queue WHERE source_id=2")->fetchColumn()==='CANCELLED','void document retains cancelled evidence');
    $pdo->exec("UPDATE inv_stock_adjustment SET status='POSTED',posted_at=NOW() WHERE id=2");
    $check($discover->invoke($m,'WA')===1,'old draft posted after activation is not skipped by ID cutoff');
    $input=[];foreach(['WA','TELEGRAM'] as $ch)foreach(Module_notification::events($ch) as $event=>$title)$input[$ch][$event]=['mode'=>'REALTIME','interval'=>5,'send_at_times'=>['20:00'],'targets'=>[]];
    $input['WA']['SHRINKAGE_POSTED']+=['enabled'=>'1'];$input['WA']['SHRINKAGE_POSTED']['targets']=['group:1'];
    $m->save_center_settings($input,0);
    $start=$m->rules('WA')['SHRINKAGE_POSTED']['event_start_at'];$check($start==='2026-10-01 00:00:00','plain save preserves activation and pending work');
    unset($input['WA']['SHRINKAGE_POSTED']['enabled']);$m->save_center_settings($input,0);
    $check($discover->invoke($m,'WA')===0,'disabled rule never discovers messages');
    $input['WA']['SHRINKAGE_POSTED']['enabled']='1';$m->save_center_settings($input,0);
    $check($m->rules('WA')['SHRINKAGE_POSTED']['event_start_at']>$start,'re-enable starts now instead of replaying disabled history');
    echo "OK: $checks checks; disposable database, no network sends.\n";
}finally{$pdo->exec("DROP DATABASE `$name`");}
