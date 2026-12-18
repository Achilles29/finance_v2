<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once __DIR__ . '/Module_notification.php';

/** Pure inbound grammar. No network, database, shell or mutation commands. */
class Telegram_command
{
    public static function parse(string $text, string $username): ?array
    {
        $text = trim($text);
        if ($text === '' || strlen($text) > 500) return null;
        if (preg_match('/^[!\/.#]*([a-z_]+)@([a-z0-9_]+)(.*)$/iD', $text, $m)) {
            if ($username === '' || strcasecmp($m[2], $username) !== 0) return null;
            $text = $m[1] . $m[3];
        } elseif (strpos($text, '@') !== false) return null;
        $command = strtolower(trim(preg_replace('/\s+/', ' ', preg_replace('/^[!\/.#]+/', '', $text))));
        $command = preg_replace('/^(stok_kritis|stok_minus|stok_mismatch|produk_kosong|top_produk|jadwal_shift|hpp_naik|pos_pending|queue_pos)\b/', str_replace('_', ' ', strtok($command, ' ')), $command);
        if (in_array($command, ['menu','start','help','bantuan','laporan'], true)) return ['command'=>'menu','text'=>'menu'];
        if (preg_match('/^(?:input\s+)?mutasi\s+(in|out|transfer)\b/', $command)) return ['command'=>'blocked','text'=>$command];
        if (preg_match('/^(omzet|belanja|purchase|pengajuan|po|sr|adjustment|penyesuaian|keuangan|saldo|rekening|kas|mutasi|hutang|estimasi|financial estimation|stok|stock|produk kosong|produk habis|produk out|jadwal shift|shift hari ini|produksi|batch|pos pending|queue pos|pos queue|refund|void|top produk|produk terbanyak|absen bolong|hpp naik|harga naik|kenaikan hpp|kenaikan harga|audit|notif|notifikasi|upsell|penyusutan)\b/', $command)) {
            return ['command'=>'report','text'=>$command];
        }
        return null;
    }

    public static function date(string $command, ?DateTimeImmutable $now = null): string
    {
        $now = ($now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->setTimezone(new DateTimeZone('Asia/Jakarta'));
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $command, $m)) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $m[1], new DateTimeZone('Asia/Jakarta'));
            if ($date && $date->format('Y-m-d') === $m[1]) return $m[1];
            throw new InvalidArgumentException('Tanggal tidak valid. Gunakan YYYY-MM-DD.');
        }
        if (strpos($command, 'kemarin') !== false) $now = $now->modify('-1 day');
        elseif (strpos($command, 'besok') !== false) $now = $now->modify('+1 day');
        return $now->format('Y-m-d');
    }

    public static function menu(): string
    {
        $lines = ["Laporan Namua | Telegram", 'Gunakan / di awal command; di grup boleh tambahkan @nama_bot.',
            '/omzet | /belanja | /po | /sr | /pengajuan | /adjustment',
            '/keuangan | /mutasi | /hutang | /estimasi',
            '/stok fresh milk | /stok component base tea | /stok_kritis',
            '/stok_mismatch | /stok_minus | /produk_kosong | /top_produk',
            '/jadwal_shift | /absen bolong | /pengajuan absen pending',
            '/refund | /void | /pos_pending | /batch gagal | /queue_pos',
            '/hpp_naik | /upsell | /penyusutan | /produksi hari ini',
            '/penyusutan - daftar hari ini, pesan bahan baku dan component terpisah; lot lintas bulan.',
            '/audit - status pengiriman Notification Center untuk chat ini',
            '/notif KODE - snapshot terakhir untuk chat ini (bukan scan baru)',
            'Tanggal: /belanja kemarin atau /omzet 2026-10-31.',
            'Stok live dan status antrean mengikuti kondisi sekarang.',
            'Input mutasi dan perubahan transaksi tidak tersedia.', '', 'Kode notifikasi:'];
        foreach (Module_notification::events('TELEGRAM') as $code=>$title) $lines[] = $code . ' - ' . $title;
        return implode("\n", $lines);
    }
}
