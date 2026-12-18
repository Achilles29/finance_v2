<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Upsell extends MY_Controller
{
    private const PAGE='pos.upsell.index';
    public function __construct()
    {
        parent::__construct();
        $this->load->model('Upsell_model');
    }

    private function token(): string
    {
        $token=(string)$this->session->userdata('upsell_csrf');
        if (!preg_match('/^[a-f0-9]{64}$/D',$token)) {
            $token=bin2hex(random_bytes(32));$this->session->set_userdata('upsell_csrf',$token);
        }
        return $token;
    }

    public function index(): void
    {
        $this->require_permission(self::PAGE,'view');
        $scope=$this->active_division_id();
        $data=$this->Upsell_model->analyse($scope);
        $this->render('pos/upsell',[
            'title'=>'Prioritas Upsell','active_menu'=>'pos.upsell','analysis'=>$data,
            'can_edit'=>$this->can(self::PAGE,'edit'),'can_cost'=>$this->is_superadmin(),
            'division_scope'=>$scope,'csrf'=>$this->token(),
        ]);
    }

    public function save(): void
    {
        $this->require_permission(self::PAGE,'edit');
        if (strtoupper($this->input->method(true))!=='POST' || !hash_equals($this->token(),(string)$this->input->post('upsell_csrf',true))) {
            show_error('Sesi formulir kedaluwarsa. Muat ulang halaman.',403);return;
        }
        try {
            $input=$this->input->post('rule');
            $this->Upsell_model->save_rule(is_array($input)?$input:[],(int)($this->current_user['id']??0),$this->active_division_id());
            $this->session->set_flashdata('success','Aturan upsell disimpan. Stok, harga, dan resep tidak diubah.');
        } catch (Throwable $e) { $this->session->set_flashdata('error',$e->getMessage()); }
        redirect('pos/upsell#rules');
    }
}
