<?php
declare(strict_types=1);
// Explicit read-only integration probe against the configured application DB.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
umask(0077);
if (!in_array('--read-only',$argv,true)) {fwrite(STDERR,"Use --read-only.\n");exit(1);}
date_default_timezone_set('Asia/Jakarta');
$root=dirname(__DIR__,2);
define('BASEPATH',$root.'/system/');define('APPPATH',$root.'/application/');define('ENVIRONMENT','production');
function log_message($level,$message): void {if($level==='error')fwrite(STDERR,$message."\n");}
function is_php($version): bool {return version_compare(PHP_VERSION,$version,'>=');}
function show_error($message='',...$args): void {throw new RuntimeException((string)$message);}
$ci=new stdClass();function &get_instance(){return $GLOBALS['ci'];}
require APPPATH.'config/database.php';require BASEPATH.'core/Model.php';require BASEPATH.'database/DB.php';
$db['default']['db_debug']=false;$ci->db=DB($db['default'],true);
$ci->db->query('SET SESSION TRANSACTION READ ONLY');$ci->db->trans_begin();
require APPPATH.'models/Upsell_model.php';$model=new Upsell_model();
try {
    $data=$model->analyse();
    if (!$data['ready']) throw new RuntimeException('Schema not ready.');
    $summary=['rows'=>count($data['rows']),'lots'=>count($data['lots']),'states'=>array_count_values(array_column($data['rows'],'state'))];
    $summary['lot_reconciliation']=array_count_values(array_column($data['lots'],'reconciliation'));
    $summary['evaluation_rows']=count($data['evaluation']);
    $summary['overstock_sources']=count(array_filter($data['evaluation'],static fn($r)=>$r['overstock']));
    foreach ($data['lots'] as $lot) {
        if ($lot['status']!=='OPEN' && ($lot['eligible'] || $lot['trigger'])) throw new RuntimeException('Historical lot included as available.');
        if ($lot['reconciliation']==='MATCH' && abs($lot['monthly_qty']-$lot['open_lot_qty'])>0.01) throw new RuntimeException('Invalid matched balance.');
    }
    foreach ($data['rows'] as $row) foreach ($row['triggers'] as $trigger) {
        if (($trigger['recipe_role']??'')!=='MAIN') throw new RuntimeException('Non-MAIN upsell trigger.');
    }
    $summary['jeruk_nipis_bar']=array_values(array_map(static fn($l)=>array_intersect_key($l,array_flip(['id','receipt_date','status','age','qty_balance','unit','monthly_qty','open_lot_qty','reconciliation','coverage_days'])),array_filter($data['lots'],static fn($l)=>$l['domain']==='MATERIAL' && (int)$l['source_id']===97 && (int)$l['division_id']===2 && $l['scope']==='REGULAR')));
    foreach ([2,3,5] as $division) {
        $scoped=$model->analyse($division);
        foreach ($scoped['rows'] as $r) {
            if ($r['division_id']!==$division) throw new RuntimeException('Division leak.');
            if ($r['target']<0 || $r['target']>$r['capacity']) throw new RuntimeException('Invalid target.');
            if ($r['state']!=='READY' && $r['target']!==0) throw new RuntimeException('Unsafe target.');
            $global=array_values(array_filter($data['rows'],static fn($g)=>$g['product_id']===$r['product_id'] && $g['scope']===$r['scope']))[0];
            if ($global['target']!==$r['target']) throw new RuntimeException('Targets must match across scoped/global screens.');
        }
        foreach ($scoped['lots'] as $lot) if ((int)$lot['division_id']!==$division) throw new RuntimeException('Lot division leak.');
        foreach ($scoped['evaluation'] as $flow) if ((int)$flow['division_id']!==$division) throw new RuntimeException('Evaluation division leak.');
        $summary['division_'.$division]=count($scoped['rows']);
    }
    $summary['examples']=array_map(static fn($r)=>array_intersect_key($r,array_flip(['product_name','division','scope','state','capacity','target','sales7','sales30'])),array_slice($data['rows'],0,5));
    echo json_encode($summary,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
    if (in_array('--render-preview',$argv,true)) {
        function html_escape($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
        function base_url($p){return 'file://'.dirname(__DIR__,2).'/'.$p;}
        function site_url($p){return 'https://example.invalid/'.$p;}
        $view=new class{public $session;};$view->session=new class{public function flashdata($k){return null;}};
        $render=function()use($data){
            $analysis=$data;$can_edit=true;$can_cost=true;$division_scope=null;$csrf='preview-only';
            include APPPATH.'views/pos/upsell.php';
        };
        ob_start();$render->call($view);$html=ob_get_clean();
        $html='<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#f4f1eb;font-family:"Trebuchet MS",sans-serif}*{box-sizing:border-box}</style></head><body>'.$html.'</body></html>';
        file_put_contents('/tmp/finance-upsell-preview.html',$html);echo "Preview: /tmp/finance-upsell-preview.html\n";
        require_once APPPATH.'libraries/Module_notification.php';
        $renderNotifications=function(){
            $ready=true;$csrf='preview-only';$rules=[];
            foreach(['WA','TELEGRAM'] as $channel)foreach(Module_notification::events($channel) as $event=>$title){
                $rules[$channel][$event]=['is_enabled'=>0,'delivery_mode'=>$event==='UPSELL_PRIORITY'?'SCHEDULED':'REALTIME','interval_minutes'=>15,'send_at_times_json'=>'["10:00","17:00"]','targets'=>[]];
            }
            $targets=['WA'=>[],'TELEGRAM'=>[]];
            include APPPATH.'views/notifications/center.php';
        };
        ob_start();$renderNotifications->call($view);$notificationHtml=ob_get_clean();
        file_put_contents('/tmp/finance-notification-preview.html','<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>'.$notificationHtml.'</body></html>');
    }
    $ci->db->trans_rollback();
} catch(Throwable $e){$ci->db->trans_rollback();fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString()."\n");exit(1);}
