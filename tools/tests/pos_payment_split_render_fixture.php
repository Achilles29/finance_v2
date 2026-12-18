<?php
/** Local browser fixture. No app bootstrap, database, printing or live requests. */
function html_escape($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function site_url($v):string{return 'https://fixture.invalid/'.$v;}
function base_url($v):string{return 'file://'.dirname(__DIR__,2).'/'.$v;}
class PaidSplitFixture {
    public $load;
    public function __construct(){$this->load=new class{public function view($name,$data=[]) {}};}
    public function render(){
        $can_edit_payment_method=true;$pos_transaction_csrf_token=str_repeat('a',64);
        $payment_method_options=[['id'=>1,'method_name'=>'Tunai','method_type'=>'CASH','account_name'=>'Kas tunai'],['id'=>2,'method_name'=>'QRIS','method_type'=>'QRIS','account_name'=>'Bank QRIS']];
        include dirname(__DIR__,2).'/application/views/pos/order_paid_index.php';
    }
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="<?= base_url('assets/vendor/css/core.css') ?>"><link rel="stylesheet" href="<?= base_url('assets/css/theme-custom.css') ?>">
<script src="<?= base_url('assets/vendor/js/bootstrap.js') ?>"></script>
<script>
window.mockRequests=[];window.mockAlerts=[];window.alert=message=>window.mockAlerts.push(message);
window.fetch=async(url,options={})=>{
  if(url.includes('payment-line/update')){
    window.mockRequests.push({url,options});const body=new URLSearchParams(options.body);
    const lines=JSON.parse(body.get('payment_lines')).map((r,i)=>({...r,id:i+1,line_no:i+1,payment_id:1,status:'PAID',method_name:Number(r.payment_method_id)===1?'Tunai':'QRIS',company_account_name:Number(r.payment_method_id)===1?'Kas tunai':'Bank QRIS'}));
    return {ok:true,json:async()=>({ok:true,lines,line:lines[0],message:'Pembayaran dibagi.'})};
  }
  let result;
  if(url.includes('/draft/data'))result={ok:true,rows:[{id:1,order_no:'TEST-001',status:'PAID',grand_total:100000,paid_total:100000}],meta:{page:1,limit:20,total:1,total_pages:1}};
  else if(url.includes('/draft/load/1'))result={ok:true,header:{id:1,order_no:'TEST-001',status:'PAID',grand_total:100000,paid_total:100000},lines:[],refunds:[],payments:[{id:1,payment_no:'PAY-001',payment_type:'FINAL',payment_status:'PAID',net_amount:100000,lines:[{id:1,line_no:1,payment_method_id:1,method_name:'Tunai',company_account_name:'Kas tunai',amount:100000,status:'PAID'}]}]};
  else throw new Error('Unexpected request blocked: '+url);
  return {ok:true,text:async()=>JSON.stringify(result)};
};
</script></head><body><?php (new PaidSplitFixture())->render(); ?></body></html>
