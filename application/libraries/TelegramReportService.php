<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once __DIR__ . '/Operational_message_reports.php';
require_once __DIR__ . '/Telegram_command.php';

/** Read-only report builder shared by scheduler and queue workers. */
class TelegramReportService
{
    use Operational_message_reports;
    /** @var CI_Controller */
    private $ci;

    public function __construct()
    {
        $this->ci =& get_instance();
    }

    public function __get(string $name)
    {
        return $this->ci->$name;
    }
    public function __isset(string $name): bool
    {
        return isset($this->ci->$name);
    }

    public function command_report(string $command, string $date, string $chatId): string
    {
        if ($command === 'menu') return Telegram_command::menu();
        if ($command === 'invalid_date') return 'Tanggal tidak valid. Contoh: /omzet 2026-10-31.';
        if (preg_match('/^(?:input\s+)?mutasi\s+(in|out|transfer)\b/', $command)) return 'Telegram hanya untuk laporan. Input atau perubahan mutasi tidak diizinkan.';
        $this->ci->load->model('Module_notification_model');
        if (!$this->ci->Module_notification_model->allowed()) return 'Modul notifikasi tidak tersedia pada lisensi ini.';
        if ($command === 'audit') return $this->audit_message($chatId);
        if (preg_match('/^notif(?:ikasi)?\s+([a-z0-9_ -]+)$/', $command, $match)) {
            return $this->notification_snapshot(strtoupper(str_replace([' ', '-'], '_', trim($match[1]))), $chatId);
        }
        $feature = 'SALES_REPORTING';
        if (preg_match('/^(keuangan|saldo|rekening|kas|mutasi|hutang|estimasi|financial)/', $command)) $feature = 'FINANCE_ADVANCED';
        elseif (preg_match('/absen|shift/', $command)) $feature = 'ATTENDANCE';
        elseif (preg_match('/^(belanja|purchase|pengajuan|po|sr|hpp|harga|kenaikan)/', $command)) $feature = 'PROCUREMENT';
        elseif (preg_match('/^(stok|stock|produk kosong|produk habis|produk out|adjustment|penyesuaian|batch|produksi|penyusutan)/', $command)) $feature = 'INVENTORY_WAREHOUSE';
        if (empty($this->ci->feature_gate->decision($feature, ['source'=>'telegram_command'])['allowed'])) return 'Akses modul laporan tidak tersedia.';

        if (strpos($command, 'produksi') === 0) return $this->notification_snapshot('COMPONENT_PRODUCTION_TODAY', $chatId, $date);
        // Form-feed preserves explicit report boundaries in the existing multipart sender and queue text.
        if (preg_match('/^penyusutan(?:\s+(?:hari ini|kemarin|besok|\d{4}-\d{2}-\d{2}))?$/', $command)) {
            return implode("\f",$this->ci->Module_notification_model->shrinkage_daily_messages($date));
        }
        if ($command === 'upsell') {
            if (!$this->ci->Module_notification_model->allowed('UPSELL_PRIORITY')) return 'Laporan upsell tidak tersedia.';
            $this->ci->load->model('Upsell_model');
            return $this->ci->Upsell_model->notification_message() ?: 'Belum ada kandidat upsell saat ini.';
        }
        if (preg_match('/^(hpp naik|harga naik|kenaikan hpp|kenaikan harga)/', $command)) return implode("\n\n", $this->ci->Module_notification_model->purchase_price_alert_messages($date)) ?: 'Tidak ada kenaikan HPP/harga pada tanggal ' . $date . '.';
        $methods = [
            '/^(produk kosong|produk habis|produk out)/'=>'buildWaEmptyProductsReport',
            '/^(jadwal shift|shift hari ini)/'=>'buildWaShiftTodayReport',
            '/^stok kritis/'=>'buildWaCriticalStockReport', '/^(stok|stock) miss?match/'=>'buildWaStockMismatchReport',
            '/^(stok|stock) minus/'=>'buildWaStockMinusReport', '/^pos pending/'=>'buildWaPosPendingReport',
            '/^kas hari ini/'=>'buildWaCashTodayReport', '/^refund/'=>'buildWaRefundTodayReport',
            '/^void/'=>'buildWaVoidTodayReport', '/^(top produk|produk terbanyak)/'=>'buildWaTopProductReport',
            '/^absen bolong/'=>'buildWaMissingAttendanceReport', '/^(pengajuan absen pending|absen pending)/'=>'buildWaPendingAttendanceRequestReport',
            '/^batch gagal/'=>'buildWaBatchFailedReport', '/^(queue pos|pos queue)/'=>'buildWaPosQueueReport',
            '/^(keuangan|saldo|rekening|kas)/'=>'buildWaFinanceSummaryReport', '/^mutasi/'=>'buildWaFinanceMutationReport',
            '/^(hutang|po belum bayar)/'=>'buildWaUnpaidPurchaseReport',
        ];
        foreach ($methods as $pattern=>$method) if (preg_match($pattern, $command)) return $this->report_text($this->$method($date));
        if (preg_match('/^stok(?:\s+(bahan\s*baku|bahan|material|component|komponen))?\s+(.+)$/u', $command, $match)) {
            $scope = strtolower(trim($match[1] ?? ''));
            return $this->buildWaNamedStockReport(trim($match[2]), in_array($scope,['bahan baku','bahan','material'],true)?'MATERIAL':(in_array($scope,['component','komponen'],true)?'COMPONENT':''));
        }
        if (preg_match('/^(estimasi|financial estimation)/', $command)) return $this->report_text($this->buildWaFinancialEstimationReport($command,$date));
        $type = null;
        if (strpos($command, 'omzet') === 0) $type='OMZET_TODAY';
        elseif (preg_match('/^(belanja|purchase)/',$command)) $type='PURCHASE_TODAY';
        elseif (preg_match('/^(adjustment|penyesuaian)/',$command)) $type='ADJUSTMENT_TODAY';
        elseif (preg_match('/^(pengajuan|po|sr)/',$command)) {
            $po=(bool)preg_match('/\bpo\b/',$command);$sr=(bool)preg_match('/\bsr\b/',$command);
            $type=$po&&!$sr?'PO_TODAY':($sr&&!$po?'SR_TODAY':'PO_SR_TODAY');
        }
        return $type ? $this->report_text($this->buildWaDynamicReport($type,$date)) : 'Perintah belum dikenali. Ketik /menu.';
    }

