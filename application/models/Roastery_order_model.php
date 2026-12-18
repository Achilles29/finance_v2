<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Roastery_order_model extends CI_Model
{
    /** Validate client quantities without accepting prices or weights from it. */
    public static function validate_cart($cart): array
    {
        if (!is_array($cart) || !$cart || count($cart) > 30) throw new InvalidArgumentException('Keranjang tidak valid.');
        $quantities = [];
        foreach ($cart as $row) {
            if (!is_array($row) || !isset($row['id'], $row['quantity'])
                || (!is_int($row['id']) && !is_string($row['id'])) || (!is_int($row['quantity']) && !is_string($row['quantity']))
                || !preg_match('/\A[1-9][0-9]{0,9}\z/D', (string)$row['id']) || !preg_match('/\A[1-9][0-9]?\z/D', (string)$row['quantity'])) {
                throw new InvalidArgumentException('Produk atau jumlah tidak valid.');
            }
            $id = (int)$row['id'];
            if (isset($quantities[$id])) throw new InvalidArgumentException('Produk tercantum lebih dari sekali.');
            $quantities[$id] = (int)$row['quantity'];
        }
        ksort($quantities, SORT_NUMERIC);
        return $quantities;
    }

    public function calculate_products(array $cart, bool $requiresWeight): array
    {
        $quantities = self::validate_cart($cart);
        if (!$this->db->table_exists('shop_roastery_settings') || !$this->db->table_exists('lp_roastery_shipping_product') || !$this->db->table_exists('pos_product_availability_cache')) throw new RuntimeException('Pengaturan produk belum siap.');
        $setting = $this->db->get_where('shop_roastery_settings', ['id' => 1])->row_array();
        $outlet = (int)($setting['outlet_id'] ?? 0);
        if ($outlet <= 0) throw new RuntimeException('Sumber stok Roastery belum dipilih.');
        $rows = $this->db->select('p.id, p.product_name, p.selling_price, p.stock_mode, sp.weight_grams, pac.availability_status, pac.estimated_available_qty, pac.is_dirty')
            ->from('mst_product p')->join('mst_product_division d', 'd.id = p.product_division_id')
            ->join('lp_roastery_shipping_product sp', 'sp.product_id = p.id', 'left')
            ->join('pos_product_availability_cache pac', 'pac.product_id = p.id AND pac.outlet_id = ' . $outlet, 'left', false)
            ->where('d.code', 'ROASTERY')->where('p.is_active', 1)->where('p.show_landing', 1)
            ->where_in('p.id', array_keys($quantities))->get()->result_array();
        if (count($rows) !== count($quantities)) throw new RuntimeException('Produk di keranjang sudah berubah. Muat ulang halaman.');
        $reserved = [];
        if ($this->db->table_exists('shop_roastery_order') && $this->db->table_exists('shop_roastery_order_item')) {
            if (!$this->db->field_exists('stock_posted_at', 'shop_roastery_order')) throw new RuntimeException('Pengaturan stok Roastery belum lengkap.');
            $holds = $this->db->select('i.product_id, SUM(i.quantity) AS held', false)->from('shop_roastery_order_item i')
                ->join('shop_roastery_order o', 'o.id = i.order_id')->where_in('i.product_id', array_keys($quantities))
                ->where_in('o.payment_status', ['CREATING', 'PENDING', 'UNKNOWN', 'PAID'])->where('o.fulfillment_status !=', 'CANCELLED')
                ->where('o.stock_posted_at IS NULL', null, false)->group_by('i.product_id')->get()->result_array();
            foreach ($holds as $hold) $reserved[(int)$hold['product_id']] = (int)$hold['held'];
        }
        $items = []; $subtotal = 0; $weight = 0;
        foreach ($rows as $row) {
            $id = (int)$row['id']; $qty = $quantities[$id]; $mode = strtoupper((string)$row['stock_mode']);
            $available = $mode === 'MANUAL_AVAILABLE' || ($mode === 'AUTO' && (int)($row['is_dirty'] ?? 1) === 0
                && in_array((string)($row['availability_status'] ?? ''), ['AVAILABLE', 'LIMITED'], true)
                && (float)($row['estimated_available_qty'] ?? 0) - ($reserved[$id] ?? 0) >= $qty);
            if (!$available) throw new RuntimeException('Stok salah satu produk tidak mencukupi. Muat ulang halaman.');
            $price = (float)$row['selling_price'];
            $grams = (int)($row['weight_grams'] ?? 0);
            if ($price <= 0 || $price > 100000000 || floor($price) !== $price || ($requiresWeight && $grams <= 0)) throw new RuntimeException('Harga atau berat salah satu produk belum siap. Hubungi admin.');
            $subtotal += (int)$price * $qty;
            $weight += $grams * $qty;
            if ($subtotal > 1000000000 || $weight > 10000000) throw new RuntimeException('Jumlah pesanan terlalu besar.');
            $items[] = ['product_id' => $id, 'product_name' => mb_substr((string)$row['product_name'], 0, 200), 'quantity' => $qty, 'unit_price' => (int)$price, 'weight_grams' => $grams];
        }
        return ['outlet_id' => $outlet, 'items' => $items, 'subtotal' => $subtotal, 'weight_grams' => $weight];
    }

    public function calculate_shipping(int $destination, int $weight, string $code, string $service): array
    {
        if ($destination <= 0 || !preg_match('/\A[a-z0-9]{2,30}\z/D', $code) || trim($service) === '' || mb_strlen($service) > 100) throw new InvalidArgumentException('Pilihan pengiriman tidak valid.');
        $this->load->library('Rajaongkir_config');
        foreach (Rajaongkir_config::rates($destination, $weight) as $rate) {
            if ($rate['code'] === $code && $rate['service'] === $service) return $rate;
        }
        throw new RuntimeException('Layanan pengiriman berubah. Silakan cek ongkir kembali.');
    }

    /** Store an immutable server-priced draft before requesting a provider charge. */
    public function create_draft(array $customer, array $products, ?array $shipping, string $token): array
    {
        if (!preg_match('/\A[0-9a-f]{64}\z/D', $token)) throw new InvalidArgumentException('Permintaan checkout tidak valid.');
        $tokenHash = hash('sha256', $token);
        $existing = $this->db->get_where('shop_roastery_order', ['request_token_hash' => $tokenHash])->row_array();
        if ($existing) return $existing;
        $this->db->trans_begin();
        try {
            $reference = 'NR-' . strtoupper(bin2hex(random_bytes(12)));
            $delivery = ($customer['fulfillment'] ?? '') === 'DELIVERY';
            $fee = $delivery ? (int)($shipping['cost'] ?? 0) : 0;
            $total = (int)$products['subtotal'] + $fee;
            if ($total <= 0 || $total > 1000000000) throw new RuntimeException('Total pembayaran tidak valid.');
            $row = [
                'order_no' => $reference, 'midtrans_order_id' => $reference,
                'request_token_hash' => $tokenHash, 'access_token_hash' => $tokenHash,
                'member_id' => !empty($customer['member_id']) ? (int)$customer['member_id'] : null,
                'outlet_id' => (int)$products['outlet_id'],
                'company_account_id' => (int)($customer['company_account_id'] ?? 0) ?: null,
                'recipient_name' => $customer['name'], 'recipient_phone' => $customer['phone'],
                'fulfillment' => $customer['fulfillment'], 'address' => $delivery ? $customer['address'] : null,
                'latitude' => $delivery ? $customer['latitude'] : null, 'longitude' => $delivery ? $customer['longitude'] : null,
                'destination_id' => $delivery ? (int)$customer['destination_id'] : null,
                'destination_label' => $delivery ? $customer['destination_label'] : null,
                'courier_code' => $delivery ? $shipping['code'] : null, 'courier_name' => $delivery ? $shipping['name'] : null,
                'courier_service' => $delivery ? $shipping['service'] : null, 'courier_eta' => $delivery ? $shipping['etd'] : null,
                'weight_grams' => (int)$products['weight_grams'], 'subtotal' => (int)$products['subtotal'], 'shipping_fee' => $fee,
                'total_amount' => $total, 'payment_status' => 'CREATING', 'fulfillment_status' => 'NEW',
            ];
            $this->db->insert('shop_roastery_order', $row);
            $id = (int)$this->db->insert_id();
            if ($id <= 0) throw new RuntimeException('Pesanan tidak dapat disimpan.');
            foreach ($products['items'] as $item) $this->db->insert('shop_roastery_order_item', ['order_id' => $id] + $item);
            if ($delivery && !empty($customer['member_id']) && $this->db->table_exists('crm_member_delivery_location') && $this->db->table_exists('shop_roastery_location_area')) {
                $memberId = (int)$customer['member_id'];
                $savedId = (int)($customer['saved_location_id'] ?? 0);
                $location = $savedId > 0 ? $this->db->get_where('crm_member_delivery_location', ['id' => $savedId, 'member_id' => $memberId])->row_array() : null;
                if ($savedId > 0 && !$location) throw new RuntimeException('Alamat tersimpan tidak ditemukan.');
                $same = $location && trim((string)$location['address']) === $customer['address']
                    && abs((float)$location['latitude'] - (float)$customer['latitude']) < 0.0000001
                    && abs((float)$location['longitude'] - (float)$customer['longitude']) < 0.0000001;
                if (!$same) {
                    $existing = $this->db->where('member_id', $memberId)->count_all_results('crm_member_delivery_location');
                    $this->db->insert('crm_member_delivery_location', ['member_id' => $memberId, 'label' => 'Roastery', 'recipient_name' => $customer['name'],
                        'recipient_phone' => $customer['phone'], 'address' => $customer['address'], 'latitude' => $customer['latitude'], 'longitude' => $customer['longitude'],
                        'location_accuracy' => 0, 'is_default' => $existing === 0 ? 1 : 0]);
                    $savedId = (int)$this->db->insert_id();
                    if ($savedId <= 0) throw new RuntimeException('Alamat tidak dapat disimpan.');
                }
                $this->db->query('INSERT INTO shop_roastery_location_area (location_id,destination_id,destination_label) VALUES (?,?,?) ON DUPLICATE KEY UPDATE destination_id=VALUES(destination_id), destination_label=VALUES(destination_label)', [$savedId, (int)$customer['destination_id'], $customer['destination_label']]);
            }
            if ($this->db->trans_status() === false) throw new RuntimeException('Pesanan tidak dapat disimpan.');
            $this->db->trans_commit();
            return ['id' => $id] + $row;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }

    public function order_for_token(string $token): ?array
    {
        if (!preg_match('/\A[0-9a-f]{64}\z/D', $token)) return null;
        $row = $this->db->get_where('shop_roastery_order', ['access_token_hash' => hash('sha256', $token)])->row_array();
        return $row ?: null;
    }
}
