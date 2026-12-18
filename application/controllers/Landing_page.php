<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Landing_page extends MY_Controller
{
    private const PAGE_CODE = 'landing_page.index';
    private const MUTATION_CSRF_SESSION_KEY = 'landing_page_mutation_csrf';
    private const MUTATION_CSRF_FORM_FIELD = 'landing_page_mutation_csrf';
    private const MUTATION_CSRF_HEADER = 'X-Landing-Page-Csrf';

    public function __construct()
    {
        parent::__construct();
        $this->require_permission(self::PAGE_CODE);
        $this->load->model('Landing_page_model', 'lp');
    }

    // ── HALAMAN UTAMA ────────────────────────────────────────────────

    public function index(): void
    {
        $tab = in_array($this->input->get('tab', true), ['config', 'menu', 'roastery', 'roastery-orders', 'rajaongkir', 'gallery', 'embed', 'links'], true)
            ? $this->input->get('tab', true)
            : 'config';
        if ($tab === 'rajaongkir' && !$this->is_superadmin()) {
            show_error('Pengaturan RajaOngkir hanya untuk superadmin.', 403, 'Akses Ditolak');
            return;
        }
        $rajaongkirSettings = [];
        $rajaongkirCouriers = [];
        if ($tab === 'rajaongkir') {
            $this->load->library('Rajaongkir_config');
            $rajaongkirSettings = Rajaongkir_config::public_settings();
            $rajaongkirCouriers = Rajaongkir_config::courier_options();
            $this->output->set_header('Cache-Control: no-store');
        }
        $roasteryCheckoutEnabled = false;
        if ($tab === 'roastery-orders' && $this->db->table_exists('shop_roastery_settings') && $this->db->field_exists('checkout_enabled', 'shop_roastery_settings')) {
            $checkoutSetting = $this->db->select('checkout_enabled')->get_where('shop_roastery_settings', ['id' => 1])->row_array();
            $roasteryCheckoutEnabled = (int)($checkoutSetting['checkout_enabled'] ?? 0) === 1;
        }

        $data = [
            'title'              => 'Pengaturan Landing Page',
            'tab'                => $tab,
            'cfg'                => $this->lp->get_config(),
            'menus'              => $this->lp->get_landing_products(),
            'available_products' => $this->lp->get_available_landing_products(),
            'product_categories' => $this->lp->get_product_categories(),
            'roastery_products'   => $tab === 'roastery' ? $this->lp->get_roastery_products() : [],
            'roastery_table_ready' => $this->db->table_exists('lp_roastery_product_category'),
            'roastery_weights_ready' => $this->db->table_exists('lp_roastery_shipping_product'),
            'roastery_orders_ready' => $this->db->table_exists('shop_roastery_order') && $this->db->table_exists('shop_roastery_order_item') && $this->db->field_exists('stock_posted_at', 'shop_roastery_order'),
            'roastery_checkout_enabled' => $roasteryCheckoutEnabled,
            'roastery_orders' => $tab === 'roastery-orders' && $this->db->table_exists('shop_roastery_order') && $this->db->field_exists('stock_posted_at', 'shop_roastery_order') ? $this->lp->get_roastery_orders() : [],
            'can_manage_rajaongkir' => $this->is_superadmin(),
            'rajaongkir_settings' => $rajaongkirSettings,
            'rajaongkir_couriers' => $rajaongkirCouriers,
            'galleries'          => $this->lp->get_gallery(true),
            'embeds'             => $this->lp->get_embed(true),
            'links'              => $this->lp->get_links(true),
            'landing_page_mutation_csrf' => $this->landing_page_mutation_csrf(),
        ];
        $this->render('landing_page/index', $data);
    }

    // ── CONFIG ───────────────────────────────────────────────────────

    public function config_update(): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) {
            return;
        }

        $text_fields = [
            'hero_title', 'hero_subtitle', 'hero_image',
            'about_title', 'about_text', 'about_image',
            'address', 'phone', 'whatsapp',
            'order_url', 'member_url', 'instagram_url', 'linktree_url', 'map_url',
            'cta_title', 'cta_text', 'footer_text',
            'seo_title', 'seo_description', 'seo_canonical_url', 'seo_share_image',
            'seo_google_verification',
        ];
        $data = [];
        foreach ($text_fields as $f) {
            $data[$f] = trim((string)$this->input->post($f, true));
        }

        // Hero badges — textarea, satu badge per baris
        $badges = array_values(array_filter(
            array_map('trim', explode("\n", (string)$this->input->post('hero_badges_raw', true)))
        ));
        $data['hero_badges'] = json_encode($badges, JSON_UNESCAPED_UNICODE);

        // About points — textarea, satu poin per baris
        $points = array_values(array_filter(
            array_map('trim', explode("\n", (string)$this->input->post('about_points_raw', true)))
        ));
        $data['about_points'] = json_encode($points, JSON_UNESCAPED_UNICODE);

        // Pengaturan sumber data
        $gallery_source = $this->input->post('gallery_source', true);
        $data['menu_source']          = 'produk';
        $data['gallery_source']       = in_array($gallery_source, ['manual', 'produk'], true) ? $gallery_source : 'manual';
        $data['menu_limit']           = max(4, min(20, (int)$this->input->post('menu_limit', true)));
        $data['gallery_limit']        = max(4, min(12, (int)$this->input->post('gallery_limit', true)));
        $data['menu_best_seller_top'] = max(1, min(10, (int)$this->input->post('menu_best_seller_top', true)));
        $data['menu_kategori_ids']    = $this->_category_ids_from_post('menu_kategori_ids');
        $data['gallery_kategori_ids'] = $this->_category_ids_from_post('gallery_kategori_ids');
        $data['seo_indexing']         = $this->input->post('seo_indexing', true) === 'noindex' ? 'noindex' : 'index';

        $data['updated_by'] = (int)$this->current_user['id'];

        $this->lp->upsert_config($data);
        $this->session->set_flashdata('success', 'Pengaturan landing page berhasil disimpan.');
        redirect('landing-page?tab=config');
    }

    // ── MENU ─────────────────────────────────────────────────────────

    public function menu_store(): void
    {
        $this->require_permission(self::PAGE_CODE, 'create');
        if (!$this->require_landing_mutation()) {
            return;
        }
        $productId = (int)$this->input->post('product_id', true);
        $product = $this->lp->find_product($productId);
        if (!$product || (int)$product['is_active'] !== 1) {
            $this->json_error('Produk aktif tidak ditemukan.', 404);
            return;
        }
        if ((int)$product['show_landing'] === 1) {
            $this->json_error('Produk sudah tampil di landing page.', 422);
            return;
        }

        $this->lp->add_product_to_landing($productId);
        $this->json_ok(['message' => 'Produk ditambahkan ke landing page.']);
    }

    public function menu_update(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if ($id <= 0 || !$this->lp->find_product($id)) {
            $this->json_error('Produk tidak ditemukan.', 404);
            return;
        }
        $this->json_error('Nama, harga, foto, dan deskripsi harus diubah dari Master Produk.', 409);
    }

    public function menu_delete(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) {
            return;
        }
        if ($id <= 0 || !$this->lp->find_product($id)) { $this->json_error('Produk tidak ditemukan.', 404); return; }
        $this->lp->remove_product_from_landing($id);
        $this->json_ok(['message' => 'Produk disembunyikan dari landing page.']);
    }

    public function menu_toggle(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) {
            return;
        }
        if ($id <= 0 || !$this->lp->find_product($id)) { $this->json_error('Produk tidak ditemukan.', 404); return; }
        $new = $this->lp->toggle_landing_product($id);
        $this->json_ok(['message' => 'Status tampil produk berhasil diubah.', 'is_active' => $new]);
    }

    public function menu_reorder(): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        $this->json_error('Urutan landing dihitung otomatis dari penjualan 90 hari.', 409);
    }

    public function roastery_categories_update(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) return;
        if (!$this->db->table_exists('lp_roastery_product_category')) {
            $this->json_error('Tabel kategori Roastery belum tersedia.', 503);
            return;
        }
        if (!$this->lp->find_roastery_product($id)) {
            $this->json_error('Produk divisi Roastery tidak ditemukan.', 404);
            return;
        }
        if ($this->input->post('categories_present', true) !== '1') {
            $this->json_error('Data kategori tidak lengkap.', 422);
            return;
        }
        $submitted = $this->input->post('categories', true);
        if ($submitted === null) $submitted = [];
        if (!is_array($submitted)) {
            $this->json_error('Format kategori tidak valid.', 422);
            return;
        }
        $allowed = ['filter', 'espresso', 'tools'];
        foreach ($submitted as $category) {
            if (!is_string($category) || !in_array($category, $allowed, true)) {
                $this->json_error('Kategori tidak dikenali.', 422);
                return;
            }
        }
        $weight = null;
        if ($this->db->table_exists('lp_roastery_shipping_product')) {
            if ($this->input->post('weight_grams') === null) {
                $this->json_error('Data berat kirim tidak lengkap. Muat ulang halaman.', 422);
                return;
            }
            $rawWeight = trim((string)$this->input->post('weight_grams', true));
            if ($rawWeight !== '' && (!preg_match('/\A[0-9]{1,6}\z/D', $rawWeight) || (int)$rawWeight < 1 || (int)$rawWeight > 100000)) {
                $this->json_error('Berat kirim harus antara 1 dan 100.000 gram, atau dikosongkan.', 422);
                return;
            }
            $weight = $rawWeight === '' ? null : (int)$rawWeight;
        }
        if (!$this->lp->save_roastery_categories($id, array_values(array_unique($submitted)), $weight)) {
            $this->json_error('Pengaturan produk gagal disimpan.', 500);
            return;
        }
        $this->json_ok(['message' => 'Pengaturan produk Roastery berhasil disimpan.']);
    }

    public function roastery_products_update(): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) return;
        if (!$this->db->table_exists('lp_roastery_product_category')) {
            $this->json_error('Tabel kategori Roastery belum tersedia.', 503);
            return;
        }
        $rows = json_decode((string)$this->input->post('products'), true);
        if (!is_array($rows) || !$rows || count($rows) > 1000) {
            $this->json_error('Data produk tidak lengkap atau terlalu banyak.', 422);
            return;
        }
        $hasWeights = $this->db->table_exists('lp_roastery_shipping_product');
        $products = [];
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['id']) || (!is_string($row['id']) && !is_int($row['id'])) || !preg_match('/\A[1-9][0-9]{0,9}\z/D', (string)$row['id'])) {
                $this->json_error('ID produk tidak valid.', 422);
                return;
            }
            $id = (int)$row['id'];
            if (isset($seen[$id]) || !$this->lp->find_roastery_product($id)) {
                $this->json_error('Produk Roastery tidak ditemukan atau tercantum lebih dari sekali.', 422);
                return;
            }
            $seen[$id] = true;
            if (!isset($row['categories']) || !is_array($row['categories'])) {
                $this->json_error('Kategori produk tidak lengkap.', 422);
                return;
            }
            foreach ($row['categories'] as $category) {
                if (!is_string($category) || !in_array($category, ['filter', 'espresso', 'tools'], true)) {
                    $this->json_error('Kategori produk tidak dikenali.', 422);
                    return;
                }
            }
            $weight = null;
            if ($hasWeights) {
                if (!isset($row['weight_grams']) || !is_string($row['weight_grams'])) {
                    $this->json_error('Data berat kirim tidak lengkap. Muat ulang halaman.', 422);
                    return;
                }
                $rawWeight = trim($row['weight_grams']);
                if ($rawWeight !== '' && (!preg_match('/\A[0-9]{1,6}\z/D', $rawWeight) || (int)$rawWeight < 1 || (int)$rawWeight > 100000)) {
                    $this->json_error('Berat kirim harus antara 1 dan 100.000 gram, atau dikosongkan.', 422);
                    return;
                }
                $weight = $rawWeight === '' ? null : (int)$rawWeight;
            }
            $products[] = ['id' => $id, 'categories' => array_values(array_unique($row['categories'])), 'weight_grams' => $weight];
        }
        if (!$this->lp->save_roastery_products($products)) {
            $this->json_error('Pengaturan produk gagal disimpan.', 500);
            return;
        }
        $this->json_ok(['message' => 'Pengaturan ' . count($products) . ' produk berhasil disimpan.']);
    }

    public function roastery_order_update(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) return;
        $status = (string)$this->input->post('fulfillment_status', true);
        $tracking = trim((string)$this->input->post('tracking_number', true));
        if (!in_array($status, ['NEW', 'PROCESSING', 'SHIPPED', 'READY', 'COMPLETED'], true) || mb_strlen($tracking) > 100) {
            $this->json_error('Status atau nomor resi tidak valid.', 422); return;
        }
        $order = $this->db->where('id', $id)->get('shop_roastery_order')->row_array();
        if (!$order) { $this->json_error('Pesanan tidak ditemukan.', 404); return; }
        if ($order['payment_status'] !== 'PAID') { $this->json_error('Pesanan hanya dapat diproses setelah pembayaran diterima.', 422); return; }
        if ($status !== 'NEW' && empty($order['stock_posted_at'])) { $this->json_error('Pencatatan stok pesanan masih diproses. Coba lagi atau hubungi admin Finance.', 422); return; }
        if (($status === 'SHIPPED' && $order['fulfillment'] !== 'DELIVERY') || ($status === 'READY' && $order['fulfillment'] !== 'PICKUP')) {
            $this->json_error('Status tidak sesuai metode pengiriman.', 422); return;
        }
        if ($status === 'SHIPPED' && $tracking === '') { $this->json_error('Isi nomor resi untuk pesanan yang dikirim.', 422); return; }
        $this->db->where('id', $id)->where('payment_status', 'PAID')->update('shop_roastery_order', ['fulfillment_status' => $status, 'tracking_number' => $tracking !== '' ? $tracking : null]);
        $this->json_ok(['message' => 'Status pesanan berhasil disimpan.']);
    }

    public function rajaongkir_save(): void
    {
        if (!$this->is_superadmin()) { $this->json_error('Akses ditolak.', 403); return; }
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) return;
        $this->load->library('Rajaongkir_config');
        try {
            Rajaongkir_config::save([
                'api_key' => $this->input->post('api_key', false),
                'origin_id' => $this->input->post('origin_id', true),
                'origin_label' => $this->input->post('origin_label', true),
                'couriers' => $this->input->post('couriers', true) ?: [],
            ]);
            $this->session->set_flashdata('success', 'Pengaturan RajaOngkir berhasil disimpan.');
        } catch (RuntimeException $error) {
            $this->session->set_flashdata('error', $error->getMessage());
        } catch (Throwable $error) {
            log_message('error', 'RajaOngkir settings update failed.');
            $this->session->set_flashdata('error', 'Pengaturan RajaOngkir belum dapat disimpan.');
        }
        redirect('landing-page?tab=rajaongkir');
    }

    public function rajaongkir_search(): void
    {
        if (!$this->is_superadmin()) { $this->json_error('Akses ditolak.', 403); return; }
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) return;
        $this->load->library('Rajaongkir_config');
        $this->output->set_header('Cache-Control: no-store');
        try {
            $this->json_ok(['results' => Rajaongkir_config::search((string)$this->input->post('query', true))]);
        } catch (RuntimeException $error) {
            $this->json_error($error->getMessage(), 422);
        } catch (Throwable $error) {
            log_message('error', 'RajaOngkir search failed.');
            $this->json_error('Pencarian RajaOngkir belum dapat dilakukan.', 502);
        }
    }

    private function _category_ids_from_post(string $field): string
    {
        $raw = $this->input->post($field, true);
        $values = is_array($raw) ? $raw : explode(',', (string)$raw);
        $ids = [];
        foreach ($values as $value) {
            $id = (int)$value;
            if ($id > 0) $ids[$id] = $id;
        }
        return implode(',', array_values($ids));
    }

    private function json_ok(array $data = [], int $statusCode = 200): void
    {
        $this->output
            ->set_status_header($statusCode)
            ->set_content_type('application/json')
            ->set_output(json_encode(['ok' => true] + $data, JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function json_error(string $message, int $statusCode = 422, array $data = []): void
    {
        $this->output
            ->set_status_header($statusCode)
            ->set_content_type('application/json')
            ->set_output(json_encode(['ok' => false, 'message' => $message] + $data, JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function landing_page_mutation_csrf(): string
    {
        $token = (string)$this->session->userdata(self::MUTATION_CSRF_SESSION_KEY);
        if (preg_match('/\A[0-9a-f]{64}\z/D', $token) !== 1) {
            $token = bin2hex(random_bytes(32));
            $this->session->set_userdata(self::MUTATION_CSRF_SESSION_KEY, $token);
        }
        return $token;
    }

    private function require_landing_mutation(): bool
    {
        if ($this->input->method(true) !== 'POST') {
            $this->json_error('Metode request tidak diizinkan.', 405);
            return false;
        }

        $provided = trim((string)$this->input->get_request_header(self::MUTATION_CSRF_HEADER, true));
        if ($provided === '') {
            $provided = trim((string)$this->input->post(self::MUTATION_CSRF_FORM_FIELD, true));
        }
        $expected = $this->landing_page_mutation_csrf();
        if (
            preg_match('/\A[0-9a-f]{64}\z/D', $provided) !== 1
            || !hash_equals($expected, $provided)
        ) {
            $this->json_error('Permintaan Landing Page tidak valid.', 403);
            return false;
        }
        return true;
    }

    // ── GALLERY ───────────────────────────────────────────────────────

    public function gallery_store(): void
    {
        $this->require_permission(self::PAGE_CODE, 'create');
        if (!$this->require_landing_mutation()) {
            return;
        }
        $input = $this->_gallery_input();
        if ($input['image'] === '') { $this->json_error('URL gambar tidak boleh kosong.', 422); return; }

        $input['sort_order'] = $this->lp->next_gallery_sort();
        $input['created_by'] = (int)$this->current_user['id'];
        $input['updated_by'] = (int)$this->current_user['id'];
        $this->lp->insert_gallery($input);
        $this->json_ok(['message' => 'Foto gallery berhasil ditambahkan.']);
    }

    public function gallery_update(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) {
            return;
        }
        if ($id <= 0 || !$this->lp->find_gallery($id)) { $this->json_error('Data tidak ditemukan.', 404); return; }

        $input = $this->_gallery_input();
        if ($input['image'] === '') { $this->json_error('URL gambar tidak boleh kosong.', 422); return; }

        $input['updated_by'] = (int)$this->current_user['id'];
        $this->lp->update_gallery($id, $input);
        $this->json_ok(['message' => 'Foto gallery berhasil diperbarui.']);
    }

    public function gallery_delete(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'delete');
        if (!$this->require_landing_mutation()) {
            return;
        }
        if ($id <= 0 || !$this->lp->find_gallery($id)) { $this->json_error('Data tidak ditemukan.', 404); return; }
        $this->lp->delete_gallery($id);
        $this->json_ok(['message' => 'Foto gallery berhasil dihapus.']);
    }

    public function gallery_toggle(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) {
            return;
        }
        if ($id <= 0 || !$this->lp->find_gallery($id)) { $this->json_error('Data tidak ditemukan.', 404); return; }
        $new = $this->lp->toggle_gallery($id);
        $this->json_ok(['message' => 'Status berhasil diubah.', 'is_active' => $new]);
    }

    public function gallery_reorder(): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) {
            return;
        }
        $body = json_decode(file_get_contents('php://input'), true);
        $ids  = array_filter(array_map('intval', (array)($body['ids'] ?? [])));
        if (empty($ids)) { $this->json_error('Data urutan tidak valid.', 422); return; }
        $this->lp->reorder_gallery(array_values($ids));
        $this->json_ok(['message' => 'Urutan gallery berhasil disimpan.']);
    }

    private function _gallery_input(): array
    {
        return [
            'image'     => trim((string)$this->input->post('image', true)),
            'caption'   => trim((string)$this->input->post('caption', true)),
            'is_active' => $this->input->post('is_active', true) !== '0' ? 1 : 0,
        ];
    }

    // ── EMBED ─────────────────────────────────────────────────────────

    public function embed_store(): void
    {
        $this->require_permission(self::PAGE_CODE, 'create');
        if (!$this->require_landing_mutation()) {
            return;
        }
        $input = $this->_embed_input();
        if (trim($input['embed_html']) === '') { $this->json_error('Kode embed tidak boleh kosong.', 422); return; }

        $input['sort_order'] = $this->lp->next_embed_sort($input['embed_type']);
        $input['created_by'] = (int)$this->current_user['id'];
        $input['updated_by'] = (int)$this->current_user['id'];
        $this->lp->insert_embed($input);
        $this->json_ok(['message' => 'Embed berhasil ditambahkan.']);
    }

    public function embed_update(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) {
            return;
        }
        if ($id <= 0 || !$this->lp->find_embed($id)) { $this->json_error('Data tidak ditemukan.', 404); return; }

        $input = $this->_embed_input();
        if (trim($input['embed_html']) === '') { $this->json_error('Kode embed tidak boleh kosong.', 422); return; }

        $input['updated_by'] = (int)$this->current_user['id'];
        $this->lp->update_embed($id, $input);
        $this->json_ok(['message' => 'Embed berhasil diperbarui.']);
    }

    public function embed_delete(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'delete');
        if (!$this->require_landing_mutation()) {
            return;
        }
        if ($id <= 0 || !$this->lp->find_embed($id)) { $this->json_error('Data tidak ditemukan.', 404); return; }
        $this->lp->delete_embed($id);
        $this->json_ok(['message' => 'Embed berhasil dihapus.']);
    }

    public function embed_toggle(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) {
            return;
        }
        if ($id <= 0 || !$this->lp->find_embed($id)) { $this->json_error('Data tidak ditemukan.', 404); return; }
        $new = $this->lp->toggle_embed($id);
        $this->json_ok(['message' => 'Status berhasil diubah.', 'is_active' => $new]);
    }

    private function _embed_input(): array
    {
        $type = $this->input->post('embed_type', true);
        return [
            'embed_type' => in_array($type, ['reel', 'photo'], true) ? $type : 'photo',
            'embed_html' => trim((string)$this->input->post('embed_html')), // sengaja tidak XSS-filter HTML embed
            'is_active'  => $this->input->post('is_active', true) !== '0' ? 1 : 0,
        ];
    }

    // ── LINKS ─────────────────────────────────────────────────────────

    public function links_store(): void
    {
        $this->require_permission(self::PAGE_CODE, 'create');
        if (!$this->require_landing_mutation()) {
            return;
        }
        $input = $this->_link_input();
        if ($input['label'] === '') { $this->json_error('Label tidak boleh kosong.', 422); return; }
        if ($input['url']   === '') { $this->json_error('URL tidak boleh kosong.', 422);   return; }

        $input['sort_order'] = $this->lp->next_link_sort();
        $input['created_by'] = (int)$this->current_user['id'];
        $input['updated_by'] = (int)$this->current_user['id'];
        $this->lp->insert_link($input);
        $this->json_ok(['message' => 'Link berhasil ditambahkan.']);
    }

    public function links_update(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) {
            return;
        }
        if ($id <= 0 || !$this->lp->find_link($id)) { $this->json_error('Data tidak ditemukan.', 404); return; }

        $input = $this->_link_input();
        if ($input['label'] === '') { $this->json_error('Label tidak boleh kosong.', 422); return; }
        if ($input['url']   === '') { $this->json_error('URL tidak boleh kosong.', 422);   return; }

        $input['updated_by'] = (int)$this->current_user['id'];
        $this->lp->update_link($id, $input);
        $this->json_ok(['message' => 'Link berhasil diperbarui.']);
    }

    public function links_delete(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'delete');
        if (!$this->require_landing_mutation()) {
            return;
        }
        if ($id <= 0 || !$this->lp->find_link($id)) { $this->json_error('Data tidak ditemukan.', 404); return; }
        $this->lp->delete_link($id);
        $this->json_ok(['message' => 'Link berhasil dihapus.']);
    }

    public function links_toggle(int $id): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) {
            return;
        }
        if ($id <= 0 || !$this->lp->find_link($id)) { $this->json_error('Data tidak ditemukan.', 404); return; }
        $new = $this->lp->toggle_link($id);
        $this->json_ok(['message' => 'Status berhasil diubah.', 'is_active' => $new]);
    }

    public function links_reorder(): void
    {
        $this->require_permission(self::PAGE_CODE, 'edit');
        if (!$this->require_landing_mutation()) {
            return;
        }
        $body = json_decode(file_get_contents('php://input'), true);
        $ids  = array_filter(array_map('intval', (array)($body['ids'] ?? [])));
        if (empty($ids)) { $this->json_error('Data urutan tidak valid.', 422); return; }
        $this->lp->reorder_links(array_values($ids));
        $this->json_ok(['message' => 'Urutan link berhasil disimpan.']);
    }

    private function _link_input(): array
    {
        return [
            'label'     => trim((string)$this->input->post('label', true)),
            'url'       => trim((string)$this->input->post('url', true)),
            'icon'      => trim((string)$this->input->post('icon', true)),
            'is_active' => $this->input->post('is_active', true) !== '0' ? 1 : 0,
        ];
    }
}
