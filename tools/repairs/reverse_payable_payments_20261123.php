<?php
declare(strict_types=1);

// One-off, explicitly confirmed scope: payments 33, 35, 37; payment 31 must remain untouched.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$mode=$argv[1]??'--check';
if (!in_array($mode,['--check','--self-test','--apply'],true)) exit("Use --check, --self-test, or --apply.\n");
umask(0077);date_default_timezone_set('Asia/Jakarta');
$root=dirname(__DIR__,2);
define('BASEPATH',$root.'/system/');define('APPPATH',$root.'/application/');define('ENVIRONMENT','production');
function log_message($level,$message):void { if($level==='error')fwrite(STDERR,$message."\n"); }
function is_php($version):bool { return version_compare(PHP_VERSION,$version,'>='); }
function show_error($message='',...$args):void { throw new RuntimeException((string)$message); }
$ci=new stdClass();function &get_instance(){ return $GLOBALS['ci']; }
require APPPATH.'config/database.php';require BASEPATH.'core/Model.php';require BASEPATH.'database/DB.php';require APPPATH.'models/Finance_model.php';
$db['default']['db_debug']=false;$db['default']['pconnect']=false;$ci->db=DB($db['default'],true);

function rows(string $sql,array $params=[]):array {
    $q=$GLOBALS['ci']->db->query($sql,$params);
    if (!$q) throw new RuntimeException('Database operation failed.');
    return $q->result_array();
}
function cents($value):int {
    if (!preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/D',(string)$value,$m)) throw new RuntimeException('Invalid currency precision.');
    return ($m[1]==='-'?-1:1)*((int)$m[2]*100+(int)str_pad($m[3]??'',2,'0'));
}
function decimal(int $value):string {
    return ($value<0?'-':'').intdiv(abs($value),100).'.'.str_pad((string)(abs($value)%100),2,'0',STR_PAD_LEFT);
}
function ensure(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); }
function insert_row(string $table,array $row):int {
    ensure($GLOBALS['ci']->db->insert($table,$row)!==false,'Insert failed: '.$table);
    return (int)$GLOBALS['ci']->db->insert_id();
}
function snapshot(bool $lock=false):array {
    $suffix=$lock?' FOR UPDATE':'';
    $account=rows('SELECT * FROM fin_company_account WHERE id=7'.$suffix)[0]??null;
    $headers=rows('SELECT * FROM fin_payable WHERE id IN(1,5,23) ORDER BY id'.$suffix);
    $payments=rows('SELECT * FROM fin_payable_payment WHERE payable_id IN(1,5,23) ORDER BY id'.$suffix);
    $mutations=rows('SELECT * FROM fin_account_mutation_log WHERE id IN(14183,14185,14187,14189) OR reversal_of_mutation_id IN(14183,14185,14187,14189) ORDER BY id'.$suffix);
    $journals=rows('SELECT id,source_mutation_id FROM fin_gl_journal WHERE source_mutation_id IN(14185,14187,14189)'.$suffix);
    $ledger=rows("SELECT COALESCE(SUM(CASE WHEN mutation_type='IN' THEN amount ELSE -amount END),0) net FROM fin_account_mutation_log WHERE account_id=7")[0]['net'];
    return compact('account','headers','payments','mutations','journals','ledger');
}

$targets=[
    33=>['amount'=>333942200,'payable_id'=>1,'mutation_id'=>14185,'payment_no'=>'BAYAR-UTG-202611-0007'],
    35=>['amount'=>92,'payable_id'=>1,'mutation_id'=>14187,'payment_no'=>'BAYAR-UTG-202611-0008'],
    37=>['amount'=>200000000,'payable_id'=>5,'mutation_id'=>14189,'payment_no'=>'BAYAR-UTG-202611-0009'],
];
$total=array_sum(array_column($targets,'amount'));
$reason='Pembatalan salah input atas konfirmasi pengguna: pembayaran 33, 35, 37 dibalik; pembayaran 31 Rp55.000 tetap sah.';
$backupPath=null;

