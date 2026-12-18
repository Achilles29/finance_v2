<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Public shipping estimates only; no customer or payment data is exposed here. */
class Roastery_shipping extends CI_Controller
{
    private const ALLOWED_ORIGIN = 'https://namuacoffee.com';
    private const LIMIT_FILE = '/var/lib/finance-secrets/runtime/roastery_shipping_rate_limit.json';
    private const LOOKUP_LIMIT_FILE = '/var/lib/finance-secrets/runtime/roastery_member_lookup_rate_limit.json';

    private function begin_request(bool $memberLookup = false): bool
    {
        $origin = (string)$this->input->get_request_header('Origin', true);
        $this->output->set_header('Cache-Control: no-store');
        $this->output->set_header('Vary: Origin');
        if ($origin !== self::ALLOWED_ORIGIN) {
            $this->respond(['ok' => false, 'message' => 'Permintaan tidak diizinkan.'], 403);
            return false;
        }
        $this->output->set_header('Access-Control-Allow-Origin: ' . self::ALLOWED_ORIGIN);
        if ($this->input->method(true) !== 'POST') {
            $this->respond(['ok' => false, 'message' => 'Metode tidak diizinkan.'], 405);
            return false;
        }
        if (!$this->allow_request($memberLookup)) {
            $this->respond(['ok' => false, 'message' => 'Terlalu banyak permintaan. Silakan coba lagi sebentar.'], 429);
            return false;
        }
        return true;
    }

    private function allow_request(bool $memberLookup): bool
    {
        $path = $memberLookup ? self::LOOKUP_LIMIT_FILE : self::LIMIT_FILE;
        $window = $memberLookup ? 600 : 60;
        $limit = $memberLookup ? 5 : 40;
        $globalLimit = $memberLookup ? 300 : 400;
        $file = @fopen($path, 'c+');
        if (!$file) return false;
        @chmod($path, 0600);
        if (!flock($file, LOCK_EX)) { fclose($file); return false; }
        try {
            $state = json_decode((string)stream_get_contents($file), true);
            if (!is_array($state)) $state = [];
            $now = time();
            foreach ($state as $key => $entry) {
                if (!is_array($entry) || (int)($entry['time'] ?? 0) <= $now - $window) unset($state[$key]);
            }
            $ip = hash('sha256', (string)$this->input->ip_address());
            $entry = $state[$ip] ?? ['time' => $now, 'count' => 0];
            $global = $state['_global'] ?? ['time' => $now, 'count' => 0];
            if ((int)$entry['count'] >= $limit || (int)$global['count'] >= $globalLimit) return false;
            $entry['count']++; $global['count']++;
            $state[$ip] = $entry; $state['_global'] = $global;
            rewind($file);
            if (!ftruncate($file, 0) || fwrite($file, json_encode($state)) === false || !fflush($file)) return false;
            return true;
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }
    }

