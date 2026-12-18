<?php
declare(strict_types=1);
// Only an isolated, network-disabled fixture. Never uses application credentials.
if (PHP_SAPI!=='cli') exit(1);
$socket=$argv[1]??'';
if (!preg_match('~^/var/lib/finance-notification-test-[a-f0-9]{16}/db\.sock$~D',$socket)) throw new RuntimeException('Disposable test socket required.');
$root=dirname(__DIR__,2);define('BASEPATH',$root.'/system/');define('APPPATH',$root.'/application/');define('ENVIRONMENT','testing');
function log_message($level,$message):void {if($level==='error')fwrite(STDERR,$message."\n");}
function is_php($v):bool {return version_compare(PHP_VERSION,$v,'>=');}
function show_error($message='',...$args):void {throw new RuntimeException((string)$message);}
$ci=new stdClass();function &get_instance(){return $GLOBALS['ci'];}
require BASEPATH.'core/Model.php';require BASEPATH.'database/DB.php';require APPPATH.'models/Upsell_model.php';
$pdo=new PDO('mysql:unix_socket='.$socket.';dbname=notification_fixture','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$migration=file_get_contents($root.'/sql/2026-10-31c_upsell_stock_coverage.sql');
$pdo->exec($migration);$pdo->exec($migration);
$ci->db=DB(['dbdriver'=>'mysqli','hostname'=>$socket,'username'=>'root','password'=>'','database'=>'notification_fixture','db_debug'=>false,'char_set'=>'utf8mb4'],true);
$model=new Upsell_model();$checks=0;
$check=static function($ok,$label)use(&$checks){if(!$ok)throw new RuntimeException('FAIL '.$label);$checks++;echo "PASS: $label\n";};
$check($model->ready(),'fixture schema ready; coverage migration repeatable');
$input=['stock_domain'=>'MATERIAL','source_id'=>0,'division_id'=>0,'trigger_mode'=>'AUTO','age_days'=>14,'idle_days'=>7,'near_expiry_days'=>3,'coverage_days'=>45];
$before=(int)$pdo->query('SELECT COUNT(*) FROM pos_upsell_rule_audit')->fetchColumn();
$model->save_rule($input,0,null);
$rule=$pdo->query("SELECT * FROM pos_upsell_rule WHERE stock_domain='MATERIAL' AND source_id=0 AND division_id=0")->fetch(PDO::FETCH_ASSOC);
$check((int)$rule['coverage_days']===45 && (int)$rule['age_days']===14,'coverage persists independently of age');
$check((int)$pdo->query('SELECT COUNT(*) FROM pos_upsell_rule_audit')->fetchColumn()===$before+1,'rule change is audited');
$audit=json_decode($pdo->query('SELECT after_json FROM pos_upsell_rule_audit ORDER BY id DESC LIMIT 1')->fetchColumn(),true);
$check($audit['coverage_days']===45,'audit includes coverage');
$input['coverage_days']=0;$model->save_rule($input,0,null);
$check((int)$pdo->query("SELECT coverage_days FROM pos_upsell_rule WHERE stock_domain='MATERIAL' AND source_id=0 AND division_id=0")->fetchColumn()===0,'zero disables overstock and persists');
$snapshot=$pdo->query('SELECT * FROM pos_upsell_rule ORDER BY stock_domain,source_id,division_id')->fetchAll();
foreach ([-1,3651,'NaN',[]] as $bad) {
    $invalid=$input;$invalid['coverage_days']=$bad;
    try {$model->save_rule($invalid,0,null);throw new LogicException('Invalid threshold accepted');}catch(InvalidArgumentException $e){}
}
try {$model->save_rule($input,0,2);throw new LogicException('Cross-division edit accepted');}catch(RuntimeException $e){if($e instanceof LogicException)throw $e;}
$check($pdo->query('SELECT * FROM pos_upsell_rule ORDER BY stock_domain,source_id,division_id')->fetchAll()===$snapshot,'invalid threshold / scope cannot change rules');
echo "OK: $checks checks in disposable database; no inventory writes or notifications.\n";
