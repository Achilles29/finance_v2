<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Grabfood_stock extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('Grabfood_stock_audit_model');
    }

    public function index(): void
    {
        $this->require_permission('pos.grabfood.stock.audit','view');
        $stores=$this->Grabfood_stock_audit_model->stores();
        $storeId=max(0,(int)$this->input->get('store_id',true));
        if($storeId===0){foreach($stores as $store)if(!empty($store['store_id'])){$storeId=(int)$store['store_id'];break;}}
        $storeRow=null;foreach($stores as $store)if((int)($store['store_id']??0)===$storeId){$storeRow=$store;break;}
        $latest=$storeRow?$this->Grabfood_stock_audit_model->latest_check($storeId):null;
        $this->render('pos/grabfood_stock_audit',[
            'page_title'=>'Audit Stok GrabFood','active_menu'=>'pos.grabfood.stock.audit','stores'=>$stores,'selected_store_id'=>$storeId,
            'selected_store'=>$storeRow,'products'=>$storeRow?$this->Grabfood_stock_audit_model->products($storeId):[],
            'latest_check'=>$latest,'latest_lines'=>$latest?$this->Grabfood_stock_audit_model->latest_lines((int)$latest['id']):[],
        ]);
    }

    public function save_store(): void
    {
        $this->require_permission('pos.grabfood.stock.audit','edit');
        $result=$this->Grabfood_stock_audit_model->save_store((int)$this->input->post('outlet_id',true),trim((string)$this->input->post('merchant_id',true)),trim((string)$this->input->post('store_label',true)));
        $this->session->set_flashdata(!empty($result['ok'])?'success':'error',(string)$result['message']);
        redirect('pos/grabfood-stock'.(!empty($result['ok'])?'?store_id='.(int)($result['store_id']??0):''));
    }

    public function save_mapping(): void
    {
        $this->require_permission('pos.grabfood.stock.audit','edit');
        $storeId=(int)$this->input->post('store_id',true);
        $result=$this->Grabfood_stock_audit_model->save_mapping($storeId,(int)$this->input->post('product_id',true),trim((string)$this->input->post('grab_item_id',true)),trim((string)$this->input->post('grab_item_name',true)));
        $this->session->set_flashdata(!empty($result['ok'])?'success':'error',(string)$result['message']);
        redirect('pos/grabfood-stock?store_id='.$storeId.'#mapping');
    }

    public function deactivate_mapping(int $mapId): void
    {
        $this->require_permission('pos.grabfood.stock.audit','edit');
        $storeId=max(0,(int)$this->input->post('store_id',true));
        $ok=$this->Grabfood_stock_audit_model->deactivate_mapping($mapId);
        $this->session->set_flashdata($ok?'success':'error',$ok?'Pemetaan dinonaktifkan.':'Gagal menonaktifkan pemetaan.');
        redirect('pos/grabfood-stock?store_id='.$storeId.'#mapping');
    }

    public function import_snapshot(): void
    {
        $this->require_permission('pos.grabfood.stock.audit','edit');
        $storeId=(int)$this->input->post('store_id',true);
        $result=$this->Grabfood_stock_audit_model->import_snapshot($storeId,(string)$this->input->post('snapshot_csv',false),(int)($this->current_user['id']??0));
        if(!empty($result['ok'])&&!empty($result['new_mismatch_count'])){
            $this->load->model('Module_notification_model');
            try{$this->Module_notification_model->enqueue_grabfood_stock_alert((int)$result['check_id']);}
            catch(Throwable $error){log_message('error','GrabFood mismatch notification enqueue failed: '.$error->getMessage());}
        }
        $this->session->set_flashdata(!empty($result['ok'])?'success':'error',(string)$result['message'].(!empty($result['ok'])?' '.$result['mismatch_count'].' selisih, '.$result['unmapped_count'].' belum dipetakan.':''));
        redirect('pos/grabfood-stock?store_id='.$storeId.'#audit');
    }
}