function validate(array $s):bool {
    $targets=$GLOBALS['targets'];$payments=array_column($s['payments'],null,'id');
    $headers=array_column($s['headers'],null,'id');$mutations=array_column($s['mutations'],null,'id');
    ensure($s['account']!==null && $s['account']['account_name']==='BPD2' && (int)$s['account']['is_active']===1,'Unexpected account.');
    ensure(cents($s['account']['current_balance'])===cents($s['account']['opening_balance'])+cents($s['ledger']),'Account ledger does not reconcile.');
    ensure(isset($payments[31]) && cents($payments[31]['amount'])===5500000 && (int)$payments[31]['payable_id']===23,'Protected payment changed.');
    ensure(isset($mutations[14183]) && cents($mutations[14183]['amount'])===5500000 && $mutations[14183]['mutation_type']==='OUT','Protected mutation changed.');
    foreach ($s['mutations'] as $mutation) ensure((int)($mutation['reversal_of_mutation_id']??0)!==14183,'Protected payment already reversed.');
    ensure(!$s['journals'],'Original payments already have GL journals; stop for linked journal reversal.');
    foreach ($headers as $header) {
        ensure($header['status']!=='VOID','Loan is VOID.');
        $paid=0;foreach ($payments as $payment) if((int)$payment['payable_id']===(int)$header['id'])$paid+=cents($payment['amount']);
        ensure(cents($header['amount'])-$paid===cents($header['outstanding_amount']),'Loan/payment totals do not reconcile.');
    }
    $complete=0;
    foreach ($targets as $id=>$expected) {
        $p=$payments[$id]??null;$m=$mutations[$expected['mutation_id']]??null;
        ensure($p!==null && $p['payment_no']===$expected['payment_no'] && cents($p['amount'])===$expected['amount']
            && (int)$p['payable_id']===$expected['payable_id'] && (int)$p['mutation_id']===$expected['mutation_id']
            && (int)$p['company_account_id']===7 && $p['payment_date']==='2026-11-23' && $p['account_impact_mode']==='APPLY_ACCOUNT','Target payment changed: '.$id);
        ensure($m!==null && (int)$m['account_id']===7 && $m['mutation_type']==='OUT' && cents($m['amount'])===$expected['amount']
            && $m['ref_table']==='fin_payable_payment' && (int)$m['ref_id']===$id && $m['mutation_date']===$p['payment_date'],'Original mutation mismatch: '.$id);
        $contra=array_values(array_filter($payments,static fn($v)=>$v['payment_no']==='BATAL-'.$expected['payment_no']));
        $reversed=array_values(array_filter($mutations,static fn($v)=>(int)($v['reversal_of_mutation_id']??0)===$expected['mutation_id']));
        if ($contra || $reversed) {
            ensure(count($contra)===1 && count($reversed)===1,'Partial or duplicate prior reversal.');
            ensure(cents($contra[0]['amount'])===-$expected['amount'] && (int)$contra[0]['mutation_id']===(int)$reversed[0]['id']
                && (int)$contra[0]['payable_id']===$expected['payable_id'] && (int)$contra[0]['company_account_id']===7
                && $reversed[0]['mutation_type']==='IN' && cents($reversed[0]['amount'])===$expected['amount']
                && (int)$reversed[0]['ref_id']===(int)$contra[0]['id'],'Existing reversal mismatch.');
            $complete++;
        }
    }
    ensure($complete===0 || $complete===3,'Only some target payments were reversed; stop for review.');
    return $complete===3;
}

