<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Online_shop extends MY_Controller
{
    private const PAGE = 'pos.online_shop.index';
    public function index(): void
    {
        $this->require_permission(self::PAGE, 'view');
        $token = (string)$this->session->userdata('online_shop_csrf');
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $token)) { $token=bin2hex(random_bytes(32)); $this->session->set_userdata('online_shop_csrf',$token); }
        $this->output->set_header('Cache-Control: private, no-store');
        $this->render('pos/online_shop', ['title'=>'Online Shop','active_menu'=>self::PAGE,'online_shop_csrf'=>$token,'can_edit_online_shop'=>$this->can(self::PAGE,'edit')]);
    }
    public function data(): void
    {
        $this->require_permission(self::PAGE, 'view');
        $this->output->set_header('Cache-Control: private, no-store');
        if (!$this->ready()) { $this->json(['ok'=>false,'message'=>'Data aktivitas belum tersedia.'],503); return; }
        $from=(string)$this->input->get('from',true); $to=(string)$this->input->get('to',true);
        if (!$this->valid_date($from)) $from=date('Y-m-d',strtotime('-29 days'));
        if (!$this->valid_date($to)) $to=date('Y-m-d');
        if ($from>$to) { $this->json(['ok'=>false,'message'=>'Rentang tanggal tidak valid.'],422); return; }
        $stage=(string)$this->input->get('stage',true); $allowed=['VISIT','CART','CHECKOUT','PENDING','PAID','EXPIRED','FAILED'];
        if (!in_array($stage,$allowed,true)) $stage='';
        $search=mb_substr(trim((string)$this->input->get('q',true)),0,100);
        $page=max(1,min(10000,(int)$this->input->get('page',true))); $size=20;
        $union="SELECT 'visit' AS kind,v.id,v.first_seen,v.last_seen,v.ip_address,COALESCE(NULLIF(o.recipient_name,''),NULLIF(v.customer_name,''),'') customer_name,v.last_event,v.cart_json,o.id order_id,o.order_no,o.recipient_phone,o.payment_status,o.fulfillment_status,o.fulfillment,o.total_amount,o.stock_posted_at FROM shop_online_visit v LEFT JOIN shop_roastery_order o ON o.id=v.order_id UNION ALL SELECT 'order' AS kind,o.id,o.created_at first_seen,o.updated_at last_seen,'' ip_address,o.recipient_name customer_name,'LEGACY_ORDER' last_event,NULL cart_json,o.id order_id,o.order_no,o.recipient_phone,o.payment_status,o.fulfillment_status,o.fulfillment,o.total_amount,o.stock_posted_at FROM shop_roastery_order o LEFT JOIN shop_online_visit v ON v.order_id=o.id WHERE v.id IS NULL";
        $category="CASE WHEN payment_status='PAID' THEN 'PAID' WHEN payment_status IN ('PENDING','CREATING','UNKNOWN') THEN 'PENDING' WHEN payment_status='EXPIRED' THEN 'EXPIRED' WHEN payment_status='FAILED' THEN 'FAILED' WHEN last_event IN ('CHECKOUT_START','IDENTITY','SHIPPING','PAYMENT_REVIEW','PAYMENT_START') THEN 'CHECKOUT' WHEN last_event IN ('CART_ADD','CART_CHANGE','CART_OPEN') OR JSON_LENGTH(cart_json)>0 THEN 'CART' ELSE 'VISIT' END";
        $base=" FROM ({$union}) shop WHERE last_seen >= ? AND last_seen < DATE_ADD(?, INTERVAL 1 DAY)"; $args=[$from.' 00:00:00',$to.' 00:00:00'];
        if ($search!=='') { $like='%'.$this->db->escape_like_str($search).'%'; $base.=" AND (customer_name LIKE ? ESCAPE '!' OR ip_address LIKE ? ESCAPE '!' OR order_no LIKE ? ESCAPE '!' OR recipient_phone LIKE ? ESCAPE '!')"; array_push($args,$like,$like,$like,$like); }
        $counts=$this->db->query("SELECT {$category} stage,COUNT(*) total".$base.' GROUP BY stage',$args)->result_array();
        if ($stage!=='') { $base.=" AND ({$category}) = ?"; $args[]=$stage; }
        $count=$this->db->query('SELECT COUNT(*) total'.$base,$args)->row_array();
        $total=(int)($count['total']??0); $maxPage=max(1,(int)ceil($total/$size)); $page=min($page,$maxPage);
        $rows=$this->db->query("SELECT shop.kind,shop.id,shop.first_seen,shop.last_seen,shop.ip_address,shop.customer_name,shop.last_event,shop.cart_json,shop.order_id,shop.order_no,shop.payment_status,shop.fulfillment_status,shop.fulfillment,shop.total_amount,shop.stock_posted_at,{$category} stage".$base.' ORDER BY last_seen DESC,id DESC LIMIT '.(int)$size.' OFFSET '.(int)(($page-1)*$size),$args)->result_array();
        foreach ($rows as &$row) { $cart=json_decode((string)$row['cart_json'],true); $row['cart_count']=is_array($cart)?array_sum(array_map(static fn($x)=>(int)($x['quantity']??0),$cart)):0; unset($row['cart_json']); } unset($row);
        $this->json(['ok'=>true,'rows'=>$rows,'counts'=>$counts,'page'=>$page,'pages'=>$maxPage,'total'=>$total]);
    }
    public function detail(string $kind, int $id): void
    {
        $this->require_permission(self::PAGE,'view'); $this->output->set_header('Cache-Control: private, no-store');
        if (!$this->ready() || $id<=0 || !in_array($kind,['visit','order'],true)) { $this->json(['ok'=>false,'message'=>'Data tidak ditemukan.'],404); return; }
        $visit=$kind==='visit'?$this->db->select('id,ip_address,customer_name,first_seen,last_seen,order_id,cart_json')->get_where('shop_online_visit',['id'=>$id])->row_array():null;
        $orderId=$kind==='visit'?(int)($visit['order_id']??0):$id;
        if ($kind==='visit' && !$visit) { $this->json(['ok'=>false,'message'=>'Data tidak ditemukan.'],404); return; }
        $order=$orderId?$this->db->select('id,order_no,recipient_name,recipient_phone,fulfillment,address,latitude,longitude,destination_label,courier_name,courier_service,tracking_number,subtotal,shipping_fee,total_amount,payment_status,fulfillment_status,stock_posted_at,created_at,paid_at')->get_where('shop_roastery_order',['id'=>$orderId])->row_array():null;
        if ($kind==='order' && !$order) { $this->json(['ok'=>false,'message'=>'Pesanan tidak ditemukan.'],404); return; }
        $items=$order?$this->db->select('product_name,quantity,unit_price')->where('order_id',$orderId)->order_by('id')->get('shop_roastery_order_item')->result_array():[];
        $events=$visit?$this->db->select('e.event_code,e.product_id,e.cart_json,e.created_at,p.product_name')->from('shop_online_visit_event e')->join('mst_product p','p.id=e.product_id','left')->where('e.visit_id',(int)$visit['id'])->order_by('e.id','DESC')->limit(100)->get()->result_array():[];
        $cart=json_decode((string)($visit['cart_json']??''),true); if (!is_array($cart)) $cart=[];
        $ids=[]; foreach ($cart as $line) if ((int)($line['id']??0)>0) $ids[]=(int)$line['id'];
        $names=[]; if ($ids) foreach ($this->db->select('id,product_name,selling_price')->where_in('id',$ids)->get('mst_product')->result_array() as $p) $names[(int)$p['id']]=$p;
        foreach ($cart as &$line) { $p=$names[(int)($line['id']??0)]??[]; $line['name']=$p['product_name']??('Produk #'.(int)($line['id']??0)); $line['unit_price']=isset($p['selling_price'])?(int)$p['selling_price']:null; } unset($line);
        foreach ($events as &$event) { $snapshot=json_decode((string)$event['cart_json'],true); $event['cart_count']=is_array($snapshot)?array_sum(array_map(static fn($x)=>(int)($x['quantity']??0),$snapshot)):0; unset($event['cart_json']); } unset($event);
        if ($visit) unset($visit['cart_json']);
        $this->json(['ok'=>true,'visit'=>$visit,'order'=>$order,'items'=>$items,'cart'=>$cart,'events'=>$events]);
    }
    public function update(int $id): void
    {
        $this->require_permission(self::PAGE,'edit');
        $csrf=(string)$this->input->post('csrf',true); $expected=(string)$this->session->userdata('online_shop_csrf');
        if ($this->input->method(true)!=='POST' || $expected==='' || !hash_equals($expected,$csrf)) { $this->json(['ok'=>false,'message'=>'Sesi telah berakhir. Muat ulang halaman.'],403); return; }
        $status=(string)$this->input->post('status',true); $tracking=trim((string)$this->input->post('tracking',true));
        if (!in_array($status,['NEW','PROCESSING','SHIPPED','READY','COMPLETED'],true) || mb_strlen($tracking)>100) { $this->json(['ok'=>false,'message'=>'Status atau resi tidak valid.'],422); return; }
        $order=$this->db->select('payment_status,fulfillment,stock_posted_at')->get_where('shop_roastery_order',['id'=>$id])->row_array();
        if (!$order) { $this->json(['ok'=>false,'message'=>'Pesanan tidak ditemukan.'],404); return; }
        if ($order['payment_status']!=='PAID' || ($status!=='NEW' && empty($order['stock_posted_at']))) { $this->json(['ok'=>false,'message'=>'Tunggu pembayaran lunas dan pencatatan stok selesai.'],422); return; }
        if (($status==='SHIPPED' && ($order['fulfillment']!=='DELIVERY' || $tracking==='')) || ($status==='READY' && $order['fulfillment']!=='PICKUP')) { $this->json(['ok'=>false,'message'=>'Status tidak sesuai pengiriman atau nomor resi belum diisi.'],422); return; }
        $this->db->where('id',$id)->where('payment_status','PAID');
        if ($status!=='NEW') $this->db->where('stock_posted_at IS NOT NULL',null,false);
        if (!$this->db->update('shop_roastery_order',['fulfillment_status'=>$status,'tracking_number'=>$tracking!==''?$tracking:null])) { $this->json(['ok'=>false,'message'=>'Status pesanan gagal disimpan.'],500); return; }
        $this->json(['ok'=>true,'message'=>'Status pesanan disimpan.']);
    }
    private function valid_date(string $date): bool { $d=DateTime::createFromFormat('!Y-m-d',$date); return $d && $d->format('Y-m-d')===$date; }
    private function ready(): bool { return $this->db->table_exists('shop_online_visit') && $this->db->table_exists('shop_online_visit_event') && $this->db->table_exists('shop_roastery_order'); }
    private function json(array $data, int $status=200): void { $this->output->set_status_header($status)->set_content_type('application/json')->set_output(json_encode($data,JSON_INVALID_UTF8_SUBSTITUTE)); }
}
