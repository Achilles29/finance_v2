<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Roastery payment notifications are isolated from coffee-shop order flows. */
class Roastery_checkout extends CI_Controller
{
    /** CLI fallback for missed provider notifications and abandoned browser sessions. */
    public function reconcile(): void
    {
        if (!$this->input->is_cli_request()) { show_404(); return; }
        if (!$this->db->table_exists('shop_roastery_order') || !$this->db->field_exists('provider_checked_at', 'shop_roastery_order')) { echo "Roastery checkout belum siap.\n"; return; }
        $orders = $this->db->from('shop_roastery_order')->where_in('payment_status', ['CREATING', 'PENDING', 'UNKNOWN'])
            ->group_start()->where('provider_checked_at IS NULL', null, false)->or_where('provider_checked_at <', date('Y-m-d H:i:s', time() - 60))->group_end()
            ->order_by('provider_checked_at', 'ASC')->order_by('id', 'ASC')->limit(20)->get()->result_array();
        foreach ($orders as $order) $this->sync_provider_status($order);
        $paid = $this->db->select('id')->from('shop_roastery_order')->where('payment_status', 'PAID')->where('stock_posted_at IS NULL', null, false)->order_by('id', 'ASC')->limit(20)->get()->result_array();
        $posted = 0;
        if ($paid) {
            $this->load->model('Roastery_stock_model', 'roastery_stock');
            foreach ($paid as $order) if (!empty($this->roastery_stock->post((int)$order['id'])['ok'])) $posted++;
        }
        echo 'Pemeriksaan pembayaran Roastery: ' . count($orders) . '; stok tercatat: ' . $posted . '/' . count($paid) . ".\n";
    }

