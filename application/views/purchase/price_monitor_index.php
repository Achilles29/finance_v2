<?php
$filters = (array)($filters ?? []);
$rows = (array)($rows ?? []);
$total = (int)($total ?? 0);
$perPage = max(1, (int)($per_page ?? 25));
$page = max(1, (int)($filters['page'] ?? 1));
$pages = max(1, (int)ceil($total / $perPage));
$queryUrl = static function (int $targetPage) use ($filters): string {
    return site_url('purchase/item-price-monitor') . '?' . http_build_query(['q' => $filters['q'] ?? '', 'type' => $filters['type'] ?? 'ALL', 'status' => $filters['status'] ?? 'ALL', 'date_from' => $filters['date_from'] ?? '', 'date_to' => $filters['date_to'] ?? '', 'page' => $targetPage]);
};
?>
<?php $this->load->view('purchase/_po_sr_tabs', ['po_sr_active' => 'price-monitor']); ?>

<div class="fin-page-header mb-3">
  <div>
    <h4 class="fin-page-title"><i class="ri ri-line-chart-line me-1 text-primary"></i>Pemantauan Perubahan Harga Purchase</h4>
    <p class="fin-page-subtitle mb-0">Material dibandingkan berdasarkan HPP per satuan isi; non-material berdasarkan harga per satuan beli.</p>
  </div>
</div>

