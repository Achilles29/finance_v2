<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || !in_array('--db-temp',$argv,true)) exit("Use --db-temp (connection-local temporary fixtures only).\n");
umask(0077);date_default_timezone_set('Asia/Jakarta');
$root=dirname(__DIR__,2);define('BASEPATH',$root.'/system/');define('APPPATH',$root.'/application/');define('ENVIRONMENT','production');
function log_message($l,$m):void{if($l==='error')fwrite(STDERR,$m."\n");}
function is_php($v):bool{return version_compare(PHP_VERSION,$v,'>=');}
function show_error($m='',...$a):void{throw new RuntimeException((string)$m);}
$ci=new stdClass();function &get_instance(){return $GLOBALS['ci'];}
require APPPATH.'config/database.php';require BASEPATH.'core/Model.php';require BASEPATH.'database/DB.php';
require APPPATH.'models/Shrinkage_report_model.php';
$db['default']['db_debug']=false;$db['default']['pconnect']=false;$ci->db=DB($db['default'],true);
$schemas=[
'mst_material'=>"id INT PRIMARY KEY,material_name VARCHAR(100)",
'mst_item'=>"id INT PRIMARY KEY,material_id INT,item_name VARCHAR(100)",
'mst_component'=>"id INT PRIMARY KEY,component_name VARCHAR(100)",
'mst_uom'=>"id INT PRIMARY KEY,code VARCHAR(20)",
'mst_operational_division'=>"id INT PRIMARY KEY,name VARCHAR(50)",
'inv_material_fifo_lot'=>"id INT PRIMARY KEY,lot_no VARCHAR(80),receipt_date DATE,division_id INT DEFAULT 2,location_scope VARCHAR(20) DEFAULT 'DIVISION',destination_type VARCHAR(30) DEFAULT 'BAR',item_id INT NULL,material_id INT DEFAULT 69,content_uom_id INT DEFAULT 1,profile_key VARCHAR(64) DEFAULT 'SAME',qty_in DECIMAL(18,4),qty_out DECIMAL(18,4) DEFAULT 0,qty_balance DECIMAL(18,4),unit_cost DECIMAL(18,6) DEFAULT 2,source_table VARCHAR(80),source_id INT DEFAULT 700,status VARCHAR(20) DEFAULT 'OPEN'",
'inv_component_lot'=>"id INT PRIMARY KEY,lot_no VARCHAR(80),receipt_date DATE,division_id INT DEFAULT 2,location_type VARCHAR(30) DEFAULT 'BAR',component_id INT DEFAULT 1,uom_id INT DEFAULT 1,qty_in_total DECIMAL(18,4),qty_out_total DECIMAL(18,4) DEFAULT 0,qty_balance DECIMAL(18,4),unit_cost DECIMAL(18,6) DEFAULT 2,source_table VARCHAR(80),source_id INT DEFAULT 700,status VARCHAR(20) DEFAULT 'OPEN'",
'inv_material_fifo_issue_log'=>"id INT PRIMARY KEY,issue_no VARCHAR(80),issue_date DATE,source_table VARCHAR(80),source_module VARCHAR(50) DEFAULT '',source_id INT,source_line_id INT,notes VARCHAR(255) DEFAULT '',status VARCHAR(20) DEFAULT 'POSTED'",
'inv_component_lot_issue_log'=>"id INT PRIMARY KEY,issue_no VARCHAR(80),issue_date DATE,source_table VARCHAR(80),source_module VARCHAR(50) DEFAULT '',source_id INT,source_line_id INT,notes VARCHAR(255) DEFAULT '',status VARCHAR(20) DEFAULT 'POSTED'",
'inv_material_fifo_issue_line'=>"id INT PRIMARY KEY,issue_id INT,lot_id INT,qty_out DECIMAL(18,4),total_cost DECIMAL(18,2)",
'inv_component_lot_issue_line'=>"id INT PRIMARY KEY,issue_id INT,lot_id INT,qty_out DECIMAL(18,4),total_cost DECIMAL(18,2)",
'inv_stock_adjustment'=>"id INT PRIMARY KEY,adjustment_no VARCHAR(80),adjustment_date DATE,status VARCHAR(20) DEFAULT 'POSTED',division_id INT DEFAULT 2,stock_scope VARCHAR(20) DEFAULT 'DIVISION'",
'inv_component_adjustment'=>"id INT PRIMARY KEY,adjustment_no VARCHAR(80),adjustment_date DATE,status VARCHAR(20) DEFAULT 'POSTED',division_id INT DEFAULT 2",
'inv_stock_adjustment_line'=>"id INT PRIMARY KEY,adjustment_id INT,input_mode VARCHAR(30) DEFAULT 'DELTA',spoil_issue_id INT NULL,waste_issue_id INT NULL,process_loss_issue_id INT NULL,variance_issue_id INT NULL,qty_spoil_content DECIMAL(18,4) DEFAULT 0,qty_waste_content DECIMAL(18,4) DEFAULT 0,qty_variance_content DECIMAL(18,4) DEFAULT 0,qty_process_loss_content DECIMAL(18,4) DEFAULT 0",
'inv_component_adjustment_line'=>"id INT PRIMARY KEY,adjustment_id INT,input_mode VARCHAR(30) DEFAULT 'DELTA',qty_spoil DECIMAL(18,4) DEFAULT 0,qty_waste DECIMAL(18,4) DEFAULT 0,qty_adjust_neg DECIMAL(18,4) DEFAULT 0",
'inv_stock_cutoff_event'=>"id INT PRIMARY KEY,stock_domain VARCHAR(20),lot_id INT,event_date DATE,direction VARCHAR(10),qty DECIMAL(18,4),total_value DECIMAL(18,2),source_table VARCHAR(80),source_id INT,source_line_id INT",
'inv_stock_movement_log'=>"id INT PRIMARY KEY,movement_date DATE,movement_no VARCHAR(50),division_id INT DEFAULT 2,destination_type VARCHAR(30) DEFAULT 'BAR',movement_scope VARCHAR(20) DEFAULT 'DIVISION',material_id INT DEFAULT 69,item_id INT NULL,content_uom_id INT DEFAULT 1,profile_key VARCHAR(64) DEFAULT 'SAME',profile_name VARCHAR(100) DEFAULT '',profile_brand VARCHAR(100) DEFAULT '',movement_type VARCHAR(30),ref_table VARCHAR(80) DEFAULT '',ref_id INT DEFAULT 1,adjustment_category VARCHAR(30) DEFAULT '',qty_content_delta DECIMAL(18,4),unit_cost DECIMAL(18,6) DEFAULT 2,notes VARCHAR(255) DEFAULT '',reversal_of_movement_id INT NULL",
'inv_component_movement_log'=>"id INT PRIMARY KEY,movement_date DATE,movement_no VARCHAR(50),division_id INT DEFAULT 2,location_type VARCHAR(30) DEFAULT 'BAR',component_id INT DEFAULT 1,uom_id INT DEFAULT 1,movement_type VARCHAR(30),source_table VARCHAR(80) DEFAULT '',source_module VARCHAR(50) DEFAULT '',source_id INT DEFAULT 1,qty_in DECIMAL(18,4) DEFAULT 0,qty_out DECIMAL(18,4) DEFAULT 0,total_cost DECIMAL(18,2),notes VARCHAR(255) DEFAULT '',reversal_of_movement_id INT NULL",
];
foreach($schemas as $table=>$schema)if(!$ci->db->query("CREATE TEMPORARY TABLE $table ($schema)"))throw new RuntimeException('Cannot isolate '.$table);
function add(string $table,array $data):void{
    if(!isset($GLOBALS['schemas'][$table]))throw new RuntimeException('Not a fixture table');
    if(!$GLOBALS['ci']->db->insert($table,$data))throw new RuntimeException('Fixture insert failed '.$table);
}
$checks=0;
function check(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);$GLOBALS['checks']++;echo "PASS: $name\n";}
function byLot(array $r,int $id):array{foreach($r['rows'] as $row)if($row['lot_id']===$id)return $row;throw new RuntimeException('Missing lot '.$id);}
function issue(string $domain,int $id,int $lot,float $qty,string $table,int $doc,int $line=1,string $date='2026-10-05',string $status='POSTED'):void{
    $prefix=$domain==='MATERIAL'?'inv_material_fifo':'inv_component_lot';
    add($prefix.'_issue_log',['id'=>$id,'issue_no'=>'TEST-ISSUE-'.$id,'issue_date'=>$date,'source_table'=>$table,'source_id'=>$doc,'source_line_id'=>$line,'status'=>$status]);
    add($prefix.'_issue_line',['id'=>$id,'issue_id'=>$id,'lot_id'=>$lot,'qty_out'=>$qty,'total_cost'=>$qty*2]);
}
add('mst_material',['id'=>69,'material_name'=>'FRESH MILK']);
add('mst_component',['id'=>1,'component_name'=>'CREAM']);
add('mst_uom',['id'=>1,'code'=>'ML']);
add('mst_operational_division',['id'=>2,'name'=>'BAR']);
add('mst_operational_division',['id'=>3,'name'=>'KITCHEN']);
foreach([
    [1,'2026-09-10',100,40,'pur_purchase_receipt',2,'BAR','DIVISION'],
    [2,'2026-10-02',200,185,'pur_store_request_fulfillment',2,'BAR','DIVISION'],
    [3,'2026-09-01',1000,990,'inv_division_stock_opening_snapshot',2,'BAR','DIVISION'],
    [4,'2026-10-01',50,0,'pur_purchase_receipt',2,'BAR','DIVISION'],
    [5,'2026-10-01',999,999,'pur_purchase_receipt',3,'KITCHEN','DIVISION'],
    [6,'2026-10-01',888,888,'pur_purchase_receipt',2,'BAR_EVENT','DIVISION'],
    [7,'2026-10-01',777,777,'pur_purchase_receipt',2,'GUDANG','WAREHOUSE'],
    [8,'2026-08-01',10,10,'pur_purchase_receipt',2,'BAR','DIVISION'],
] as [$id,$date,$qty,$balance,$source,$division,$location,$scope])
    add('inv_material_fifo_lot',['id'=>$id,'lot_no'=>'TEST-LOT-'.$id,'receipt_date'=>$date,'qty_in'=>$qty,'qty_out'=>$qty-$balance,'qty_balance'=>$balance,'source_table'=>$source,'division_id'=>$division,'destination_type'=>$location,'location_scope'=>$scope]);