    public function create(): void
    {
        $origin = (string)$this->input->get_request_header('Origin', true);
        $this->output->set_header('Cache-Control: no-store');
        $this->output->set_header('Vary: Origin');
        if ($origin !== 'https://namuacoffee.com' || $this->input->method(true) !== 'POST') { $this->json(['ok' => false, 'message' => 'Permintaan tidak diizinkan.'], 403); return; }
        $this->output->set_header('Access-Control-Allow-Origin: https://namuacoffee.com');
        if (!$this->db->table_exists('shop_roastery_settings')) { $this->json(['ok' => false, 'message' => 'Checkout belum tersedia.'], 503); return; }
        $settings = $this->db->get_where('shop_roastery_settings', ['id' => 1])->row_array();
        if ((int)($settings['checkout_enabled'] ?? 0) !== 1 || (int)($settings['company_account_id'] ?? 0) <= 0) { $this->json(['ok' => false, 'message' => 'Checkout QRIS belum tersedia.'], 503); return; }
        if (!$this->db->select('id')->get_where('fin_company_account', ['id' => (int)$settings['company_account_id'], 'is_active' => 1])->row_array()) { $this->json(['ok' => false, 'message' => 'Rekening pembayaran belum tersedia.'], 503); return; }
        if (!$this->allow_create()) { $this->json(['ok' => false, 'message' => 'Terlalu banyak percobaan checkout. Coba lagi sebentar.'], 429); return; }
        $token = $this->input->post('token', true);
        $raw = $this->input->post('payload');
        if (!is_string($token) || !preg_match('/\A[0-9a-f]{64}\z/D', $token) || !is_string($raw) || strlen($raw) > 10000) { $this->json(['ok' => false, 'message' => 'Permintaan checkout tidak valid.'], 422); return; }
        $input = json_decode($raw, true);
        if (!is_array($input)) { $this->json(['ok' => false, 'message' => 'Data pesanan tidak valid.'], 422); return; }
        $lockName = 'roastery_checkout_' . substr(hash('sha256', $token), 0, 40);
        $lock = $this->db->query('SELECT GET_LOCK(?, 3) AS held', [$lockName])->row_array();
        if ((int)($lock['held'] ?? 0) !== 1) { $this->json(['ok' => false, 'message' => 'Permintaan sedang diproses. Coba lagi.'], 409); return; }
        $stockLockHeld = false;
        $draftCreated = false;
        try {
            $this->load->model('Roastery_order_model', 'roastery_order');
            $existing = $this->roastery_order->order_for_token($token);
            if ($existing) { $this->link_activity($existing); $this->json(['ok' => true, 'order_no' => $existing['order_no'], 'payment_status' => $existing['payment_status']]); return; }
            foreach (['name', 'phone', 'fulfillment', 'subtotal'] as $field) {
                if (!isset($input[$field]) || !is_string($input[$field])) throw new InvalidArgumentException('Data penerima atau total tidak valid.');
            }
            $name = trim((string)($input['name'] ?? ''));
            $phoneRaw = trim((string)($input['phone'] ?? ''));
            $phone = preg_replace('/\D+/', '', $phoneRaw);
            if ($name === '' || mb_strlen($name) > 100 || !preg_match('/\A[0-9+ ()-]{8,20}\z/D', $phoneRaw) || strlen($phone) < 8) throw new InvalidArgumentException('Nama atau nomor telepon tidak valid.');
            $fulfillment = (string)($input['fulfillment'] ?? '');
            if (!in_array($fulfillment, ['PICKUP', 'DELIVERY'], true)) throw new InvalidArgumentException('Pilihan pengiriman tidak valid.');
            $delivery = $fulfillment === 'DELIVERY';
            $customer = ['name' => $name, 'phone' => $phoneRaw, 'fulfillment' => $fulfillment, 'member_id' => $this->member_id($phone), 'company_account_id' => (int)$settings['company_account_id']];
            $this->load->library('Roastery_midtrans');
            $products = $this->roastery_order->calculate_products($input['products'] ?? [], $delivery);
            if ((string)($input['subtotal'] ?? '') !== (string)$products['subtotal']) throw new RuntimeException('Harga produk berubah. Muat ulang halaman sebelum melanjutkan.');
            $shipping = null;
            if ($delivery) {
                foreach (['address', 'destination_label', 'destination_id', 'destination_query', 'courier_code', 'courier_service', 'shipping_fee'] as $field) {
                    if (!isset($input[$field]) || !is_string($input[$field])) throw new InvalidArgumentException('Data pengiriman tidak valid.');
                }
                $address = trim((string)($input['address'] ?? ''));
                $label = trim((string)($input['destination_label'] ?? ''));
                $destination = (string)($input['destination_id'] ?? '');
                $lat = $input['latitude'] ?? null; $lng = $input['longitude'] ?? null;
                if ($address === '' || mb_strlen($address) > 255 || $label === '' || mb_strlen($label) > 255 || !preg_match('/\A[1-9][0-9]{0,9}\z/D', $destination) || !is_numeric($lat) || !is_numeric($lng) || abs((float)$lat) > 90 || abs((float)$lng) > 180) throw new InvalidArgumentException('Alamat atau titik pengiriman tidak valid.');
                $this->load->library('Rajaongkir_config');
                $areaName = trim($input['destination_query']);
                if (mb_strlen($areaName) < 3 || mb_strlen($areaName) > 80) throw new InvalidArgumentException('Wilayah pengiriman tidak valid.');
                $matches = Rajaongkir_config::search($areaName);
                $matchedArea = false;
                foreach ($matches as $area) if ((int)$area['id'] === (int)$destination && $area['label'] === $label) { $matchedArea = true; break; }
                if (!$matchedArea) throw new RuntimeException('Wilayah pengiriman berubah. Silakan pilih kembali.');
                $shipping = $this->roastery_order->calculate_shipping((int)$destination, (int)$products['weight_grams'], (string)($input['courier_code'] ?? ''), (string)($input['courier_service'] ?? ''));
                if ((string)($input['shipping_fee'] ?? '') !== (string)$shipping['cost']) throw new RuntimeException('Tarif pengiriman berubah. Cek ongkir kembali.');
                $savedId = $input['saved_location_id'] ?? 0;
                if ((!is_int($savedId) && !is_string($savedId)) || !preg_match('/\A[0-9]{1,10}\z/D', (string)$savedId)) throw new InvalidArgumentException('Alamat tersimpan tidak valid.');
                $customer += ['address' => $address, 'latitude' => (float)$lat, 'longitude' => (float)$lng, 'destination_id' => (int)$destination, 'destination_label' => $label, 'saved_location_id' => (int)$savedId];
            }
            $stockLock = $this->db->query('SELECT GET_LOCK(?, 5) AS held', ['roastery_checkout_stock'])->row_array();
            if ((int)($stockLock['held'] ?? 0) !== 1) throw new RuntimeException('Stok sedang diperiksa. Coba lagi sebentar.');
            $stockLockHeld = true;
            $currentProducts = $this->roastery_order->calculate_products($input['products'] ?? [], $delivery);
            if ($currentProducts['subtotal'] !== $products['subtotal'] || $currentProducts['weight_grams'] !== $products['weight_grams']) throw new RuntimeException('Harga atau berat produk berubah. Muat ulang halaman.');
            $order = $this->roastery_order->create_draft($customer, $currentProducts, $shipping, $token);
            $draftCreated = true;
            $this->link_activity($order);
            $this->db->query('SELECT RELEASE_LOCK(?)', ['roastery_checkout_stock']);
            $stockLockHeld = false;
            try {
                $charge = $this->roastery_midtrans->charge($order['midtrans_order_id'], (int)$order['total_amount']);
                $this->store_charge_result($order, $charge);
            } catch (Throwable $e) {
                $this->db->where('id', (int)$order['id'])->where('payment_status', 'CREATING')->update('shop_roastery_order', ['payment_status' => 'UNKNOWN']);
            }
            $current = $this->roastery_order->order_for_token($token);
            $this->json(['ok' => true, 'order_no' => $order['order_no'], 'payment_status' => $current['payment_status'] ?? 'UNKNOWN']);
        } catch (InvalidArgumentException $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage(), 'safe_to_retry' => !$draftCreated], 422);
        } catch (RuntimeException $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage(), 'safe_to_retry' => !$draftCreated], 409);
        } catch (Throwable $e) {
            log_message('error', '[ROASTERY] Checkout create failed');
            $this->json(['ok' => false, 'message' => 'Checkout belum dapat diproses. Coba lagi.'], 503);
        } finally {
            if ($stockLockHeld) $this->db->query('SELECT RELEASE_LOCK(?)', ['roastery_checkout_stock']);
            $this->db->query('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    private function store_charge_result(array $order, array $charge): void
    {
        $data = $charge['data'] ?? [];
        $qr = Roastery_midtrans::qr_url($data, $this->roastery_midtrans->production());
        $valid = $charge['http_status'] >= 200 && $charge['http_status'] < 300 && (string)($data['status_code'] ?? '') === '201'
            && ($data['order_id'] ?? '') === $order['midtrans_order_id'] && strtolower((string)($data['payment_type'] ?? '')) === 'qris'
            && is_numeric($data['gross_amount'] ?? null) && (float)$data['gross_amount'] === (float)$order['total_amount'] && $qr !== null;
        $update = $valid ? ['payment_status' => 'PENDING', 'qr_url' => $qr, 'midtrans_transaction_id' => mb_substr((string)($data['transaction_id'] ?? ''), 0, 100)] : ['payment_status' => 'UNKNOWN'];
        $this->db->where('id', (int)$order['id'])->where_in('payment_status', ['CREATING', 'UNKNOWN'])->update('shop_roastery_order', $update);
    }

    private function link_activity(array $order): void
    {
        $visitToken = $this->input->post('visit_token', true);
        if (!is_string($visitToken) || !preg_match('/\A[0-9a-f]{64}\z/D', $visitToken) || empty($order['id'])) return;
        $debug = $this->db->db_debug; $this->db->db_debug = false;
        try {
            if (!$this->db->table_exists('shop_online_visit')) return;
            require_once APPPATH . 'libraries/Online_shop_visitor_ip.php';
            $ip = Online_shop_visitor_ip::address((string)($_SERVER['REMOTE_ADDR'] ?? ''), (string)$this->input->get_request_header('CF-Connecting-IP', true));
            $this->db->query("INSERT INTO shop_online_visit (token_hash,ip_address,customer_name,order_id,last_event,cart_json,first_seen,last_seen) VALUES (?,?,?,?,'PAYMENT_START','[]',NOW(),NOW()) ON DUPLICATE KEY UPDATE order_id=IF(order_id IS NULL,VALUES(order_id),order_id),customer_name=VALUES(customer_name),last_seen=NOW()", [hash('sha256', $visitToken), $ip, mb_substr((string)($order['recipient_name'] ?? ''), 0, 100), (int)$order['id']]);
        } catch (Throwable $e) { log_message('error', '[ONLINE SHOP] Could not link visit to order'); }
        finally { $this->db->db_debug = $debug; }
    }

    private function allow_create(): bool
    {
        $path = '/var/lib/finance-secrets/runtime/roastery_checkout_rate_limit.json';
        $file = @fopen($path, 'c+');
        if (!$file) return false;
        @chmod($path, 0600);
        if (!flock($file, LOCK_EX)) { fclose($file); return false; }
        try {
            $state = json_decode((string)stream_get_contents($file), true);
            if (!is_array($state)) $state = [];
            $now = time();
            foreach ($state as $key => $entry) if (!is_array($entry) || (int)($entry['time'] ?? 0) <= $now - 600) unset($state[$key]);
            $ip = hash('sha256', (string)$this->input->ip_address());
            $entry = $state[$ip] ?? ['time' => $now, 'count' => 0];
            $global = $state['_global'] ?? ['time' => $now, 'count' => 0];
            if ((int)$entry['count'] >= 15 || (int)$global['count'] >= 300) return false;
            $entry['count']++; $global['count']++; $state[$ip] = $entry; $state['_global'] = $global;
            rewind($file);
            return ftruncate($file, 0) && fwrite($file, json_encode($state)) !== false && fflush($file);
        } finally { flock($file, LOCK_UN); fclose($file); }
    }

    private function member_id(string $phone): ?int
    {
        while (strpos($phone, '00') === 0) $phone = substr($phone, 2);
        if (strpos($phone, '0') === 0) $phone = '62' . substr($phone, 1);
        elseif (strpos($phone, '8') === 0) $phone = '62' . $phone;
        if (!preg_match('/\A628[0-9]{7,13}\z/D', $phone)) return null;
        $local = substr($phone, 2);
        $values = array_map([$this->db, 'escape'], [$phone, '0' . $local, $local, '00' . $phone]);
        $rows = $this->db->query("SELECT id FROM crm_member WHERE is_active = 1 AND member_status = 'ACTIVE' AND REGEXP_REPLACE(COALESCE(mobile_phone, ''), '[^0-9]', '') IN (" . implode(',', $values) . ') ORDER BY id LIMIT 2')->result_array();
        return count($rows) === 1 ? (int)$rows[0]['id'] : null;
    }

    public function status(): void
    {
        $origin = (string)$this->input->get_request_header('Origin', true);
        $this->output->set_header('Cache-Control: no-store');
        $this->output->set_header('Vary: Origin');
        if ($origin !== 'https://namuacoffee.com' || $this->input->method(true) !== 'POST') { $this->json(['ok' => false], 403); return; }
        $this->output->set_header('Access-Control-Allow-Origin: https://namuacoffee.com');
        $token = $this->input->post('token', true);
        if (!is_string($token) || !preg_match('/\A[0-9a-f]{64}\z/D', $token)) { $this->json(['ok' => false], 404); return; }
        $this->load->model('Roastery_order_model', 'roastery_order');
        $order = $this->roastery_order->order_for_token($token);
        if (!$order) { $this->json(['ok' => false], 404); return; }
        if (in_array($order['payment_status'], ['CREATING', 'PENDING', 'UNKNOWN'], true)) {
            $this->sync_provider_status($order);
            $order = $this->roastery_order->order_for_token($token) ?: $order;
        }
        $qrUrl = null;
        if ($order['payment_status'] === 'PENDING' && !empty($order['qr_url'])) {
            $this->load->library('Roastery_midtrans');
            try {
                $qrUrl = Roastery_midtrans::qr_url(['actions' => [['name' => 'generate-qr-code', 'url' => $order['qr_url']]]], $this->roastery_midtrans->production());
            } catch (Throwable $e) { $qrUrl = null; }
        }
        $this->json(['ok' => true, 'order_no' => $order['order_no'], 'total_amount' => (int)$order['total_amount'],
            'payment_status' => $order['payment_status'], 'fulfillment_status' => $order['fulfillment_status'],
            'tracking_number' => $order['tracking_number'], 'qr_url' => $qrUrl]);
    }

    private function sync_provider_status(array $order): void
    {
        // Claim a check atomically, to avoid several browser polls calling Midtrans at once.
        $this->db->query("UPDATE shop_roastery_order SET provider_checked_at = NOW() WHERE id = ? AND payment_status IN ('CREATING','PENDING','UNKNOWN') AND (provider_checked_at IS NULL OR provider_checked_at < DATE_SUB(NOW(), INTERVAL 10 SECOND))", [(int)$order['id']]);
        if ($this->db->affected_rows() !== 1) return;
        try {
            $this->load->library('Roastery_midtrans');
            $response = $this->roastery_midtrans->status((string)$order['midtrans_order_id']);
            $data = $response['data'] ?? [];
            if (in_array($order['payment_status'], ['CREATING', 'UNKNOWN'], true) && (string)($data['status_code'] ?? '') === '404'
                && strtotime((string)$order['created_at']) <= time() - 30) {
                // Retry with the same provider order ID only; Midtrans rejects duplicate IDs.
                $lockName = 'roastery_checkout_' . substr((string)$order['request_token_hash'], 0, 40);
                $lock = $this->db->query('SELECT GET_LOCK(?, 0) AS held', [$lockName])->row_array();
                if ((int)($lock['held'] ?? 0) === 1) {
                    try { $this->store_charge_result($order, $this->roastery_midtrans->charge((string)$order['midtrans_order_id'], (int)$order['total_amount'])); }
                    finally { $this->db->query('SELECT RELEASE_LOCK(?)', [$lockName]); }
                }
                return;
            }
            if ($response['http_status'] < 200 || $response['http_status'] >= 300 || ($data['order_id'] ?? '') !== $order['midtrans_order_id']
                || strtolower((string)($data['payment_type'] ?? '')) !== 'qris' || !is_numeric($data['gross_amount'] ?? null)
                || (float)$data['gross_amount'] !== (float)$order['total_amount']) return;
            $mapped = ['pending' => 'PENDING', 'settlement' => 'PAID', 'expire' => 'EXPIRED', 'deny' => 'FAILED', 'cancel' => 'FAILED'][strtolower((string)($data['transaction_status'] ?? ''))] ?? null;
            if ($mapped === null) return;
            if ($mapped === 'PAID' && !empty($data['fraud_status']) && strtolower((string)$data['fraud_status']) !== 'accept') return;
            $transactionId = trim((string)($data['transaction_id'] ?? ''));
            $this->load->model('Roastery_settlement_model', 'roastery_settlement');
            if (!$this->roastery_settlement->apply((int)$order['id'], $mapped, $transactionId)) return;
            if ($mapped === 'PENDING' && preg_match('/\A[A-Za-z0-9-]{1,100}\z/D', $transactionId)) {
                $host = $this->roastery_midtrans->production() ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
                $url = $host . '/v2/qris/' . $transactionId . '/qr-code';
                $this->db->where('id', (int)$order['id'])->where('payment_status', 'PENDING')->update('shop_roastery_order', ['qr_url' => $url]);
            }
        } catch (Throwable $e) {
            log_message('error', '[ROASTERY] Provider status check failed');
        }
    }

    public function midtrans_callback(): void
    {
        if ($this->input->method(true) !== 'POST') { $this->json(['ok' => false], 405); return; }
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || strlen($raw) > 32768) { $this->json(['ok' => false], 400); return; }
        $payload = json_decode($raw, true);
        $reference = is_array($payload) ? (string)($payload['order_id'] ?? '') : '';
        if (!preg_match('/\ANR-[A-Z0-9]{20,40}\z/D', $reference)) { $this->json(['ok' => false], 400); return; }
        if (!$this->db->table_exists('shop_roastery_order')) { $this->json(['ok' => false], 503); return; }
        $order = $this->db->select('id, midtrans_order_id, total_amount')->get_where('shop_roastery_order', ['midtrans_order_id' => $reference])->row_array();
        if (!$order) { $this->json(['ok' => false], 404); return; }
        $this->load->library('Roastery_midtrans');
        try {
            if (!$this->roastery_midtrans->verify_notification($payload, $reference, (int)$order['total_amount'])) {
                $this->json(['ok' => false], 403); return;
            }
            // The notification signature does not cover transaction_status;
            // obtain the current state over an authenticated Midtrans request.
            $provider = $this->roastery_midtrans->status($reference);
            $providerData = $provider['data'] ?? [];
            if ($provider['http_status'] < 200 || $provider['http_status'] >= 300
                || ($providerData['order_id'] ?? '') !== $reference
                || strtolower((string)($providerData['payment_type'] ?? '')) !== 'qris'
                || !is_numeric($providerData['gross_amount'] ?? null)
                || (float)$providerData['gross_amount'] !== (float)$order['total_amount']) {
                $this->json(['ok' => false], 503); return;
            }
        } catch (Throwable $e) { $this->json(['ok' => false], 503); return; }
        $status = strtolower((string)($providerData['transaction_status'] ?? ''));
        $mapped = ['pending' => 'PENDING', 'settlement' => 'PAID', 'expire' => 'EXPIRED', 'deny' => 'FAILED', 'cancel' => 'FAILED'][$status] ?? null;
        if ($mapped === null) { $this->json(['ok' => false], 422); return; }
        if ($mapped === 'PAID' && !empty($providerData['fraud_status']) && strtolower((string)$providerData['fraud_status']) !== 'accept') { $this->json(['ok' => false], 409); return; }
        $this->load->model('Roastery_settlement_model', 'roastery_settlement');
        if (!$this->roastery_settlement->apply((int)$order['id'], $mapped, trim((string)($providerData['transaction_id'] ?? '')))) { $this->json(['ok' => false], 500); return; }
        $this->json(['ok' => true]);
    }

    private function json(array $payload, int $status = 200): void
    {
        $this->output->set_status_header($status)->set_content_type('application/json')->set_output(json_encode($payload));
    }
}
