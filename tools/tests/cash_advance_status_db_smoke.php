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
require APPPATH.'models/Payroll_model.php';

$dbh=$context->db;
foreach(['pay_cash_advance','pay_cash_advance_installment','fin_account_mutation_log','aud_transaction_log'] as $table) {
    $schema=$dbh->query('SHOW CREATE TABLE `'.$table.'`')->row_array()['Create Table'];
    $schema=preg_replace('/^CREATE TABLE /','CREATE TEMPORARY TABLE ',$schema);
    $schema=preg_replace('/^\s*CONSTRAINT[^\n]+\n/m','',$schema);
    $schema=preg_replace('/,\n\)/',"\n)",$schema);
    if(!$dbh->query($schema)) throw new RuntimeException('Cannot isolate '.$table);
}
$model=new Payroll_model();
$checks=0;
function check(bool $ok,string $name):void {
    $GLOBALS['checks']++;
    if(!$ok)throw new RuntimeException($name);
}
function loan(array $changes=[]):array {
    return array_replace(['employee_id'=>1,'request_date'=>'2026-10-01','approved_date'=>'2026-10-01','amount'=>100000,'tenor_month'=>0,'company_account_id'=>0,'status'=>'DRAFT','notes'=>'isolated status test'],$changes);
}
function seed(string $status,float $paid=0):int {
    $db=$GLOBALS['dbh'];
    $db->insert('pay_cash_advance',[
        'advance_no'=>'TEST-'.uniqid(),'employee_id'=>1,'request_date'=>'2026-10-01','approved_date'=>'2026-10-01',
        'amount'=>100000,'tenor_month'=>0,'status'=>$status,'outstanding_amount'=>$status==='SETTLED'?0:100000,
        'company_account_id'=>null
    ]);
    $id=(int)$db->insert_id();
    if($paid>0)$db->insert('pay_cash_advance_installment',['cash_advance_id'=>$id,'installment_no'=>1,'due_period'=>'2026-10','plan_amount'=>100000,'paid_amount'=>$paid,'status'=>'PAID']);
    return $id;
}
$r=$model->save_cash_advance(loan());
check(!empty($r['ok']),'Create DRAFT');
$id=(int)$dbh->select_max('id')->get('pay_cash_advance')->row()->id;
$r=$model->save_cash_advance(loan(['id'=>$id,'status'=>'REJECTED']));
check(!empty($r['ok']),'DRAFT to REJECTED saves');
$row=$model->get_cash_advance_by_id($id);
check($row['status']==='REJECTED' && (float)$row['outstanding_amount']===0.0,'Rejected status and zero balance persist');
$r=$model->save_cash_advance(loan(['id'=>$id,'status'=>'DRAFT']));
check(!empty($r['ok']) && $model->get_cash_advance_by_id($id)['status']==='DRAFT','REJECTED to DRAFT');
$r=$model->save_cash_advance(loan(['id'=>$id,'status'=>'APPROVED','tenor_month'=>3]));
check(empty($r['ok']),'Missing source account rejected');
$row=$model->get_cash_advance_by_id($id);
check($row['status']==='DRAFT' && (int)$row['tenor_month']===0,'Failed approval rolls back header');
check(count($model->list_cash_advance_installments($id))===0,'Failed approval rolls back schedule');
$count=$dbh->count_all_results('pay_cash_advance');
$r=$model->save_cash_advance(loan(['status'=>'APPROVED','tenor_month'=>2]));
check(empty($r['ok']) && $dbh->count_all_results('pay_cash_advance')===$count,'Failed new approval leaves no loan');
$legacy=seed('SETTLED');
$r=$model->save_cash_advance(loan(['id'=>$legacy,'status'=>'APPROVED']));
check(!empty($r['ok']),'Mistaken settled without payments can reopen');
$row=$model->get_cash_advance_by_id($legacy);
check($row['status']==='APPROVED' && (float)$row['outstanding_amount']===100000.0,'Reopened loan has remaining principal');
$partlySettled=seed('SETTLED',25000);
$installmentsBefore=$model->list_cash_advance_installments($partlySettled);
$r=$model->save_cash_advance(loan(['id'=>$partlySettled,'status'=>'APPROVED']));
check(!empty($r['ok']) && (float)$model->get_cash_advance_by_id($partlySettled)['outstanding_amount']===75000.0,'Reopening partly paid loan restores only unpaid balance');
check($installmentsBefore===$model->list_cash_advance_installments($partlySettled),'Reopening partly paid loan preserves installments');
$r=$model->save_cash_advance(loan(['id'=>$legacy,'status'=>'SETTLED']));
check(empty($r['ok']) && $model->get_cash_advance_by_id($legacy)['status']==='APPROVED','Cannot erase unpaid debt by status');
$settled=seed('SETTLED',100000);
$paidBefore=$model->list_cash_advance_installments($settled);
$r=$model->save_cash_advance(loan(['id'=>$settled,'status'=>'APPROVED']));
check(!empty($r['ok']) && $model->get_cash_advance_by_id($settled)['status']==='APPROVED','Explicit reopening of paid loan persists');
check((float)$model->get_cash_advance_by_id($settled)['outstanding_amount']===0.0,'Reopening does not fabricate new debt');
check($paidBefore===$model->list_cash_advance_installments($settled),'Reopening preserves all payment rows');
check($dbh->count_all_results('fin_account_mutation_log')===0,'Reopening never disburses again');
$refresh=new ReflectionMethod(Payroll_model::class,'refresh_cash_advance_outstanding');
$refresh->setAccessible(true);
$refresh->invoke($model,$settled);
check($model->get_cash_advance_by_id($settled)['status']==='SETTLED','Payment path retains automatic settlement');
$r=$model->save_cash_advance(loan(['id'=>$settled,'status'=>'SETTLED','notes'=>'Edited']));
check(!empty($r['ok']) && $model->get_cash_advance_by_id($settled)['notes']==='Edited','Settled loan notes editable');
$partial=seed('APPROVED',25000);
$r=$model->save_cash_advance(loan(['id'=>$partial,'status'=>'APPROVED']));
check(!empty($r['ok']) && (float)$model->get_cash_advance_by_id($partial)['outstanding_amount']===75000.0,'Partial payment retained');
$r=$model->save_cash_advance(loan(['id'=>$partial,'status'=>'REJECTED']));
check(empty($r['ok']),'Paid loan cannot be rejected');
$r=$model->save_cash_advance(loan(['id'=>$partial,'amount'=>200000,'status'=>'APPROVED']));
check(empty($r['ok']),'Paid loan principal protected');
$r=$model->save_cash_advance(loan(['id'=>$partial,'status'=>'VOID']));
check(empty($r['ok']) && $model->get_cash_advance_by_id($partial)['status']==='APPROVED','VOID delegates to paid-installment guard');
$r=$model->save_cash_advance(loan(['id'=>$id,'status'=>'VOID']));
check(!empty($r['ok']) && $model->get_cash_advance_by_id($id)['status']==='VOID','VOID uses cancellation flow');
$r=$model->save_cash_advance(loan(['id'=>$id,'status'=>'DRAFT']));
check(empty($r['ok']),'VOID remains final');
$r=$model->save_cash_advance(loan(['status'=>'invalid']));
check(empty($r['ok']),'Invalid status rejected explicitly');
check($dbh->count_all_results('aud_transaction_log')>=3,'Status changes audited');
echo "PASS: $checks isolated cash advance status checks; no persistent business data modified.\n";