function reverse_payments(array $before):array {
    $db=$GLOBALS['ci']->db;$model=new Finance_model();$created=[];
    $reverse=new ReflectionMethod($model,'reverse_account_mutation');$reverse->setAccessible(true);
    $sync=new ReflectionMethod($model,'sync_loan_status');$sync->setAccessible(true);
    $payments=array_column($before['payments'],null,'id');
    foreach ($GLOBALS['targets'] as $id=>$expected) {
        $original=$payments[$id];$no='BATAL-'.$original['payment_no'];
        // Signed compensating payments preserve immutable originals and work with existing SUM(amount) readers.
        $newId=insert_row('fin_payable_payment',[
            'payable_id'=>$expected['payable_id'],'payment_no'=>$no,'payment_date'=>$original['payment_date'],
            'company_account_id'=>7,'amount'=>decimal(-$expected['amount']),'account_impact_mode'=>'APPLY_ACCOUNT',
            'transfer_ref_no'=>$original['payment_no'],'notes'=>'Pembalik '.$original['payment_no'].'. '.$GLOBALS['reason'],
            'created_by'=>null,'created_at'=>date('Y-m-d H:i:s'),
        ]);
        $result=$reverse->invoke($model,$expected['mutation_id'],'FINANCE_PAYABLE','fin_payable_payment',$newId,$no,$GLOBALS['reason'],0);
        ensure(!empty($result['ok'])&&!empty($result['mutation_id']),'Failed creating linked account reversal.');
        ensure($db->where('id',$newId)->update('fin_payable_payment',['mutation_id'=>(int)$result['mutation_id']])!==false,'Failed linking compensating payment.');
        $created[]=['original_payment_id'=>$id,'payment_id'=>$newId,'payment_no'=>$no,'mutation_id'=>(int)$result['mutation_id'],'restored_amount'=>decimal($expected['amount'])];
    }
    foreach ([1,5] as $loanId)$sync->invoke($model,'payable',$loanId);
    $after=snapshot();ensure(validate($after),'Incomplete reversal.');
    ensure(cents($after['account']['current_balance'])-cents($before['account']['current_balance'])===$GLOBALS['total'],'Unexpected balance delta.');
    $afterPayments=array_column($after['payments'],null,'id');$afterHeaders=array_column($after['headers'],null,'id');$afterMutations=array_column($after['mutations'],null,'id');
    foreach ($before['payments'] as $payment)ensure($afterPayments[$payment['id']]===$payment,'An original payment was changed.');
    foreach ($before['mutations'] as $mutation)ensure($afterMutations[$mutation['id']]===$mutation,'An original mutation was changed.');
    foreach ($before['headers'] as $header) {
        $delta=(int)$header['id']===1?333942292:((int)$header['id']===5?200000000:0);
        ensure(cents($afterHeaders[$header['id']]['outstanding_amount'])===cents($header['outstanding_amount'])+$delta,'Unexpected loan delta.');
        if ((int)$header['id']===23)ensure($afterHeaders[23]===$header,'Protected loan was changed.');
    }
    insert_row('aud_transaction_log',[
        'module_code'=>'FINANCE_PAYABLE','action_code'=>'REVERSE_PAYABLE_PAYMENTS','entity_table'=>'fin_payable_payment',
        'entity_id'=>33,'transaction_no'=>'REPAIR-PAYABLE-20261123-33-35-37','actor_user_id'=>null,
        'before_payload'=>json_encode($before,JSON_THROW_ON_ERROR),'after_payload'=>json_encode(['state'=>$after,'created'=>$created],JSON_THROW_ON_ERROR),
        'notes'=>$GLOBALS['reason'],'created_at'=>date('Y-m-d H:i:s'),
    ]);
    ensure($db->trans_status()!==false,'Transaction failed.');
    return ['restored_amount'=>decimal($GLOBALS['total']),'account'=>'BPD2','balance_before'=>$before['account']['current_balance'],
        'balance_after'=>$after['account']['current_balance'],'loans'=>array_map(static fn($h)=>array_intersect_key($h,array_flip(['id','payable_no','outstanding_amount','status'])),$after['headers']),
        'preserved_payment_id'=>31,'created'=>$created];
}