    public function member_name(): void
    {
        if (!$this->begin_request(true)) return;
        $raw = $this->input->post('phone', true);
        if (!is_string($raw) || !preg_match('/\A[0-9+ ()-]{8,20}\z/D', $raw)) {
            $this->respond(['ok' => false, 'message' => 'Nomor WhatsApp tidak valid.'], 422);
            return;
        }
        $phone = preg_replace('/\D+/', '', $raw);
        while (strpos($phone, '00') === 0) $phone = substr($phone, 2);
        if (strpos($phone, '0') === 0) $phone = '62' . substr($phone, 1);
        elseif (strpos($phone, '8') === 0) $phone = '62' . $phone;
        if (!preg_match('/\A628[0-9]{7,13}\z/D', $phone)) {
            $this->respond(['ok' => false, 'message' => 'Nomor WhatsApp tidak valid.'], 422);
            return;
        }
        $local = substr($phone, 2);
        $variants = [$phone, '0' . $local, $local, '00' . $phone];
        $escaped = array_map([$this->db, 'escape'], $variants);
        $rows = $this->db->query("SELECT id, member_name FROM crm_member WHERE is_active = 1 AND member_status = 'ACTIVE' AND REGEXP_REPLACE(COALESCE(mobile_phone, ''), '[^0-9]', '') IN (" . implode(',', $escaped) . ") ORDER BY id LIMIT 2")->result_array();
        // Duplicate phone numbers cannot be attributed to a single member safely.
        $name = count($rows) === 1 ? trim((string)$rows[0]['member_name']) : '';
        $addresses = [];
        if ($name !== '' && $this->db->table_exists('crm_member_delivery_location')) {
            $hasArea = $this->db->table_exists('shop_roastery_location_area');
            $this->db->select('l.id, l.label, l.address, l.latitude, l.longitude, l.is_default' . ($hasArea ? ', a.destination_id, a.destination_label' : ''))
                ->from('crm_member_delivery_location l');
            if ($hasArea) $this->db->join('shop_roastery_location_area a', 'a.location_id = l.id', 'left');
            $saved = $this->db->where('l.member_id', (int)$rows[0]['id'])->order_by('l.is_default', 'DESC')->order_by('l.last_used_at', 'DESC')->order_by('l.id', 'DESC')->limit(10)->get()->result_array();
            foreach ($saved as $row) $addresses[] = ['id' => (int)$row['id'], 'label' => (string)$row['label'], 'address' => (string)$row['address'],
                'latitude' => (string)$row['latitude'], 'longitude' => (string)$row['longitude'],
                'destination_id' => (int)($row['destination_id'] ?? 0), 'destination_label' => (string)($row['destination_label'] ?? '')];
        }
        $this->respond(['ok' => true, 'name' => mb_substr($name, 0, 100), 'addresses' => $addresses]);
    }

