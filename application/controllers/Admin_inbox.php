<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Admin_inbox extends MY_Controller
{
    private const CSRF_SESSION_KEY='admin_inbox_csrf';
    private const CSRF_HEADER='X-Admin-Inbox-Csrf';

    public function __construct()
    {
        parent::__construct();
        $this->load->model('Admin_inbox_model');
    }

    private function require_superadmin(): void
    {
        if (!$this->is_superadmin()) show_error('Kotak masuk ini hanya dapat dibuka Superadmin.',403,'Akses Ditolak');
    }

    private function token(): string
    {
        $token=(string)$this->session->userdata(self::CSRF_SESSION_KEY);
        if (!preg_match('/\A[a-f0-9]{64}\z/D',$token)) {
            $token=bin2hex(random_bytes(32));
            $this->session->set_userdata(self::CSRF_SESSION_KEY,$token);
        }
        return $token;
    }

    private function require_post_token(): bool
    {
        $expected=$this->token();
        $provided=trim((string)$this->input->get_request_header(self::CSRF_HEADER,false));
        if (strtoupper((string)$this->input->method(true))!=='POST' || $provided==='' || !hash_equals($expected,$provided)) {
            $this->json(['ok'=>false,'message'=>'Permintaan tidak valid atau sesi perlu dimuat ulang.'],403);
            return false;
        }
        return true;
    }

    private function json(array $data, int $status=200): void
    {
        $this->output->set_status_header($status)->set_content_type('application/json')
            ->set_output(json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function userId(): int { return (int)($this->current_user['id'] ?? 0); }

    private function jsonPayload(): array
    {
        $payload=json_decode((string)$this->input->raw_input_stream,true);
        return is_array($payload)?$payload:[];
    }

    public function index(): void
    {
        $this->require_superadmin();
        $filter=strtoupper((string)$this->input->get('filter',true))==='READ'?'READ':'UNREAD';
        $page=max(1,(int)$this->input->get('page',true));
        $perPage=50;
        $total=0;
        $unreadCount=0;
        $readCount=0;
        try {
            $this->Admin_inbox_model->sync($this->userId());
            $total=$this->Admin_inbox_model->countList($this->userId(),$filter);
            $unreadCount=$this->Admin_inbox_model->unreadCount($this->userId());
            $readCount=$this->Admin_inbox_model->countList($this->userId(),'READ');
            $pages=max(1,(int)ceil($total/$perPage));
            $page=min($page,$pages);
            $rows=$this->Admin_inbox_model->list($this->userId(),$filter,$perPage,($page-1)*$perPage);
        } catch (Throwable $error) {
            $rows=[];
            $pages=1;
            $this->session->set_flashdata('error','Kotak masuk belum siap. Pastikan migrasi tabel inbox sudah diterapkan.');
        }
        $this->render('admin_inbox/index',[
            'title'=>'Kotak Masuk Admin','active_menu'=>'admin.inbox','rows'=>$rows,
            'unread_count'=>$unreadCount,'read_count'=>$readCount,
            'filter'=>$filter,'page'=>$page,'pages'=>$pages,'total_rows'=>$total,'per_page'=>$perPage,
            'admin_inbox_csrf'=>$this->token(),
        ]);
    }

    public function poll(): void
    {
        $this->require_superadmin();
        if (!$this->require_post_token()) return;
        try {
            $this->Admin_inbox_model->sync($this->userId());
            $this->json(['ok'=>true,'unread_count'=>$this->Admin_inbox_model->unreadCount($this->userId()),'rows'=>$this->Admin_inbox_model->latest($this->userId(),6)]);
        } catch (Throwable $error) { $this->json(['ok'=>false,'message'=>'Notifikasi belum dapat dimuat.'],503); }
    }

    public function detail($id = 0): void
    {
        $this->require_superadmin();
        if (!$this->Admin_inbox_model->ready()) { $this->json(['ok'=>false,'message'=>'Kotak masuk belum siap.'],503); return; }
        try {
            $detail=$this->Admin_inbox_model->detail($this->userId(),(int)$id);
            if ($detail===null) { $this->json(['ok'=>false,'message'=>'Pesan tidak ditemukan.'],404); return; }
            $this->json(['ok'=>true,'items'=>$detail['items']??[]]);
        } catch (Throwable $error) { $this->json(['ok'=>false,'message'=>'Rincian pesan belum dapat dimuat.'],503); }
    }

    public function mark_read(): void
    {
        $this->require_superadmin();
        if (!$this->require_post_token()) return;
        if (!$this->Admin_inbox_model->ready()) { $this->json(['ok'=>false,'message'=>'Kotak masuk belum siap.'],503); return; }
        $payload=$this->jsonPayload();
        $id=(int)($payload['id'] ?? 0);
        if ($id<=0) { $this->json(['ok'=>false,'message'=>'Notifikasi tidak valid.'],422); return; }
        $this->json(['ok'=>$this->Admin_inbox_model->markRead($this->userId(),$id),'unread_count'=>$this->Admin_inbox_model->unreadCount($this->userId())]);
    }

    public function mark_all_read(): void
    {
        $this->require_superadmin();
        if (!$this->require_post_token()) return;
        if (!$this->Admin_inbox_model->ready()) { $this->json(['ok'=>false,'message'=>'Kotak masuk belum siap.'],503); return; }
        $ok=$this->Admin_inbox_model->markAllRead($this->userId());
        $this->json(['ok'=>$ok,'unread_count'=>$this->Admin_inbox_model->unreadCount($this->userId())]);
    }

    public function mark_selected_read(): void
    {
        $this->require_superadmin();
        if (!$this->require_post_token()) return;
        if (!$this->Admin_inbox_model->ready()) { $this->json(['ok'=>false,'message'=>'Kotak masuk belum siap.'],503); return; }
        $ids=$this->jsonPayload()['ids'] ?? null;
        if (!is_array($ids) || count($ids)>300) { $this->json(['ok'=>false,'message'=>'Pilihan notifikasi tidak valid.'],422); return; }
        $updated=$this->Admin_inbox_model->markManyRead($this->userId(),$ids);
        $this->json(['ok'=>true,'updated'=>$updated,'unread_count'=>$this->Admin_inbox_model->unreadCount($this->userId())]);
    }
}
