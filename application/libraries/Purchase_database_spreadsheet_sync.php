<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Purchase_database_spreadsheet_sync
{
    private const MARKER = 'finance_purchase_database_snapshot';
    private const HEADERS = ['ID Item/Material', 'Barang', 'Divisi Update', 'Divisi Pengguna', 'Vendor Terakhir', 'Harga Beli Terakhir', 'HPP / Satuan Isi', 'Tanggal Update', 'Bisa Dibeli Online', 'Link Online', 'Profil Item/Bahan', 'Harga Terakhir = Isi', 'ID Katalog (internal)'];

    public function sync(array $settings, array $rows): array
    {
        $spreadsheetId = (string)($settings['spreadsheet_id'] ?? '');
        $sheetId = (int)($settings['sheet_id'] ?? -1);
        if (!preg_match('/^[A-Za-z0-9_-]{20,150}$/D', $spreadsheetId) || $sheetId < 0 || ($settings['sheet_title'] ?? '') !== 'DATABASE') {
            throw new RuntimeException('Pengaturan spreadsheet belum valid. Pilih tab DATABASE terlebih dahulu.');
        }
        $lock = @fopen('/var/lib/finance-secrets/runtime/purchase-database-sheet.lock', 'c');
        if (!$lock) throw new RuntimeException('Folder runtime spreadsheet tidak dapat diakses.');
        if (!flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); throw new RuntimeException('Sinkronisasi Database Purchase sedang berjalan.'); }
        try {
            $api = new Product_sheet_client();
            $meta = $api->metadataForSpreadsheet($spreadsheetId);
            $sheet = null;
            foreach ($meta['sheets'] ?? [] as $candidate) {
                if ((int)($candidate['properties']['sheetId'] ?? -1) === $sheetId) $sheet = $candidate;
            }
            if (!$sheet || ($sheet['properties']['title'] ?? '') !== 'DATABASE') throw new RuntimeException('Tab DATABASE tidak ditemukan. Muat ulang pengaturan spreadsheet.');

            $marker = null;
            foreach ($sheet['developerMetadata'] ?? [] as $entry) if (($entry['metadataKey'] ?? '') === self::MARKER) $marker = $entry;
            $range = "'DATABASE'";
            $existing = $api->valuesForSpreadsheet($spreadsheetId, $range)['values'] ?? [];
            if (!$marker && $existing) throw new RuntimeException('Tab DATABASE sudah berisi data yang bukan ekspor modul ini. Amankan/duplikasi isi tab, lalu gunakan tab DATABASE yang kosong agar data lama tidak tertimpa.');
            $previous = $marker ? json_decode((string)($marker['metadataValue'] ?? ''), true) : [];
            if ($marker && (!is_array($previous) || !in_array(($previous['version'] ?? null), [1, 2, 3, 4, 5, 6, 7], true))) throw new RuntimeException('Penanda ekspor Database Purchase tidak valid; isi sheet tidak diubah.');

            usort($rows, static function (array $a, array $b): int {
                $divisionCompare = ((int)($a['division_update_id'] ?? PHP_INT_MAX)) <=> ((int)($b['division_update_id'] ?? PHP_INT_MAX));
                if ($divisionCompare !== 0) return $divisionCompare;
                $vendorA = trim((string)($a['vendor_name'] ?? ''));
                $vendorB = trim((string)($b['vendor_name'] ?? ''));
                $missingVendorA = $vendorA === '' || strcasecmp($vendorA, 'Belum tercatat') === 0;
                $missingVendorB = $vendorB === '' || strcasecmp($vendorB, 'Belum tercatat') === 0;
                if ($missingVendorA !== $missingVendorB) return $missingVendorA <=> $missingVendorB;
                $vendorCompare = strnatcasecmp($vendorA, $vendorB);
                if ($vendorCompare !== 0) return $vendorCompare;
                return strnatcasecmp((string)($a['catalog_name'] ?? ''), (string)($b['catalog_name'] ?? ''));
            });

            $values = [self::HEADERS];
            foreach ($rows as $row) {
                $division = trim((string)($row['division_update'] ?? ''));
                $users = is_array($row['division_users'] ?? null) ? implode("\n", $row['division_users']) : trim((string)($row['division_users'] ?? ''));
                $vendor = trim((string)($row['vendor_name'] ?? ''));
                $date = trim((string)($row['last_purchase_date'] ?? ''));
                $rowValues = [
                    'ID Item/Material' => (int)($row['master_item_id'] ?? $row['item_id'] ?? $row['material_id'] ?? 0),
                    'Barang' => trim((string)($row['catalog_name'] ?? '')),
                    'Divisi Update' => $division !== '' && strtolower($division) !== 'false' && $division !== '-' ? $division : null,
                    'Divisi Pengguna' => $users !== '' && strtolower($users) !== 'false' && $users !== '-' ? $users : null,
                    'Vendor Terakhir' => $vendor !== '' && strtolower($vendor) !== 'false' ? $vendor : 'Belum tercatat',
                    'Harga Beli Terakhir' => $this->numericOrBlank($row['buy_unit_price'] ?? null),
                    'HPP / Satuan Isi' => $this->numericOrBlank($row['hpp_unit_price'] ?? null),
                    'Tanggal Update' => $date !== '' && strtolower($date) !== 'false' && strtotime($date) !== false ? date('Y-m-d', strtotime($date)) : null,
                    'Bisa Dibeli Online' => $this->toBoolean($row['online_eligible'] ?? false),
                    'Link Online' => $this->normalizeOfferLinks($row['offer_links'] ?? null),
                    'Profil Item/Bahan' => trim((string)($row['profile_item_name'] ?? '')) ?: trim((string)($row['catalog_name'] ?? '')),
                    'Harga Terakhir = Isi' => $this->priceForContentLabel($row),
                    'ID Katalog (internal)' => (int)($row['catalog_id'] ?? 0),
                ];
                $values[] = array_map(static fn($header) => $rowValues[$header] ?? null, self::HEADERS);
            }
            if (count($values) > 10002) throw new RuntimeException('Jumlah barang melewati batas aman sinkronisasi.');
            $oldRows = max(count($values), (int)($previous['rows'] ?? 0));
            $cellRows = [];
            foreach ($values as $rowIndex => $valuesRow) {
                $cells = [];
                foreach ($valuesRow as $columnIndex => $value) {
                    if ($value === null || $value === '') {
                        // Send an explicit blank cell object so Sheets preserves every column position.
                        $cells[] = ['userEnteredValue' => ['stringValue' => '']];
                    } elseif (is_bool($value)) {
                        $cells[] = ['userEnteredValue' => ['boolValue' => $value]];
                    } elseif (is_int($value) || is_float($value)) {
                        $cells[] = ['userEnteredValue' => ['numberValue' => $value]];
                    } else {
                        $cells[] = ['userEnteredValue' => ['stringValue' => (string)$value]];
                    }
                }
                $cellRows[] = ['values' => $cells];
            }
            // Version 7 records the last purchase price alongside the quantity received for it.
            $ready = json_encode(['version' => 7, 'state' => 'ready', 'rows' => count($values), 'columns' => count(self::HEADERS), 'updated_at' => date('c')], JSON_THROW_ON_ERROR);
            $requests = [];
            if ($marker) $requests[] = ['updateDeveloperMetadata' => ['dataFilters' => [['developerMetadataLookup' => ['metadataId' => (int)$marker['metadataId']]]], 'developerMetadata' => ['metadataValue' => $ready], 'fields' => 'metadataValue']];
            else $requests[] = ['createDeveloperMetadata' => ['developerMetadata' => ['metadataKey' => self::MARKER, 'metadataValue' => $ready, 'visibility' => 'DOCUMENT', 'location' => ['sheetId' => $sheetId]]]];
            $grid = $sheet['properties']['gridProperties'] ?? [];
            $requests[] = ['updateSheetProperties' => ['properties' => ['sheetId' => $sheetId, 'gridProperties' => ['rowCount' => max($oldRows, (int)($grid['rowCount'] ?? 100)), 'columnCount' => max(count(self::HEADERS), (int)($grid['columnCount'] ?? 9)), 'frozenRowCount' => 1]], 'fields' => 'gridProperties(rowCount,columnCount,frozenRowCount)']];
            foreach (array_chunk($cellRows, 200) as $chunkIndex => $chunk) {
                $start = $chunkIndex * 200;
                $requests[] = ['updateCells' => ['range' => ['sheetId' => $sheetId, 'startRowIndex' => $start, 'endRowIndex' => $start + count($chunk), 'startColumnIndex' => 0, 'endColumnIndex' => count(self::HEADERS)], 'rows' => $chunk, 'fields' => 'userEnteredValue']];
            }
            if ($oldRows > count($values)) $requests[] = ['repeatCell' => ['range' => ['sheetId' => $sheetId, 'startRowIndex' => count($values), 'endRowIndex' => $oldRows, 'startColumnIndex' => 0, 'endColumnIndex' => count(self::HEADERS)], 'cell' => ['userEnteredValue' => null], 'fields' => 'userEnteredValue']];
            $requests[] = ['repeatCell' => ['range' => ['sheetId' => $sheetId, 'startRowIndex' => 0, 'endRowIndex' => 1, 'startColumnIndex' => 0, 'endColumnIndex' => count(self::HEADERS)], 'cell' => ['userEnteredFormat' => ['backgroundColor' => ['red' => .40, 'green' => .08, 'blue' => .16], 'textFormat' => ['bold' => true, 'foregroundColor' => ['red' => 1, 'green' => 1, 'blue' => 1]], 'horizontalAlignment' => 'CENTER', 'verticalAlignment' => 'MIDDLE', 'wrapStrategy' => 'WRAP']], 'fields' => 'userEnteredFormat(backgroundColor,textFormat,horizontalAlignment,verticalAlignment,wrapStrategy)']];
            if (count($values) > 1) $requests[] = ['setDataValidation' => ['range' => ['sheetId' => $sheetId, 'startRowIndex' => 1, 'endRowIndex' => count($values), 'startColumnIndex' => 8, 'endColumnIndex' => 9], 'rule' => ['condition' => ['type' => 'BOOLEAN'], 'showCustomUi' => true, 'strict' => true]]];
            if (count($values) > 1) {
                $requests[] = ['repeatCell' => ['range' => ['sheetId' => $sheetId, 'startRowIndex' => 1, 'endRowIndex' => count($values), 'startColumnIndex' => 8, 'endColumnIndex' => 9], 'cell' => ['userEnteredFormat' => ['horizontalAlignment' => 'CENTER', 'verticalAlignment' => 'MIDDLE']], 'fields' => 'userEnteredFormat(horizontalAlignment,verticalAlignment)']];
                foreach ([[1, 5], [7, 8]] as [$startColumn, $endColumn]) {
                    $requests[] = ['repeatCell' => ['range' => ['sheetId' => $sheetId, 'startRowIndex' => 1, 'endRowIndex' => count($values), 'startColumnIndex' => $startColumn, 'endColumnIndex' => $endColumn], 'cell' => ['userEnteredFormat' => ['numberFormat' => ['type' => 'TEXT', 'pattern' => '@']]], 'fields' => 'userEnteredFormat(numberFormat)']];
                }
                $requests[] = ['repeatCell' => ['range' => ['sheetId' => $sheetId, 'startRowIndex' => 1, 'endRowIndex' => count($values), 'startColumnIndex' => 9, 'endColumnIndex' => 12], 'cell' => ['userEnteredFormat' => ['numberFormat' => ['type' => 'TEXT', 'pattern' => '@'], 'wrapStrategy' => 'WRAP', 'verticalAlignment' => 'TOP']], 'fields' => 'userEnteredFormat(numberFormat,wrapStrategy,verticalAlignment)']];
            }
            $requests[] = ['autoResizeDimensions' => ['dimensions' => ['sheetId' => $sheetId, 'dimension' => 'COLUMNS', 'startIndex' => 0, 'endIndex' => count(self::HEADERS)]]];
            $requests[] = ['updateDimensionProperties' => ['range' => ['sheetId' => $sheetId, 'dimension' => 'COLUMNS', 'startIndex' => 10, 'endIndex' => 12], 'properties' => ['hiddenByUser' => false], 'fields' => 'hiddenByUser']];
            $requests[] = ['updateDimensionProperties' => ['range' => ['sheetId' => $sheetId, 'dimension' => 'COLUMNS', 'startIndex' => 12, 'endIndex' => 13], 'properties' => ['hiddenByUser' => true], 'fields' => 'hiddenByUser']];
            $api->batchForSpreadsheet($spreadsheetId, $requests);
            return ['rows' => count($rows), 'url' => 'https://docs.google.com/spreadsheets/d/' . $spreadsheetId . '/edit#gid=' . $sheetId];
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    public function importSpreadsheetData(array $settings, callable $saveRow): array
    {
        $spreadsheetId = (string)($settings['spreadsheet_id'] ?? '');
        $sheetId = (int)($settings['sheet_id'] ?? -1);
        if (!preg_match('/^[A-Za-z0-9_-]{20,150}$/D', $spreadsheetId) || $sheetId < 0 || ($settings['sheet_title'] ?? '') !== 'DATABASE') {
            throw new RuntimeException('Pengaturan spreadsheet belum valid. Pilih tab DATABASE terlebih dahulu.');
        }
        $lock = @fopen('/var/lib/finance-secrets/runtime/purchase-database-sheet.lock', 'c');
        if (!$lock) throw new RuntimeException('Folder runtime spreadsheet tidak dapat diakses.');
        if (!flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); throw new RuntimeException('Sinkronisasi Database Purchase sedang berjalan.'); }
        try {
            $api = new Product_sheet_client();
            $meta = $api->metadataForSpreadsheet($spreadsheetId);
            $sheet = null;
            foreach ($meta['sheets'] ?? [] as $candidate) {
                if ((int)($candidate['properties']['sheetId'] ?? -1) === $sheetId) $sheet = $candidate;
            }
            if (!$sheet || ($sheet['properties']['title'] ?? '') !== 'DATABASE') throw new RuntimeException('Tab DATABASE tidak ditemukan. Muat ulang pengaturan spreadsheet.');
            $marker = null;
            foreach ($sheet['developerMetadata'] ?? [] as $entry) {
                if (($entry['metadataKey'] ?? '') === self::MARKER) { $marker = $entry; break; }
            }
            if (!$marker) throw new RuntimeException('Tab DATABASE belum pernah diperbarui dari Finance. Jalankan Perbarui Spreadsheet terlebih dahulu.');
            $markerState = json_decode((string)($marker['metadataValue'] ?? ''), true);
            if (!is_array($markerState) || ($markerState['version'] ?? null) !== 7 || (int)($markerState['columns'] ?? 0) !== count(self::HEADERS)) {
                throw new RuntimeException('Format spreadsheet belum diperbarui. Klik Perbarui Spreadsheet dahulu sebelum mengirim perubahan ke Finance.');
            }

            $saved = $api->valuesForSpreadsheet($spreadsheetId, "'DATABASE'!A2:M")['values'] ?? [];
            $imports = [];
            foreach ($saved as $rowNumber => $sheetRow) {
                $catalogId = (int)($sheetRow[12] ?? 0);
                if ($catalogId <= 0) continue;
                $flag = $this->parseCheckbox($sheetRow[8] ?? null);
                $linkCell = trim((string)($sheetRow[9] ?? ''));
                if ($flag === null) throw new RuntimeException('Checkbox online tidak valid pada baris ' . ($rowNumber + 2) . '. Perbarui ulang spreadsheet lalu coba lagi.');
                $imports[] = ['catalog_id' => $catalogId, 'eligible' => $flag, 'offers' => $this->parseOfferLinks($linkCell, $catalogId)];
            }
            $updated = 0;
            foreach ($imports as $import) {
                $saveRow($import['catalog_id'], $import['eligible'], $import['offers']);
                $updated++;
            }
            return ['rows' => $updated, 'url' => 'https://docs.google.com/spreadsheets/d/' . $spreadsheetId . '/edit#gid=' . $sheetId];
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    private function parseCheckbox($value): ?bool
    {
        if (is_bool($value)) return $value;
        $value = strtoupper(trim((string)$value));
        if (in_array($value, ['TRUE','1','YA','YES','Y','ON'], true)) return true;
        if (in_array($value, ['FALSE','0','TIDAK','NO','N','OFF'], true)) return false;
        return null;
    }

    private function toBoolean($value): bool
    {
        if (is_bool($value)) return $value;
        return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'y', 'on'], true);
    }

    private function numericOrBlank($value)
    {
        if ($value === null || $value === false || trim((string)$value) === '' || strtolower(trim((string)$value)) === 'false') return null;
        $number = (float)$value;
        return is_finite($number) ? $number : null;
    }

    private function normalizeOfferLinks($value): ?string
    {
        if (!is_string($value)) return null;
        $value = trim($value);
        return $value === '' || strtolower($value) === 'false' ? null : $value;
    }

    private function priceForContentLabel(array $row): ?string
    {
        $quantity = $this->numericOrBlank($row['content_per_buy'] ?? null);
        $contentUom = trim((string)($row['content_uom'] ?? ''));
        $buyUom = trim((string)($row['buy_uom'] ?? ''));
        $price = $this->numericOrBlank($row['buy_unit_price'] ?? null);
        if ($quantity === null || ($contentUom === '' && $buyUom === '')) return null;
        $quantityLabel = rtrim(rtrim(number_format((float)$quantity, 4, ',', '.'), '0'), ',');
        $contentLabel = trim($quantityLabel . ' ' . $contentUom);
        if ($price === null) return 'Harga belum tercatat · ' . $contentLabel . ($buyUom !== '' ? ' / 1 ' . $buyUom : '');
        return 'Rp ' . number_format((float)$price, 2, ',', '.') . ' = ' . $contentLabel . ($buyUom !== '' ? ' / 1 ' . $buyUom : '');
    }

    private function parseOfferLinks(string $value, int $catalogId): array
    {
        if ($value === '') return [];
        $offers = [];
        foreach (preg_split('/\r\n|\r|\n/', $value) as $index => $line) {
            $parts = array_map('trim', explode('|', $line, 5));
            if (count($parts) !== 5 || $parts[0] === '' || $parts[4] === '') {
                throw new RuntimeException('Format Link Online pada ID katalog ' . $catalogId . ', baris ' . ($index + 1) . ' tidak valid. Gunakan: Nama Toko | Harga | Ongkir | Isi Kemasan | URL.');
            }
            $price = $this->parseDecimal($parts[1]);
            $shipping = $this->parseDecimal($parts[2]);
            $quantity = $this->parseDecimal($parts[3]);
            $url = $parts[4];
            $urlParts = parse_url($url);
            if ($price === null || $price <= 0 || $shipping === null || $shipping < 0 || $quantity === null || $quantity <= 0
                || strlen($parts[0]) > 100 || strlen($url) > 1000 || !is_array($urlParts)
                || !in_array(strtolower((string)($urlParts['scheme'] ?? '')), ['http', 'https'], true)
                || empty($urlParts['host']) || isset($urlParts['user']) || isset($urlParts['pass'])) {
                throw new RuntimeException('Data Link Online pada ID katalog ' . $catalogId . ', baris ' . ($index + 1) . ' tidak valid. Periksa harga, ongkir, isi kemasan, dan URL.');
            }
            $offers[] = ['shop_name' => $parts[0], 'price' => $price, 'shipping_fee' => $shipping, 'package_content_qty' => $quantity, 'product_url' => $url];
        }
        return $offers;
    }

    private function parseDecimal(string $value): ?float
    {
        $value = preg_replace('/[\s\x{00A0}]+/u', '', trim($value));
        if ($value === '' || !preg_match('/^-?[0-9.,]+$/', $value)) return null;
        if (strpos($value, ',') !== false && strpos($value, '.') !== false) {
            $value = strrpos($value, ',') > strrpos($value, '.')
                ? str_replace(',', '.', str_replace('.', '', $value))
                : str_replace(',', '', $value);
        } elseif (strpos($value, ',') !== false) {
            $value = str_replace(',', '.', $value);
        }
        return is_numeric($value) && is_finite((float)$value) ? (float)$value : null;
    }
}