    private function respond(array $payload, int $status = 200): void
    {
        $this->output->set_status_header($status)->set_content_type('application/json')->set_output(json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public function search(): void
    {
        if (!$this->begin_request()) return;
        $query = trim((string)$this->input->post('query', true));
        if (mb_strlen($query) < 3 || mb_strlen($query) > 80) {
            $this->respond(['ok' => false, 'message' => 'Masukkan 3–80 karakter untuk mencari wilayah.'], 422);
            return;
        }
        $this->load->library('Rajaongkir_config');
        try {
            $this->respond(['ok' => true, 'results' => Rajaongkir_config::search($query)]);
        } catch (Throwable $e) {
            $this->respond(['ok' => false, 'message' => 'Pencarian wilayah belum tersedia. Silakan coba lagi.'], 503);
        }
    }

    public function rates(): void
    {
        if (!$this->begin_request()) return;
        $destination = (string)$this->input->post('destination', true);
        $rawCart = (string)$this->input->post('products');
        if (!preg_match('/\A[1-9][0-9]{0,9}\z/D', $destination) || strlen($rawCart) > 5000) {
            $this->respond(['ok' => false, 'message' => 'Tujuan atau keranjang tidak valid.'], 422);
            return;
        }
        $cart = json_decode($rawCart, true);
        if (!is_array($cart) || !$cart || count($cart) > 30) {
            $this->respond(['ok' => false, 'message' => 'Keranjang tidak valid.'], 422);
            return;
        }
        $quantities = [];
        foreach ($cart as $row) {
            if (!is_array($row) || !isset($row['id'], $row['quantity']) || (!is_int($row['id']) && !is_string($row['id'])) || (!is_int($row['quantity']) && !is_string($row['quantity'])) || !preg_match('/\A[1-9][0-9]{0,9}\z/D', (string)$row['id']) || !preg_match('/\A[1-9][0-9]?\z/D', (string)$row['quantity'])) {
                $this->respond(['ok' => false, 'message' => 'Produk atau jumlah tidak valid.'], 422);
                return;
            }
            $id = (int)$row['id'];
            if (isset($quantities[$id])) { $this->respond(['ok' => false, 'message' => 'Produk tercantum lebih dari sekali.'], 422); return; }
            $quantities[$id] = (int)$row['quantity'];
        }
        if (!$this->db->table_exists('lp_roastery_shipping_product') || !$this->db->table_exists('shop_roastery_settings') || !$this->db->table_exists('pos_product_availability_cache')) {
            $this->respond(['ok' => false, 'message' => 'Berat produk belum tersedia. Hubungi admin.'], 503);
            return;
        }
        $settings = $this->db->get_where('shop_roastery_settings', ['id' => 1])->row_array();
        $outletId = (int)($settings['outlet_id'] ?? 0);
        if ($outletId <= 0) { $this->respond(['ok' => false, 'message' => 'Sumber stok belum tersedia. Hubungi admin.'], 503); return; }
        $products = $this->db->select('p.id, p.stock_mode, sp.weight_grams, pac.availability_status, pac.estimated_available_qty, pac.is_dirty')->from('mst_product p')
            ->join('mst_product_division d', 'd.id = p.product_division_id')
            ->join('lp_roastery_shipping_product sp', 'sp.product_id = p.id', 'left')
            ->join('pos_product_availability_cache pac', 'pac.product_id = p.id AND pac.outlet_id = ' . $outletId, 'left', false)
            ->where('d.code', 'ROASTERY')->where('p.is_active', 1)->where('p.show_landing', 1)
            ->where_in('p.id', array_keys($quantities))->get()->result_array();
        if (count($products) !== count($quantities)) { $this->respond(['ok' => false, 'message' => 'Produk di keranjang sudah berubah. Muat ulang halaman.'], 422); return; }
        $reserved = [];
        if ($this->db->table_exists('shop_roastery_order') && $this->db->table_exists('shop_roastery_order_item') && $this->db->field_exists('stock_posted_at', 'shop_roastery_order')) {
            $holds = $this->db->select('i.product_id, SUM(i.quantity) AS held', false)->from('shop_roastery_order_item i')->join('shop_roastery_order o', 'o.id = i.order_id')
                ->where_in('i.product_id', array_keys($quantities))->where_in('o.payment_status', ['CREATING', 'PENDING', 'UNKNOWN', 'PAID'])
                ->where('o.fulfillment_status !=', 'CANCELLED')->where('o.stock_posted_at IS NULL', null, false)->group_by('i.product_id')->get()->result_array();
            foreach ($holds as $hold) $reserved[(int)$hold['product_id']] = (int)$hold['held'];
        }
        $weight = 0;
        foreach ($products as $product) {
            $mode = strtoupper((string)$product['stock_mode']);
            $available = $mode === 'MANUAL_AVAILABLE' || ($mode === 'AUTO' && (int)($product['is_dirty'] ?? 1) === 0
                && in_array((string)($product['availability_status'] ?? ''), ['AVAILABLE', 'LIMITED'], true)
                && (float)($product['estimated_available_qty'] ?? 0) - ($reserved[(int)$product['id']] ?? 0) >= $quantities[(int)$product['id']]);
            if (!$available || (int)$product['weight_grams'] <= 0) {
                $this->respond(['ok' => false, 'message' => 'Produk tidak tersedia atau berat kirim belum diatur. Hubungi admin.'], 422);
                return;
            }
            $weight += (int)$product['weight_grams'] * $quantities[(int)$product['id']];
        }
        $this->load->library('Rajaongkir_config');
        try {
            $rates = Rajaongkir_config::rates((int)$destination, $weight);
            $this->respond(['ok' => true, 'weight_grams' => $weight, 'rates' => $rates]);
        } catch (Throwable $e) {
            $this->respond(['ok' => false, 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'Tarif belum tersedia. Silakan coba lagi.'], 503);
        }
    }
}
