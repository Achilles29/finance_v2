<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Anonymous storefront telemetry. It never changes an order or payment. */
class Roastery_activity extends CI_Controller
{
    public function record(): void
    {
        $origin = (string)$this->input->get_request_header('Origin', true);
        $this->output->set_header('Cache-Control: no-store')->set_header('Vary: Origin');
        if ($origin !== 'https://namuacoffee.com' || $this->input->method(true) !== 'POST') { $this->respond(403); return; }
        $this->output->set_header('Access-Control-Allow-Origin: https://namuacoffee.com');
        if (!$this->allow_request()) { $this->respond(429); return; }
        $token = $this->input->post('session', true);
        $event = $this->input->post('event', true);
        $events = ['PAGE_VIEW','PRODUCT_VIEW','CART_ADD','CART_CHANGE','CART_OPEN','CHECKOUT_START','IDENTITY','SHIPPING','PAYMENT_REVIEW','PAYMENT_START'];
        if (!is_string($token) || !preg_match('/\A[0-9a-f]{64}\z/D', $token) || !is_string($event) || !in_array($event, $events, true)) { $this->respond(422); return; }
        $raw = $this->input->post('cart');
        if (!is_string($raw) || strlen($raw) > 4000 || !is_array($cart = json_decode($raw, true)) || count($cart) > 30) { $this->respond(422); return; }
        $clean = []; $ids = [];
        foreach ($cart as $item) {
            if (!is_array($item) || !isset($item['id'], $item['quantity']) || (!is_int($item['id']) && !is_string($item['id'])) || (!is_int($item['quantity']) && !is_string($item['quantity'])) || !preg_match('/\A[1-9][0-9]{0,9}\z/D', (string)$item['id']) || !preg_match('/\A[1-9][0-9]?\z/D', (string)$item['quantity']) || isset($ids[(string)$item['id']])) { $this->respond(422); return; }
            $ids[(string)$item['id']] = true;
            $clean[] = ['id' => (int)$item['id'], 'quantity' => (int)$item['quantity']];
        }
        $rawProduct = $this->input->post('product', true);
        $product = is_string($rawProduct) ? $rawProduct : '';
        $productId = preg_match('/\A[1-9][0-9]{0,9}\z/D', $product) ? (int)$product : null;
        $rawName = $this->input->post('name', true);
        $name = is_string($rawName) ? trim($rawName) : '';
        $name = mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '', 0, 100);
        if ($event !== 'IDENTITY' && $event !== 'CHECKOUT_START' && $event !== 'SHIPPING' && $event !== 'PAYMENT_REVIEW' && $event !== 'PAYMENT_START') $name = '';
        require_once APPPATH . 'libraries/Online_shop_visitor_ip.php';
        $ip = Online_shop_visitor_ip::address((string)($_SERVER['REMOTE_ADDR'] ?? ''), (string)$this->input->get_request_header('CF-Connecting-IP', true));
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE);
        $debug = $this->db->db_debug; $this->db->db_debug = false;
        try {
            if (!$this->db->table_exists('shop_online_visit') || !$this->db->table_exists('shop_online_visit_event')) { $this->respond(503); return; }
            $hash = hash('sha256', $token);
            $ok = $this->db->query("INSERT INTO shop_online_visit (token_hash,ip_address,customer_name,last_event,cart_json,first_seen,last_seen) VALUES (?,?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE ip_address=VALUES(ip_address), customer_name=IF(VALUES(customer_name)<>'',VALUES(customer_name),customer_name), last_event=VALUES(last_event),cart_json=VALUES(cart_json),last_seen=NOW()", [$hash, $ip, $name, $event, $json]);
            if (!$ok) { $this->respond(503); return; }
            $row = $this->db->select('id')->get_where('shop_online_visit', ['token_hash' => $hash])->row_array();
            if (!$row || !$this->db->insert('shop_online_visit_event', ['visit_id'=>(int)$row['id'], 'event_code'=>$event, 'product_id'=>$productId, 'cart_json'=>$json, 'created_at'=>date('Y-m-d H:i:s')])) { $this->respond(503); return; }
            $this->respond(204);
        } catch (Throwable $e) { log_message('error', '[ONLINE SHOP] Activity could not be recorded'); $this->respond(503); }
        finally { $this->db->db_debug = $debug; }
    }
    private function respond(int $status): void { $this->output->set_status_header($status); }
    private function allow_request(): bool
    {
        $file = @fopen('/var/lib/finance-secrets/runtime/online_shop_activity_limit.json','c+');
        if (!$file) return false;
        @chmod('/var/lib/finance-secrets/runtime/online_shop_activity_limit.json',0600);
        if (!flock($file, LOCK_EX)) { fclose($file); return false; }
        try {
            $data=json_decode((string)stream_get_contents($file),true); if (!is_array($data)) $data=[];
            $now=time(); foreach ($data as $k=>$v) if (!is_array($v) || (int)($v['time']??0)<=$now-60) unset($data[$k]);
            $key=hash('sha256',(string)$this->input->ip_address()); $ip=$data[$key]??['time'=>$now,'n'=>0]; $all=$data['_all']??['time'=>$now,'n'=>0];
            if ($ip['n']>=300 || $all['n']>=20000) return false;
            $ip['n']++; $all['n']++; $data[$key]=$ip; $data['_all']=$all;
            rewind($file); if (!ftruncate($file,0) || fwrite($file,json_encode($data))===false || !fflush($file)) return false;
            return true;
        } finally { flock($file,LOCK_UN); fclose($file); }
    }
}
