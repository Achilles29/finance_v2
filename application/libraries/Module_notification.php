<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Pure notification policy/formatting. No network or business mutations here. */
class Module_notification
{
    public const EVENTS = [
        'SELF_ORDER' => 'Self order masuk',
        'ONLINE_ORDER' => 'Order online masuk',
        'POS_ORDER_INCOMING' => 'Transaksi POS masuk',
        'GRABFOOD_STOCK_MISMATCH' => 'Selisih stok GrabFood',
        'DIVISION_REQUEST' => 'Pengajuan PO / SR divisi',
        'PROCUREMENT_PENDING' => 'Pengajuan pengadaan tertunda',
        'POS_CASHIER_SESSION_HEALTH' => 'Sesi kasir terlalu lama terbuka',
        'FINANCE_PAYABLE_DUE' => 'Hutang jatuh tempo / terlambat',
        'CASH_RECONCILIATION_ALERT' => 'Selisih rekonsiliasi rekening',
        'ATTENDANCE_MISSING_CHECKIN' => 'Absensi masuk belum tercatat',
        'ATTENDANCE_MISSING_CHECKOUT' => 'Absensi pulang belum tercatat',
        'ATTENDANCE_PENDING_REQUEST' => 'Pengajuan absensi menunggu verifikasi',
        'INVENTORY_MISMATCH' => 'Mismatch saldo stok dan lot',
        'STOCK_DEFICIT_ACTIVE' => 'Defisit stok aktif',
        'STOCKOUT_ACTIVE' => 'Produk POS habis / terbatas',
        'STAGNANT_STOCK' => 'Stok lot mengendap',
        'NEAR_EXPIRY' => 'Stok mendekati kedaluwarsa',
        'STOCK_ADJUSTMENT_POSTED' => 'Adjustment stok diposting',
        'POS_AVAILABILITY_HEALTH' => 'Gangguan antrean / cache ketersediaan POS',
        'POS_STOCK_COMMIT_HEALTH' => 'Kegagalan proses stok POS',
        'INVENTORY_NEGATIVE_STOCK' => 'Saldo stok negatif',
        'INVENTORY_USAGE_SPIKE' => 'Nilai pemakaian / HPP melonjak',
        'INVENTORY_WASTE_SPIKE' => 'Nilai waste bahan / component melonjak',
        'INVENTORY_UNMATCHED_CONSUMPTION' => 'Konsumsi tanpa issue stok yang cocok',
        'INVENTORY_OPNAME_PENDING' => 'Periode opname / rekonsiliasi tertunda',
    ];

