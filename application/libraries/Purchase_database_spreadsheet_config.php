<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Purchase_database_spreadsheet_config
{
    private const FILE = '/var/lib/finance-secrets/runtime/purchase-database-spreadsheet.json';

    public static function load(): array
    {
        if (is_file(self::FILE) && is_readable(self::FILE)) {
            $data = json_decode((string)file_get_contents(self::FILE), true);
            if (is_array($data) && preg_match('/^[A-Za-z0-9_-]{20,150}$/D', (string)($data['spreadsheet_id'] ?? ''))
                && is_numeric($data['sheet_id'] ?? null) && (int)$data['sheet_id'] >= 0) return $data;
        }
        $matrix = '/var/lib/finance-secrets/runtime/inventory-matrix-spreadsheet.json';
        $data = is_readable($matrix) ? json_decode((string)file_get_contents($matrix), true) : null;
        $spreadsheetId = is_array($data) ? (string)($data['spreadsheet_id'] ?? '') : '';
        return preg_match('/^[A-Za-z0-9_-]{20,150}$/D', $spreadsheetId)
            ? ['spreadsheet_id' => $spreadsheetId, 'sheet_id' => null, 'sheet_title' => 'DATABASE'] : [];
    }

    public static function save(string $spreadsheetId, int $sheetId, string $sheetTitle): void
    {
        if (!preg_match('/^[A-Za-z0-9_-]{20,150}$/D', $spreadsheetId) || $sheetId < 0 || $sheetTitle !== 'DATABASE') {
            throw new RuntimeException('Pilih tab DATABASE dari spreadsheet yang valid.');
        }
        $dir = dirname(self::FILE);
        if (!is_dir($dir) || !is_writable($dir)) throw new RuntimeException('Folder konfigurasi spreadsheet tidak dapat ditulis.');
        $tmp = tempnam($dir, '.purchase-sheet-');
        if ($tmp === false) throw new RuntimeException('Pengaturan spreadsheet gagal disimpan.');
        try {
            $json = json_encode(['spreadsheet_id' => $spreadsheetId, 'sheet_id' => $sheetId, 'sheet_title' => $sheetTitle], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
            if (file_put_contents($tmp, $json, LOCK_EX) === false || !chmod($tmp, 0600) || !rename($tmp, self::FILE)) {
                throw new RuntimeException('Pengaturan spreadsheet gagal disimpan.');
            }
        } finally { if (is_file($tmp)) @unlink($tmp); }
    }
}