add('inv_stock_adjustment',['id'=>99,'adjustment_no'=>'TEST-SECRET-DOCUMENT','adjustment_date'=>'2026-10-05']);
add('inv_stock_adjustment_line',['id'=>1,'adjustment_id'=>99,'waste_issue_id'=>3,'qty_waste_content'=>15]);
add('inv_stock_adjustment_line',['id'=>2,'adjustment_id'=>99,'spoil_issue_id'=>4,'qty_spoil_content'=>5]);
issue('MATERIAL',1,1,30,'pos_stock_commit',10);
issue('MATERIAL',2,1,20,'inv_component_batch',11);
issue('MATERIAL',3,1,10,'inv_stock_adjustment',99);
add('inv_material_fifo_issue_line',['id'=>33,'issue_id'=>3,'lot_id'=>2,'qty_out'=>5,'total_cost'=>10]);
issue('MATERIAL',4,2,5,'inv_stock_adjustment',99,2);
issue('MATERIAL',5,2,5,'inv_stock_transfer',12);
issue('MATERIAL',6,3,10,'pos_stock_commit',13);
issue('MATERIAL',7,1,500,'inv_stock_adjustment',99,1,'2026-10-05','VOID');
issue('MATERIAL',8,1,0,'pos_stock_commit',14);
add('inv_stock_cutoff_event',['id'=>1,'stock_domain'=>'MATERIAL','lot_id'=>4,'event_date'=>'2026-10-31','direction'=>'OUT','qty'=>50,'total_value'=>100,'source_table'=>'inv_division_monthly_stock','source_id'=>1,'source_line_id'=>1]);
foreach([[1,'WASTE_OUT',-15],[2,'SPOIL_OUT',-5]] as [$id,$type,$qty])
    add('inv_stock_movement_log',['id'=>$id,'movement_date'=>'2026-10-05','movement_no'=>'M'.$id,'movement_type'=>$type,'ref_table'=>'inv_stock_adjustment','ref_id'=>99,'qty_content_delta'=>$qty]);