<div class="card border-0 shadow-sm rounded-4 mb-3">
  <div class="card-body">
    <form method="get" action="<?= html_escape(site_url('purchase/item-price-monitor')) ?>" class="row g-2 align-items-end">
      <div class="col-12 col-lg-4">
        <label class="form-label small fw-semibold" for="ppm-q">Cari barang</label>
        <input id="ppm-q" name="q" class="form-control" value="<?= html_escape((string)($filters['q'] ?? '')) ?>" placeholder="Nama barang atau bahan">
      </div>
      <div class="col-6 col-lg-2">
        <label class="form-label small fw-semibold" for="ppm-type">Jenis</label>
        <select id="ppm-type" name="type" class="form-select">
          <?php foreach (['ALL' => 'Semua barang', 'MATERIAL' => 'Material / bahan baku', 'NON_MATERIAL' => 'Non-material'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($filters['type'] ?? 'ALL') === $value ? 'selected' : '' ?>><?= html_escape($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-lg-2">
        <label class="form-label small fw-semibold" for="ppm-status">Perubahan</label>
        <select id="ppm-status" name="status" class="form-select">
          <?php foreach (['ALL' => 'Semua status', 'INCREASE' => 'Naik <10%', 'ATTENTION' => 'Perhatian ≥10%', 'DRASTIC' => 'Drastis ≥25%', 'NORMAL' => 'Tidak naik', 'MISSING_BASIS' => 'Cek konversi'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($filters['status'] ?? 'ALL') === $value ? 'selected' : '' ?>><?= html_escape($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-lg-1">
        <label class="form-label small fw-semibold" for="ppm-from">Dari tanggal</label>
        <input id="ppm-from" type="date" name="date_from" class="form-control" value="<?= html_escape((string)($filters['date_from'] ?? '')) ?>">
      </div>
      <div class="col-6 col-lg-1">
        <label class="form-label small fw-semibold" for="ppm-to">Sampai</label>
        <input id="ppm-to" type="date" name="date_to" class="form-control" value="<?= html_escape((string)($filters['date_to'] ?? '')) ?>">
      </div>
      <div class="col-12 col-lg-2 d-flex gap-2">
        <button class="btn btn-primary flex-fill" type="submit">Terapkan</button>
        <a class="btn btn-outline-secondary" href="<?= html_escape(site_url('purchase/item-price-monitor')) ?>">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
  <div class="small text-muted">Menampilkan <?= count($rows) ?> dari <?= number_format($total, 0, ',', '.') ?> barang yang pernah dibeli.</div>
  <div class="d-flex gap-2 small"><span class="badge text-bg-primary">Naik &lt;10%</span><span class="badge text-bg-warning">Perhatian ≥10%</span><span class="badge text-bg-danger">Drastis ≥25%</span></div>
</div>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
  <div class="table-responsive" style="max-height: min(68vh, 760px); overflow: auto;">
    <table class="table table-hover align-middle mb-0" style="min-width:1050px">
      <thead class="table-light"><tr>
        <th>Barang</th><th>Jenis / Dasar</th><th>Tanggal</th><th>Vendor</th>
        <th class="text-end">Terbaru</th><th class="text-end">Sebelumnya</th><th class="text-end">Rerata 5 pembelian</th><th class="text-end">Perubahan</th><th></th>
      </tr></thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="9" class="text-center text-muted py-5">Tidak ada riwayat pembelian yang cocok.</td></tr>
      <?php else: foreach ($rows as $row):
          $change = $row['change_percent'] ?? null;
          $status = (string)($row['change_status'] ?? 'NORMAL');
          $badge = $status === 'DRASTIC' ? 'text-bg-danger' : ($status === 'ATTENTION' ? 'text-bg-warning' : ($status === 'INCREASE' ? 'text-bg-primary' : 'text-bg-success'));
          $isMaterial = (int)($row['material_id'] ?? 0) > 0;
          $price = static fn($value): string => $value === null ? '—' : 'Rp ' . number_format((float)$value, 2, ',', '.');
      ?>
        <tr>
          <td><div class="fw-semibold"><?= html_escape((string)($row['item_name'] ?? '-')) ?></div></td>
          <td><span class="badge <?= $isMaterial ? 'text-bg-info' : 'text-bg-secondary' ?>"><?= $isMaterial ? 'Material' : 'Non-material' ?></span><div class="small text-muted mt-1"><?= html_escape((string)($row['price_basis'] ?? '')) ?></div></td>
          <td class="text-nowrap"><?= !empty($row['latest_date']) ? html_escape(date('d-m-Y', strtotime((string)$row['latest_date']))) : '-' ?></td>
          <td><?= html_escape((string)($row['vendor_name'] ?? '-')) ?><div class="small text-muted"><?= html_escape((string)($row['latest_source_ref'] ?? '')) ?></div></td>
          <td class="text-end fw-bold text-nowrap"><?= $price($row['latest_price'] ?? null) ?><div class="small fw-normal text-muted"><?= html_escape((string)($row['price_unit'] ?? '')) ?></div></td>
          <td class="text-end text-nowrap"><?= $price($row['previous_price'] ?? null) ?></td>
          <td class="text-end text-nowrap"><?= $price($row['average_previous_5'] ?? null) ?><div class="small text-muted"><?= (int)($row['previous_purchase_count'] ?? 0) ?> pembelian pembanding</div></td>
          <td class="text-end text-nowrap">
          <?php if ($status === 'MISSING_BASIS'): ?><span class="badge text-bg-secondary">Cek konversi</span>
            <?php elseif ($change === null): ?><span class="text-muted">Belum cukup data</span>
            <?php else: ?><span class="badge <?= $badge ?>"><?= $change >= 0 ? '+' : '' ?><?= number_format((float)$change, 1, ',', '.') ?>%</span><?php endif; ?>
          </td>
          <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= html_escape(site_url('purchase/item-price-history') . '?item_id=' . (int)$row['id']) ?>">Riwayat</a></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <style>
    .table-responsive thead th { position: sticky; top: 0; z-index: 2; background: #f8f9fa; }
  </style>
  <?php if ($pages > 1): ?>
    <div class="card-footer bg-white d-flex align-items-center justify-content-between gap-2">
      <span class="small text-muted">Halaman <?= $page ?> dari <?= $pages ?></span>
      <div class="d-flex gap-2"><a class="btn btn-sm btn-outline-secondary <?= $page <= 1 ? 'disabled' : '' ?>" href="<?= html_escape($queryUrl(max(1, $page - 1))) ?>">Sebelumnya</a><a class="btn btn-sm btn-outline-secondary <?= $page >= $pages ? 'disabled' : '' ?>" href="<?= html_escape($queryUrl(min($pages, $page + 1))) ?>">Berikutnya</a></div>
    </div>
  <?php endif; ?>
</div>

<div class="small text-muted mt-2">Rerata dihitung dari maksimal lima transaksi valid sebelum pembelian terbaru. Kenaikan 10% ditandai perhatian, sedangkan 25% atau lebih ditandai drastis. Nilai perbandingan memakai basis harga sesuai jenis barang.</div>
