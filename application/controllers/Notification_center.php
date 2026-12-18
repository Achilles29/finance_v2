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
            if ($this->input->post('notification_form_complete',true)!=='1') throw new RuntimeException('Formulir tidak lengkap atau terlalu besar. Muat ulang; pengaturan lama tidak diubah.');
            $json=$this->input->post('notifications_json');
            if ($json!==null && (!is_string($json) || strlen($json)>200000)) throw new RuntimeException('Ukuran pengaturan tidak valid.');
            $data=$json!==null ? json_decode($json,true,32,JSON_THROW_ON_ERROR) : $this->input->post('notifications');
            $this->Module_notification_model->save_center_settings(is_array($data)?$data:[],(int)($this->current_user['id']??0));
            $this->session->set_flashdata('success','Status, ritme, jam kirim, dan tujuan notifikasi berhasil disimpan.');
        } catch (Throwable $error) {
            $this->session->set_flashdata('error',$error->getMessage());
        }
        redirect('notification-center');
    }

    public function test_send(): void
    {
        $this->require_superadmin();
        $token=(string)$this->input->post('notification_center_csrf',true);
        if (strtoupper((string)$this->input->method(true))!=='POST' || !hash_equals($this->token(),$token)) {
            $this->json_response(['ok'=>false,'message'=>'Sesi pengaturan kedaluwarsa. Muat ulang halaman.'],403);
            return;
        }
        try {
            $channel=strtoupper(trim((string)$this->input->post('channel',true)));
            $event=trim((string)$this->input->post('event',true));
            $targets=$this->input->post('targets');
            $queued=$this->Module_notification_model->enqueue_test_now(
                $channel,$event,is_array($targets)?$targets:[],(int)($this->current_user['id']??0)
            );
            $this->json_response(['ok'=>true,'queued'=>$queued,'message'=>$queued>0
                ? 'Pesan uji masuk antrean. Worker kanal akan mengirimkannya.'
                : 'Tidak ada tujuan terpilih untuk dikirimi pesan uji.']);
        } catch (Throwable $error) {
            $this->json_response(['ok'=>false,'message'=>$error->getMessage()],400);
        }
    }

    private function json_response(array $payload, int $status=200): void
    {
        $this->output->set_status_header($status)->set_content_type('application/json')
            ->set_output(json_encode($payload,JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