$m=new Shrinkage_report_model();
$f=$m->filters(['from'=>'2026-10-01','to'=>'2026-10-31','division'=>3,'location'=>'REGULAR'],2);
$r=$m->report($f);$a=byLot($r,1);$b=byLot($r,2);
check($r['total']===4,'same profile remains separate lots; inactive/warehouse/other division/event excluded');
check($a['received']===100.0 && $a['qty']['pos']===30.0 && $a['qty']['production']===20.0,'prior-month receipt keeps exact basis and net POS/production allocation');
check($a['loss']===10.0 && $a['ratio_received']===10.0 && $a['remaining']===40.0 && $a['gap']===0.0,'lot loss and balance reconcile without profile dilution');
check($b['qty']['transfer_in']===200.0 && $b['qty']['purchase']===0.0 && $b['loss']===10.0 && $b['ratio_received']===5.0,'SR receipt not double-counted as PO; shared issue split by actual lot');
check($b['qty']['transfer_out']===5.0,'transfer is not POS or shrinkage');
check(byLot($r,3)['qty']['other_in']===1000.0,'opening lot does not masquerade as a purchase');
check(byLot($r,4)['loss']===0.0 && byLot($r,4)['gap']===50.0,'structural month closure never becomes physical loss');
check(!$r['coverage'],'ledger and allocated period losses reconcile');
$d=$m->report(array_merge($f,['detail'=>$a['key']]));
check($d['detail_count']===4 && count($d['details'])===4,'detail includes receipt plus live allocations, skips VOID and zero net');
$receipt=array_values(array_filter($d['details'],fn($v)=>$v['bucket']==='purchase'))[0];
check((int)$receipt['ref_id']===700,'receipt document reference is not replaced by material identity');
$notification=$m->notification_snapshot('MATERIAL',99);$message=Shrinkage_policy::notification_text($notification);
check(count($notification['rows'])===2,'notification uses affected lots even when received before the month');
check(!str_contains($message,'TEST-SECRET')&&!str_contains($message,'TEST-LOT')&&!str_contains($message,'SAME')&&mb_strlen($message)<800,'notification is short and excludes technical codes');
check(str_contains($message,'Lot masuk 100 ML dari PO')&&str_contains($message,'Lot masuk 200 ML dari SR/transfer')
    &&substr_count($message,'Susut transaksi ini 10 ML')===2,'notification uses per-document loss against each actual lot');