    public static function event_help(string $event): string
    {
        return [
            'ATTENDANCE_MISSING_CHECKIN' => 'Mulai setelah jam masuk + toleransi shift; default diingatkan tiap 30 menit sampai jam pulang. Hanya pegawai yang punya jadwal shift aktif.',
            'ATTENDANCE_MISSING_CHECKOUT' => 'Pemeriksaan dimulai pada jam pulang shift; default diingatkan tiap 30 menit sampai absensi tercatat.',
            'ATTENDANCE_PENDING_REQUEST' => 'Ringkasan permintaan koreksi yang belum diputuskan; default setiap 60 menit.',
            'INVENTORY_MISMATCH' => 'Selisih saldo dengan lot FIFO untuk bahan baku dan component; default harian, interval minimal 15 menit.',
            'STOCK_DEFICIT_ACTIVE' => 'Defisit material/component berstatus OPEN dan jumlah tersisa positif; default setiap 60 menit.',
            'STOCKOUT_ACTIVE' => 'Produk aktif POS berstatus OUT/LIMITED dari cache terbaru, dirinci per produk dan outlet; tidak mengirim bila tidak ada.',
            'STAGNANT_STOCK' => 'Lot bersaldo positif dengan umur penerimaan minimal 30 hari; default harian.',
            'NEAR_EXPIRY' => 'Lot bersaldo positif dengan kedaluwarsa dalam 7 hari; default harian.',
            'STOCK_ADJUSTMENT_POSTED' => 'Adjustment bahan baku/component yang diposting hari ini, dengan barang, jumlah, alasan, lokasi, dan pelaku; tidak mengirim bila kosong.',
            'POS_ORDER_INCOMING' => 'Transaksi kasir POS baru (CASHIER), bukan konfirmasi pembayaran/refund; dikirim worker setelah order tersimpan.',
            'GRABFOOD_STOCK_MISMATCH' => 'Item GrabFood yang baru terdeteksi berbeda dengan availability POS; hanya dikirim setelah snapshot dibandingkan.',
            'PROCUREMENT_PENDING' => 'Ringkasan pengajuan PO/SR divisi berstatus SUBMITTED lebih dari 2 jam.',
            'POS_CASHIER_SESSION_HEALTH' => 'Sesi kasir berstatus OPEN lebih dari 16 jam; periksa sesi yang tertinggal sebelum menutupnya.',
            'FINANCE_PAYABLE_DUE' => 'Hutang terbuka yang jatuh tempo dalam 7 hari atau sudah terlambat.',
            'CASH_RECONCILIATION_ALERT' => 'Rekonsiliasi rekening yang masih terbuka lebih dari sehari dan memiliki selisih belum terselesaikan.',
            'POS_AVAILABILITY_HEALTH' => 'Queue availability gagal/terlambat, cache kotor/lama, atau hasil probe stok berbeda; pemeriksaan berkala.',
            'POS_STOCK_COMMIT_HEALTH' => 'Job atau snapshot stock commit POS gagal; pesan merangkum kegagalan aktif/24 jam terakhir.',
            'INVENTORY_NEGATIVE_STOCK' => 'Saldo penutupan bulanan material/component negatif pada periode berjalan.',
            'INVENTORY_USAGE_SPIKE' => 'Nilai OUT bulan berjalan jauh di atas rerata harian 3 bulan sebelumnya (minimum Rp100.000 dan 150%).',
            'INVENTORY_WASTE_SPIKE' => 'Waste, spoilage, atau process loss bulan berjalan jauh di atas rerata harian 3 bulan sebelumnya.',
            'INVENTORY_UNMATCHED_CONSUMPTION' => 'Baris commit POS terbaru memiliki qty terpakai tetapi tidak memiliki referensi issue/ledger.',
            'INVENTORY_OPNAME_PENDING' => 'Periode stok bulan sebelumnya masih OPEN/CLOSING/REOPENED; cek opname dan rekonsiliasi sebelum periode berikutnya.',
        ][$event] ?? '';
    }

    public static function events(string $channel): array
    {
        return self::EVENTS + ($channel === 'WA' ? ['DAILY_SALES' => 'Daily Sales (PDF)'] : []);
    }

    public static function validChannel(string $channel): bool
    {
        return in_array($channel, ['WA', 'TELEGRAM'], true);
    }

    public static function targets($values, string $phones, array $available, string $channel): array
    {
        if (!self::validChannel($channel) || !is_array($values)) {
            throw new InvalidArgumentException('Pilihan tujuan tidak valid.');
        }
        $result = [];
        foreach ($values as $key) {
            if (!is_string($key) || !isset($available[$key])) {
                throw new InvalidArgumentException('Tujuan tidak tersedia. Muat ulang pengaturan dan pilih kembali dari daftar tujuan terdaftar.');
            }
            $result[$key] = $available[$key];
        }
        if ($channel === 'WA') {
            foreach (preg_split('/[\r\n,;]+/', $phones) as $phone) {
                $phone = preg_replace('/[\s()+-]/', '', trim($phone));
                if ($phone === '') continue;
                if (substr($phone, 0, 1) === '0') $phone = '62' . substr($phone, 1);
                if (!preg_match('/\A[1-9][0-9]{7,14}\z/D', $phone)) {
                    throw new InvalidArgumentException('Nomor WhatsApp tidak valid. Contoh: 6281234567890; satu nomor per baris.');
                }
                $result['phone:' . $phone] = ['destination' => $phone, 'label' => $phone];
            }
        } elseif (trim($phones) !== '') {
            throw new InvalidArgumentException('Telegram memakai tujuan yang terdaftar, bukan nomor telepon.');
        }
        if (count($result) > 10) throw new InvalidArgumentException('Maksimal 10 tujuan per modul.');
        ksort($result);
        return $result;
    }

