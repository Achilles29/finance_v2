<?php
$rows = is_array($rows ?? null) ? $rows : [];
$from = (string)($date_from ?? date('Y-m-01'));
$to = (string)($date_to ?? date('Y-m-d'));
$weekday = static function ($date) { $time=strtotime((string)$date); return $time ? ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'][(int)date('w',$time)] : '-'; };
$fmt = static function ($value) { return is_numeric($value) ? number_format((float)$value,4,',','.') : 'Belum diketahui'; };
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
 <div><h4 class="mb-1">Audit Konfirmasi Stok Divisi</h4><div class="text-muted">Jejak saldo saat verifikasi, pegawai yang dikonfirmasi, rute pemenuhan, dan dokumen Purchase/SR.</div></div>
 <a class="btn btn-outline-secondary" href="<?= html_escape(site_url('procurement/division-po-sr')) ?>">Kembali ke Pengajuan Divisi</a>
</div>
<?php $this->load->view('purchase/_po_sr_tabs',['po_sr_active'=>'division-stock-review','is_purchase_scope'=>true]); ?>
<form class="card card-body mb-3" method="get"><div class="row g-2 align-items-end">
 <div class="col-sm-4 col-lg-3"><label class="form-label" for="reviewFrom">Dari tanggal</label><input class="form-control" type="date" id="reviewFrom" name="from" value="<?= html_escape($from) ?>"></div>
 <div class="col-sm-4 col-lg-3"><label class="form-label" for="reviewTo">Sampai tanggal</label><input class="form-control" type="date" id="reviewTo" name="to" value="<?= html_escape($to) ?>"></div>
 <div class="col-sm-4 col-lg-2"><button class="btn btn-primary w-100" type="submit">Terapkan</button></div>
</div></form>
<div class="alert alert-info py-2">“Stok awal” adalah snapshot tersimpan saat verifikasi. “Proyeksi akhir” menjumlahkan rute PO/SR jika semua barang diterima/dipenuhi; ini bukan saldo aktual. Status penerimaan dan saldo aktual dapat berubah setelah verifikasi.</div>
<div class="card"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
 <thead class="table-light"><tr><th>Tanggal verifikasi</th><th>Pengajuan / divisi</th><th>Barang</th><th>Vendor / dokumen</th><th>Stok awal divisi</th><th>Rute</th><th>Proyeksi akhir</th><th>Dikonfirmasi dengan</th><th>Alasan</th></tr></thead>
 <tbody>
 <?php if (!$rows): ?><tr><td colspan="9" class="text-center text-muted py-4">Belum ada bukti konfirmasi pada rentang tanggal ini.</td></tr><?php endif; ?>
 <?php foreach ($rows as $entry): $snapshot=json_decode((string)($entry['snapshot_json'] ?? ''),true); $stockRow=(array)(((array)($snapshot['rows'] ?? []))[0] ?? []); $division=(array)($stockRow['division'] ?? []); $route=(array)($stockRow['purchase_route'] ?? []); $date=substr((string)($entry['reviewed_at'] ?? ''),0,10); ?>
 <tr>
  <td class="text-nowrap"><strong><?= html_escape($date) ?></strong><div class="small text-muted"><?= html_escape($weekday($date)) ?> · <?= html_escape(substr((string)($entry['reviewed_at'] ?? ''),11,5)) ?></div></td>
  <td><strong><?= html_escape((string)($entry['request_no'] ?? '-')) ?></strong><div class="small text-muted"><?= html_escape((string)($entry['division_name'] ?? '-')) ?> · butuh <?= html_escape((string)($entry['needed_date'] ?? '-')) ?></div></td>
  <td><strong><?= html_escape((string)($stockRow['name'] ?? $entry['profile_name'] ?? 'Rincian lama')) ?></strong><div class="small text-muted">Pengajuan <?= $fmt($stockRow['requested'] ?? null) ?> <?= html_escape((string)($stockRow['uom'] ?? '')) ?></div></td>
  <td><?= html_escape((string)($route['vendor_name'] ?? $entry['vendor_name'] ?? '-')) ?><div class="small text-muted"><?= html_escape((string)($entry['po_documents'] ?: $entry['sr_documents'] ?: 'Dokumen belum terbentuk')) ?></div></td>
  <td><?= $fmt($division['qty'] ?? null) ?> <?= html_escape((string)($stockRow['uom'] ?? '')) ?><div class="small text-muted">snapshot saat verifikasi</div></td>
  <td class="text-nowrap">PO <?= $fmt($route['to_po'] ?? $entry['qty_content_to_po'] ?? 0) ?><br>SR <?= $fmt($route['to_sr'] ?? $entry['qty_content_to_sr'] ?? 0) ?> <?= html_escape((string)($stockRow['uom'] ?? '')) ?></td>
  <td><?= $fmt($stockRow['projected_closing_qty'] ?? null) ?> <?= html_escape((string)($stockRow['uom'] ?? '')) ?><div class="small text-muted">proyeksi</div></td>
  <td><strong><?= html_escape((string)($entry['confirmed_employee_name'] ?: $entry['confirmed_with'] ?: 'Tidak diperlukan')) ?></strong><div class="small text-muted">Diverifikasi oleh <?= html_escape((string)($entry['reviewer_name'] ?? '-')) ?></div></td>
  <td style="min-width:220px;white-space:pre-wrap"><?= html_escape((string)($entry['reason'] ?: '-')) ?></td>
 </tr>
 <?php endforeach; ?>
 </tbody></table></div></div>