add('inv_stock_adjustment',['id'=>222,'adjustment_no'=>'UNALLOCATED','adjustment_date'=>'2026-10-06']);
add('inv_stock_movement_log',['id'=>3,'movement_date'=>'2026-10-06','movement_no'=>'M3','movement_type'=>'SPOIL_OUT','ref_table'=>'inv_stock_adjustment','ref_id'=>222,'qty_content_delta'=>-9]);
$unmapped=$m->notification_snapshot('MATERIAL',222);
check(count($unmapped['rows'])===1&&$unmapped['rows'][0]['received']===null&&$unmapped['rows'][0]['loss']===9.0,'unallocated legacy loss is notified without invented lot/ratio');
check(str_contains(Shrinkage_policy::notification_text($unmapped),'Alokasi lot belum lengkap'),'unmapped notification explains missing denominator');
check(count($m->report($f)['coverage'])===1,'unallocated shrinkage is visible in report');
$event=$m->report(array_merge($f,['location'=>'EVENT']));check($event['total']===1&&$event['rows'][0]['lot_id']===6,'event location remains separate');
$search=$m->report(array_merge($f,['q'=>'TEST-LOT-2']));check($search['total']===1&&$search['rows'][0]['lot_id']===2,'lot-number search works');
$second=$m->report(array_merge($f,['size'=>1,'page'=>2]));check($second['page']===2&&count($second['rows'])===1,'lot pagination works');
$cross=$m->report(array_merge($f,['detail'=>hash('sha256','MATERIAL:lot:5')]));check($cross['detail']===null,'detail hash cannot bypass division scope');
foreach([[1,100,40,'OPEN'],[2,100,100,'VOID'],[3,100,80,'OPEN'],[4,100,100,'OPEN']] as [$id,$qty,$balance,$status])
    add('inv_component_lot',['id'=>$id,'lot_no'=>'COMP-'.$id,'receipt_date'=>'2026-09-01','qty_in_total'=>$qty,'qty_out_total'=>$qty-$balance,'qty_balance'=>$balance,'source_table'=>'inv_component_batch','status'=>$status]);