    public static function key(string $channel, string $event, int $id, string $target, string $revision = ''): string
    {
        return hash('sha256', implode('|', [$channel, $event, $id, $target, $revision]));
    }

    public static function clean($text, int $limit = 140): string
    {
        return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', (string)$text)), 0, $limit, 'UTF-8');
    }

    private static function format_quantity($value): string
    {
        $formatted=number_format((float)$value,4,',','.');
        return rtrim(rtrim($formatted,'0'),',');
    }

    public static function message(string $event, array $header, array $lines, string $url): string
    {
        if (!isset(self::EVENTS[$event])) throw new InvalidArgumentException('Jenis notifikasi tidak valid.');
        $division = $event === 'DIVISION_REQUEST';
        $parts = [self::EVENTS[$event],
            'Nomor: ' . self::clean($header[$division ? 'request_no' : 'order_no'] ?? '-'),
            'Waktu: ' . self::clean($header[$division ? 'request_date' : 'ordered_at'] ?? '-'),
            'Status: ' . self::clean($header['status'] ?? '-')];
        if ($division) {
            $parts[] = 'Divisi: ' . self::clean($header['division_name'] ?? '-');
        } else {
            $customer=trim((string)($header['notification_customer_name']??$header['customer_name']??''));
            $parts[] = 'Customer: ' . self::clean($customer!==''?$customer:'Umum',80);
            $parts[] = 'Outlet: ' . self::clean($header['outlet_name'] ?? '-');
            if (!empty($header['table_no'])) $parts[] = 'Meja: ' . self::clean($header['table_no']);
            $parts[] = 'Total order: Rp ' . number_format((float)($header['grand_total'] ?? 0), 0, ',', '.');
            $parts[] = 'Notifikasi order masuk, bukan konfirmasi pembayaran.';
        }
        $tail = "\nBuka rincian (perlu login): " . $url;
        if (strlen($tail) > 1500) $tail = "\nBuka rincian melalui aplikasi (perlu login).";
        $budget = 3900 - strlen($tail) - 100;
        $message = mb_strcut(implode("\n", $parts), 0, min(1800, $budget), 'UTF-8');
        $shown = 0;
        foreach (array_slice($lines, 0, 12) as $line) {
            $item = '- ' . self::clean($line[$division ? 'profile_name' : 'product_name'] ?? 'Item', 80)
                . ' x ' . self::format_quantity($line[$division ? 'qty_buy_requested' : 'qty'] ?? 0)
                . ($division ? ' ' . self::clean($line['profile_buy_uom_code'] ?? '', 15) : '');
            if (!$division && !empty($line['uom_code'])) $item.=' '.self::clean($line['uom_code'],15);
            if (!$division && !empty($line['extras']) && is_array($line['extras'])) {
                $extraParts=[];
                foreach(array_slice($line['extras'],0,5) as $extra){
                    $name=self::clean($extra['name']??'Extra',50);
                    $extraText=$name.' x '.self::format_quantity($extra['qty']??1);
                    if(trim((string)($extra['notes']??''))!=='') $extraText.=' ('.self::clean($extra['notes'],50).')';
                    $extraParts[]=$extraText;
                }
                if($extraParts) $item.=' | Extra: '.implode(', ',$extraParts);
            }
            if (strlen($message) + strlen($item) + 1 > $budget) break;
            $message .= "\n" . $item;
            $shown++;
        }
        if (count($lines) > $shown) $message .= "\n... dan item lainnya. Lihat rincian di aplikasi.";
        return $message . $tail;
    }
}