    private function report_text(array $report): string
    {
        return trim((string)($report['title'] ?? '') . "\n\n" . (string)($report['body'] ?? ''));
    }

    private function notification_snapshot(string $event, string $chatId, ?string $date = null): string
    {
        if (!isset(Module_notification::events('TELEGRAM')[$event]) || !$this->ci->Module_notification_model->allowed($event)) return 'Jenis notifikasi tidak tersedia. Ketik /menu.';
        $from = ($date ?: date('Y-m-01')) . ' 00:00:00';
        $until = $date ? date('Y-m-d', strtotime($date . ' +1 day')) . ' 00:00:00' : date('Y-m-d H:i:s');
        $row = $this->ci->db->select('message_text,created_at,status')->from('app_notification_queue')
            ->where('channel','TELEGRAM')->where('destination',$chatId)->where('event_code',$event)
            ->where('created_at >=',$from)->where('created_at <',$until)->where_in('status',['SENT','PENDING'])
            ->not_like('message_text','[UJI NOTIFIKASI]','after')->order_by('id','DESC')->limit(1)->get()->row_array();
        return $row ? 'Snapshot ' . $row['created_at'] . ' WIB [' . $row['status'] . "]\n" . $row['message_text'] : 'Belum ada snapshot ' . $event . ' untuk chat ini pada periode tersebut. Periksa tujuan dan jadwal di Notification Center; ini bukan pernyataan bahwa tidak ada masalah.';
    }

    private function audit_message(string $chatId): string
    {
        $rows = $this->ci->db->select('status,COUNT(*) total',false)->from('app_notification_queue')
            ->where('channel','TELEGRAM')->where('destination',$chatId)->where('created_at >=',date('Y-m-d').' 00:00:00')
            ->group_by('status')->get()->result_array();
        $lines=['Audit pengiriman Telegram hari ini', 'Hanya tujuan chat ini; bukan laporan semua chat.'];
        foreach ($rows as $row) $lines[]=$row['status'].': '.$row['total'];
        if (!$rows) $lines[]='Belum ada notifikasi dalam antrean hari ini.';
        $lines[]='Detail: https://core.namuacoffee.com/notification-center (perlu login).';
        return implode("\n",$lines);
    }

    public function build(string $reportType, string $date): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) !== 1) {
            $date = date('Y-m-d');
        }

        switch (strtoupper(trim($reportType))) {
            case 'MENU':
                return $this->menu_message();
            case 'OMZET_TODAY':
                return $this->report_text($this->buildWaDynamicReport('OMZET_TODAY', $date));
            case 'PURCHASE_TODAY':
                return $this->report_text($this->buildWaDynamicReport('PURCHASE_TODAY', $date));
            default:
                return 'Tipe laporan Telegram tidak dikenali.';
        }
    }

    public function menu_message(): string
    {
        return Telegram_command::menu();
    }

    public static function summarize_omzet_fixture(array $payments, array $refunds, string $date): array
    {
        $grossReceipt = 0.0;
        $transactionCount = 0;
        foreach ($payments as $payment) {
            $receiptDate = (string)(!empty($payment['paid_at']) ? $payment['paid_at'] : ($payment['created_at'] ?? ''));
            if (($payment['payment_status'] ?? '') !== 'PAID'
                || !in_array(($payment['payment_type'] ?? ''), ['FINAL', 'DEPOSIT'], true)
                || substr($receiptDate, 0, 10) !== $date) {
                continue;
            }
            $grossReceipt += (float)($payment['net_amount'] ?? 0);
            $transactionCount++;
        }

        $refundTotal = 0.0;
        foreach ($refunds as $refund) {
            if (($refund['refund_status'] ?? '') === 'POSTED'
                && substr((string)($refund['refunded_at'] ?? ''), 0, 10) === $date) {
                $refundTotal += (float)($refund['refund_amount'] ?? 0);
            }
        }
        return [
            'gross_receipt' => round($grossReceipt, 2),
            'refund' => round($refundTotal, 2),
            'net' => round($grossReceipt - $refundTotal, 2),
            'transaction_count' => $transactionCount,
        ];
    }



}