foreach([200,201,202,203] as $id)add('inv_component_adjustment',['id'=>$id,'adjustment_no'=>'COMP-ADJ-'.$id,'adjustment_date'=>'2026-10-05','status'=>$id===203?'VOID':'POSTED']);
add('inv_component_adjustment_line',['id'=>1,'adjustment_id'=>200,'qty_spoil'=>5,'qty_waste'=>5]);
add('inv_component_adjustment_line',['id'=>2,'adjustment_id'=>201,'input_mode'=>'PHYSICAL_COUNT','qty_adjust_neg'=>20]);
add('inv_component_adjustment_line',['id'=>3,'adjustment_id'=>202,'input_mode'=>'PHYSICAL_COUNT','qty_spoil'=>5]);
add('inv_component_adjustment_line',['id'=>4,'adjustment_id'=>203,'input_mode'=>'PHYSICAL_COUNT','qty_spoil'=>10]);
issue('COMPONENT',1,1,30,'pos_stock_commit',1);
issue('COMPONENT',2,1,10,'inv_component_adjustment',200);
issue('COMPONENT',3,2,100,'inv_component_adjustment',200);
foreach([[10,1,20,201,2],[11,3,20,202,3],[12,4,10,203,4]] as [$id,$lot,$qty,$doc,$line])
    add('inv_stock_cutoff_event',['id'=>$id,'stock_domain'=>'COMPONENT','lot_id'=>$lot,'event_date'=>'2026-10-05','direction'=>'OUT','qty'=>$qty,'total_value'=>$qty*2,'source_table'=>'inv_component_adjustment','source_id'=>$doc,'source_line_id'=>$line]);
foreach([[1,200,5,'SPOIL'],[2,200,5,'WASTE'],[3,201,20,'ADJUSTMENT_MINUS'],[4,202,5,'SPOIL']] as [$id,$doc,$qty,$type])
    add('inv_component_movement_log',['id'=>$id,'movement_date'=>'2026-10-05','movement_no'=>'C'.$id,'movement_type'=>$type,'source_table'=>'inv_component_adjustment','source_id'=>$doc,'qty_out'=>$qty,'total_cost'=>$qty*2]);
