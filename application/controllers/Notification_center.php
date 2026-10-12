<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Notification_center extends MY_Controller
{
    private const CSRF_KEY='notification_center_csrf';

    public function __construct()
    {
        parent::__construct();
        $this->load->model('Module_notification_model');
    }

    private function require_superadmin(): void
    {
        if (!$this->is_superadmin()) show_error('Pengaturan notifikasi hanya dapat dibuka Superadmin.',403,'Akses Ditolak');
    }

    private function token(): string
    {
        $token=(string)$this->session->userdata(self::CSRF_KEY);
        if (!preg_match('/\A[a-f0-9]{64}\z/D',$token)) { $token=bin2hex(random_bytes(32)); $this->session->set_userdata(self::CSRF_KEY,$token); }
        return $token;
    }

    public function index(): void
    {
        $this->require_superadmin();
        $this->render('notifications/center',[
            'title'=>'Pusat Pengaturan Notifikasi','active_menu'=>'notification.center',
            'ready'=>$this->Module_notification_model->ready(),
            'rules'=>['WA'=>$this->Module_notification_model->rules('WA'),'TELEGRAM'=>$this->Module_notification_model->rules('TELEGRAM')],
            'targets'=>['WA'=>$this->Module_notification_model->available_targets('WA'),'TELEGRAM'=>$this->Module_notification_model->available_targets('TELEGRAM')],
            'csrf'=>$this->token(),
        ]);
    }

    public function save(): void
    {
        $this->require_superadmin();
        if (strtoupper((string)$this->input->method(true))!=='POST'
            || !hash_equals($this->token(),(string)$this->input->post('notification_center_csrf',true))) {
            $this->session->set_flashdata('error','Sesi pengaturan kedaluwarsa. Muat ulang halaman sebelum menyimpan.');
            redirect('notification-center'); return;
        }
        try {
            $data=$this->input->post('notifications');
            $this->Module_notification_model->save_center_settings(is_array($data)?$data:[],(int)($this->current_user['id']??0));
            $this->session->set_flashdata('success','Status, ritme, dan tujuan notifikasi berhasil disimpan.');
        } catch (Throwable $error) {
            $this->session->set_flashdata('error',$error->getMessage());
        }
        redirect('notification-center');
    }
}
