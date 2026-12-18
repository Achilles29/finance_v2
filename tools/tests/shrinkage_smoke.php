<?php
declare(strict_types=1);
define('BASEPATH',dirname(__DIR__,2).'/system/');define('APPPATH',dirname(__DIR__,2).'/application/');
require APPPATH.'libraries/Shrinkage_policy.php';class CI_Model{}require APPPATH.'models/Shrinkage_report_model.php';
$checks=0;$check=static function($ok,$label)use(&$checks){if(!$ok)throw new RuntimeException($label);$checks++;echo "PASS: $label\n";};
$row=['movement_type'=>'','ref_table'=>'','source_module'=>'','adjustment_category'=>'','origin_out'=>1,'delta'=>-10,'unresolved'=>0];
foreach (['PURCHASE_IN'=>'purchase','PRODUCTION_IN'=>'produced','TRANSFER_IN'=>'transfer_in','TRANSFER_OUT'=>'transfer_out','SPOIL_OUT'=>'spoil','SPOIL'=>'spoil','WASTE_OUT'=>'waste','WASTE'=>'waste','VARIANCE_OUT'=>'minus','ADJUSTMENT_MINUS'=>'minus','PROCESS_LOSS_OUT'=>'process','DISCARDED_OUT'=>'discard','OPENING'=>'other_in','ADJUSTMENT_PLUS'=>'other_in'] as $type=>$bucket) {
    $check(Shrinkage_policy::bucket(array_merge($row,['movement_type'=>$type]))===$bucket,$type.' classified');
}
$check(Shrinkage_policy::bucket(array_merge($row,['movement_type'=>'USAGE_OUT','ref_table'=>'pos_stock_commit']))==='pos','POS consumption separate');
$check(Shrinkage_policy::bucket(array_merge($row,['movement_type'=>'USAGE','source_module'=>'INVENTORY_DEFICIT_SETTLEMENT','ref_table'=>'inv_component_batch']))==='production','production deficit settlement is production use');
$check(Shrinkage_policy::bucket(array_merge($row,['movement_type'=>'USAGE_OUT','ref_table'=>'pur_store_request_fulfillment']))==='other_out','SR not falsely called sales');
$check(Shrinkage_policy::bucket(array_merge($row,['movement_type'=>'ADJUSTMENT','origin_out'=>0]))==='other_in','positive legacy adjustment is not shrinkage');
$check(Shrinkage_policy::bucket(array_merge($row,['movement_type'=>'SPOIL_OUT','unresolved'=>1]))==='unresolved','orphan reversal never inferred');
$check(Shrinkage_policy::amount('spoil',-10)+Shrinkage_policy::amount('spoil',2)===8.0,'spoil reversal reduces loss');
$check(Shrinkage_policy::amount('purchase',100)+Shrinkage_policy::amount('purchase',-20)===80.0,'purchase reversal reduces acquisition');
$check(Shrinkage_policy::ratio(10,0)===null && Shrinkage_policy::ratio(-10,100)===null,'undefined ratio not shown as zero');
$check(Shrinkage_policy::ratio(150,100)===150.0,'ratio above 100 not capped');
$m=new Shrinkage_report_model();
$check($m->filters([],null)['size']===30,'default pagination valid');
$check($m->filters(['division'=>3],2)['division']===2,'user division cannot be overridden');
$check($m->filters(['domain'=>'COMPONENT','group'=>'profile'],null)['group']==='lot','component always uses lot identity');
$check($m->filters(['domain'=>'MATERIAL','group'=>'global'],null)['group']==='lot','old grouping links cannot merge separate lots');
foreach ([['from'=>'2026-02-30'],['from'=>'2026-10-20','to'=>'2026-10-01'],['from'=>'2024-01-01','to'=>'2026-01-01'],['q'=>['bad']]] as $input) {
    try{$m->filters($input,null);throw new LogicException('Invalid filter accepted');}catch(InvalidArgumentException $e){$check(true,'invalid filter rejected');}
}
echo "OK: $checks checks\n";