try {
    if ($mode==='--self-test') {
        // Connection-local temporary tables shadow production; no business record can be written by this test.
        $seed=[
            'fin_company_account'=>rows('SELECT * FROM fin_company_account WHERE id=7'),
            'fin_payable'=>rows('SELECT * FROM fin_payable WHERE id IN(1,5,23)'),
            'fin_payable_payment'=>rows('SELECT * FROM fin_payable_payment WHERE payable_id IN(1,5,23)'),
            'fin_account_mutation_log'=>rows('SELECT * FROM fin_account_mutation_log WHERE account_id=7'),
            'fin_gl_journal'=>rows('SELECT * FROM fin_gl_journal WHERE source_mutation_id IN(14185,14187,14189)'),
            'aud_transaction_log'=>[],
        ];
        foreach ($seed as $table=>$data) {
            $schema=rows('SHOW CREATE TABLE `'.$table.'`')[0]['Create Table'];
            $schema=preg_replace('/^CREATE TABLE /','CREATE TEMPORARY TABLE ',$schema);
            $schema=preg_replace('/^\s*CONSTRAINT[^\n]+\n/m','',$schema);
            $schema=preg_replace('/,\n\)/',"\n)",$schema);
            ensure($ci->db->query($schema)!==false,'Cannot isolate '.$table);
            foreach ($data as $row)insert_row($table,$row);
        }
    }
    if ($mode==='--check')ensure($ci->db->query('SET SESSION TRANSACTION READ ONLY')!==false,'Cannot open read-only check.');
    ensure($ci->db->trans_begin()!==false,'Cannot begin transaction.');
    $before=snapshot($mode!=='--check');$complete=validate($before);
    if ($complete) {
        $ci->db->trans_rollback();echo "Already reversed and reconciled; no writes.\n";exit(0);
    }
    if ($mode==='--check') {
        $ci->db->trans_rollback();
        echo json_encode(['ready'=>true,'payment_ids'=>array_keys($targets),'restore_amount'=>decimal($total),'current_balance'=>$before['account']['current_balance'],
            'expected_balance'=>decimal(cents($before['account']['current_balance'])+$total),'preserved_payment'=>31],JSON_PRETTY_PRINT)."\n";exit(0);
    }
    if ($mode==='--apply') {
        $folder='/var/lib/finance-secrets/repairs';
        ensure(is_dir($folder)||mkdir($folder,0700,true),'Cannot create private backup directory.');
        $backupPath=$folder.'/payable-reversal-20261123-'.date('His').'-'.bin2hex(random_bytes(4)).'.json';
        $backup=json_encode(['reason'=>$reason,'targets'=>$targets,'before'=>$before],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
        $handle=fopen($backupPath,'x');ensure($handle!==false,'Cannot create backup.');
        ensure(fwrite($handle,$backup)===strlen($backup),'Incomplete backup.');ensure(fflush($handle),'Cannot flush backup.');fclose($handle);
        ensure(hash_file('sha256',$backupPath)===hash('sha256',$backup),'Backup verification failed.');
    }
    $result=reverse_payments($before);
    if ($mode==='--self-test') {
        $once=snapshot();ensure(validate($once),'Repeat guard failed.');ensure(snapshot()===$once,'Repeat check changed data.');
        $ci->db->trans_rollback();ensure(snapshot()===$before,'Rollback did not restore test state.');
        echo "PASS: three exact linked reversals, signed payment reconciliation, original records preserved, 55k untouched, repeat guard and full rollback. Temporary tables only.\n";
    } else {
        ensure($ci->db->trans_commit()!==false,'Commit failed; verify audit before retrying.');
        $result['backup']=$backupPath;$result['committed']=true;
        echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
    }
} catch (Throwable $error) {
    $ci->db->trans_rollback();fwrite(STDERR,$error->getMessage()."\n");exit(1);
} finally { $ci->db->close(); }
