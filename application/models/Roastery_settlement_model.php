<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Roastery_settlement_model extends CI_Model
{
    /** Apply a verified provider status once, including the Finance cash mutation. */
    public function apply(int $orderId, string $status, string $transactionId = ''): bool
    {
        if ($orderId <= 0 || !in_array($status, ['PENDING', 'PAID', 'EXPIRED', 'FAILED'], true)) return false;
        $this->db->trans_begin();
        try {
            $order = $this->db->query('SELECT * FROM shop_roastery_order WHERE id = ? FOR UPDATE', [$orderId])->row_array();
            if (!$order) throw new RuntimeException('Order not found');
            if ($status === 'PAID') {
                $subtotal = (int)$order['subtotal']; $shipping = (int)$order['shipping_fee'];
                if ($subtotal <= 0 || $shipping < 0 || $subtotal + $shipping !== (int)$order['total_amount']) throw new RuntimeException('Payment amount mismatch');
                $saleId = $this->post_part($order, 'account_mutation_id', $subtotal, 'shop_roastery_order', 'Pembayaran produk QRIS Roastery');
                $shippingId = $shipping > 0 ? $this->post_part($order, 'shipping_mutation_id', $shipping, 'shop_roastery_shipping', 'Ongkir QRIS Roastery') : null;
                $update = ['payment_status' => 'PAID', 'account_mutation_id' => $saleId, 'shipping_mutation_id' => $shippingId, 'paid_at' => $order['paid_at'] ?: date('Y-m-d H:i:s')];
                if ($transactionId !== '' && strlen($transactionId) <= 100) $update['midtrans_transaction_id'] = $transactionId;
                $this->db->where('id', $orderId)->update('shop_roastery_order', $update);
            } elseif ($order['payment_status'] !== 'PAID' && !($status === 'PENDING' && in_array($order['payment_status'], ['EXPIRED', 'FAILED'], true))) {
                $update = ['payment_status' => $status];
                if ($transactionId !== '' && strlen($transactionId) <= 100) $update['midtrans_transaction_id'] = $transactionId;
                $this->db->where('id', $orderId)->update('shop_roastery_order', $update);
            }
            if ($this->db->trans_status() === false) throw new RuntimeException('Payment update failed');
            $this->db->trans_commit();
            return true;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            log_message('error', '[ROASTERY] Payment settlement could not be recorded');
            return false;
        }
    }

    private function post_part(array $order, string $idField, int $amount, string $refTable, string $notes): int
    {
        $orderId = (int)$order['id']; $accountId = (int)($order['company_account_id'] ?? 0);
        if ($accountId <= 0 || $amount <= 0) throw new RuntimeException('Account not configured');
        $id = (int)($order[$idField] ?? 0);
        $existing = $id > 0 ? $this->db->get_where('fin_account_mutation_log', ['id' => $id])->row_array()
            : $this->db->where('ref_module', 'ROASTERY')->where('ref_table', $refTable)->where('ref_id', $orderId)->limit(1)->get('fin_account_mutation_log')->row_array();
        if ($id > 0 && !$existing) throw new RuntimeException('Payment mutation missing');
        if ($existing) {
            $sameRoasteryRef = (string)$existing['ref_module'] === 'ROASTERY' && (string)$existing['ref_table'] === $refTable && (int)$existing['ref_id'] === $orderId;
            $samePosRef = $idField === 'account_mutation_id' && !empty($order['pos_payment_line_id']) && (string)$existing['ref_module'] === 'POS'
                && (string)$existing['ref_table'] === 'pos_payment_line' && (int)$existing['ref_id'] === (int)$order['pos_payment_line_id'];
            if ((int)$existing['account_id'] !== $accountId || (float)$existing['amount'] !== (float)$amount || (!$sameRoasteryRef && !$samePosRef)) throw new RuntimeException('Payment mutation mismatch');
            return (int)$existing['id'];
        }
        $account = $this->db->query('SELECT id, current_balance FROM fin_company_account WHERE id = ? AND is_active = 1 FOR UPDATE', [$accountId])->row_array();
        if (!$account) throw new RuntimeException('Account unavailable');
        $before = (float)$account['current_balance']; $after = $before + $amount;
        $this->db->where('id', $accountId)->update('fin_company_account', ['current_balance' => $after]);
        $this->db->insert('fin_account_mutation_log', ['mutation_no' => 'ROA-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(5))),
            'mutation_date' => date('Y-m-d'), 'account_id' => $accountId, 'mutation_type' => 'IN', 'amount' => $amount,
            'balance_before' => $before, 'balance_after' => $after, 'ref_module' => 'ROASTERY', 'ref_table' => $refTable,
            'ref_id' => $orderId, 'ref_no' => $order['order_no'], 'notes' => $notes, 'created_by' => null]);
        $id = (int)$this->db->insert_id();
        if ($id <= 0) throw new RuntimeException('Payment recording failed');
        return $id;
    }
}
