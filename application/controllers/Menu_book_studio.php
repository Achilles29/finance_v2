<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Menu_book_studio extends MY_Controller
{
    const PAGE='menu_book.manual.index';

    public function __construct()
    {
        parent::__construct();$this->load->model('Menu_book_studio_model','studio');$this->load->library('Menu_book_studio_renderer');
    }

    private function token(): string
    {
        $token=$this->session->userdata('menu_book_studio_csrf');if(!is_string($token)||strlen($token)!==64){$token=bin2hex(random_bytes(32));$this->session->set_userdata('menu_book_studio_csrf',$token);}return $token;
    }

    private function payload(): array
    {
        $provided=$this->input->get_request_header('X-Menu-Studio-CSRF',false);
        if($this->input->method(true)!=='POST'||!is_string($provided)||!hash_equals($this->token(),$provided))throw new RuntimeException('Sesi tidak valid. Muat ulang halaman.');
        $raw=$this->input->raw_input_stream;if(strlen($raw)>50000)throw new RuntimeException('Data terlalu besar.');$p=json_decode($raw,true);if(!is_array($p))throw new RuntimeException('Data tidak valid.');return $p;
    }

    private function json(array $data,int $status=200): void
    {
        $this->output->set_status_header($status)->set_content_type('application/json')->set_output(json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public function index()
    {
        $this->require_permission(self::PAGE,'view');
        if(!$this->db->table_exists(Menu_book_studio_model::TABLE)||!$this->db->table_exists('menu_book_manual_seed')){show_error('Migrasi Buku Menu Studio belum dijalankan.',503);return;}
        if($this->can(self::PAGE,'create')){$this->studio->seed();$this->studio->seed_missing_active_products();}
        $pages=$this->studio->pages();$products=$this->studio->products();
        $this->render('menu_book/studio',['page_title'=>'Buku Menu Studio','active_menu'=>'menu_book.manual','pages'=>$pages,'products'=>$products,'divisions'=>$this->db->order_by('sort_order,id')->get('mst_product_division')->result_array(),'categories'=>$this->db->order_by('sort_order,id')->get('mst_product_category')->result_array(),'default_design'=>$this->studio->default_design(),'backgrounds'=>$this->studio->backgrounds(),'csrf'=>$this->token(),'can_create'=>$this->can(self::PAGE,'create'),'can_edit'=>$this->can(self::PAGE,'edit'),'can_delete'=>$this->can(self::PAGE,'delete'),'can_export'=>$this->can(self::PAGE,'export')]);
    }

    public function save()
    {
        try{$p=$this->payload();$this->require_permission(self::PAGE,!empty($p['id'])?'edit':'create');$id=$this->studio->save($p,(int)($this->current_user['id']??0));$this->json(['ok'=>true,'page'=>$this->studio->page($id)]);}catch(Throwable $e){$this->json(['ok'=>false,'message'=>$e->getMessage()],422);}
    }

    public function delete()
    {
        $this->require_permission(self::PAGE,'delete');try{$p=$this->payload();$this->db->where(['id'=>(int)($p['id']??0),'revision'=>(int)($p['revision']??0)])->delete(Menu_book_studio_model::TABLE);if($this->db->affected_rows()!==1)throw new RuntimeException('Halaman berubah atau sudah dihapus.');$this->json(['ok'=>true]);}catch(Throwable $e){$this->json(['ok'=>false,'message'=>$e->getMessage()],422);}
    }

    public function preview()
    {
        $this->require_permission(self::PAGE,'view');try{$p=$this->studio->normalize($this->payload());$jpeg=$this->menu_book_studio_renderer->jpeg($p,$this->studio->photo_files($p['items']));if(!$jpeg||!getimagesizefromstring($jpeg))throw new RuntimeException('Gambar preview gagal dibuat.');$this->output->set_content_type('image/jpeg')->set_header('Cache-Control: no-store')->set_output($jpeg);}catch(Throwable $e){log_message('error','Menu book preview: '.$e->getMessage());$this->json(['ok'=>false,'message'=>$e->getMessage()],422);}
    }

    public function pdf($id=0)
    {
        $this->require_permission(self::PAGE,'export');$p=$this->studio->page((int)$id);if(!$p){show_404();return;}
        $jpeg=$this->menu_book_studio_renderer->jpeg($p,$this->studio->photo_files($p['items']),true);$pdf=$this->menu_book_studio_renderer->pdf($jpeg);
        $this->output->set_content_type('application/pdf')->set_header('Cache-Control: no-store')->set_header('Content-Disposition: attachment; filename="menu-'.(int)$p['sort_order'].'-'.(int)$p['id'].'.pdf"')->set_output($pdf);
    }
}