$cf=array_merge($f,['domain'=>'COMPONENT']);$cr=$m->report($cf);$c=byLot($cr,1);
check($cr['total']===3,'VOID component receipt excluded even if legacy issue remains');
check($c['qty']['produced']===100.0&&$c['qty']['pos']===30.0,'component production receipt and POS usage traced independently');
check($c['qty']['adjustment']===10.0&&$c['qty']['spoil']===0.0&&$c['qty']['waste']===0.0,'mixed legacy category is not arbitrarily split by ratio');
check($c['qty']['minus']===20.0&&$c['loss']===30.0&&$c['gap']===0.0&&$c['ratio_received']===30.0,'physical-count audit counted once only when document and lot totals reconcile');
check(byLot($cr,3)['loss']===0.0&&byLot($cr,3)['gap']===20.0,'unreconciled structural correction is not invented physical loss');
check(byLot($cr,4)['loss']===0.0,'VOID count document cannot create a loss');
$physical=$m->notification_snapshot('COMPONENT',201);
check(count($physical['rows'])===1&&$physical['rows'][0]['loss']===20.0&&$physical['rows'][0]['received']===100.0,'physical-count notification identifies original lot');
$bad=$m->notification_snapshot('COMPONENT',202);
check($bad['rows'][0]['loss']===5.0&&$bad['rows'][0]['received']===null,'mismatched audit sends document loss, not structural quantity');
check($m->notification_snapshot('COMPONENT',203)===null,'VOID document sends no notification');
$cd=$m->report(array_merge($cf,['detail'=>$c['key']]));check($cd['detail_count']===4&&count($cd['details'])===4,'physical-count audit appears in lot detail');
add('inv_stock_cutoff_event',['id'=>20,'stock_domain'=>'COMPONENT','lot_id'=>1,'event_date'=>'2026-10-06','direction'=>'IN','qty'=>20,'total_value'=>40,'source_table'=>'inv_stock_cutoff_event','source_id'=>10]);
$reversed=byLot($m->report($cf),1);
check($reversed['qty']['minus']===0.0,'reversed structural event not counted again');
add('inv_stock_adjustment',['id'=>100,'adjustment_no'=>'SECOND-TODAY','adjustment_date'=>'2026-10-05']);
add('inv_stock_adjustment_line',['id'=>3,'adjustment_id'=>100,'waste_issue_id'=>9,'qty_waste_content'=>2]);
issue('MATERIAL',9,1,2,'inv_stock_adjustment',100,3);
add('inv_stock_movement_log',['id'=>4,'movement_date'=>'2026-10-05','movement_no'=>'M4','movement_type'=>'WASTE_OUT','ref_table'=>'inv_stock_adjustment','ref_id'=>100,'qty_content_delta'=>-2]);
add('inv_stock_adjustment',['id'=>98,'adjustment_no'=>'PRIOR-MONTH','adjustment_date'=>'2026-09-20']);
add('inv_stock_adjustment_line',['id'=>4,'adjustment_id'=>98,'spoil_issue_id'=>10,'qty_spoil_content'=>3]);
issue('MATERIAL',10,1,3,'inv_stock_adjustment',98,4,'2026-09-20');
add('inv_stock_movement_log',['id'=>5,'movement_date'=>'2026-09-20','movement_no'=>'M5','movement_type'=>'SPOIL_OUT','ref_table'=>'inv_stock_adjustment','ref_id'=>98,'qty_content_delta'=>-3]);
$ci->db->where('id',1)->update('inv_material_fifo_lot',['qty_balance'=>35,'qty_out'=>65]);
$day=$m->daily_notification_snapshots('2026-10-05');
check(count($day)===2&&$day[0]['domain']==='MATERIAL'&&$day[1]['domain']==='COMPONENT','daily command separates both domains');
$material=$day[0];$dailyLot=byLot($material,1);
check(count($material['rows'])===2&&$dailyLot['loss']===12.0,'daily list includes all documents today and excludes other dates');
check($dailyLot['received']===100.0&&$dailyLot['ratio_received']===12.0&&$dailyLot['receipt_date']==='2026-09-10','prior-month lot retained, denominator counted once across multiple documents');
check($dailyLot['lifetime_loss']===15.0&&$dailyLot['lifetime_ratio_received']===15.0,'daily loss separate from lifetime including prior-month shrinkage');
check($dailyLot['qty']['production']===20.0&&$dailyLot['qty']['pos']===30.0&&$dailyLot['remaining']===35.0,'daily merging never doubles lifetime production, sales, or remaining');
$realtime=$m->notification_snapshot('MATERIAL',99);
$realtimeLot=byLot($realtime,1);
check($realtimeLot['loss']===10.0&&$realtimeLot['lifetime_loss']===15.0,'automatic document alert retains independent lifetime loss');
$materialText=implode("\n",Shrinkage_policy::daily_messages($material));
$componentText=implode("\n",Shrinkage_policy::daily_messages($day[1]));
check(str_contains($materialText,'12 ML (12,00%)')&&str_contains($materialText,'Akumulasi susut 15 ML (15,00%)'),'daily message shows daily and lifetime ratios separately');
check(str_contains($materialText,'Dipakai: produksi 20 ML | sales/POS 30 ML')&&str_contains($materialText,'Sisa 35 ML'),'message includes production, POS consumption, and current balance');
check(str_contains($materialText,'Transfer keluar 5 ML'),'non-loss outflow explains lot reconciliation');
check(!str_contains(Shrinkage_policy::notification_text($unmapped),'Sisa 0'),'unallocated lot never invents a zero balance');
check(str_contains($materialText,' PO ')&&str_contains($materialText,' SR/transfer ')&&!str_contains($materialText,'hasil produksi'),'material messages use PO/SR, not production');
check(str_contains($componentText,'hasil produksi')&&!str_contains($componentText,' PO ')&&!str_contains($componentText,' SR/transfer '),'component messages use production, not PO/SR');
$empty=$m->daily_notification_snapshots('2026-12-01');
check(!$empty[0]['rows']&&!$empty[1]['rows']&&count(Shrinkage_policy::daily_messages($empty[0]))===1,'empty day explicitly reports no losses per domain');
$many=$material;$many['rows']=[];
for($i=0;$i<11;$i++){$row=$dailyLot;$row['name']='UNIQUE ITEM '.$i;$many['rows'][]=$row;}
$pages=Shrinkage_policy::daily_messages($many);
check(count($pages)===3&&str_contains($pages[2],'UNIQUE ITEM 10'),'long daily list paginates instead of silently dropping items');
require_once APPPATH.'libraries/TelegramBotClient.php';
$parts=TelegramBotClient::split_message($materialText."\f".$componentText);
check(count($parts)===2&&$parts[0]===$materialText&&$parts[1]===$componentText,'Telegram sends separate material/component messages');
$longParts=TelegramBotClient::split_message(str_repeat('a',8000)."\f".'component');
check(count($longParts)===4&&max(array_map('strlen',$longParts))<=3800&&$longParts[3]==='component','explicit Telegram boundaries preserve existing byte limits');
echo "OK: $checks isolated lot checks; no persistent records or notification queues changed.\n";
$ci->db->close();
