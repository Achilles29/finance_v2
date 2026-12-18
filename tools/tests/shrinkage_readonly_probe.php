<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' || !in_array('--read-only',$argv,true)) exit("Use CLI --read-only\n");
umask(0077);date_default_timezone_set('Asia/Jakarta');
$root=dirname(__DIR__,2);define('BASEPATH',$root.'/system/');define('APPPATH',$root.'/application/');define('ENVIRONMENT','production');
function log_message($l,$m):void{if($l==='error')fwrite(STDERR,$m."\n");}
function is_php($v):bool{return version_compare(PHP_VERSION,$v,'>=');}
function show_error($m='',...$args):void{throw new RuntimeException((string)$m);}
$ci=new stdClass();function &get_instance(){return $GLOBALS['ci'];}
require APPPATH.'config/database.php';require BASEPATH.'core/Model.php';require BASEPATH.'database/DB.php';require APPPATH.'models/Shrinkage_report_model.php';
$db['default']['db_debug']=false;$ci->db=DB($db['default'],true);$ci->db->query('SET SESSION TRANSACTION READ ONLY');$ci->db->trans_begin();
$model=new Shrinkage_report_model();
try{
    foreach(['MATERIAL','COMPONENT'] as $domain){
        $filters=$model->filters(['domain'=>$domain,'group'=>'global'],null);$r=$model->report($filters);
        echo json_encode(['domain'=>$domain,'groups'=>$r['total'],'loss_groups'=>$r['loss_sources'],'unresolved'=>$r['unresolved'],'totals'=>$r['totals']],JSON_UNESCAPED_UNICODE)."\n";
        if ($r['rows']) {
            $filters['detail']=$r['rows'][0]['key'];$detail=$model->report($filters);
            if(!$detail['details'] || $detail['detail_count']!==$r['rows'][0]['records'])throw new RuntimeException('Detail count differs from summary');
        }
        $scopedFilters=$model->filters(['domain'=>$domain,'division'=>3],2);$scoped=$model->report($scopedFilters);
        foreach($scoped['rows'] as $row)if((int)$row['division_id']!==2)throw new RuntimeException('Scope leak');
        if($scopedFilters['division']!==2)throw new RuntimeException('Scope override');
    }
    $filters=$model->filters(['q'=>'FRESH MILK','group'=>'global','division'=>2],null);$report=$model->report($filters);
    echo 'Fresh milk BAR: '.json_encode(array_map(static fn($r)=>array_intersect_key($r,array_flip(['lot_id','name','division','unit','received','remaining','loss','ratio_received'])),$report['rows']),JSON_UNESCAPED_UNICODE)."\n";
    $profile=$model->report(array_merge($filters,['group'=>'profile']));
    foreach($report['totals'] as $bucket=>$amount)if(abs($profile['totals'][$bucket]-$amount)>0.01)throw new RuntimeException('Profile/global totals differ');
    echo "PASS: grouping links preserve lots, detail drilldown, division scope, both domains\n";
    foreach (['MATERIAL'=>'inv_stock_adjustment','COMPONENT'=>'inv_component_adjustment'] as $domain=>$table) {
        $headers=$ci->db->query("SELECT id FROM $table WHERE status='POSTED' ".($domain==='MATERIAL'?"AND stock_scope='DIVISION' ":'')."ORDER BY posted_at DESC LIMIT 20")->result_array();
        foreach ($headers as $header) {
            $snapshot=$model->notification_snapshot($domain,(int)$header['id']);
            if (!$snapshot) continue;
            $message=Shrinkage_policy::notification_text($snapshot);
            if (mb_strlen($message)>3000 || !str_contains($message,'Susut transaksi ini') || str_contains($message,$snapshot['header']['adjustment_no'])) throw new RuntimeException('Notification format invalid');
            echo 'PASS: '.$domain.' actual posted document notification ('.mb_strlen($message)." characters), no queue writes\n";
            break;
        }
    }
    $daily=$model->daily_notification_snapshots(date('Y-m-d'));
    if (count($daily)!==2) throw new RuntimeException('Daily domains not separated');
    foreach ($daily as $snapshot) {
        $parts=Shrinkage_policy::daily_messages($snapshot);
        foreach ($parts as $part) if(strlen($part)>3000) throw new RuntimeException('Daily message too long');
        echo json_encode(['daily_domain'=>$snapshot['domain'],'date'=>date('Y-m-d'),'lots'=>count($snapshot['rows']),
            'messages'=>count($parts),'prior_month_lots'=>count(array_filter($snapshot['rows'],static fn($r)=>!empty($r['receipt_date'])&&$r['receipt_date']<date('Y-m-01')))],JSON_UNESCAPED_UNICODE)."\n";
    }
    if(in_array('--render-preview',$argv,true)){
        function html_escape($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
        function base_url($p){return 'file://'.dirname(__DIR__,2).'/'.$p;}
        function site_url($p){return 'https://example.invalid/'.$p;}
        $filters['detail']=$report['rows'][0]['key']??'';$report=$model->report($filters);
        $divisions=$model->divisions(null);$division_scope=null;$can_cost=true;
        ob_start();include APPPATH.'views/inventory/shrinkage.php';$html=ob_get_clean();
        file_put_contents('/tmp/finance-shrinkage-preview.html','<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#f5f1e9;font-family:Trebuchet MS,sans-serif}*{box-sizing:border-box}</style></head><body>'.$html.'</body></html>');
    }
    $ci->db->trans_rollback();
}catch(Throwable $e){$ci->db->trans_rollback();fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString());exit(1);}
