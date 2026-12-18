<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Shared reports only; transport and authorization stay with each channel. */
trait Operational_message_reports
{
    private function applyEffectiveAccountMutationFilter($builder, string $alias = ''): void
    {
        if (!$this->db->field_exists('reversal_of_mutation_id', 'fin_account_mutation_log')) {
            return;
        }

        $base = $alias !== '' ? rtrim($alias, '.') . '.' : 'fin_account_mutation_log.';
        $builder->where($base . 'reversal_of_mutation_id IS NULL', null, false)
            ->where(
                'NOT EXISTS (SELECT 1 FROM fin_account_mutation_log reversal '
                . 'WHERE reversal.reversal_of_mutation_id = ' . $base . 'id)',
                null,
                false
            );
    }
    private function effectiveAccountMutationSqlFilter(string $alias): string
    {
        if (!$this->db->field_exists('reversal_of_mutation_id', 'fin_account_mutation_log')) {
            return '';
        }

        $prefix = rtrim($alias, '.') . '.';
        return ' AND ' . $prefix . 'reversal_of_mutation_id IS NULL'
            . ' AND NOT EXISTS (SELECT 1 FROM fin_account_mutation_log reversal'
            . ' WHERE reversal.reversal_of_mutation_id = ' . $prefix . 'id)';
    }
    private function buildWaEmptyProductsReport(string $date): array
    {
        if (!$this->db->table_exists('pos_product_availability_cache')) return ['title' => 'Produk kosong', 'body' => 'Data ketersediaan produk belum tersedia.'];
        $hiddenCategories = [];
        if ($this->db->table_exists('sys_app_config')) {
            $settings = $this->db->query("SELECT config_key,config_value FROM sys_app_config WHERE config_group='dashboard' AND config_key LIKE 'prod_live.hidden_cats.%'")->result_array();
            foreach ($settings as $setting) {
                $division = substr((string)$setting['config_key'], strlen('prod_live.hidden_cats.'));
                $hidden = json_decode((string)($setting['config_value'] ?? '[]'), true);
                $hiddenCategories[$division] = is_array($hidden) ? array_map('strval', $hidden) : [];
            }
        }
        $rows = $this->db->query("SELECT p.id product_id,p.product_name,pc.name category_name,pd.name division_name,c.outlet_id,c.availability_status,c.bottleneck_name_snapshot FROM pos_product_availability_cache c JOIN mst_product p ON p.id=c.product_id AND p.is_active=1 JOIN mst_product_category pc ON pc.id=p.product_category_id JOIN mst_product_division pd ON pd.id=pc.product_division_id WHERE pd.name<>'EVENT' AND (c.availability_status='OUT' OR c.is_dirty=1) ORDER BY pd.name,pc.name,p.product_name,c.outlet_id LIMIT 300")->result_array();
        $candidates = [];
        foreach ($rows as $row) {
            if (in_array((string)$row['category_name'], $hiddenCategories[(string)$row['division_name']] ?? [], true)) continue;
            $candidates[(int)$row['outlet_id'] . ':' . (int)$row['product_id']] = $row;
        }
        if (!$candidates) return ['title' => 'Produk kosong ' . $this->waDateLabel($date), 'body' => 'Tidak ada produk aktif berstatus kosong.'];
        $this->load->library('PosAvailabilityRebuildService', null, 'posavailabilityrebuildservice');
        $products = [];
        foreach ($candidates as $row) {
            $live = $this->posavailabilityrebuildservice->resolve_live_availability((int)$row['outlet_id'], (int)$row['product_id'], ['trigger_context' => 'WA_EMPTY_PRODUCTS']);
            if (empty($live['ok']) || strtoupper((string)($live['availability_status'] ?? '')) !== 'OUT') continue;
            $missing = [];
            foreach ((array)($live['lines'] ?? []) as $line) {
                if (strtoupper((string)($line['source_role'] ?? 'MAIN')) !== 'MAIN'
                    || (float)($line['available_qty_live'] ?? 0) + 0.0001 >= (float)($line['required_qty_per_unit'] ?? 0)) continue;
                $name = trim((string)($line['source_name_snapshot'] ?? ''));
                if ($name !== '') $missing[$name] = $name;
            }
            $productId = (int)$row['product_id'];
            if (!isset($products[$productId])) $products[$productId] = ['row' => $row, 'missing' => []];
            foreach ($missing as $name) $products[$productId]['missing'][$name] = $name;
            if (!$missing) {
                $fallback = trim((string)($row['bottleneck_name_snapshot'] ?? '')) ?: 'Periksa bahan/resep';
                $products[$productId]['missing'][$fallback] = $fallback;
            }
        }
        if (!$products) return ['title' => 'Produk kosong ' . $this->waDateLabel($date), 'body' => 'Tidak ada produk aktif yang kosong berdasarkan stok live.'];
        $sections = [];
        foreach ($products as $product) {
            $row = $product['row'];
            $sections[(string)$row['division_name']][] = '- ' . (string)$row['product_name'] . ', bahan yang habis: ' . implode(', ', $product['missing']);
        }
        ksort($sections, SORT_NATURAL | SORT_FLAG_CASE);
        $lines = ['PRODUK KOSONG POS (' . date('d-m-Y', strtotime($date)) . ')'];
        foreach ($sections as $division => $items) $lines[] = "\n" . ucwords(strtolower($division)) . ":\n" . implode("\n", $items);
        return ['title' => 'Produk kosong ' . $this->waDateLabel($date), 'body' => implode("\n", $lines)];
    }
    private function buildWaShiftTodayReport(string $date): array
    {
        foreach (['att_shift_schedule', 'att_shift', 'org_employee'] as $table) {
            if (!$this->db->table_exists($table)) return ['title' => 'Jadwal shift hari ini', 'body' => 'Data jadwal pegawai belum tersedia.'];
        }
        $rows = $this->db->query("SELECT d.division_name,s.shift_name,s.start_time,s.end_time,e.employee_name FROM att_shift_schedule ss JOIN att_shift s ON s.id=ss.shift_id JOIN org_employee e ON e.id=ss.employee_id AND e.is_active=1 LEFT JOIN org_division d ON d.id=e.division_id WHERE ss.schedule_date=? ORDER BY d.division_name,s.start_time,e.employee_name", [$date])->result_array();
        if (!$rows) return ['title' => 'Jadwal shift ' . $this->waDateLabel($date), 'body' => 'Tidak ada jadwal shift pegawai hari ini.'];
        $groups = [];
        foreach ($rows as $row) {
            $division = trim((string)($row['division_name'] ?? '')) ?: 'Tanpa divisi';
            $shift = trim((string)$row['shift_name']) . ' (' . substr((string)$row['start_time'], 0, 5) . '-' . substr((string)$row['end_time'], 0, 5) . ')';
            $groups[$division][$shift][] = (string)$row['employee_name'];
        }
        $lines = ['JADWAL SHIFT HARI INI · ' . $this->waDateLabel($date)];
        foreach ($groups as $division => $shifts) {
            $lines[] = ''; $lines[] = strtoupper($division) . ':';
            foreach ($shifts as $shift => $names) $lines[] = $shift . ' · ' . implode(', ', array_unique($names));
        }
        return ['title' => 'Jadwal shift hari ini', 'body' => implode("\n", $lines)];
    }
    private function buildWaNamedStockReport(string $query, string $scope = ''): string
    {
        $query = trim($query);
        if ($query === '') return 'Tuliskan nama item. Contoh: *stok fresh milk* atau *stok component base tea*.';

        $candidates = [];
        if ($this->db->table_exists('mst_material')) {
            $this->db->select('id, material_name AS name')->from('mst_material');
            if ($this->db->field_exists('is_active', 'mst_material')) $this->db->where('is_active', 1);
            foreach ($this->db->order_by('material_name', 'ASC')->get()->result_array() as $row) {
                $candidates[] = ['id' => (int)$row['id'], 'name' => trim((string)$row['name']), 'type' => 'MATERIAL'];
            }
        }
        if ($this->db->table_exists('mst_component')) {
            $this->db->select('id, component_name AS name')->from('mst_component');
            if ($this->db->field_exists('is_active', 'mst_component')) $this->db->where('is_active', 1);
            foreach ($this->db->order_by('component_name', 'ASC')->get()->result_array() as $row) {
                $candidates[] = ['id' => (int)$row['id'], 'name' => trim((string)$row['name']), 'type' => 'COMPONENT'];
            }
        }

        $queryKey = $this->waStockSearchKey($query);
        $eligible = array_values(array_filter($candidates, static function (array $row) use ($scope): bool {
            return $scope === '' || $row['type'] === $scope;
        }));
        $exact = array_values(array_filter($eligible, fn(array $row): bool => $this->waStockExactKey($row['name']) === $this->waStockExactKey($query)));
        if (!$exact && $scope === '') {
            $crossTypeExact = array_values(array_filter($candidates, fn(array $row): bool => $this->waStockExactKey($row['name']) === $this->waStockExactKey($query)));
            if (count(array_unique(array_column($crossTypeExact, 'type'))) > 1) $exact = $crossTypeExact;
        }

        if (count(array_unique(array_column($exact, 'type'))) > 1) {
            $name = $exact[0]['name'];
            return implode("\n", [
                'Nama *' . $name . '* ada sebagai bahan baku dan component. Pilih salah satu dengan perintah:',
                '- *stok bahan ' . $name . '*',
                '- *stok component ' . $name . '*',
            ]);
        }
        if (count($exact) === 1) return $this->waFormatNamedStock((string)$exact[0]['type'], (int)$exact[0]['id'], (string)$exact[0]['name']);
        if (count($exact) > 1) {
            $lines = ['Nama cocok lebih dari satu. Gunakan nama yang lebih lengkap:'];
            foreach (array_slice($exact, 0, 5) as $row) $lines[] = '- ' . $row['name'] . ' (' . strtolower($row['type']) . ')';
            return implode("\n", $lines);
        }

        $ranked = [];
        foreach ($eligible as $row) {
            $nameKey = $this->waStockSearchKey($row['name']);
            if ($nameKey === '') continue;
            $distance = levenshtein($queryKey, $nameKey);
            $maxDistance = max(2, min(5, (int)ceil(max(strlen($queryKey), strlen($nameKey)) * 0.25)));
            if ($distance <= $maxDistance) $ranked[] = ['row' => $row, 'distance' => $distance];
        }
        usort($ranked, static fn(array $a, array $b): int => ($a['distance'] <=> $b['distance']) ?: strcasecmp($a['row']['name'], $b['row']['name']));
        if (!$ranked) return 'Nama *' . $query . '* tidak ditemukan. Coba cek ejaan atau ketik *menu* untuk contoh perintah stok.';

        $suggestions = [];
        foreach (array_slice($ranked, 0, 3) as $entry) {
            $row = $entry['row'];
            $command = $row['type'] === 'MATERIAL' ? 'stok bahan ' : 'stok component ';
            $suggestions[] = '- *' . $row['name'] . '* → ketik: *' . $command . $row['name'] . '*';
        }
        return 'Nama *' . $query . "* tidak ditemukan. Nama yang mendekati:\n" . implode("\n", $suggestions);
    }
    private function waStockSearchKey(string $value): string
    {
        $value = mb_strtolower(trim(preg_replace('/\s+/', ' ', $value)), 'UTF-8');
        if (function_exists('iconv')) $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
        return preg_replace('/[^a-z0-9]+/', '', strtolower($value));
    }
    private function waStockExactKey(string $value): string
    {
        $value = mb_strtolower(trim(preg_replace('/\s+/', ' ', $value)), 'UTF-8');
        if (function_exists('iconv')) $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
        return strtolower($value);
    }
    private function waFormatNamedStock(string $type, int $id, string $name): string
    {
        $monthKey = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('first day of this month')->format('Y-m-d');
        $lines = ['*STOK ' . ($type === 'MATERIAL' ? 'BAHAN BAKU' : 'COMPONENT') . ' · ' . $name . '*'];

        if ($type === 'MATERIAL') {
            if (!$this->db->table_exists('inv_warehouse_monthly_stock') && !$this->db->table_exists('inv_division_monthly_stock')) {
                return implode("\n", $lines) . "\nData saldo stok bahan baku belum tersedia.";
            }
            $hasPurchaseHistory = $this->db->table_exists('pur_purchase_order_line') && $this->db->table_exists('pur_purchase_order');
            $lastPrice = $hasPurchaseHistory
                ? "(SELECT pl.unit_price FROM pur_purchase_order_line pl JOIN pur_purchase_order ph ON ph.id=pl.purchase_order_id LEFT JOIN mst_item pi ON pi.id=pl.item_id WHERE ph.status NOT IN ('VOID','REJECTED') AND (pl.profile_key=s.profile_key OR (COALESCE(s.profile_key,'')='' AND COALESCE(pl.material_id,pi.material_id) <=> COALESCE(s.material_id,i.material_id) AND pl.item_id <=> s.item_id)) ORDER BY ph.request_date DESC,ph.id DESC,pl.id DESC LIMIT 1)"
                : 'NULL';
            $stockRows = [];
            if ($this->db->table_exists('inv_warehouse_monthly_stock')) {
                $stockRows = array_merge($stockRows, $this->db->query("SELECT 'Gudang' location_name, s.profile_name, s.profile_brand, s.profile_content_per_buy, s.profile_buy_uom_code, s.profile_content_uom_code, s.closing_qty_content, s.closing_qty_buy, s.avg_cost_per_content, {$lastPrice} last_purchase_price FROM inv_warehouse_monthly_stock s LEFT JOIN mst_item i ON i.id=s.item_id WHERE s.month_key=? AND COALESCE(s.material_id,i.material_id)=?", [$monthKey, $id])->result_array());
            }
            if ($this->db->table_exists('inv_division_monthly_stock')) {
                $stockRows = array_merge($stockRows, $this->db->query("SELECT CONCAT(COALESCE(d.name,'Divisi'), ' / ', COALESCE(s.destination_type,'-')) location_name, s.profile_name, s.profile_brand, s.profile_content_per_buy, s.profile_buy_uom_code, s.profile_content_uom_code, s.closing_qty_content, s.closing_qty_buy, s.avg_cost_per_content, {$lastPrice} last_purchase_price FROM inv_division_monthly_stock s LEFT JOIN mst_item i ON i.id=s.item_id LEFT JOIN mst_operational_division d ON d.id=s.division_id WHERE s.month_key=? AND COALESCE(s.material_id,i.material_id)=? AND COALESCE(s.destination_type,'')<>'OTHER'", [$monthKey, $id])->result_array());
            }
            if (!$stockRows) return implode("\n", $lines) . "\nSaldo bulan berjalan: 0 (belum ada profil stok aktif).";
            usort($stockRows, static fn(array $a, array $b): int => strcasecmp((string)$a['location_name'], (string)$b['location_name']));
            foreach ($stockRows as $row) {
                $contentQty = (float)($row['closing_qty_content'] ?? 0);
                $buyQty = $row['closing_qty_buy'] !== null ? (float)$row['closing_qty_buy'] : null;
                $factor = (float)($row['profile_content_per_buy'] ?? 0);
                if ($buyQty === null && $factor > 0) $buyQty = $contentQty / $factor;
                $contentUom = trim((string)($row['profile_content_uom_code'] ?? ''));
                $buyUom = trim((string)($row['profile_buy_uom_code'] ?? 'pack'));
                $profile = trim((string)($row['profile_name'] ?? ''));
                if (trim((string)($row['profile_brand'] ?? '')) !== '') $profile .= ' - ' . trim((string)$row['profile_brand']);
                $stockText = $this->waNumber($contentQty) . ($contentUom !== '' ? ' ' . $contentUom : '');
                if ($buyQty !== null) $stockText .= ' (' . $this->waNumber($buyQty) . ' ' . $buyUom . ')';
                $hpp = (float)($row['avg_cost_per_content'] ?? 0);
                $line = '- ' . trim((string)$row['location_name']) . ($profile !== '' ? ' · ' . $profile : '') . ': ' . $stockText
                    . ' · HPP ' . $this->waMoney2($hpp) . ($contentUom !== '' ? '/' . $contentUom : '');
                if ($row['last_purchase_price'] !== null) $line .= ' · Harga beli terakhir ' . $this->waMoney2((float)$row['last_purchase_price']) . '/' . $buyUom;
                $lines[] = $line;
            }
            return implode("\n", $lines);
        }

        if (!$this->db->table_exists('inv_component_monthly_stock')) return implode("\n", $lines) . "\nData saldo component belum tersedia.";
        $rows = $this->db->query("SELECT COALESCE(d.name,'Divisi') division_name, s.location_type, s.closing_qty, s.avg_cost, u.code uom_code FROM inv_component_monthly_stock s LEFT JOIN mst_operational_division d ON d.id=s.division_id LEFT JOIN mst_uom u ON u.id=s.uom_id WHERE s.month_key=? AND s.component_id=? ORDER BY d.name,s.location_type", [$monthKey, $id])->result_array();
        if (!$rows) return implode("\n", $lines) . "\nSaldo bulan berjalan: 0 (belum ada saldo component).";
        foreach ($rows as $row) {
            $uom = trim((string)($row['uom_code'] ?? ''));
            $lines[] = '- ' . trim((string)$row['division_name']) . ' / ' . trim((string)($row['location_type'] ?? '-'))
                . ': ' . $this->waNumber((float)$row['closing_qty']) . ($uom !== '' ? ' ' . $uom : '')
                . ' · HPP ' . $this->waMoney2((float)$row['avg_cost']) . ($uom !== '' ? '/' . $uom : '');
        }
        return implode("\n", $lines);
    }
    private function buildWaFinanceSummaryReport(string $date): array
    {
        if (!$this->db->table_exists('fin_company_account') || !$this->db->table_exists('fin_account_mutation_log')) {
            return ['title' => 'Keuangan ' . $this->waDateLabel($date), 'body' => 'Tabel rekening/mutasi belum tersedia.'];
        }

        $accounts = $this->db
            ->select('id, account_code, account_name, account_type, current_balance')
            ->from('fin_company_account')
            ->where('is_active', 1)
            ->order_by('account_code', 'ASC')
            ->get()
            ->result_array();

        $summaryQuery = $this->db
            ->select("COALESCE(SUM(CASE WHEN mutation_type = 'IN' THEN amount ELSE 0 END),0) AS total_in", false)
            ->select("COALESCE(SUM(CASE WHEN mutation_type = 'OUT' THEN amount ELSE 0 END),0) AS total_out", false)
            ->select('COUNT(*) AS mutation_count', false)
            ->from('fin_account_mutation_log')
            ->where('mutation_date', $date);
        $this->applyEffectiveAccountMutationFilter($summaryQuery);
        $summary = $summaryQuery
            ->get()
            ->row_array() ?: [];

        $totalBalance = 0.0;
        $lines = [];
        $lines[] = '*Saldo Rekening Aktif*';
        if (!$accounts) {
            $lines[] = 'Belum ada rekening aktif.';
        } else {
            foreach ($accounts as $idx => $row) {
                $balance = (float)($row['current_balance'] ?? 0);
                $totalBalance += $balance;
                $lines[] = ($idx + 1) . '. ' . (string)($row['account_code'] ?? '-') . ' - ' . (string)($row['account_name'] ?? '-') . ' (' . (string)($row['account_type'] ?? '-') . '): ' . $this->waMoney($balance);
            }
        }

        $totalIn = (float)($summary['total_in'] ?? 0);
        $totalOut = (float)($summary['total_out'] ?? 0);
        $lines[] = '';
        $lines[] = '*Rekap Mutasi ' . $this->waDateLabel($date) . '*';
        $lines[] = 'Masuk: ' . $this->waMoney($totalIn);
        $lines[] = 'Keluar: ' . $this->waMoney($totalOut);
        $lines[] = 'Net: ' . $this->waMoney($totalIn - $totalOut);
        $lines[] = 'Jumlah mutasi: ' . number_format((int)($summary['mutation_count'] ?? 0), 0, ',', '.');
        $lines[] = '';
        $lines[] = '*Total Saldo*: ' . $this->waMoney($totalBalance);

        return ['title' => 'Keuangan ' . $this->waDateLabel($date), 'body' => implode("\n", $lines)];
    }
    private function buildWaUnpaidPurchaseReport(): array
    {
        if (!$this->db->table_exists('pur_purchase_order')) {
            return ['title' => 'PO Belum PAID', 'body' => 'Tabel purchase order belum tersedia.'];
        }

        $summaryRows = $this->db
            ->select('po.status, COUNT(*) AS po_count, COALESCE(SUM(po.grand_total),0) AS total', false)
            ->from('pur_purchase_order po')
            ->where_not_in('po.status', ['DRAFT', 'REJECTED', 'VOID', 'PAID'])
            ->group_by('po.status')
            ->order_by('po.status', 'ASC')
            ->get()
            ->result_array();

        $rows = $this->db
            ->select('po.po_no, po.request_date, po.status, po.grand_total, pt.type_name AS purchase_type_name, v.vendor_name')
            ->from('pur_purchase_order po')
            ->join('mst_purchase_type pt', 'pt.id = po.purchase_type_id', 'left')
            ->join('mst_vendor v', 'v.id = po.vendor_id', 'left')
            ->where_not_in('po.status', ['DRAFT', 'REJECTED', 'VOID', 'PAID'])
            ->order_by('po.request_date', 'ASC')
            ->order_by('po.id', 'ASC')
            ->limit(20)
            ->get()
            ->result_array();

        $grandTotal = 0.0;
        $grandCount = 0;
        $lines = [];
        $lines[] = '*Rekap Status*';
        if (!$summaryRows) {
            $lines[] = 'Tidak ada PO belum PAID.';
        } else {
            foreach ($summaryRows as $row) {
                $count = (int)($row['po_count'] ?? 0);
                $total = (float)($row['total'] ?? 0);
                $grandCount += $count;
                $grandTotal += $total;
                $lines[] = '- ' . (string)($row['status'] ?? '-') . ': ' . number_format($count, 0, ',', '.') . ' PO · ' . $this->waMoney($total);
            }
        }
        $lines[] = '';
        $lines[] = '*Total belum PAID*: ' . number_format($grandCount, 0, ',', '.') . ' PO · ' . $this->waMoney($grandTotal);
        $lines[] = '';
        if ($rows) {
            $lines[] = '*Detail tertua*';
            foreach ($rows as $idx => $row) {
                $lines[] = ($idx + 1) . '. ' . (string)($row['po_no'] ?? '-') . ' · ' . $this->waDateLabel((string)($row['request_date'] ?? date('Y-m-d'))) . ' · ' . (string)($row['status'] ?? '-') . ' · ' . trim((string)($row['purchase_type_name'] ?? '-')) . ' · ' . trim((string)($row['vendor_name'] ?? '-')) . ' · ' . $this->waMoney((float)($row['grand_total'] ?? 0));
            }
            if ($grandCount > 20) {
                $lines[] = '...dan ' . number_format($grandCount - 20, 0, ',', '.') . ' PO lain.';
            }
        }

        return ['title' => 'PO Belum PAID', 'body' => implode("\n", $lines)];
    }
    private function buildWaFinanceMutationReport(string $date): array
    {
        if (!$this->db->table_exists('fin_company_account') || !$this->db->table_exists('fin_account_mutation_log')) {
            return ['title' => 'Mutasi Rekening ' . $this->waDateLabel($date), 'body' => 'Tabel rekening/mutasi belum tersedia.'];
        }

        $summaryQuery = $this->db
            ->select("COALESCE(SUM(CASE WHEN l.mutation_type = 'IN' THEN l.amount ELSE 0 END),0) AS total_in", false)
            ->select("COALESCE(SUM(CASE WHEN l.mutation_type = 'OUT' THEN l.amount ELSE 0 END),0) AS total_out", false)
            ->select('COUNT(*) AS mutation_count', false)
            ->from('fin_account_mutation_log l')
            ->where('l.mutation_date', $date);
        $this->applyEffectiveAccountMutationFilter($summaryQuery, 'l');
        $summary = $summaryQuery
            ->get()
            ->row_array() ?: [];

        $rowsQuery = $this->db
            ->select('l.*, a.account_code, a.account_name')
            ->from('fin_account_mutation_log l')
            ->join('fin_company_account a', 'a.id = l.account_id', 'left')
            ->where('l.mutation_date', $date)
            ->order_by('l.created_at', 'DESC')
            ->order_by('l.id', 'DESC');
        $this->applyEffectiveAccountMutationFilter($rowsQuery, 'l');
        $rows = $rowsQuery
            ->limit(15)
            ->get()
            ->result_array();

        $totalIn = (float)($summary['total_in'] ?? 0);
        $totalOut = (float)($summary['total_out'] ?? 0);
        $lines = [];
        $lines[] = 'Masuk: ' . $this->waMoney($totalIn);
        $lines[] = 'Keluar: ' . $this->waMoney($totalOut);
        $lines[] = 'Net: ' . $this->waMoney($totalIn - $totalOut);
        $lines[] = 'Jumlah: ' . number_format((int)($summary['mutation_count'] ?? 0), 0, ',', '.') . ' mutasi';
        $lines[] = '';
        if (!$rows) {
            $lines[] = 'Belum ada mutasi pada tanggal ini.';
        } else {
            $lines[] = '*Detail terakhir*';
            foreach ($rows as $idx => $row) {
                $note = trim((string)($row['notes'] ?? ''));
                $ref = trim((string)($row['ref_no'] ?? ''));
                $tail = [];
                if ($ref !== '') {
                    $tail[] = 'Ref: ' . $ref;
                }
                if ($note !== '') {
                    $tail[] = $note;
                }
                $lines[] = ($idx + 1) . '. ' . (string)($row['account_code'] ?? '-') . ' ' . (string)($row['account_name'] ?? '-') . ' · ' . (string)($row['mutation_type'] ?? '-') . ' ' . $this->waMoney((float)($row['amount'] ?? 0)) . ' · Saldo ' . $this->waMoney((float)($row['balance_after'] ?? 0)) . (count($tail) ? ' · ' . implode(' · ', $tail) : '');
            }
            if ((int)($summary['mutation_count'] ?? 0) > 15) {
                $lines[] = '...dan ' . number_format(((int)$summary['mutation_count']) - 15, 0, ',', '.') . ' mutasi lain.';
            }
        }

        return ['title' => 'Mutasi Rekening ' . $this->waDateLabel($date), 'body' => implode("\n", $lines)];
    }
    private function buildWaFinancialEstimationReport(string $command, string $date): array
    {
        if (!file_exists(APPPATH . 'models/Finance_report_model.php')) {
            return ['title' => 'Estimasi Keuangan', 'body' => 'Model estimasi keuangan belum tersedia.'];
        }

        [$year, $month] = $this->waResolveMonthYearFromCommand($command, $date);
        $this->load->model('Finance_report_model');
        $report = $this->Finance_report_model->financial_estimation_report($year, $month);
        $overview = (array)($report['overview'] ?? []);
        $rows = (array)($report['rows'] ?? []);
        $label = (string)($report['month_label'] ?? date('F Y', strtotime(sprintf('%04d-%02d-01', $year, $month))));

        $lines = [];
        $lines[] = '*Ringkasan*';
        $lines[] = 'Total Penjualan: ' . $this->waMoney2((float)($overview['total_sales'] ?? 0));
        $lines[] = 'Refund: ' . $this->waMoney2((float)($overview['total_refund'] ?? 0));
        $lines[] = 'Pengeluaran: ' . $this->waMoney2((float)($overview['total_expense'] ?? 0));
        $lines[] = 'Pendapatan Kotor: ' . $this->waMoney2((float)($overview['total_gross_profit'] ?? 0));
        $lines[] = 'Estimasi Gaji: ' . $this->waMoney2((float)($overview['total_salary'] ?? 0));
        $lines[] = '*Estimasi Profit Bersih*: ' . $this->waMoney2((float)($overview['total_final_profit'] ?? 0));
        $lines[] = 'Data absen: ' . number_format((int)($overview['attendance_days_with_data'] ?? 0), 0, ',', '.') . '/' . number_format((int)($overview['days_in_month'] ?? 0), 0, ',', '.') . ' hari';

        $activeRows = [];
        foreach ($rows as $row) {
            $hasValue = abs((float)($row['sales_total'] ?? 0)) > 0.001
                || abs((float)($row['refund_total'] ?? 0)) > 0.001
                || abs((float)($row['expense_total'] ?? 0)) > 0.001
                || abs((float)($row['salary_total'] ?? 0)) > 0.001;
            if ($hasValue) {
                $activeRows[] = $row;
            }
        }

        $lines[] = '';
        $lines[] = '*Rincian Harian*';
        if (!$activeRows) {
            $lines[] = 'Belum ada aktivitas keuangan pada periode ini.';
        } else {
            foreach ($activeRows as $idx => $row) {
                $parts = [];
                $parts[] = 'Jual ' . $this->waMoney2((float)($row['sales_total'] ?? 0));
                if (abs((float)($row['refund_total'] ?? 0)) > 0.001) {
                    $parts[] = 'Refund ' . $this->waMoney2((float)($row['refund_total'] ?? 0));
                }
                $parts[] = 'Keluar ' . $this->waMoney2((float)($row['expense_total'] ?? 0));
                $parts[] = 'Gaji ' . $this->waMoney2((float)($row['salary_total'] ?? 0));
                $parts[] = 'Final ' . $this->waMoney2((float)($row['final_profit'] ?? 0));
                $lines[] = ($idx + 1) . '. ' . $this->waDateLabel((string)($row['date'] ?? '')) . ' · ' . implode(' · ', $parts);
            }
        }

        $lines[] = '';
        $lines[] = '*Total Periode*';
        $lines[] = 'Jumlah hari beraktivitas: ' . number_format(count($activeRows), 0, ',', '.') . ' hari';
        $lines[] = 'Penjualan: ' . $this->waMoney2((float)($overview['total_sales'] ?? 0));
        $lines[] = 'Refund: ' . $this->waMoney2((float)($overview['total_refund'] ?? 0));
        $lines[] = 'Penjualan Bersih: ' . $this->waMoney2((float)($overview['total_sales'] ?? 0) - (float)($overview['total_refund'] ?? 0));
        $lines[] = 'Pengeluaran: ' . $this->waMoney2((float)($overview['total_expense'] ?? 0));
        $lines[] = 'Estimasi Gaji: ' . $this->waMoney2((float)($overview['total_salary'] ?? 0));
        $lines[] = 'Estimasi Profit Bersih: ' . $this->waMoney2((float)($overview['total_final_profit'] ?? 0));

        return ['title' => 'Estimasi Keuangan ' . $label, 'body' => implode("\n", $lines)];
    }
    private function buildWaCriticalStockReport(string $date): array
    {
        $month = date('Y-m-01', strtotime($date));
        $lines = [];

        if ($this->db->table_exists('inv_division_monthly_stock')) {
            $rows = $this->db->query("
                SELECT COALESCE(m.material_name, i.item_name, s.profile_name, '-') AS name,
                       COALESCE(d.code, CONCAT('DIV-', s.division_id)) AS division_code,
                       s.destination_type,
                       s.closing_qty_content AS qty,
                       s.profile_content_uom_code AS uom
                FROM inv_division_monthly_stock s
                LEFT JOIN mst_operational_division d ON d.id = s.division_id
                LEFT JOIN mst_item i ON i.id = s.item_id
                LEFT JOIN mst_material m ON m.id = COALESCE(s.material_id, i.material_id)
                WHERE s.month_key = ?
                  AND COALESCE(s.destination_type, '') <> 'OTHER'
                  AND COALESCE(s.closing_qty_content, 0) <= 0
                ORDER BY s.closing_qty_content ASC, name ASC
                LIMIT 8
            ", [$month])->result_array();
            $lines[] = '*Bahan baku divisi <= 0*';
            $lines = array_merge($lines, $this->waFormatStockRows($rows));
            $lines[] = '';
        }

        if ($this->db->table_exists('inv_warehouse_monthly_stock')) {
            $rows = $this->db->query("
                SELECT COALESCE(m.material_name, i.item_name, s.profile_name, '-') AS name,
                       'GUDANG' AS division_code,
                       '' AS destination_type,
                       s.closing_qty_content AS qty,
                       s.profile_content_uom_code AS uom
                FROM inv_warehouse_monthly_stock s
                LEFT JOIN mst_item i ON i.id = s.item_id
                LEFT JOIN mst_material m ON m.id = COALESCE(s.material_id, i.material_id)
                WHERE s.month_key = ?
                  AND COALESCE(s.closing_qty_content, 0) <= 0
                ORDER BY s.closing_qty_content ASC, name ASC
                LIMIT 8
            ", [$month])->result_array();
            $lines[] = '*Gudang <= 0*';
            $lines = array_merge($lines, $this->waFormatStockRows($rows));
            $lines[] = '';
        }

        if ($this->db->table_exists('inv_component_monthly_stock')) {
            $rows = $this->db->query("
                SELECT c.component_name AS name,
                       COALESCE(d.code, CONCAT('DIV-', s.division_id)) AS division_code,
                       s.location_type AS destination_type,
                       s.closing_qty AS qty,
                       u.code AS uom,
                       COALESCE(c.min_stock, 0) AS min_stock
                FROM inv_component_monthly_stock s
                JOIN mst_component c ON c.id = s.component_id
                LEFT JOIN mst_operational_division d ON d.id = s.division_id
                LEFT JOIN mst_uom u ON u.id = s.uom_id
                WHERE s.month_key = ?
                  AND c.is_active = 1
                  AND COALESCE(s.closing_qty, 0) <= COALESCE(c.min_stock, 0)
                ORDER BY s.closing_qty ASC, c.component_name ASC
                LIMIT 10
            ", [$month])->result_array();
            $lines[] = '*Base/Prepare <= min stock*';
            if (!$rows) {
                $lines[] = 'Tidak ada stok kritis.';
            } else {
                foreach ($rows as $idx => $row) {
                    $lines[] = ($idx + 1) . '. ' . (string)$row['name'] . ' · ' . (string)$row['division_code'] . '/' . (string)$row['destination_type'] . ' · stok ' . $this->waNumber((float)$row['qty']) . ' ' . (string)$row['uom'] . ' · min ' . $this->waNumber((float)$row['min_stock']);
                }
            }
        }

        return ['title' => 'Stok Kritis ' . date('F Y', strtotime($month)), 'body' => trim(implode("\n", $lines))];
    }
    private function buildWaPosPendingReport(string $date): array
    {
        if (!$this->db->table_exists('pos_order')) {
            return ['title' => 'POS Pending ' . $this->waDateLabel($date), 'body' => 'Tabel POS belum tersedia.'];
        }

        $summary = $this->db->query("
            SELECT status, stock_commit_status, COUNT(*) AS total, COALESCE(SUM(grand_total),0) AS amount
            FROM pos_order
            WHERE DATE(COALESCE(ordered_at, created_at)) = ?
              AND status NOT IN ('PAID','VOID','REFUND_FULL')
            GROUP BY status, stock_commit_status
            ORDER BY total DESC
        ", [$date])->result_array();
        $rows = $this->db->query("
            SELECT order_no, customer_name, service_type, status, stock_commit_status, grand_total, ordered_at
            FROM pos_order
            WHERE DATE(COALESCE(ordered_at, created_at)) = ?
              AND status NOT IN ('PAID','VOID','REFUND_FULL')
            ORDER BY ordered_at ASC, id ASC
            LIMIT 15
        ", [$date])->result_array();

        $lines = ['*Rekap*'];
        if (!$summary) {
            $lines[] = 'Tidak ada order POS pending.';
        } else {
            foreach ($summary as $row) {
                $lines[] = '- ' . (string)$row['status'] . ' / stok ' . (string)$row['stock_commit_status'] . ': ' . number_format((int)$row['total'], 0, ',', '.') . ' order · ' . $this->waMoney((float)$row['amount']);
            }
        }
        $lines[] = '';
        $lines[] = '*Detail*';
        $lines = array_merge($lines, $this->waFormatPosOrderRows($rows));
        return ['title' => 'POS Pending ' . $this->waDateLabel($date), 'body' => implode("\n", $lines)];
    }
    private function buildWaCashTodayReport(string $date): array
    {
        if (!$this->db->table_exists('fin_account_mutation_log')) {
            return ['title' => 'Kas Hari Ini ' . $this->waDateLabel($date), 'body' => 'Tabel mutasi rekening belum tersedia.'];
        }
        $effectiveMutationFilter = $this->effectiveAccountMutationSqlFilter('l');
        $rows = $this->db->query("
            SELECT a.account_code, a.account_name,
                   COALESCE(SUM(CASE WHEN l.mutation_type = 'IN' THEN l.amount ELSE 0 END),0) AS total_in,
                   COALESCE(SUM(CASE WHEN l.mutation_type = 'OUT' THEN l.amount ELSE 0 END),0) AS total_out,
                   COUNT(l.id) AS mutation_count
            FROM fin_company_account a
            LEFT JOIN fin_account_mutation_log l ON l.account_id = a.id AND l.mutation_date = ?
                $effectiveMutationFilter
            WHERE a.is_active = 1
            GROUP BY a.id
            HAVING mutation_count > 0 OR total_in <> 0 OR total_out <> 0
            ORDER BY a.account_code ASC
        ", [$date])->result_array();
        $totalIn = 0.0;
        $totalOut = 0.0;
        $lines = [];
        if (!$rows) {
            $lines[] = 'Belum ada mutasi kas/rekening pada tanggal ini.';
        } else {
            foreach ($rows as $idx => $row) {
                $in = (float)$row['total_in'];
                $out = (float)$row['total_out'];
                $totalIn += $in;
                $totalOut += $out;
                $lines[] = ($idx + 1) . '. ' . (string)$row['account_name'] . ' · Masuk ' . $this->waMoney($in) . ' · Keluar ' . $this->waMoney($out) . ' · Net ' . $this->waMoney($in - $out);
            }
            $lines[] = '';
            $lines[] = '*Total Masuk*: ' . $this->waMoney($totalIn);
            $lines[] = '*Total Keluar*: ' . $this->waMoney($totalOut);
            $lines[] = '*Net*: ' . $this->waMoney($totalIn - $totalOut);
        }
        return ['title' => 'Kas Hari Ini ' . $this->waDateLabel($date), 'body' => implode("\n", $lines)];
    }
    private function buildWaRefundTodayReport(string $date): array
    {
        if (!$this->db->table_exists('pos_refund')) {
            return ['title' => 'Refund Hari Ini ' . $this->waDateLabel($date), 'body' => 'Tabel refund belum tersedia.'];
        }
        $summary = $this->db->query("
            SELECT COUNT(*) AS total_count, COALESCE(SUM(refund_amount),0) AS total_amount
            FROM pos_refund
            WHERE DATE(COALESCE(refunded_at, created_at)) = ?
              AND refund_status = 'POSTED'
        ", [$date])->row_array() ?: [];
        $rows = $this->db->query("
            SELECT r.refund_no, r.refund_amount, r.reason, r.return_to_stock, o.order_no, o.customer_name, r.refunded_at
            FROM pos_refund r
            LEFT JOIN pos_order o ON o.id = r.order_id
            WHERE DATE(COALESCE(r.refunded_at, r.created_at)) = ?
              AND r.refund_status = 'POSTED'
            ORDER BY r.refunded_at DESC, r.id DESC
            LIMIT 15
        ", [$date])->result_array();
        $lines = [
            'Total refund: ' . number_format((int)($summary['total_count'] ?? 0), 0, ',', '.') . ' transaksi',
            'Nilai refund: ' . $this->waMoney((float)($summary['total_amount'] ?? 0)),
            '',
            '*Detail*'
        ];
        if (!$rows) {
            $lines[] = 'Tidak ada refund hari ini.';
        } else {
            foreach ($rows as $idx => $row) {
                $lines[] = ($idx + 1) . '. ' . (string)($row['order_no'] ?: $row['refund_no']) . ' · ' . trim((string)($row['customer_name'] ?: '-')) . ' · ' . $this->waMoney((float)$row['refund_amount']) . ' · stok ' . ((int)$row['return_to_stock'] ? 'dikembalikan' : 'tidak dikembalikan') . ' · ' . trim((string)($row['reason'] ?: '-'));
            }
        }
        return ['title' => 'Refund Hari Ini ' . $this->waDateLabel($date), 'body' => implode("\n", $lines)];
    }
    private function buildWaVoidTodayReport(string $date): array
    {
        if (!$this->db->table_exists('pos_void')) {
            return ['title' => 'Void Hari Ini ' . $this->waDateLabel($date), 'body' => 'Tabel void belum tersedia.'];
        }
        $summary = $this->db->query("
            SELECT COUNT(*) AS total_count, COALESCE(SUM(amount_void),0) AS total_amount
            FROM pos_void
            WHERE DATE(created_at) = ?
        ", [$date])->row_array() ?: [];
        $rows = $this->db->query("
            SELECT void_no, order_no_snapshot, member_name_snapshot, void_scope, return_to_stock, amount_void, reason, created_at
            FROM pos_void
            WHERE DATE(created_at) = ?
            ORDER BY created_at DESC, id DESC
            LIMIT 15
        ", [$date])->result_array();
        $lines = [
            'Total void: ' . number_format((int)($summary['total_count'] ?? 0), 0, ',', '.') . ' transaksi',
            'Nilai void: ' . $this->waMoney((float)($summary['total_amount'] ?? 0)),
            '',
            '*Detail*'
        ];
        if (!$rows) {
            $lines[] = 'Tidak ada void hari ini.';
        } else {
            foreach ($rows as $idx => $row) {
                $lines[] = ($idx + 1) . '. ' . (string)($row['order_no_snapshot'] ?: $row['void_no']) . ' · ' . trim((string)($row['member_name_snapshot'] ?: '-')) . ' · ' . (string)$row['void_scope'] . ' · ' . $this->waMoney((float)$row['amount_void']) . ' · stok ' . ((int)$row['return_to_stock'] ? 'dikembalikan' : 'tidak dikembalikan') . ' · ' . trim((string)($row['reason'] ?: '-'));
            }
        }
        return ['title' => 'Void Hari Ini ' . $this->waDateLabel($date), 'body' => implode("\n", $lines)];
    }
    private function buildWaTopProductReport(string $date): array
    {
        if (!$this->db->table_exists('pos_order_line')) {
            return ['title' => 'Top Produk ' . $this->waDateLabel($date), 'body' => 'Tabel penjualan produk belum tersedia.'];
        }
        $rows = $this->db->query("
            SELECT p.product_name, COALESCE(pd.name, '-') AS division_name,
                   COALESCE(SUM(l.qty),0) AS qty, COALESCE(SUM(l.net_amount),0) AS net_amount
            FROM pos_order_line l
            JOIN pos_order o ON o.id = l.order_id
            LEFT JOIN mst_product p ON p.id = l.product_id
            LEFT JOIN mst_product_division pd ON pd.id = p.product_division_id
            WHERE DATE(COALESCE(o.paid_at, o.ordered_at, o.created_at)) = ?
              AND o.status IN ('PAID','REFUND_PARTIAL')
              AND COALESCE(l.line_status, '') <> 'VOID'
              AND COALESCE(l.line_type, 'PRODUCT') <> 'BUNDLE_ITEM'
            GROUP BY p.id, p.product_name, pd.name
            ORDER BY qty DESC, net_amount DESC
            LIMIT 20
        ", [$date])->result_array();
        $lines = [];
        if (!$rows) {
            $lines[] = 'Belum ada produk terjual berstatus PAID.';
        } else {
            foreach ($rows as $idx => $row) {
                $lines[] = ($idx + 1) . '. ' . (string)($row['product_name'] ?: '-') . ' · ' . (string)$row['division_name'] . ' · ' . $this->waNumber((float)$row['qty']) . ' porsi · ' . $this->waMoney((float)$row['net_amount']);
            }
        }
        return ['title' => 'Top Produk ' . $this->waDateLabel($date), 'body' => implode("\n", $lines)];
    }
    private function buildWaMissingAttendanceReport(string $date): array
    {
        if (!$this->db->table_exists('att_daily')) {
            return ['title' => 'Absen Bolong', 'body' => 'Tabel absensi harian belum tersedia.'];
        }

        $baseSql = "
            FROM att_daily d
            JOIN org_employee e ON e.id = d.employee_id
            LEFT JOIN att_shift s ON s.id = d.shift_id
            WHERE d.attendance_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
              AND d.attendance_date <= CURDATE()
              AND e.is_active = 1
              AND d.attendance_status NOT IN ('OFF','HOLIDAY','LEAVE','SICK')
              AND (
                (
                  d.checkin_at IS NULL
                  AND (
                    (s.id IS NOT NULL AND STR_TO_DATE(CONCAT(d.attendance_date, ' ', s.start_time), '%Y-%m-%d %H:%i:%s') <= NOW())
                    OR (s.id IS NULL AND d.attendance_date < CURDATE())
                  )
                )
                OR
                (
                  d.checkout_at IS NULL
                  AND (
                    (
                      s.id IS NOT NULL
                      AND DATE_ADD(
                        STR_TO_DATE(CONCAT(d.attendance_date, ' ', s.end_time), '%Y-%m-%d %H:%i:%s'),
                        INTERVAL COALESCE(s.is_overnight, 0) DAY
                      ) <= NOW()
                    )
                    OR (s.id IS NULL AND d.attendance_date < CURDATE())
                  )
                )
              )
        ";

        $countRow = $this->db->query("SELECT COUNT(*) AS total " . $baseSql)->row_array() ?: [];
        $rows = $this->db->query("
            SELECT e.employee_name,
                   d.attendance_date,
                   s.shift_name,
                   s.start_time,
                   s.end_time,
                   s.is_overnight,
                   d.attendance_status,
                   d.checkin_at,
                   d.checkout_at,
                   CASE
                     WHEN d.checkin_at IS NULL
                       AND (
                         (s.id IS NOT NULL AND STR_TO_DATE(CONCAT(d.attendance_date, ' ', s.start_time), '%Y-%m-%d %H:%i:%s') <= NOW())
                         OR (s.id IS NULL AND d.attendance_date < CURDATE())
                       )
                     THEN 1 ELSE 0
                   END AS missing_checkin_due,
                   CASE
                     WHEN d.checkout_at IS NULL
                       AND (
                         (
                           s.id IS NOT NULL
                           AND DATE_ADD(
                             STR_TO_DATE(CONCAT(d.attendance_date, ' ', s.end_time), '%Y-%m-%d %H:%i:%s'),
                             INTERVAL COALESCE(s.is_overnight, 0) DAY
                           ) <= NOW()
                         )
                         OR (s.id IS NULL AND d.attendance_date < CURDATE())
                       )
                     THEN 1 ELSE 0
                   END AS missing_checkout_due
            " . $baseSql . "
            ORDER BY d.attendance_date DESC, e.employee_name ASC
            LIMIT 50
        ")->result_array();
        $lines = [];
        if (!$rows) {
            $lines[] = 'Tidak ada absen masuk/pulang yang sudah melewati jadwal.';
        } else {
            $total = (int)($countRow['total'] ?? count($rows));
            $lines[] = 'Total overdue: ' . number_format($total, 0, ',', '.') . ' baris';
            $lines[] = '';
            foreach ($rows as $idx => $row) {
                $miss = [];
                if ((int)($row['missing_checkin_due'] ?? 0) === 1) {
                    $miss[] = 'check-in';
                }
                if ((int)($row['missing_checkout_due'] ?? 0) === 1) {
                    $miss[] = 'check-out';
                }
                $shiftTime = '';
                if (!empty($row['start_time']) || !empty($row['end_time'])) {
                    $shiftTime = ' (' . substr((string)($row['start_time'] ?? ''), 0, 5) . '-' . substr((string)($row['end_time'] ?? ''), 0, 5) . ')';
                }
                $lines[] = ($idx + 1) . '. ' . $this->waDateLabel((string)$row['attendance_date']) . ' · ' . (string)$row['employee_name'] . ' · ' . trim((string)($row['shift_name'] ?: '-')) . $shiftTime . ' · belum ' . implode(' & ', $miss);
            }
            if ($total > count($rows)) {
                $lines[] = '...dan ' . number_format($total - count($rows), 0, ',', '.') . ' baris lain.';
            }
        }
        return ['title' => 'Absen Bolong Bulan Ini', 'body' => implode("\n", $lines)];
    }
    private function buildWaPendingAttendanceRequestReport(): array
    {
        if (!$this->db->table_exists('att_pending_request')) {
            return ['title' => 'Pengajuan Absen Pending', 'body' => 'Tabel pengajuan absen belum tersedia.'];
        }
        $rows = $this->db->query("
            SELECT r.request_date, r.request_type, r.reason, r.created_at, e.employee_name
            FROM att_pending_request r
            JOIN org_employee e ON e.id = r.employee_id
            WHERE r.status = 'PENDING'
            ORDER BY r.request_date ASC, r.id ASC
            LIMIT 30
        ")->result_array();
        $lines = [];
        if (!$rows) {
            $lines[] = 'Tidak ada pengajuan absen pending.';
        } else {
            foreach ($rows as $idx => $row) {
                $lines[] = ($idx + 1) . '. ' . $this->waDateLabel((string)$row['request_date']) . ' · ' . (string)$row['employee_name'] . ' · ' . (string)$row['request_type'] . ' · ' . trim((string)($row['reason'] ?: '-'));
            }
        }
        return ['title' => 'Pengajuan Absen Pending', 'body' => implode("\n", $lines)];
    }
    private function buildWaStockMismatchReport(string $date): array
    {
        $month = date('Y-m-01', strtotime($date));
        $dateFrom = $month;
        $dateTo = date('Y-m-t', strtotime($month));
        $lines = [];

        $division = $this->db->query("
            SELECT COALESCE(m.material_name, i.item_name, s.profile_name, '-') AS name,
                   COALESCE(d.code, CONCAT('DIV-', s.division_id)) AS division_code,
                   s.destination_type,
                   s.closing_qty_content AS stock_qty,
                   COALESCE(l.lot_qty, 0) AS lot_qty,
                   s.total_value AS stock_value,
                   COALESCE(l.lot_value, 0) AS lot_value
            FROM inv_division_monthly_stock s
            LEFT JOIN (
                SELECT division_id, destination_type, material_id, profile_key,
                       SUM(qty_balance) AS lot_qty,
                       SUM(qty_balance * unit_cost) AS lot_value
                FROM inv_material_fifo_lot
                WHERE location_scope = 'DIVISION'
                  AND status = 'OPEN'
                  AND qty_balance > 0
                  AND receipt_date BETWEEN ? AND ?
                GROUP BY division_id, destination_type, material_id, profile_key
            ) l ON l.division_id = s.division_id
               AND l.destination_type = s.destination_type
               AND l.material_id = s.material_id
               AND l.profile_key = s.profile_key
            LEFT JOIN mst_operational_division d ON d.id = s.division_id
            LEFT JOIN mst_item i ON i.id = s.item_id
            LEFT JOIN mst_material m ON m.id = COALESCE(s.material_id, i.material_id)
            WHERE s.month_key = ?
              AND COALESCE(s.destination_type, '') <> 'OTHER'
              AND COALESCE(s.closing_qty_content, 0) >= 0
              AND (ABS(COALESCE(s.closing_qty_content,0) - COALESCE(l.lot_qty,0)) > 0.01
                   OR ABS(COALESCE(s.total_value,0) - COALESCE(l.lot_value,0)) > 1)
            ORDER BY ABS(COALESCE(s.closing_qty_content,0) - COALESCE(l.lot_qty,0)) DESC
            LIMIT 10
        ", [$dateFrom, $dateTo, $month])->result_array();

        $component = $this->db->query("
            SELECT c.component_name AS name,
                   COALESCE(d.code, CONCAT('DIV-', s.division_id)) AS division_code,
                   s.location_type AS destination_type,
                   s.closing_qty AS stock_qty,
                   COALESCE(l.lot_qty, 0) AS lot_qty,
                   s.total_value AS stock_value,
                   COALESCE(l.lot_value, 0) AS lot_value
            FROM inv_component_monthly_stock s
            JOIN mst_component c ON c.id = s.component_id
            LEFT JOIN (
                SELECT division_id, location_type, component_id,
                       SUM(qty_balance) AS lot_qty,
                       SUM(qty_balance * unit_cost) AS lot_value
                FROM inv_component_lot
                WHERE status = 'OPEN'
                  AND qty_balance > 0
                  AND receipt_date BETWEEN ? AND ?
                GROUP BY division_id, location_type, component_id
            ) l ON l.division_id = s.division_id
               AND l.location_type = s.location_type
               AND l.component_id = s.component_id
            LEFT JOIN mst_operational_division d ON d.id = s.division_id
            WHERE s.month_key = ?
              AND c.is_active = 1
              AND COALESCE(s.closing_qty, 0) >= 0
              AND (ABS(COALESCE(s.closing_qty,0) - COALESCE(l.lot_qty,0)) > 0.01
                   OR ABS(COALESCE(s.total_value,0) - COALESCE(l.lot_value,0)) > 1)
            ORDER BY ABS(COALESCE(s.closing_qty,0) - COALESCE(l.lot_qty,0)) DESC
            LIMIT 10
        ", [$dateFrom, $dateTo, $month])->result_array();

        $lines[] = '*Bahan baku divisi*';
        $lines = array_merge($lines, $this->waFormatMismatchRows($division));
        $lines[] = '';
        $lines[] = '*Component*';
        $lines = array_merge($lines, $this->waFormatMismatchRows($component));
        return ['title' => 'Stock Mismatch ' . date('F Y', strtotime($month)), 'body' => implode("\n", $lines)];
    }
    private function buildWaStockMinusReport(string $date): array
    {
        $month = date('Y-m-01', strtotime($date));
        $queries = [
            'Gudang' => "SELECT COALESCE(m.material_name, i.item_name, s.profile_name, '-') AS name, 'GUDANG' AS division_code, '' AS destination_type, s.closing_qty_content AS qty, s.profile_content_uom_code AS uom FROM inv_warehouse_monthly_stock s LEFT JOIN mst_item i ON i.id=s.item_id LEFT JOIN mst_material m ON m.id=COALESCE(s.material_id,i.material_id) WHERE s.month_key=? AND COALESCE(s.closing_qty_content,0)<0 ORDER BY s.closing_qty_content ASC LIMIT 8",
            'Bahan baku divisi' => "SELECT COALESCE(m.material_name, i.item_name, s.profile_name, '-') AS name, COALESCE(d.code, CONCAT('DIV-',s.division_id)) AS division_code, s.destination_type, s.closing_qty_content AS qty, s.profile_content_uom_code AS uom FROM inv_division_monthly_stock s LEFT JOIN mst_operational_division d ON d.id=s.division_id LEFT JOIN mst_item i ON i.id=s.item_id LEFT JOIN mst_material m ON m.id=COALESCE(s.material_id,i.material_id) WHERE s.month_key=? AND COALESCE(s.destination_type,'')<>'OTHER' AND COALESCE(s.closing_qty_content,0)<0 ORDER BY s.closing_qty_content ASC LIMIT 8",
            'Component' => "SELECT c.component_name AS name, COALESCE(d.code, CONCAT('DIV-',s.division_id)) AS division_code, s.location_type AS destination_type, s.closing_qty AS qty, u.code AS uom FROM inv_component_monthly_stock s JOIN mst_component c ON c.id=s.component_id LEFT JOIN mst_operational_division d ON d.id=s.division_id LEFT JOIN mst_uom u ON u.id=s.uom_id WHERE s.month_key=? AND c.is_active=1 AND COALESCE(s.closing_qty,0)<0 ORDER BY s.closing_qty ASC LIMIT 8",
        ];
        $lines = [];
        foreach ($queries as $label => $sql) {
            $lines[] = '*' . $label . '*';
            $rows = $this->db->query($sql, [$month])->result_array();
            $lines = array_merge($lines, $this->waFormatStockRows($rows));
            $lines[] = '';
        }
        return ['title' => 'Stock Minus ' . date('F Y', strtotime($month)), 'body' => trim(implode("\n", $lines))];
    }
    private function buildWaBatchFailedReport(string $date): array
    {
        if (!$this->db->table_exists('inv_component_batch')) {
            return ['title' => 'Batch Gagal ' . $this->waDateLabel($date), 'body' => 'Tabel batch component belum tersedia.'];
        }
        $rows = $this->db->query("
            SELECT b.batch_no, b.batch_date, b.location_type, b.output_qty, b.status, b.notes, c.component_name
            FROM inv_component_batch b
            LEFT JOIN mst_component c ON c.id = b.component_id
            WHERE (b.batch_date = ? OR DATE(COALESCE(b.updated_at, b.created_at)) = ?)
              AND b.status = 'DRAFT'
            ORDER BY b.updated_at DESC, b.id DESC
            LIMIT 15
        ", [$date, $date])->result_array();
        $lines = ['Tabel batch tidak punya status FAILED. Berikut batch DRAFT hari ini yang belum terposting.'];
        if (!$rows) {
            $lines[] = 'Tidak ada batch draft/gagal posting yang perlu dicek.';
        } else {
            foreach ($rows as $idx => $row) {
                $lines[] = ($idx + 1) . '. ' . (string)$row['batch_no'] . ' · ' . (string)$row['component_name'] . ' · ' . (string)$row['location_type'] . ' · qty ' . $this->waNumber((float)$row['output_qty']) . ' · ' . trim((string)($row['notes'] ?: '-'));
            }
        }
        return ['title' => 'Batch Gagal ' . $this->waDateLabel($date), 'body' => implode("\n", $lines)];
    }
    private function buildWaPosQueueReport(string $date): array
    {
        if (!$this->db->table_exists('pos_stock_commit')) {
            return ['title' => 'Queue POS ' . $this->waDateLabel($date), 'body' => 'Tabel queue POS belum tersedia.'];
        }
        $summary = $this->db->query("
            SELECT commit_status, COUNT(*) AS total
            FROM pos_stock_commit
            WHERE DATE(COALESCE(created_at, updated_at)) = ?
              AND commit_status IN ('QUEUED','PROCESSING','FAILED')
            GROUP BY commit_status
        ", [$date])->result_array();
        $rows = $this->db->query("
            SELECT c.commit_no, c.commit_status, c.notes, c.updated_at, o.order_no, o.customer_name
            FROM pos_stock_commit c
            LEFT JOIN pos_order o ON o.id = c.order_id
            WHERE DATE(COALESCE(c.created_at, c.updated_at)) = ?
              AND c.commit_status IN ('QUEUED','PROCESSING','FAILED')
            ORDER BY FIELD(c.commit_status,'FAILED','PROCESSING','QUEUED'), c.updated_at DESC, c.id DESC
            LIMIT 15
        ", [$date])->result_array();
        $lines = ['*Rekap commit stock POS*'];
        if (!$summary) {
            $lines[] = 'Tidak ada queue POS pending/gagal.';
        } else {
            foreach ($summary as $row) {
                $lines[] = '- ' . (string)$row['commit_status'] . ': ' . number_format((int)$row['total'], 0, ',', '.');
            }
        }
        $lines[] = '';
        $lines[] = '*Detail*';
        if (!$rows) {
            $lines[] = '-';
        } else {
            foreach ($rows as $idx => $row) {
                $lines[] = ($idx + 1) . '. ' . (string)($row['order_no'] ?: $row['commit_no']) . ' · ' . (string)$row['commit_status'] . ' · ' . trim((string)($row['customer_name'] ?: '-')) . ' · ' . trim((string)($row['notes'] ?: '-'));
            }
        }
        return ['title' => 'Queue POS ' . $this->waDateLabel($date), 'body' => implode("\n", $lines)];
    }
    private function waFormatStockRows(array $rows): array
    {
        if (!$rows) {
            return ['Tidak ada data.'];
        }
        $lines = [];
        foreach ($rows as $idx => $row) {
            $location = trim((string)($row['division_code'] ?? '') . ' ' . (string)($row['destination_type'] ?? ''));
            $lines[] = ($idx + 1) . '. ' . (string)($row['name'] ?? '-') . ' · ' . trim($location) . ' · ' . $this->waNumber((float)($row['qty'] ?? 0)) . ' ' . trim((string)($row['uom'] ?? ''));
        }
        return $lines;
    }
    private function waFormatMismatchRows(array $rows): array
    {
        if (!$rows) {
            return ['Tidak ada mismatch non-minus.'];
        }
        $lines = [];
        foreach ($rows as $idx => $row) {
            $qtyDiff = (float)($row['stock_qty'] ?? 0) - (float)($row['lot_qty'] ?? 0);
            $valueDiff = (float)($row['stock_value'] ?? 0) - (float)($row['lot_value'] ?? 0);
            $lines[] = ($idx + 1) . '. ' . (string)($row['name'] ?? '-') . ' · ' . (string)($row['division_code'] ?? '-') . '/' . (string)($row['destination_type'] ?? '-') . ' · stok ' . $this->waNumber((float)($row['stock_qty'] ?? 0)) . ' · lot ' . $this->waNumber((float)($row['lot_qty'] ?? 0)) . ' · selisih ' . $this->waNumber($qtyDiff) . ' · nilai ' . $this->waMoney($valueDiff);
        }
        return $lines;
    }
    private function waFormatPosOrderRows(array $rows): array
    {
        if (!$rows) {
            return ['Tidak ada data.'];
        }
        $lines = [];
        foreach ($rows as $idx => $row) {
            $lines[] = ($idx + 1) . '. ' . (string)($row['order_no'] ?? '-') . ' · ' . trim((string)($row['customer_name'] ?: '-')) . ' · ' . (string)($row['service_type'] ?? '-') . ' · ' . (string)($row['status'] ?? '-') . ' · stok ' . (string)($row['stock_commit_status'] ?? '-') . ' · ' . $this->waMoney((float)($row['grand_total'] ?? 0));
        }
        return $lines;
    }
    private function buildWaDynamicReport(string $type, string $date): array
    {
        switch (strtoupper($type)) {
            case 'OMZET_TODAY':
                return $this->buildWaOmzetReport($date);
            case 'PURCHASE_TODAY':
                return $this->buildWaPurchaseReport($date);
            case 'ADJUSTMENT_TODAY':
                return $this->buildWaAdjustmentReport($date);
            case 'PO_SR_TODAY':
                return $this->buildWaPoSrReport($date);
            case 'PO_TODAY':
                return $this->buildWaPoSrReport($date, 'PO');
            case 'SR_TODAY':
                return $this->buildWaPoSrReport($date, 'SR');
            case 'SHIFT_TODAY':
                return $this->buildWaShiftTodayReport($date);
            default:
                return ['title' => 'Laporan WA', 'body' => 'Tipe laporan belum dikenali.'];
        }
    }
    private function buildWaOmzetReport(string $date): array
    {
        if (!$this->db->table_exists('pos_order')) {
            return ['title' => 'Omzet ' . $this->waDateLabel($date), 'body' => 'Data POS belum tersedia.'];
        }

        $dateStart = $date . ' 00:00:00';
        $dateEnd = $date . ' 23:59:59';
        $summary = $this->db
            ->select('COUNT(*) AS order_count', false)
            ->select("SUM(CASE WHEN status IN ('PAID','REFUND_PARTIAL') THEN 1 ELSE 0 END) AS paid_order_count", false)
            ->select("SUM(CASE WHEN status IN ('PENDING','CONFIRMED','PAID_PARTIAL','IN_KITCHEN','READY','SERVED') THEN 1 ELSE 0 END) AS unpaid_order_count", false)
            ->select("COALESCE(SUM(CASE WHEN status IN ('PAID','REFUND_PARTIAL') THEN grand_total ELSE 0 END),0) AS paid_total", false)
            ->select("COALESCE(SUM(CASE WHEN status IN ('PENDING','CONFIRMED','PAID_PARTIAL','IN_KITCHEN','READY','SERVED') THEN grand_total ELSE 0 END),0) AS unpaid_total", false)
            ->select("COALESCE(SUM(CASE WHEN status NOT IN ('DRAFT','VOID','REFUND_FULL') THEN grand_total ELSE 0 END),0) AS omzet_total", false)
            ->from('pos_order')
            ->where('ordered_at >=', $dateStart)
            ->where('ordered_at <=', $dateEnd)
            ->where_not_in('status', ['DRAFT', 'VOID', 'REFUND_FULL'])
            ->get()
            ->row_array() ?: [];

        $refund = ['payment_count' => 0, 'total' => 0];
        if ($this->db->table_exists('pos_payment')) {
            $refund = $this->db->select('COUNT(*) AS payment_count, COALESCE(SUM(ABS(net_amount)),0) AS total', false)
                ->from('pos_payment')
                ->where('payment_status', 'PAID')
                ->where('payment_type', 'REFUND')
                ->where('paid_at >=', $dateStart)
                ->where('paid_at <=', $dateEnd)
                ->get()
                ->row_array() ?: [];
        }
        $refundTotal = (float)($refund['total'] ?? 0);
        $paidTotal = (float)($summary['paid_total'] ?? 0);

        $lines = [];
        $lines[] = '*Omzet ' . $this->waDateLabel($date) . '*';
        $lines[] = 'Total Bersih: ' . $this->waMoney(max(0, $paidTotal - $refundTotal));
        $lines[] = 'Total Omzet: ' . $this->waMoney((float)($summary['omzet_total'] ?? 0));
        $lines[] = 'Order: ' . number_format((int)($summary['order_count'] ?? 0), 0, ',', '.');
        $lines[] = 'PAID: ' . $this->waMoney($paidTotal) . ' / ' . number_format((int)($summary['paid_order_count'] ?? 0), 0, ',', '.') . ' order';
        $lines[] = 'Belum PAID: ' . $this->waMoney((float)($summary['unpaid_total'] ?? 0)) . ' / ' . number_format((int)($summary['unpaid_order_count'] ?? 0), 0, ',', '.') . ' order';
        $lines[] = 'Refund: ' . $this->waMoney($refundTotal) . ' / ' . number_format((int)($refund['payment_count'] ?? 0), 0, ',', '.') . ' transaksi';

        if ($this->db->table_exists('pos_payment_line') && $this->db->table_exists('pos_payment_method')) {
            $rows = $this->db->select('COALESCE(pm.method_name, "Tanpa metode") AS method_name, COUNT(*) AS line_count, COALESCE(SUM(pl.amount),0) AS total', false)
                ->from('pos_payment_line pl')
                ->join('pos_payment p', 'p.id = pl.payment_id', 'inner')
                ->join('pos_order o', 'o.id = p.order_id', 'inner')
                ->join('pos_payment_method pm', 'pm.id = pl.payment_method_id', 'left')
                ->where('p.payment_status', 'PAID')
                ->where('p.payment_type !=', 'REFUND')
                ->where('pl.status', 'PAID')
                ->where('o.ordered_at >=', $dateStart)
                ->where('o.ordered_at <=', $dateEnd)
                ->group_by('pm.method_name')
                ->order_by('total', 'DESC')
                ->limit(8)
                ->get()
                ->result_array();
            if ($rows) {
                $lines[] = '';
                $lines[] = 'PAID per metode:';
                foreach ($rows as $row) {
                    $lines[] = '- ' . (string)$row['method_name'] . ': ' . $this->waMoney((float)$row['total']);
                }
            }
        }

        return ['title' => 'Omzet hari ini', 'body' => implode("\n", $lines)];
    }
    private function buildWaPurchaseReport(string $date): array
    {
        if (!$this->db->table_exists('pur_purchase_order') || !$this->db->table_exists('pur_purchase_order_line')) {
            return ['title' => 'Belanja ' . $this->waDateLabel($date), 'body' => 'Data purchase order belum tersedia.'];
        }

        $summary = $this->db->select('COUNT(*) AS doc_count, COALESCE(SUM(grand_total),0) AS total', false)
            ->from('pur_purchase_order')
            ->where('request_date', $date)
            ->where('status !=', 'VOID')
            ->get()
            ->row_array() ?: [];

        $lines = [];
        $lines[] = '*Rincian belanja ' . $this->waDateLabel($date) . '*';
        $lines[] = 'PO tercatat: ' . $this->waMoney2((float)($summary['total'] ?? 0)) . ' | PO: ' . number_format((int)($summary['doc_count'] ?? 0), 0, ',', '.');

        $purchaseQuery = $this->db
            ->select('po.po_no, po.status, po.grand_total, po.purchase_type_id')
            ->select('po.id AS purchase_order_id, po.request_date AS purchase_date, po.destination_type, po.destination_division_id')
            ->select('COALESCE(pt.type_name, "Lainnya") AS type_name, COALESCE(pt.sort_order, 999999) AS type_sort', false)
            ->select('COALESCE(a.account_name, a.account_code, "") AS payment_account_name', false)
            ->select('l.id AS purchase_line_id, l.line_no, l.line_kind, l.item_id, l.material_id, COALESCE(l.material_id, i.material_id) AS report_material_id, l.usage_purpose, l.profile_key', false)
            ->select('l.qty_buy, l.content_per_buy, l.qty_content, l.unit_price, l.line_subtotal')
            ->select('COALESCE(l.snapshot_item_name, i.item_name, l.snapshot_material_name, m.material_name, l.snapshot_line_description, "Item") AS line_name', false)
            ->select('COALESCE(l.snapshot_brand_name, l.brand_name, "") AS brand_name', false)
            ->select('COALESCE(l.snapshot_buy_uom_code, bu.code, "") AS buy_uom_code', false)
            ->select('COALESCE(l.snapshot_content_uom_code, cu.code, "") AS content_uom_code', false)
            ->select('COALESCE(m.material_name, l.snapshot_material_name, "") AS stock_material_name', false)
            ->select('COALESCE(mu.code, cu.code, "") AS stock_content_uom_code', false)
            ->from('pur_purchase_order_line l')
            ->join('pur_purchase_order po', 'po.id = l.purchase_order_id', 'inner')
            ->join('mst_purchase_type pt', 'pt.id = po.purchase_type_id', 'left')
            ->join('fin_company_account a', 'a.id = po.payment_account_id', 'left')
            ->join('mst_item i', 'i.id = l.item_id', 'left')
            ->join('mst_material m', 'm.id = COALESCE(l.material_id, i.material_id)', 'left', false)
            ->join('mst_uom bu', 'bu.id = l.buy_uom_id', 'left')
            ->join('mst_uom cu', 'cu.id = l.content_uom_id', 'left')
            ->join('mst_uom mu', 'mu.id = m.content_uom_id', 'left');

        // Stock profiles include price/pack identity. Requiring the same profile
        // hides price changes; compare the latest equivalent item and unit instead.
        $previousProfileMatch = "(
            (l.item_id > 0 AND prev_l.item_id = l.item_id)
            OR (COALESCE(l.item_id,0)=0 AND COALESCE(prev_l.item_id,0)=0 AND (
                (l.material_id > 0 AND prev_l.material_id=l.material_id)
                OR (COALESCE(l.material_id,0)=0 AND COALESCE(prev_l.material_id,0)=0
                    AND COALESCE(l.profile_key,'')<>'' AND prev_l.profile_key=l.profile_key)
            ))
        )
        AND COALESCE(prev_l.material_id,prev_i.material_id) <=> COALESCE(l.material_id,i.material_id)
        AND UPPER(TRIM(COALESCE(NULLIF(prev_l.snapshot_brand_name,''),prev_l.brand_name,'')))
            = UPPER(TRIM(COALESCE(NULLIF(l.snapshot_brand_name,''),l.brand_name,'')))
        AND (CASE WHEN l.line_kind='MATERIAL' OR COALESCE(l.material_id,i.material_id,0)>0
            THEN l.content_uom_id > 0 AND prev_l.content_uom_id=l.content_uom_id
            ELSE l.buy_uom_id > 0 AND prev_l.buy_uom_id=l.buy_uom_id END)";
        $previousOrderMatch = "(prev_po.request_date < po.request_date OR (prev_po.request_date=po.request_date AND (prev_po.id<po.id OR (prev_po.id=po.id AND prev_l.id<l.id))))";
        $previousPriceSql = "(SELECT prev_l.unit_price FROM pur_purchase_order_line prev_l JOIN pur_purchase_order prev_po ON prev_po.id=prev_l.purchase_order_id LEFT JOIN mst_item prev_i ON prev_i.id=prev_l.item_id WHERE prev_po.status NOT IN ('VOID','REJECTED') AND {$previousProfileMatch} AND {$previousOrderMatch} ORDER BY prev_po.request_date DESC,prev_po.id DESC,prev_l.id DESC LIMIT 1)";
        $previousContentSql = "(SELECT prev_l.content_per_buy FROM pur_purchase_order_line prev_l JOIN pur_purchase_order prev_po ON prev_po.id=prev_l.purchase_order_id LEFT JOIN mst_item prev_i ON prev_i.id=prev_l.item_id WHERE prev_po.status NOT IN ('VOID','REJECTED') AND {$previousProfileMatch} AND {$previousOrderMatch} ORDER BY prev_po.request_date DESC,prev_po.id DESC,prev_l.id DESC LIMIT 1)";
        $purchaseQuery->select($previousPriceSql . ' AS previous_unit_price', false)
            ->select($previousContentSql . ' AS previous_content_per_buy', false);

        $monthKey = (new DateTimeImmutable('first day of this month 00:00:00', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        $rows = $purchaseQuery
            ->where('po.request_date', $date)
            ->where('po.status !=', 'VOID')
            ->order_by('type_sort', 'ASC', false)
            ->order_by('pt.type_name', 'ASC')
            ->order_by('po.id', 'ASC')
            ->order_by('l.line_no', 'ASC')
            ->limit(200)
            ->get()
            ->result_array();
        $rows = $this->waAttachGlobalMaterialStock($rows, $date, $monthKey);

        $grouped = [];
        $typeTotals = [];
        $paymentTotals = [];
        $unpaidTotals = [];
        $paidPoTotal = 0.0;
        foreach ($rows as $row) {
            $typeName = trim((string)($row['type_name'] ?? 'Lainnya')) ?: 'Lainnya';
            $grouped[$typeName][] = $row;
            $typeTotals[$typeName] = ($typeTotals[$typeName] ?? 0) + (float)($row['line_subtotal'] ?? 0);

            $status = strtoupper((string)($row['status'] ?? ''));
            if ($status === 'PAID') {
                $paidPoTotal += (float)($row['line_subtotal'] ?? 0);
                $method = trim((string)($row['payment_account_name'] ?? '')) ?: 'Tanpa rekening';
                $paymentTotals[$method] = ($paymentTotals[$method] ?? 0) + (float)($row['line_subtotal'] ?? 0);
            } else {
                $unpaidTotals[$status ?: 'BELUM PAID'] = ($unpaidTotals[$status ?: 'BELUM PAID'] ?? 0) + (float)($row['line_subtotal'] ?? 0);
            }
        }

        $cashOutRows = [];
        $otherCashOutTotal = 0.0;
        if ($this->db->table_exists('fin_account_mutation_log')) {
            $cashOutQuery = $this->db
                ->select('ml.mutation_no, ml.amount, ml.ref_module, ml.ref_table, ml.ref_no, ml.notes')
                ->select('COALESCE(a.account_name, a.account_code, "Tanpa rekening") AS account_name', false)
                ->from('fin_account_mutation_log ml')
                ->join('fin_company_account a', 'a.id = ml.account_id', 'left')
                ->where('ml.mutation_date', $date)
                ->where('ml.mutation_type', 'OUT')
                ->where('ml.ref_module IS NOT NULL', null, false)
                ->where_not_in('ml.ref_module', ['PURCHASE', 'FINANCE', 'FINANCE_TRANSFER', 'POS'])
                ->order_by('ml.ref_module', 'ASC')
                ->order_by('ml.id', 'ASC');
            $this->applyEffectiveAccountMutationFilter($cashOutQuery, 'ml');
            $cashOutRows = $cashOutQuery
                ->limit(100)
                ->get()
                ->result_array();
            foreach ($cashOutRows as $row) {
                $amount = (float)($row['amount'] ?? 0);
                $otherCashOutTotal += $amount;
                $method = trim((string)($row['account_name'] ?? 'Tanpa rekening')) ?: 'Tanpa rekening';
                $paymentTotals[$method] = ($paymentTotals[$method] ?? 0) + $amount;
            }
        }

        // SR is part of the daily Purchase report, but it is an internal request,
        // not a cash purchase; keep it in its own section and out of totals.
        $srReport = $this->buildWaPoSrReport($date, 'SR');
        $srBody = trim((string)($srReport['body'] ?? ''));
        $hasSrDetails = strpos($srBody, '*SR ·') !== false;

        $lines[] = 'Uang keluar tercatat: ' . $this->waMoney2($paidPoTotal + $otherCashOutTotal);

        if (!$grouped && !$cashOutRows && !$hasSrDetails) {
            $lines[] = 'Tidak ada rincian belanja pada tanggal ini.';
            return ['title' => 'Rincian belanja hari ini', 'body' => implode("\n", $lines)];
        }

        foreach ($grouped as $typeName => $items) {
            $lines[] = '';
            $lines[] = '*' . $typeName . ':*';
            $no = 1;
            foreach ($items as $item) {
                $name = trim((string)($item['line_name'] ?? 'Item'));
                $brand = trim((string)($item['brand_name'] ?? ''));
                $nameText = $brand !== '' ? ($name . ' - ' . $brand) : $name;
                $qty = $this->waNumber((float)($item['qty_buy'] ?? 0));
                $buyUom = trim((string)($item['buy_uom_code'] ?? ''));
                $contentPerBuy = number_format((float)($item['content_per_buy'] ?? 0), 2, ',', '.');
                $contentUom = trim((string)($item['content_uom_code'] ?? ''));
                $paymentText = strtoupper((string)($item['status'] ?? '')) === 'PAID'
                    ? (trim((string)($item['payment_account_name'] ?? '')) ?: 'Tanpa rekening')
                    : strtoupper((string)($item['status'] ?? 'BELUM PAID'));
                $purchaseLine = $no . '. ' . $nameText
                    . ', ' . $qty . ($buyUom !== '' ? ' ' . $buyUom : '')
                    . ', isi per ' . ($buyUom !== '' ? $buyUom : 'unit') . ': ' . $contentPerBuy . ($contentUom !== '' ? ' ' . $contentUom : '')
                    . ', Payment: ' . $this->waMoney2((float)($item['line_subtotal'] ?? 0)) . ' ' . $paymentText;
                $stockDetail = $this->waGlobalMaterialStockDetail($item);
                if ($stockDetail !== '') $purchaseLine .= ' | ' . $stockDetail;
                $priceChange = $this->waPurchasePriceChangeNote($item);
                if ($priceChange !== '') $purchaseLine .= ' | ' . $priceChange;
                $lines[] = $purchaseLine;
                $no++;
            }
        }

        if ($cashOutRows) {
            $lines[] = '';
            $lines[] = '*Pengeluaran Lain:*';
            $no = 1;
            foreach ($cashOutRows as $row) {
                $label = $this->waCashOutLabel((string)($row['ref_module'] ?? ''), (string)($row['ref_table'] ?? ''), (string)($row['ref_no'] ?? ''), (string)($row['notes'] ?? ''));
                $account = trim((string)($row['account_name'] ?? 'Tanpa rekening')) ?: 'Tanpa rekening';
                $lines[] = $no . '. ' . $label . ', Payment: ' . $this->waMoney2((float)($row['amount'] ?? 0)) . ' ' . $account;
                $no++;
            }
        }

        if ($hasSrDetails) {
            $srLines = preg_split('/\r\n|\r|\n/', $srBody) ?: [];
            // The first line is the standalone report heading; the remaining
            // lines contain the grouped division requests.
            array_shift($srLines);
            $lines[] = '';
            $lines[] = '*Store Request (SR) ke Divisi:*';
            foreach ($srLines as $srLine) {
                if (trim($srLine) !== '') $lines[] = $srLine;
            }
        }

        $lines[] = '';
        $lines[] = '*Rekapitulasi Belanja:*';
        $idx = 1;
        foreach ($typeTotals as $typeName => $total) {
            $lines[] = $idx . '. ' . $typeName . ': ' . $this->waMoney2((float)$total);
            $idx++;
        }
        if ($otherCashOutTotal > 0) {
            $lines[] = $idx . '. Pengeluaran Lain: ' . $this->waMoney2($otherCashOutTotal);
            $idx++;
        }

        $lines[] = '';
        $lines[] = '*Rekapitulasi Metode Pembayaran:*';
        $idx = 1;
        if ($paymentTotals) {
            foreach ($paymentTotals as $method => $total) {
                $lines[] = $idx . '. ' . $method . ': ' . $this->waMoney2((float)$total);
                $idx++;
            }
        }
        if ($unpaidTotals) {
            $parts = [];
            foreach ($unpaidTotals as $status => $total) {
                $parts[] = $this->waMoney2((float)$total) . ' (status ' . $status . ')';
            }
            $lines[] = $idx . '. Belum terbayar: ' . implode(', ', $parts);
        }

        return ['title' => 'Rincian belanja hari ini', 'body' => implode("\n", $lines)];
    }
    private function waMaterialStockDetail(array $row): string
    {
        if (strtoupper((string)($row['line_kind'] ?? '')) !== 'MATERIAL' && (int)($row['report_material_id'] ?? $row['material_id'] ?? 0) <= 0) {
            return '';
        }
        if (!array_key_exists('current_stock_content', $row) || ($row['current_stock_content'] === null && $row['current_stock_buy'] === null)) {
            return 'Sisa stok sekarang: data belum tersedia';
        }

        $contentQty = $row['current_stock_content'] !== null ? (float)$row['current_stock_content'] : null;
        $buyQty = $row['current_stock_buy'] !== null ? (float)$row['current_stock_buy'] : null;
        $perBuy = (float)($row['content_per_buy'] ?? 0);
        if ($contentQty === null && $buyQty !== null && $perBuy > 0) $contentQty = $buyQty * $perBuy;
        if ($buyQty === null && $contentQty !== null && $perBuy > 0) $buyQty = $contentQty / $perBuy;

        $contentUom = trim((string)($row['content_uom_code'] ?? ''));
        $buyUom = trim((string)($row['buy_uom_code'] ?? ''));
        $stockText = $contentQty !== null ? $this->waNumber($contentQty) . ($contentUom !== '' ? ' ' . $contentUom : '') : '';
        if ($buyQty !== null) {
            $packText = $this->waNumber($buyQty) . ($buyUom !== '' ? ' ' . $buyUom : 'pack');
            $stockText .= $stockText !== '' ? ' (' . $packText . ')' : $packText;
        }
        return 'Sisa stok sekarang: ' . ($stockText !== '' ? $stockText : 'data belum tersedia');
    }
    private function waGlobalMaterialStockDetail(array $row): string
    {
        if (strtoupper((string)($row['line_kind'] ?? '')) !== 'MATERIAL' && (int)($row['report_material_id'] ?? $row['material_id'] ?? 0) <= 0) {
            return '';
        }
        $name = trim((string)($row['stock_material_name'] ?? ''));
        $unit = trim((string)($row['stock_content_uom_code'] ?? $row['content_uom_code'] ?? ''));
        if (empty($row['global_stock_available'])) {
            return 'Stok total ' . ($name !== '' ? $name . ' ' : '') . '(semua profil): data belum tersedia';
        }
        $before = $this->waNumber((float)($row['global_stock_before_content'] ?? 0));
        $after = $this->waNumber((float)($row['global_stock_after_content'] ?? 0));
        $unitText = $unit !== '' ? ' ' . $unit : '';
        return 'Stok total ' . ($name !== '' ? $name . ' ' : '') . '(semua profil): sebelum ' . $before . $unitText . ' → sesudah ' . $after . $unitText;
    }
    private function waAttachGlobalMaterialStock(array $rows, string $date, string $monthKey): array
    {
        if (!$rows || !$this->db->table_exists('inv_stock_movement_log')) return $rows;
        $materialIds = [];
        foreach ($rows as $row) {
            $materialId = (int)($row['report_material_id'] ?? $row['material_id'] ?? 0);
            if ($materialId > 0) $materialIds[$materialId] = $materialId;
        }
        if (!$materialIds) return $rows;

        $openingByMaterial = [];
        foreach ([['inv_warehouse_monthly_stock'], ['inv_division_monthly_stock']] as [$table]) {
            if (!$this->db->table_exists($table)) continue;
            $openingRows = $this->db->select('material_id, SUM(opening_qty_content) AS opening_qty, COUNT(*) AS snapshot_rows', false)
                ->from($table)->where('month_key', $monthKey)->where_in('material_id', array_values($materialIds))
                ->group_by('material_id')->get()->result_array();
            foreach ($openingRows as $openingRow) {
                $materialId = (int)$openingRow['material_id'];
                $openingByMaterial[$materialId] = ($openingByMaterial[$materialId] ?? 0.0) + (float)$openingRow['opening_qty'];
            }
        }

        $movementByMaterial = [];
        $movementRows = $this->db->select("material_id,
                SUM(CASE WHEN movement_date < " . $this->db->escape($date) . " THEN qty_content_delta ELSE 0 END) AS before_delta,
                SUM(qty_content_delta) AS through_date_delta", false)
            ->from('inv_stock_movement_log')->where_in('material_id', array_values($materialIds))
            ->where('movement_date >=', $monthKey)->where('movement_date <=', $date)
            ->group_by('material_id')->get()->result_array();
        foreach ($movementRows as $movementRow) {
            $movementByMaterial[(int)$movementRow['material_id']] = [
                'before' => (float)$movementRow['before_delta'],
                'through' => (float)$movementRow['through_date_delta'],
            ];
        }

        foreach ($rows as &$row) {
            $materialId = (int)($row['report_material_id'] ?? $row['material_id'] ?? 0);
            if ($materialId <= 0 || (strtoupper((string)($row['line_kind'] ?? '')) !== 'MATERIAL' && (int)($row['report_material_id'] ?? 0) <= 0)) continue;
            $movement = $movementByMaterial[$materialId] ?? ['before' => 0.0, 'through' => 0.0];
            $row['global_stock_available'] = array_key_exists($materialId, $openingByMaterial);
            $row['global_stock_before_content'] = $row['global_stock_available']
                ? $openingByMaterial[$materialId] + $movement['before'] : null;
            $row['global_stock_after_content'] = $row['global_stock_available']
                ? $openingByMaterial[$materialId] + $movement['through'] : null;
        }
        unset($row);
        return $rows;
    }
    private function waPurchasePriceChangeNote(array $row): string
    {
        if (!array_key_exists('previous_unit_price', $row) || $row['previous_unit_price'] === null) return '';
        $isMaterial = strtoupper((string)($row['line_kind'] ?? '')) === 'MATERIAL' || (int)($row['report_material_id'] ?? $row['material_id'] ?? 0) > 0;
        $current = (float)($row['unit_price'] ?? 0);
        $previous = (float)$row['previous_unit_price'];
        if ($isMaterial) {
            $currentFactor = (float)($row['content_per_buy'] ?? 0);
            $previousFactor = (float)($row['previous_content_per_buy'] ?? 0);
            if ($currentFactor <= 0 || $previousFactor <= 0) return '';
            $current /= $currentFactor;
            $previous /= $previousFactor;
        }
        // HPP per GR/ML can change by less than one cent; keep that change visible.
        $current = round($current, 6);
        $previous = round($previous, 6);
        $difference = round($current - $previous, 6);
        if ($difference == 0.0) return '';

        $label = $isMaterial ? 'HPP' : 'Harga satuan';
        $direction = $difference > 0 ? 'naik' : 'turun';
        $percent = $previous > 0 ? ' (' . number_format(abs($difference) / $previous * 100, 2, ',', '.') . '%)' : '';
        $unitCode = trim((string)($row[$isMaterial ? 'content_uom_code' : 'buy_uom_code'] ?? ''));
        $unit = $unitCode !== '' ? '/' . $unitCode : '';
        $precision = 2;
        while ($precision < 6 && (round($difference, $precision) == 0.0
            || round($current, $precision) === round($previous, $precision))) {
            $precision++;
        }
        $money = static fn(float $value): string => 'Rp ' . number_format($value, $precision, ',', '.');
        return $label . ' ' . $direction . ' ' . $money(abs($difference)) . $unit . $percent
            . ': ' . $money($previous) . ' → ' . $money($current) . $unit . ' dibanding pembelian sebelumnya';
    }
    private function waCashOutLabel(string $module, string $table, string $refNo, string $notes): string
    {
        $module = strtoupper(trim($module));
        $table = strtolower(trim($table));
        $label = trim($refNo) !== '' ? trim($refNo) : trim($notes);
        if ($module === 'PAYROLL' && strpos($table, 'meal') !== false) {
            return 'Uang makan' . ($label !== '' ? ' - ' . $label : '');
        }
        if ($module === 'PAYROLL' && strpos($table, 'cash_advance') !== false) {
            return 'Kasbon' . ($label !== '' ? ' - ' . $label : '');
        }
        if ($module === 'PAYROLL' && strpos($table, 'salary') !== false) {
            return 'Gaji' . ($label !== '' ? ' - ' . $label : '');
        }
        if ($module !== '') {
            return ucwords(strtolower(str_replace('_', ' ', $module))) . ($label !== '' ? ' - ' . $label : '');
        }
        return $label !== '' ? $label : 'Pengeluaran lain';
    }
    private function buildWaAdjustmentReport(string $date): array
    {
        $lines = ['*Rincian adjustment ' . $this->waDateLabel($date) . '*'];
        $hasAny = false;

        if ($this->db->table_exists('inv_stock_adjustment') && $this->db->table_exists('inv_stock_adjustment_line')) {
            $row = $this->db->select('COUNT(DISTINCT h.id) AS doc_count, COUNT(l.id) AS line_count, COALESCE(SUM((COALESCE(l.qty_waste_content,0)+COALESCE(l.qty_spoil_content,0)+COALESCE(l.qty_process_loss_content,0)+COALESCE(l.qty_variance_content,0))*COALESCE(l.unit_cost,0)),0) AS value_out, COALESCE(SUM(COALESCE(l.qty_adjustment_plus_content,0)*COALESCE(l.unit_cost,0)),0) AS value_plus', false)
                ->from('inv_stock_adjustment h')
                ->join('inv_stock_adjustment_line l', 'l.adjustment_id = h.id', 'inner')
                ->where('h.status', 'POSTED')
                ->where('h.adjustment_date', $date)
                ->get()
                ->row_array() ?: [];
            $lines[] = 'Bahan baku: ' . (int)($row['doc_count'] ?? 0) . ' nota / ' . (int)($row['line_count'] ?? 0) . ' line · keluar ' . $this->waMoney((float)($row['value_out'] ?? 0)) . ' · plus ' . $this->waMoney((float)($row['value_plus'] ?? 0));
            $detailRows = $this->db
                ->select('h.stock_scope, h.destination_type')
                ->select('COALESCE(d.code, h.destination_type, "-") AS location_name', false)
                ->select('COALESCE(l.profile_name, l.profile_description, i.item_name, m.material_name, "Bahan") AS line_name', false)
                ->select('COALESCE(l.profile_brand, "") AS brand_name', false)
                ->select('l.profile_content_uom_code AS uom_code, l.unit_cost')
                ->select('(COALESCE(l.qty_adjustment_plus_content,0) - COALESCE(l.qty_waste_content,0) - COALESCE(l.qty_spoil_content,0) - COALESCE(l.qty_process_loss_content,0) - COALESCE(l.qty_variance_content,0)) AS net_qty', false)
                ->select('(COALESCE(l.qty_adjustment_plus_content,0)*COALESCE(l.unit_cost,0) - (COALESCE(l.qty_waste_content,0)+COALESCE(l.qty_spoil_content,0)+COALESCE(l.qty_process_loss_content,0)+COALESCE(l.qty_variance_content,0))*COALESCE(l.unit_cost,0)) AS net_value', false)
                ->select("CASE
                    WHEN COALESCE(l.qty_adjustment_plus_content,0) <> 0 THEN 'Adjustment Plus'
                    WHEN COALESCE(l.qty_waste_content,0) <> 0 THEN 'Waste'
                    WHEN COALESCE(l.qty_spoil_content,0) <> 0 THEN 'Spoil'
                    WHEN COALESCE(l.qty_process_loss_content,0) <> 0 THEN 'Process Loss'
                    WHEN COALESCE(l.qty_variance_content,0) <> 0 THEN 'Variance'
                    ELSE 'Adjustment'
                END AS reason_type", false)
                ->select('COALESCE(l.adjustment_plus_reason_code,l.waste_reason_code,l.spoil_reason_code,l.process_loss_reason_code,l.variance_reason_code,"-") AS reason_code', false)
                ->select('l.note AS line_note')
                ->from('inv_stock_adjustment h')
                ->join('inv_stock_adjustment_line l', 'l.adjustment_id = h.id', 'inner')
                ->join('mst_operational_division d', 'd.id = h.division_id', 'left')
                ->join('mst_item i', 'i.id = l.item_id', 'left')
                ->join('mst_material m', 'm.id = l.material_id', 'left')
                ->where('h.status', 'POSTED')
                ->where('h.adjustment_date', $date)
                ->order_by('h.id', 'ASC')
                ->order_by('l.line_no', 'ASC')
                ->limit(30)
                ->get()
                ->result_array();
            if ($detailRows) {
                $lines[] = 'Detail bahan baku:';
                $no = 1;
                foreach ($detailRows as $detail) {
                    $brand = trim((string)($detail['brand_name'] ?? ''));
                    $name = trim((string)($detail['line_name'] ?? 'Bahan'));
                    $label = $brand !== '' ? ($name . ' - ' . $brand) : $name;
                    $uom = trim((string)($detail['uom_code'] ?? ''));
                    $lines[] = $no . '. ' . $label
                        . ' · ' . (string)($detail['location_name'] ?? '-')
                        . ' · ' . $this->waNumber((float)($detail['net_qty'] ?? 0)) . ($uom !== '' ? ' ' . $uom : '')
                        . ' · ' . $this->waReasonText((string)($detail['reason_type'] ?? ''), (string)($detail['reason_code'] ?? ''))
                        . ($this->waNoteText((string)($detail['line_note'] ?? '')) !== '' ? ' · ' . $this->waNoteText((string)($detail['line_note'] ?? '')) : '')
                        . ' · ' . $this->waMoney((float)($detail['net_value'] ?? 0));
                    $no++;
                }
            }
            $hasAny = true;
        }

        if ($this->db->table_exists('inv_component_adjustment') && $this->db->table_exists('inv_component_adjustment_line')) {
            $row = $this->db->select('COUNT(DISTINCT h.id) AS doc_count, COUNT(l.id) AS line_count, COALESCE(SUM((COALESCE(l.qty_waste,0)+COALESCE(l.qty_spoil,0)+COALESCE(l.qty_adjust_neg,0))*COALESCE(l.unit_cost,0)),0) AS value_out, COALESCE(SUM(COALESCE(l.qty_adjust_pos,0)*COALESCE(l.unit_cost,0)),0) AS value_plus', false)
                ->from('inv_component_adjustment h')
                ->join('inv_component_adjustment_line l', 'l.adjustment_id = h.id', 'inner')
                ->where('h.status', 'POSTED')
                ->where('h.adjustment_date', $date)
                ->get()
                ->row_array() ?: [];
            $lines[] = 'Component: ' . (int)($row['doc_count'] ?? 0) . ' nota / ' . (int)($row['line_count'] ?? 0) . ' line · keluar ' . $this->waMoney((float)($row['value_out'] ?? 0)) . ' · plus ' . $this->waMoney((float)($row['value_plus'] ?? 0));
            $detailRows = $this->db
                ->select('h.location_type')
                ->select('COALESCE(d.code, h.location_type, "-") AS location_name', false)
                ->select('COALESCE(c.component_name, "Component") AS component_name', false)
                ->select('u.code AS uom_code, l.unit_cost')
                ->select('(COALESCE(l.qty_adjust_pos,0) - COALESCE(l.qty_waste,0) - COALESCE(l.qty_spoil,0) - COALESCE(l.qty_adjust_neg,0)) AS net_qty', false)
                ->select('(COALESCE(l.qty_adjust_pos,0)*COALESCE(l.unit_cost,0) - (COALESCE(l.qty_waste,0)+COALESCE(l.qty_spoil,0)+COALESCE(l.qty_adjust_neg,0))*COALESCE(l.unit_cost,0)) AS net_value', false)
                ->select("CASE
                    WHEN COALESCE(l.qty_adjust_pos,0) <> 0 THEN 'Adjustment Plus'
                    WHEN COALESCE(l.qty_waste,0) <> 0 THEN 'Waste'
                    WHEN COALESCE(l.qty_spoil,0) <> 0 THEN 'Spoil'
                    WHEN COALESCE(l.qty_adjust_neg,0) <> 0 THEN 'Adjustment Minus'
                    ELSE 'Adjustment'
                END AS reason_type", false)
                ->select('COALESCE(l.adjustment_plus_reason_code,l.waste_reason_code,l.spoil_reason_code,l.adjustment_minus_reason_code,"-") AS reason_code', false)
                ->select('l.note AS line_note')
                ->from('inv_component_adjustment h')
                ->join('inv_component_adjustment_line l', 'l.adjustment_id = h.id', 'inner')
                ->join('mst_component c', 'c.id = l.component_id', 'left')
                ->join('mst_uom u', 'u.id = l.uom_id', 'left')
                ->join('mst_operational_division d', 'd.id = h.division_id', 'left')
                ->where('h.status', 'POSTED')
                ->where('h.adjustment_date', $date)
                ->order_by('h.id', 'ASC')
                ->order_by('l.line_no', 'ASC')
                ->limit(30)
                ->get()
                ->result_array();
            if ($detailRows) {
                $lines[] = 'Detail component:';
                $no = 1;
                foreach ($detailRows as $detail) {
                    $uom = trim((string)($detail['uom_code'] ?? ''));
                    $lines[] = $no . '. ' . trim((string)($detail['component_name'] ?? 'Component'))
                        . ' · ' . (string)($detail['location_name'] ?? '-')
                        . ' · ' . $this->waNumber((float)($detail['net_qty'] ?? 0)) . ($uom !== '' ? ' ' . $uom : '')
                        . ' · ' . $this->waReasonText((string)($detail['reason_type'] ?? ''), (string)($detail['reason_code'] ?? ''))
                        . ($this->waNoteText((string)($detail['line_note'] ?? '')) !== '' ? ' · ' . $this->waNoteText((string)($detail['line_note'] ?? '')) : '')
                        . ' · ' . $this->waMoney((float)($detail['net_value'] ?? 0));
                    $no++;
                }
            }
            $hasAny = true;
        }

        if (!$hasAny) {
            $lines[] = 'Data adjustment belum tersedia.';
        }
        return ['title' => 'Rincian adjustment hari ini', 'body' => implode("\n", $lines)];
    }
    private function buildWaPoSrReport(string $date, string $mode = 'BOTH'): array
    {
        $mode = in_array(strtoupper($mode), ['PO', 'SR'], true) ? strtoupper($mode) : 'BOTH';
        $reportLabel = $mode === 'BOTH' ? 'Pengajuan PO/SR' : 'Pengajuan ' . $mode;
        $lines = ['*' . $reportLabel . ' · kebutuhan ' . $this->waDateLabel($date) . '*'];

        if (!$this->db->table_exists('pur_division_request') || !$this->db->table_exists('pur_division_request_line')) {
            $lines[] = 'Data pengajuan divisi belum tersedia.';
            return ['title' => $reportLabel . ' divisi ' . $this->waDateLabel($date), 'body' => implode("\n", $lines)];
        }

        $requestQuery = $this->db
            ->select('r.id AS request_id, r.division_id, r.request_no, r.notes AS request_notes, r.status, r.destination_type')
            ->select('COALESCE(d.name, r.destination_type, "-") AS division_name', false)
            ->select('l.line_no, l.profile_name, l.profile_brand, l.profile_description')
            ->select('l.profile_content_per_buy, l.profile_buy_uom_code, l.profile_content_uom_code')
            ->select('l.line_kind, l.material_id, l.profile_key')
            ->select('l.qty_content_requested, l.qty_content_to_po, l.qty_content_to_sr, l.notes AS line_notes')
            ->from('pur_division_request_line l')
            ->join('pur_division_request r', 'r.id = l.request_id', 'inner')
            ->join('mst_operational_division d', 'd.id = r.division_id', 'left');
        if ($this->db->table_exists('inv_division_monthly_stock')) {
            $monthKey = (new DateTimeImmutable('first day of this month 00:00:00', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
            $requestQuery->join('inv_division_monthly_stock current_stock', 'current_stock.month_key=' . $this->db->escape($monthKey) . ' AND current_stock.division_id=r.division_id AND current_stock.destination_type=r.destination_type AND current_stock.profile_key=l.profile_key', 'left', false)
                ->select('current_stock.closing_qty_content AS current_stock_content, current_stock.closing_qty_buy AS current_stock_buy', false);
        } else {
            $requestQuery->select('NULL AS current_stock_content, NULL AS current_stock_buy', false);
        }
        $rows = $requestQuery
            ->where('(COALESCE(r.needed_date, r.request_date) = ' . $this->db->escape($date) . ')', null, false)
            ->where('r.status !=', 'VOID')
            ->order_by("FIELD(r.destination_type, 'BAR', 'KITCHEN', 'ROASTERY', 'BAR_EVENT', 'KITCHEN_EVENT', 'ROASTERY_EVENT', 'OFFICE', 'OTHER')", '', false)
            ->order_by('r.id', 'ASC')
            ->order_by('l.line_no', 'ASC')
            ->limit(300)
            ->get()
            ->result_array();

        $poRequests = [];
        $srRequests = [];
        foreach ($rows as $row) {
            $destination = strtoupper(trim((string)($row['destination_type'] ?? 'OTHER')));
            $label = $this->waDivisionDestinationShortLabel($destination, (string)($row['division_name'] ?? ''));
            $requestId = (int)($row['request_id'] ?? 0);
            $requestKey = $requestId > 0 ? (string)$requestId : (string)($row['request_no'] ?? 'unknown');
            $requestHeader = trim((string)($row['request_no'] ?? '')) ?: ('Pengajuan #' . $requestKey);
            $poQtyContent = round((float)($row['qty_content_to_po'] ?? 0), 4);
            $srQtyContent = round((float)($row['qty_content_to_sr'] ?? 0), 4);
            if ($poQtyContent > 0 && in_array($mode, ['PO', 'BOTH'], true)) {
                $poRequests[$requestKey]['header'] = $requestHeader;
                $poRequests[$requestKey]['label'] = $label;
                $poRequests[$requestKey]['notes'] = trim((string)($row['request_notes'] ?? ''));
                $poRequests[$requestKey]['rows'][] = $this->waFormatDivisionRequestLine($row, $poQtyContent, true);
            }
            if ($srQtyContent > 0 && in_array($mode, ['SR', 'BOTH'], true)) {
                $srRequests[$requestKey]['header'] = $requestHeader;
                $srRequests[$requestKey]['label'] = $label;
                $srRequests[$requestKey]['notes'] = trim((string)($row['request_notes'] ?? ''));
                $srRequests[$requestKey]['rows'][] = $this->waFormatDivisionRequestLine($row, $srQtyContent);
            }
        }

        if (empty($poRequests) && empty($srRequests)) {
            $lines[] = 'Tidak ada ' . ($mode === 'BOTH' ? 'pengajuan PO/SR' : 'pengajuan ' . $mode) . ' divisi.';
            return ['title' => $reportLabel . ' divisi ' . $this->waDateLabel($date), 'body' => implode("\n", $lines)];
        }

        foreach ($poRequests as $request) {
            $lines[] = '';
            $lines[] = '*PO · ' . $request['label'] . ' · ' . $request['header'] . '*';
            if ($request['notes'] !== '') $lines[] = 'Catatan: ' . $request['notes'];
            $no = 1;
            foreach ((array)$request['rows'] as $line) {
                $lines[] = $no . '. ' . $line;
                $no++;
            }
        }

        foreach ($srRequests as $request) {
            $lines[] = '';
            $lines[] = '*SR · ' . $request['label'] . ' · ' . $request['header'] . '*';
            if ($request['notes'] !== '') $lines[] = 'Catatan: ' . $request['notes'];
            $no = 1;
            foreach ((array)$request['rows'] as $line) {
                $lines[] = $no . '. ' . $line;
                $no++;
            }
        }

        return ['title' => $reportLabel . ' divisi ' . $this->waDateLabel($date), 'body' => implode("\n", $lines)];
    }
    private function waDivisionDestinationShortLabel(string $destinationType, string $divisionName = ''): string
    {
        switch (strtoupper(trim($destinationType))) {
            case 'BAR':
                return 'Bar';
            case 'KITCHEN':
                return 'Kitchen';
            case 'ROASTERY':
                return 'Roastery';
            case 'BAR_EVENT':
                return 'Bar Event';
            case 'KITCHEN_EVENT':
                return 'Kitchen Event';
            case 'ROASTERY_EVENT':
                return 'Roastery Event';
            case 'OFFICE':
                return 'Office';
            default:
                $divisionName = trim($divisionName);
                return $divisionName !== '' ? ucwords(strtolower($divisionName)) : 'Lainnya';
        }
    }
    private function waFormatDivisionRequestLine(array $row, float $qtyContent, bool $includeCurrentStock = false): string
    {
        $brand = trim((string)($row['profile_brand'] ?? ''));
        $name = trim((string)($row['profile_name'] ?? ''));
        if ($name === '') {
            $name = trim((string)($row['profile_description'] ?? 'Item'));
        }
        $label = $brand !== '' ? ($name . ' - ' . $brand) : $name;

        $contentPerBuy = (float)($row['profile_content_per_buy'] ?? 1);
        if ($contentPerBuy <= 0) {
            $contentPerBuy = 1;
        }
        $qtyBuy = round($qtyContent / $contentPerBuy, 4);
        $buyUom = trim((string)($row['profile_buy_uom_code'] ?? ''));
        $contentUom = trim((string)($row['profile_content_uom_code'] ?? ''));
        $parts = [
            $label,
            $this->waNumber($qtyBuy) . ($buyUom !== '' ? ' ' . $buyUom : ''),
        ];
        if ($contentPerBuy > 0 && $contentUom !== '') {
            $parts[] = 'isi per ' . ($buyUom !== '' ? $buyUom : 'unit') . ': ' . $this->waNumber($contentPerBuy) . ' ' . $contentUom;
        }
        if ($includeCurrentStock && (strtoupper((string)($row['line_kind'] ?? '')) === 'MATERIAL' || (int)($row['material_id'] ?? 0) > 0)) {
            $stockRow = [
                'line_kind' => $row['line_kind'] ?? '',
                'material_id' => $row['material_id'] ?? null,
                'current_stock_content' => $row['current_stock_content'] ?? null,
                'current_stock_buy' => $row['current_stock_buy'] ?? null,
                'content_per_buy' => $contentPerBuy,
                'content_uom_code' => $contentUom,
                'buy_uom_code' => $buyUom,
            ];
            $parts[] = $this->waMaterialStockDetail($stockRow);
        }
        $notes = trim((string)($row['line_notes'] ?? ''));
        if ($notes !== '') {
            $parts[] = 'catatan: ' . $notes;
        }
        return implode(' · ', $parts);
    }
    private function waDateLabel(string $date): string
    {
        $ts = strtotime($date);
        return $ts ? date('d/m/Y', $ts) : $date;
    }
    private function waResolveMonthYearFromCommand(string $command, string $date): array
    {
        $baseTs = strtotime($date) ?: time();
        $year = (int)date('Y', $baseTs);
        $month = (int)date('n', $baseTs);
        $command = strtolower(trim($command));

        if (preg_match('/\bbulan\s+lalu\b/', $command)) {
            $prevTs = strtotime('first day of previous month', strtotime(date('Y-m-01', $baseTs)));
            return [(int)date('Y', $prevTs), (int)date('n', $prevTs)];
        }

        if (preg_match('/\b(20\d{2})[-\/](\d{1,2})\b/', $command, $m)) {
            return [(int)$m[1], max(1, min(12, (int)$m[2]))];
        }

        if (preg_match('/\b(\d{1,2})[-\/](20\d{2})\b/', $command, $m)) {
            return [(int)$m[2], max(1, min(12, (int)$m[1]))];
        }

        $monthMap = [
            'januari' => 1, 'jan' => 1, 'january' => 1,
            'februari' => 2, 'feb' => 2, 'february' => 2,
            'maret' => 3, 'mar' => 3, 'march' => 3,
            'april' => 4, 'apr' => 4,
            'mei' => 5, 'may' => 5,
            'juni' => 6, 'jun' => 6, 'june' => 6,
            'juli' => 7, 'jul' => 7, 'july' => 7,
            'agustus' => 8, 'agu' => 8, 'aug' => 8, 'august' => 8,
            'september' => 9, 'sep' => 9,
            'oktober' => 10, 'okt' => 10, 'oct' => 10, 'october' => 10,
            'november' => 11, 'nov' => 11,
            'desember' => 12, 'des' => 12, 'dec' => 12, 'december' => 12,
        ];
        foreach ($monthMap as $name => $monthNo) {
            if (preg_match('/\b' . preg_quote($name, '/') . '\b(?:\s+(20\d{2}))?/', $command, $m)) {
                return [!empty($m[1]) ? (int)$m[1] : $year, $monthNo];
            }
        }

        return [$year, $month];
    }
    private function waMoney(float $amount): string
    {
        return 'Rp ' . number_format($amount, 0, ',', '.');
    }
    private function waMoney2(float $amount): string
    {
        return 'Rp ' . number_format($amount, 2, ',', '.');
    }
    private function waNumber(float $amount): string
    {
        $formatted = number_format($amount, 4, ',', '.');
        $formatted = rtrim(rtrim($formatted, '0'), ',');
        return $formatted === '' ? '0' : $formatted;
    }
    private function waReasonText(string $type, string $code): string
    {
        $type = trim($type) !== '' ? trim($type) : 'Adjustment';
        $code = trim($code);
        $label = $code !== '' && $code !== '-'
            ? ucwords(strtolower(str_replace('_', ' ', $code)))
            : '-';
        return $type . ': ' . $label;
    }
    private function waNoteText(string $note): string
    {
        $note = trim($note);
        return $note !== '' ? ('Catatan: ' . $note) : '';
    }
}
