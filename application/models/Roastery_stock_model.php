<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Posts a paid Roastery order through the existing POS inventory machinery. */
class Roastery_stock_model extends CI_Model
{
    public function post(int $orderId): array
    {
        if ($orderId <= 0) return ['ok' => false, 'message' => 'Pesanan tidak valid.'];
        $orderLock = 'roastery_stock_order_' . $orderId;
        $acquired = $this->db->query('SELECT GET_LOCK(?, 0) AS held', [$orderLock])->row_array();
        if ((int)($acquired['held'] ?? 0) !== 1) return ['ok' => false, 'message' => 'Stok pesanan sedang diproses.'];
        $stockLockHeld = false;
        $transaction = false;
        $oldDebug = $this->db->db_debug;
        $this->db->db_debug = false;
        try {
            $stockLock = $this->db->query('SELECT GET_LOCK(?, 5) AS held', ['roastery_checkout_stock'])->row_array();
            if ((int)($stockLock['held'] ?? 0) !== 1) throw new RuntimeException('Stok sedang diproses. Coba lagi.');
            $stockLockHeld = true;
            if (!$this->db->trans_begin()) throw new RuntimeException('Transaksi stok tidak dapat dimulai.');
            $transaction = true;
            $order = $this->db->query('SELECT * FROM shop_roastery_order WHERE id = ? FOR UPDATE', [$orderId])->row_array();
            if (!$order || $order['payment_status'] !== 'PAID') throw new RuntimeException('Pembayaran pesanan belum diterima.');
            if (!empty($order['stock_posted_at'])) { $this->db->trans_commit(); $transaction = false; return ['ok' => true, 'already_posted' => true]; }
            if (!empty($order['pos_order_id']) || !empty($order['pos_payment_line_id'])) throw new RuntimeException('Pencatatan POS memerlukan pemeriksaan admin.');
            $settings = $this->db->get_where('shop_roastery_settings', ['id' => 1])->row_array();
            $channelId = (int)($settings['pos_sales_channel_id'] ?? 0);
            $methodId = (int)($settings['pos_payment_method_id'] ?? 0);
            $method = $this->db->get_where('pos_payment_method', ['id' => $methodId, 'is_active' => 1])->row_array();
            if ($channelId <= 0 || !$method || (int)$method['company_account_id'] !== (int)$order['company_account_id']) throw new RuntimeException('Metode pembayaran Roastery belum sesuai rekening pesanan.');
            $employee = $this->db->query("SELECT u.employee_id FROM auth_user u WHERE u.is_active=1 AND u.employee_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM pos_cashier_session s WHERE s.employee_id=u.employee_id AND s.session_status='OPEN' AND s.outlet_id<>?) ORDER BY u.id LIMIT 1", [(int)$order['outlet_id']])->row_array();
            $actor = (int)($employee['employee_id'] ?? 0);
            if ($actor <= 0) throw new RuntimeException('Pegawai POS untuk pencatatan belum tersedia.');
            $items = $this->db->select('i.product_id,i.quantity,i.unit_price,p.stock_mode')->from('shop_roastery_order_item i')
                ->join('mst_product p', 'p.id=i.product_id', 'left')->where('i.order_id', $orderId)->order_by('i.id', 'ASC')->get()->result_array();
            if (!$items) throw new RuntimeException('Detail produk pesanan tidak tersedia.');
            $lines = []; $ids = [];
            foreach ($items as $item) {
                $id = (int)($item['product_id'] ?? 0);
                if ($id <= 0) throw new RuntimeException('Produk pesanan tidak tersedia di Finance.');
                if (strtoupper((string)$item['stock_mode']) === 'AUTO' && !$this->db->where('product_id', $id)->count_all_results('mst_product_recipe')) throw new RuntimeException('Resep stok produk otomatis belum tersedia.');
                $lines[] = ['product_id' => $id, 'qty' => (int)$item['quantity'], 'unit_price' => (int)$item['unit_price']];
                $ids[$id] = $id;
            }
            $this->load->model('Pos_model');
            $draft = $this->Pos_model->save_order_draft(['outlet_id' => (int)$order['outlet_id'], 'sales_channel_id' => $channelId,
                'service_type' => $order['fulfillment'] === 'DELIVERY' ? 'DELIVERY' : 'PICKUP', 'member_id' => (int)($order['member_id'] ?? 0),
                'customer_name' => $order['recipient_name'], 'notes' => 'Pesanan Roastery ' . $order['order_no'], 'lines' => $lines], $actor);
            if (empty($draft['ok'])) throw new RuntimeException((string)($draft['message'] ?? 'Pencatatan POS gagal.'));
            $posId = (int)($draft['id'] ?? 0);
            $pos = $this->db->get_where('pos_order', ['id' => $posId])->row_array();
            if (!$pos || (float)$pos['grand_total'] !== (float)$order['subtotal']) throw new RuntimeException('Nilai produk POS tidak sesuai pesanan.');
            $resolved = $this->Pos_model->resolve_order_stock_commit_payload($posId, $actor);
            if (empty($resolved['ok'])) throw new RuntimeException((string)($resolved['message'] ?? 'Stok tidak dapat diproses.'));
            $resolvedLines = (array)($resolved['lines'] ?? []);
            $snapshotId = 0;
            if ($resolvedLines) {
                $this->load->library('PosStockCommitService');
                $this->load->library('PosOrderStockService');
                $snapshot = $this->posstockcommitservice->create_snapshot($posId, (array)$resolved['header'], $resolvedLines);
                if (empty($snapshot['ok'])) throw new RuntimeException((string)($snapshot['message'] ?? 'Snapshot stok gagal.'));
                $snapshotId = (int)$snapshot['id'];
                $posted = $this->posorderstockservice->post_commit_snapshot($snapshotId, ['actor_employee_id' => $actor]);
                if (empty($posted['ok'])) throw new RuntimeException((string)($posted['message'] ?? 'Posting stok gagal.'));
                $marked = $this->posstockcommitservice->mark_committed($snapshotId);
                if (empty($marked['ok'])) throw new RuntimeException((string)($marked['message'] ?? 'Status stok gagal disimpan.'));
            }
            $finalized = $this->Pos_model->finalize_order_confirmation($posId, $snapshotId, $actor, $snapshotId ? 'POSTED' : 'NOT_REQUIRED');
            if (empty($finalized['ok'])) throw new RuntimeException((string)($finalized['message'] ?? 'Konfirmasi stok gagal.'));
            $paymentNo = 'RQP-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(5)));
            $paidAt = $order['paid_at'] ?: date('Y-m-d H:i:s');
            $this->db->insert('pos_payment', ['payment_no' => $paymentNo, 'order_id' => $posId, 'cashier_employee_id' => $actor,
                'member_id' => !empty($order['member_id']) ? (int)$order['member_id'] : null, 'payment_type' => 'FINAL', 'payment_status' => 'PAID',
                'paid_at' => $paidAt, 'gross_amount' => (int)$order['subtotal'], 'net_amount' => (int)$order['subtotal'], 'notes' => 'QRIS Roastery ' . $order['order_no']]);
            $paymentId = (int)$this->db->insert_id();
            if ($paymentId <= 0) throw new RuntimeException('Dokumen pembayaran POS gagal disimpan.');
            $this->db->insert('pos_payment_line', ['payment_id' => $paymentId, 'line_no' => 1, 'payment_method_id' => $methodId,
                'amount' => (int)$order['subtotal'], 'reference_no' => $order['midtrans_order_id'], 'gateway_txn_id' => $order['midtrans_transaction_id'],
                'received_at' => $paidAt, 'status' => 'PAID']);
            $lineId = (int)$this->db->insert_id();
            if ($lineId <= 0) throw new RuntimeException('Detail pembayaran POS gagal disimpan.');
            $this->db->where('id', (int)$order['account_mutation_id'])->where('ref_module', 'ROASTERY')->where('ref_table', 'shop_roastery_order')->where('ref_id', $orderId)
                ->update('fin_account_mutation_log', ['ref_module' => 'POS', 'ref_table' => 'pos_payment_line', 'ref_id' => $lineId, 'ref_no' => $paymentNo]);
            if ($this->db->affected_rows() !== 1) throw new RuntimeException('Mutasi pembayaran tidak cocok dengan pesanan.');
            $this->db->where('id', $posId)->update('pos_order', ['status' => 'PAID', 'paid_at' => $paidAt, 'paid_total' => (int)$order['subtotal']]);
            $this->load->library('PosAvailabilityRebuildService');
            $rebuilt = $this->posavailabilityrebuildservice->rebuild_products((int)$order['outlet_id'], array_values($ids), ['trigger_context' => 'ROASTERY_ORDER', 'event_source' => 'ROASTERY_ORDER', 'event_table' => 'pos_order', 'event_id' => $posId, 'actor_employee_id' => $actor]);
            if (empty($rebuilt['ok'])) throw new RuntimeException('Perhitungan stok produk belum selesai.');
            $this->db->where('id', $orderId)->update('shop_roastery_order', ['pos_order_id' => $posId, 'pos_payment_line_id' => $lineId, 'stock_posted_at' => date('Y-m-d H:i:s')]);
            if ($this->db->trans_status() === false) throw new RuntimeException('Pencatatan pesanan gagal.');
            $this->db->trans_commit(); $transaction = false;
            return ['ok' => true, 'pos_order_id' => $posId];
        } catch (Throwable $e) {
            if ($transaction) $this->db->trans_rollback();
            log_message('error', '[ROASTERY] Stock posting failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        } finally {
            $this->db->db_debug = $oldDebug;
            if ($stockLockHeld) $this->db->query('SELECT RELEASE_LOCK(?)', ['roastery_checkout_stock']);
            $this->db->query('SELECT RELEASE_LOCK(?)', [$orderLock]);
        }
    }
}
