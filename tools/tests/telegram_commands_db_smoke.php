<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !in_array('--verify', $argv, true)) exit("CLI --verify required. Synthetic queue rows are rolled back; no messages sent.\n");
umask(0077);
date_default_timezone_set('Asia/Jakarta');
$root=dirname(__DIR__,2);
define('BASEPATH',$root.'/system/');define('APPPATH',$root.'/application/');define('FCPATH',$root.'/');define('ENVIRONMENT','production');
function log_message($level,$message):void {}
function is_php($version):bool {return version_compare(PHP_VERSION,$version,'>=');}
function show_error($message='',...$args):void {throw new RuntimeException((string)$message);}
function site_url($path=''):string {return 'https://core.namuacoffee.com/'.ltrim($path,'/');}
function base_url($path=''):string {return site_url($path);}
$ci=new stdClass();function &get_instance(){return $GLOBALS['ci'];}
require APPPATH.'config/database.php';require BASEPATH.'core/Model.php';require BASEPATH.'database/DB.php';
$db['default']['db_debug']=false;$db['default']['pconnect']=false;$ci->db=DB($db['default'],true);
$ci->load=new class {
    public function database():void {}
    public function model($name):void {global $ci;require_once APPPATH.'models/'.$name.'.php';$ci->$name ??=new $name();}
    public function library($name,$params=null,$alias=null):void {
        global $ci;
        // Report-rendering fixture only. Real permission checks are tested separately.
        if($name==='Feature_gate') {$ci->feature_gate=new class{public function decision(...$args):array{return ['allowed'=>true];}};return;}
        require_once APPPATH.'libraries/'.$name.'.php';$property=$alias?:strtolower($name);$ci->$property ??=new $name();
    }
};
require APPPATH.'models/Telegram_model.php';$model=new Telegram_model();
$count=0;
$check=static function(bool $ok,string $label)use(&$count):void{if(!$ok)throw new RuntimeException($label);$count++;};
$ci->db->trans_begin();
try {
    $id='-'.random_int(8000000000000,8999999999999);
    $check($model->save_target(['chat_id'=>$id,'target_type'=>'SUPERGROUP','title'=>'TEST ROLLBACK ONLY','is_active'=>1,'allow_commands'=>1],0,0),'create synthetic target');
    $target=$model->active_target_by_chat($id,'SUPERGROUP');$check((bool)$target,'allowlisted target lookup');
    $check($model->active_target_by_chat('123456789012345','PRIVATE')===null,'unknown private denied');
    $update=random_int(8000000000000,8999999999999);
    $a=$model->accept_webhook_command($update,$target,'report','COMMAND','2026-10-31',str_repeat('a',64),'belanja kemarin',15,22);
    $check(!empty($a['ok'])&&empty($a['duplicate']),'enqueue');
    $b=$model->accept_webhook_command($update,$target,'report','COMMAND','2026-10-31',str_repeat('a',64),'belanja kemarin',15,22);
    $check(!empty($b['duplicate']),'update deduplication');
    $q=$ci->db->where('id',$a['queue_id'])->get('tg_delivery_queue')->row_array();
    $check($q['command_text']==='belanja kemarin'&&(int)$q['reply_message_id']===15&&(int)$q['message_thread_id']===22,'reply metadata');
    $check(!$model->save_target(['chat_id'=>'-222222222','is_active'=>1,'allow_commands'=>1],(int)$target['id'],0),'target identity immutable');
    for($i=1;$i<=5;$i++)$model->accept_webhook_command($update+$i,$target,'menu','COMMAND','2026-10-31',str_repeat('b',64),'menu');
    $limited=$model->accept_webhook_command($update+6,$target,'menu','COMMAND','2026-10-31',str_repeat('c',64),'menu');
    $check(!empty($limited['rate_limited']),'rate limit');
    $ci->db->where('id',$target['id'])->update('tg_target',['allow_commands'=>0]);
    $blocked=$model->accept_webhook_command($update+7,$target,'menu','COMMAND','2026-10-31',str_repeat('d',64),'menu');
    $check(empty($blocked['queue_id']),'revoked command cannot enqueue');
    $ci->db->trans_rollback();
    $check($ci->db->where('chat_id',$id)->count_all_results('tg_target')===0,'synthetic data rolled back');
} catch(Throwable $e){$ci->db->trans_rollback();throw $e;}

$ci->db->query('SET TRANSACTION READ ONLY');$ci->db->trans_begin();
try {
    require APPPATH.'libraries/TelegramReportService.php';$service=new TelegramReportService();
    foreach(['menu','omzet','belanja','po','sr','adjustment','stok fresh milk','hpp naik','refund','void','top produk','stok kritis','stok mismatch','stok minus','keuangan','mutasi','hutang','pos pending','batch gagal','queue pos','jadwal shift','pengajuan absen pending','audit','notif INVENTORY_MISMATCH','input mutasi in nominal:1'] as $command){
        $body=$service->command_report($command,'2026-10-31','-999999999999');
        $check(is_string($body)&&trim($body)!=='','render '.$command);
        echo 'Rendered '.$command.' ('.strlen($body)." bytes)\n";
    }
    $ci->db->trans_rollback();
}catch(Throwable $e){$ci->db->trans_rollback();throw $e;}
echo "PASS: $count checks. Queue fixtures rolled back; reports read-only; no Telegram send.\n";
