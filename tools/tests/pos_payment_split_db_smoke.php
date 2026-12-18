<?php
if (PHP_SAPI !== 'cli' || !in_array('--db-temp', $argv, true)) { exit("Run with --db-temp; writes are restricted to connection-local temporary tables.\n"); }
umask(0077);date_default_timezone_set('Asia/Jakarta');
$root=dirname(__DIR__,2);define('BASEPATH',$root.'/system/');define('APPPATH',$root.'/application/');define('FCPATH',$root.'/');define('ENVIRONMENT','production');
function log_message($level,$message):void{if($level==='error')fwrite(STDERR,$message."\n");}
function is_php($v):bool{return version_compare(PHP_VERSION,$v,'>=');}
function show_error($message='',...$args):void{throw new RuntimeException((string)$message);}
$context=new stdClass();function &get_instance(){return $GLOBALS['context'];}
$context->load=new class{public function database():void{}};
require APPPATH.'config/database.php';$db['default']['db_debug']=false;$db['default']['pconnect']=false;
require BASEPATH.'core/Model.php';require BASEPATH.'database/DB.php';$context->db=DB($db['default'],true);

require APPPATH.'models/Pos_model.php';
$dbh=$context->db;
$tables=['pos_payment','pos_payment_line','pos_payment_method','fin_company_account','fin_account_mutation_log','aud_transaction_log'];
foreach($tables as $table) {
    $schema=$dbh->query('SHOW CREATE TABLE `'.$table.'`')->row_array()['Create Table'];
    $schema=preg_replace('/^CREATE TABLE /','CREATE TEMPORARY TABLE ',$schema);
    $schema=preg_replace('/^\\s*CONSTRAINT[^\\n]+\\n/m','',$schema);
    $schema=preg_replace('/,\\n\\)/',"\n)",$schema);
    if(!$dbh->query($schema))throw new RuntimeException('Cannot isolate '.$table);
}
$reflection=new ReflectionClass(Pos_model::class);
$model=$reflection->newInstanceWithoutConstructor();
$core=$reflection->getProperty('coredb');$core->setAccessible(true);$core->setValue($model,$dbh);
$checks=0;
function check(bool $ok,string $name):void { $GLOBALS['checks']++;if(!$ok)throw new RuntimeException($name); }
function snapshot():string { $out=[];foreach($GLOBALS['tables'] as $t)$out[$t]=$GLOBALS['dbh']->order_by('id')->get($t)->result_array();return json_encode($out); }
function seed():array {
    $db=$GLOBALS['dbh'];foreach(array_reverse($GLOBALS['tables']) as $t)$db->query('DELETE FROM `'.$t.'`');
    foreach([1,2,3] as $id){
        $db->insert('fin_company_account',['id'=>$id,'account_code'=>'TEST-'.$id,'account_name'=>'Test account '.$id,'current_balance'=>$id===1?100000:0,'is_active'=>1]);
        $db->insert('pos_payment_method',['id'=>$id,'method_code'=>'TEST-'.$id,'method_name'=>'Method '.$id,'method_type'=>$id===1?'CASH':'BANK','company_account_id'=>$id,'is_active'=>1]);
    }
    $db->insert('pos_payment',['id'=>1,'payment_no'=>'TEST-SPLIT','payment_type'=>'FINAL','payment_status'=>'PAID','paid_at'=>'2026-10-31 19:00:00','net_amount'=>100000,'gross_amount'=>100000,'change_amount'=>10000]);
    $line=['id'=>1,'payment_id'=>1,'line_no'=>1,'payment_method_id'=>1,'amount'=>100000,'status'=>'PAID','received_at'=>'2026-10-31 19:00:00','reference_no'=>'original'];
    if($db->field_exists('company_account_id','pos_payment_line'))$line['company_account_id']=1;
    $db->insert('pos_payment_line',$line);
    $db->insert('fin_account_mutation_log',['id'=>1,'mutation_no'=>'TEST-ORIGINAL','mutation_date'=>'2026-10-31','account_id'=>1,'mutation_type'=>'IN','amount'=>100000,'balance_before'=>0,'balance_after'=>100000,'ref_module'=>'POS','ref_table'=>'pos_payment_line','ref_id'=>1,'ref_no'=>'TEST-SPLIT']);
    if(!$db->trans_status())throw new RuntimeException('Fixture seed failed');
    return ['amount'=>'100000','payment_method_id'=>'1'];
}
function rows($a='40000',$b='60000'):array {return [['payment_method_id'=>'1','amount'=>$a,'reference_no'=>'cash'],['payment_method_id'=>'2','amount'=>$b,'reference_no'=>'bank']];}
function balance(int $id):float{return (float)$GLOBALS['dbh']->where('id',$id)->get('fin_company_account')->row('current_balance');}
function rejected(array $rows,array $expected,string $label):void {
    $before=snapshot();$r=$GLOBALS['model']->split_paid_payment_line(1,$rows,$expected,1);
    check(empty($r['ok']),$label.' rejected');check(snapshot()===$before,$label.' leaves data unchanged');
}
$expected=seed();$payment=$dbh->get('pos_payment')->row_array();
$r=$model->split_paid_payment_line(1,rows(),$expected,1);
check(!empty($r['ok']),'Split succeeds: '.($r['message']??''));
check(count($r['lines'])===2,'Two payment methods returned');
check((float)$dbh->select_sum('amount')->get('pos_payment_line')->row('amount')===100000.0,'Tender total unchanged');
check($dbh->get('pos_payment')->row_array()===$payment,'Payment total, discount and change untouched');
check(balance(1)===40000.0&&balance(2)===60000.0,'Account balances redistributed exactly');
check($dbh->where('reversal_of_mutation_id',1)->count_all_results('fin_account_mutation_log')===1,'Original receipt has one linked reversal');
// Temporary tables cannot self-join on every MariaDB version; sum effective rows in memory.
$mutations=$dbh->get('fin_account_mutation_log')->result_array();$reversed=array_filter(array_column($mutations,'reversal_of_mutation_id'));
$effective=array_filter($mutations,fn($m)=>empty($m['reversal_of_mutation_id'])&&!in_array($m['id'],$reversed));
check(array_sum(array_column($effective,'amount'))===100000.0,'Effective revenue not doubled');
check(count(array_unique(array_column($mutations,'mutation_date')))===1&&$mutations[0]['mutation_date']==='2026-10-31','Original reporting period preserved');
check($dbh->count_all_results('aud_transaction_log')===1,'Split audited');
rejected(rows(),$expected,'Repeated or stale split');
$e=['amount'=>'40000','payment_method_id'=>'1'];
$r=$model->split_paid_payment_line(1,[['payment_method_id'=>'1','amount'=>'10000'],['payment_method_id'=>'3','amount'=>'30000']],$e,1);
check(!empty($r['ok']),'Can split retained portion again');
check($dbh->count_all_results('pos_payment_line')===3,'Existing other methods retained');
check(balance(1)===10000.0&&balance(2)===60000.0&&balance(3)===30000.0,'Repeated split preserves all balances');
$expected=seed();rejected(rows('40000','50000'),$expected,'Under-allocation');
rejected(rows('40000','70000'),$expected,'Over-allocation');
rejected(rows('0','100000'),$expected,'Zero amount');
rejected(rows('-1','100001'),$expected,'Negative amount');
rejected(rows('40000.001','59999.999'),$expected,'Excess precision');
rejected(rows('4e4','60000'),$expected,'Scientific notation');
rejected([['payment_method_id'=>[],'amount'=>'100000']],$expected,'Malformed method');
rejected(array_fill(0,11,['payment_method_id'=>'1','amount'=>'1']),$expected,'Excess rows');
$dbh->where('id',2)->update('pos_payment_method',['is_active'=>0]);rejected(rows(),$expected,'Inactive method');
$expected=seed();$dbh->where('id',2)->update('fin_company_account',['is_active'=>0]);rejected(rows(),$expected,'Inactive account');
$expected=seed();$dbh->where('id',2)->update('pos_payment_method',['company_account_id'=>null]);rejected(rows(),$expected,'Unmapped account');
$expected=seed();$dbh->where('id',2)->update('pos_payment_method',['requires_reference_no'=>1]);$noRef=rows();$noRef[1]['reference_no']='';rejected($noRef,$expected,'Required reference');
$expected=seed();$dbh->where('id',1)->update('pos_payment',['payment_status'=>'VOID']);rejected(rows(),$expected,'Void payment');
$expected=seed();$dbh->where('id',1)->update('pos_payment',['payment_type'=>'DEPOSIT']);rejected(rows(),$expected,'Deposit cannot split');
$expected=seed();$dbh->where('id',1)->update('pos_payment_line',['gateway_txn_id'=>'gateway']);rejected(rows(),$expected,'Gateway payment');
$expected=seed();$dbh->where('id',1)->update('fin_account_mutation_log',['amount'=>99999]);rejected(rows(),$expected,'Unreconciled ledger');
$expected=seed();$before=snapshot();$r=$model->split_paid_payment_line(1,[['payment_method_id'=>'1','amount'=>'100000','reference_no'=>'original']],$expected,1);
check(!empty($r['ok'])&&snapshot()===$before,'No-op creates no extra audit or money movement');
$expected=seed();$dbh->query('ALTER TABLE pos_payment_line ADD CONSTRAINT test_split_rollback CHECK (line_no < 2)');rejected(rows(),$expected,'Late insert failure rolls back line and account mutations');
echo "PASS: $checks isolated payment split checks; no persistent business data changed.\n";
