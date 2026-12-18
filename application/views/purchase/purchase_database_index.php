<?php
$rows = (array)($rows ?? []);
$filters = (array)($filters ?? []);
$page = max(1, (int)($filters['page'] ?? 1));
$perPage = max(1, (int)($per_page ?? 50));
$total = (int)($total ?? 0);
$divisions = (array)($divisions ?? []);
$base = site_url('purchase/database');
$fmt = static fn($v): string => $v === null || $v === '' ? '-' : 'Rp ' . number_format((float)$v, 2, ',', '.');
$url = static function (int $p) use ($base, $filters): string {
    return $base . '?' . http_build_query(['q' => $filters['q'] ?? '', 'online_only' => !empty($filters['online_only']) ? 1 : '', 'division_id' => (int)($filters['division_id'] ?? 0) ?: '', 'page' => $p]);
};
?>
<?php $this->load->view('purchase/_po_sr_tabs', ['po_sr_active' => 'purchase-database']); ?>

<style>
.purchase-db{--pd-ink:#382722;--pd-muted:#846d63;--pd-line:#ead9cf;--pd-red:#8e1b2d;--pd-orange:#f1a72b;color:var(--pd-ink)}
.purchase-db .pd-hero{border-radius:18px;padding:1.15rem 1.3rem;color:#fff!important;background:radial-gradient(circle at 90% 0,rgba(246,174,64,.4),transparent 30%),linear-gradient(120deg,#541b2b,#94263a);box-shadow:0 12px 28px rgba(87,28,38,.16)}
.purchase-db .pd-hero h3,.purchase-db .pd-hero p,.purchase-db .pd-hero .small{color:#fff!important}.purchase-db .pd-hero p{max-width:760px;margin:.35rem 0 0;font-size:.86rem;opacity:.94}
.purchase-db .pd-filter,.purchase-db .pd-grid-wrap{border:1px solid var(--pd-line);border-radius:16px;background:#fff;box-shadow:0 8px 22px rgba(72,45,34,.05)}
.purchase-db .pd-grid-wrap{overflow:hidden}.purchase-db .pd-scroll{max-height:68vh;overflow-y:auto;overflow-x:hidden}
.purchase-db table{width:100%;min-width:0;table-layout:fixed;margin:0;border-collapse:separate;border-spacing:0}
.purchase-db thead th{position:sticky;top:0;z-index:2;color:#fff;background:#702134;border-color:#8a4250;font-size:.68rem;line-height:1.2;white-space:normal;padding:.55rem .35rem}
.purchase-db thead th:nth-child(1){width:16%}.purchase-db thead th:nth-child(2){width:8%}.purchase-db thead th:nth-child(3){width:10%}.purchase-db thead th:nth-child(4){width:10%}.purchase-db thead th:nth-child(5){width:12%}.purchase-db thead th:nth-child(6){width:14%}.purchase-db thead th:nth-child(7){width:7%}.purchase-db thead th:nth-child(8){width:5%}.purchase-db thead th:nth-child(9){width:18%}
.purchase-db tbody td{border-color:#efdfd7;vertical-align:middle;font-size:.74rem;overflow-wrap:anywhere;padding:.45rem .35rem}.purchase-db tbody tr:nth-child(even) td{background:#fff9f5}
.purchase-db .pd-item{font-weight:800}.purchase-db .pd-sub{font-size:.7rem;color:var(--pd-muted)}.purchase-db .pd-id{font-size:.64rem;color:var(--pd-muted);font-variant-numeric:tabular-nums}
.purchase-db .pd-price{font-variant-numeric:tabular-nums;font-weight:800;white-space:normal}.purchase-db .pd-online-best{color:#137548}.purchase-db .pd-switch{width:2.2rem;height:1.2rem;cursor:pointer}
.purchase-db .pd-history-row td{background:#fffaf6!important;padding:1rem 1.2rem}.purchase-db .pd-profile-summary{display:flex;gap:.65rem;flex-wrap:wrap;margin-bottom:.8rem}.purchase-db .pd-profile-chip{border:1px solid var(--pd-line);border-radius:10px;padding:.5rem .7rem;background:#fff;min-width:150px}.purchase-db .pd-profile-chip small{display:block;color:var(--pd-muted);font-size:.65rem;text-transform:uppercase;font-weight:800;letter-spacing:.04em}.purchase-db .pd-price-sub{font-size:.68rem;color:var(--pd-muted);white-space:normal;overflow-wrap:anywhere}.purchase-db .pd-config{background:#fff;color:var(--pd-red);border-color:#fff}
.purchase-db .pd-division{white-space:normal;line-height:1.3}.purchase-db .pd-division-user{font-size:.7rem;color:var(--pd-muted);white-space:normal;line-height:1.3}
.purchase-db .pd-actions{display:flex;justify-content:center;flex-wrap:wrap;gap:.25rem}.purchase-db .pd-actions .btn{font-size:.68rem;padding:.22rem .35rem;white-space:normal}
.purchase-db .pd-badge{font-size:.65rem;border-radius:99px;padding:.28rem .55rem;background:#f8ead2;color:#845415;font-weight:800}
.purchase-db .pd-modal .modal-header{color:white;background:linear-gradient(110deg,#681d30,#a42b3c)}.purchase-db .pd-modal .modal-title{font-weight:850}
.purchase-db .pd-offer{border:1px solid var(--pd-line);border-radius:13px;padding:.75rem;margin-bottom:.6rem;background:#fffdfb}.purchase-db .pd-offer-head{display:flex;justify-content:space-between;gap:.7rem;align-items:flex-start}
@media(max-width:700px){.purchase-db .pd-hero{padding:1rem}.purchase-db .pd-scroll{max-height:62vh}}
</style>

<div class="purchase-db">
  <section class="pd-hero mb-3">
    <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">
      <div><div class="small fw-bold text-uppercase" style="letter-spacing:.12em;color:#ffd17e">Procurement intelligence</div><h3 class="mb-0 mt-1">Database Purchase</h3><p>Setiap barang tampil satu kali. Bandingkan harga purchase terakhir dan HPP, kelola penawaran online, lalu buka riwayat harga langsung dari tabel.</p></div>
      <div class="d-flex align-items-center gap-3"><div class="text-end"><div class="fs-3 fw-bold"><?= number_format($total, 0, ',', '.') ?></div><div class="small">item</div></div><?php if (!empty($can_edit)): ?><a class="btn btn-sm pd-config" href="<?= html_escape(site_url('purchase/database/spreadsheet')) ?>"><i class="ri ri-settings-3-line"></i> Pengaturan Spreadsheet</a><?php endif; ?></div>
    </div>
  </section>

  <form class="pd-filter p-3 mb-3" method="get" action="<?= html_escape($base) ?>">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-5"><label class="form-label small fw-bold">Cari barang / bahan</label><input class="form-control" name="q" value="<?= html_escape((string)($filters['q'] ?? '')) ?>" placeholder="Nama barang, merek, atau kode"></div>
      <div class="col-6 col-md-2"><label class="form-label small fw-bold">Divisi pengguna</label><select class="form-select" name="division_id"><option value="">Semua divisi</option><?php foreach ($divisions as $division): ?><option value="<?= (int)$division['id'] ?>" <?= (int)($filters['division_id'] ?? 0) === (int)$division['id'] ? 'selected' : '' ?>><?= html_escape((string)($division['name'] ?? $division['code'] ?? ('Divisi ' . $division['id']))) ?></option><?php endforeach; ?></select></div>
      <div class="col-6 col-md-2"><label class="form-label small fw-bold">Daftar</label><select class="form-select" name="online_only"><option value="">Semua katalog</option><option value="1" <?= !empty($filters['online_only']) ? 'selected' : '' ?>>Ditandai bisa dibeli online</option></select></div>
      <div class="col-12 col-md-3 d-flex gap-2"><button class="btn btn-danger flex-grow-1">Tampilkan</button><a class="btn btn-outline-secondary" href="<?= html_escape($base) ?>">Reset</a></div>
    </div>
  </form>

  <section class="pd-grid-wrap">
    <div class="pd-scroll"><table class="table table-sm align-middle">
      <thead><tr><th>Barang</th><th>Divisi update</th><th>Divisi pengguna</th><th>Vendor terakhir</th><th>Harga terakhir / HPP</th><th>Penawaran online terbaik</th><th>Update</th><th class="text-center">Online?</th><th class="text-center">Aksi</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="9" class="text-center text-muted py-5">Tidak ada barang katalog untuk filter ini.</td></tr><?php endif; ?>
      <?php foreach ($rows as $row): ?>
        <?php
          $basis = trim((string)($row['content_uom'] ?? '')) !== '' ? (string)$row['content_uom'] : (string)$row['buy_uom'];
          $current = $row['current_unit_price'] !== null ? (float)$row['current_unit_price'] : null;
          $buyPrice = $row['buy_unit_price'] !== null ? (float)$row['buy_unit_price'] : null;
          $hppPrice = $row['hpp_unit_price'] !== null ? (float)$row['hpp_unit_price'] : null;
          $best = $row['lowest_unit_price'] !== null ? (float)$row['lowest_unit_price'] : null;
          $saving = ($current !== null && $current > 0 && $best !== null) ? (($current - $best) / $current * 100) : null;
        ?>
        <tr data-catalog-id="<?= (int)$row['catalog_id'] ?>" data-item-id="<?= (int)($row['item_id'] ?? 0) ?>" data-catalog-name="<?= html_escape((string)$row['catalog_name']) ?>" data-buy-price="<?= $buyPrice !== null ? html_escape((string)$buyPrice) : '' ?>">
          <td><div class="pd-item"><?= html_escape((string)$row['catalog_name']) ?></div><div class="pd-sub"><?= html_escape(trim((string)($row['brand_name'] ?? '')) ?: (string)($row['line_kind'] ?? 'ITEM')) ?> · <?= html_escape((string)$row['buy_uom']) ?><?= (float)($row['content_per_buy'] ?? 0) > 0 ? ' / ' . number_format((float)$row['content_per_buy'], 2, ',', '.') . ' ' . html_escape($basis) : '' ?></div><?php if ((int)($row['master_item_id'] ?? 0) > 0): ?><div class="pd-id">ID Item/Material: <?= (int)$row['master_item_id'] ?></div><?php endif; ?></td>
          <td class="pd-division"><?= html_escape((string)($row['division_update'] ?? '-')) ?></td>
          <td class="pd-division-user"><?php $divisionUsers = (array)($row['division_users'] ?? []); ?><?php if ($divisionUsers): ?><?php foreach ($divisionUsers as $divisionUser): ?><div><?= html_escape((string)$divisionUser) ?></div><?php endforeach; ?><?php else: ?>-<?php endif; ?></td>
          <td><?= html_escape((string)($row['vendor_name'] ?? '') ?: 'Belum tercatat') ?><div class="pd-sub"><?= !empty($row['last_purchase_date']) ? date('d-m-Y', strtotime((string)$row['last_purchase_date'])) : 'Belum ada tanggal purchase' ?></div></td>
          <td><div class="pd-price"><?= $fmt($buyPrice) ?> <span class="pd-price-sub">/ <?= html_escape((string)$row['buy_uom']) ?></span></div><?php if (!empty($row['is_material'])): ?><div class="pd-price-sub">HPP <?= $fmt($hppPrice) ?> / <?= html_escape($basis) ?></div><?php endif; ?></td>
          <td><?php if ($best !== null): ?><div class="pd-price pd-online-best"><?= $fmt($best) ?></div><div class="pd-sub">per <?= html_escape($basis) ?> incl. ongkir · <?= (int)$row['offer_count'] ?> toko<?= $saving !== null ? ' · ' . ($saving >= 0 ? 'hemat ' : 'lebih mahal ') . number_format(abs($saving), 1, ',', '.') . '%' : '' ?></div><?php else: ?><span class="pd-sub">Belum ada penawaran</span><?php endif; ?></td>
          <td><?= !empty($row['last_purchase_date']) ? date('d-m-Y', strtotime((string)$row['last_purchase_date'])) : '-' ?></td>
          <td class="text-center"><input class="form-check-input pd-switch online-eligible" type="checkbox" aria-label="Tandai bisa dibeli online" <?= !empty($row['online_eligible']) ? 'checked' : '' ?> <?= empty($can_edit) ? 'disabled' : '' ?>></td>
          <td><div class="pd-actions"><button type="button" class="btn btn-sm btn-outline-primary js-pd-history" aria-expanded="false"><i class="ri ri-history-line"></i> Rinci</button><button type="button" class="btn btn-sm btn-outline-success js-pd-offers"><i class="ri ri-links-line"></i> Online (<?= (int)$row['offer_count'] ?>)</button></div></td>
        </tr>
        <tr class="pd-history-row" hidden><td colspan="9"><div class="text-muted small">Klik “Rinci” untuk memuat riwayat.</div></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <div class="d-flex justify-content-between align-items-center gap-2 p-3 border-top flex-wrap"><small class="text-muted">Menampilkan <?= count($rows) ?> dari <?= number_format($total,0,',','.') ?> barang · halaman <?= $page ?> / <?= max(1,(int)ceil($total/$perPage)) ?></small><div class="d-flex gap-2"><?php if($page>1): ?><a class="btn btn-sm btn-outline-secondary" href="<?= html_escape($url($page-1)) ?>">Sebelumnya</a><?php endif; ?><?php if($page<(int)ceil($total/$perPage)): ?><a class="btn btn-sm btn-outline-secondary" href="<?= html_escape($url($page+1)) ?>">Berikutnya</a><?php endif; ?></div></div>
  </section>
</div>

<div class="modal fade pd-modal" id="pdOffersModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><div><h5 class="modal-title">Pembanding Belanja Online</h5><div class="small text-white-50" id="pdOfferItemName"></div></div><button class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body">
  <div id="pdOfferList" class="mb-3"></div>
  <form id="pdOfferForm" class="border rounded-3 p-3 bg-light"><input type="hidden" name="catalog_id"><input type="hidden" name="offer_id">
    <div class="d-flex justify-content-between align-items-center mb-2"><strong id="pdOfferFormTitle">Tambah penawaran</strong><button type="button" id="pdOfferReset" class="btn btn-sm btn-outline-secondary">Kosongkan</button></div>
    <div class="row g-2"><div class="col-6 col-md-4"><label class="form-label small">Toko / marketplace</label><input class="form-control" name="shop_name" required maxlength="100" placeholder="Tokopedia"></div><div class="col-6 col-md-8"><label class="form-label small">Judul listing (opsional)</label><input class="form-control" name="listing_title" maxlength="180"></div>
    <div class="col-12"><label class="form-label small">Link produk</label><input class="form-control" type="url" name="product_url" required placeholder="https://..."></div>
    <div class="col-4"><label class="form-label small">Harga listing</label><input class="form-control" type="number" min="0.01" step="0.01" name="price" required></div><div class="col-4"><label class="form-label small">Ongkir</label><input class="form-control" type="number" min="0" step="0.01" name="shipping_fee" value="0"></div><div class="col-4"><label class="form-label small">Isi kemasan (basis item)</label><input class="form-control" type="number" min="0.0001" step="0.0001" name="package_content_qty" value="1" required></div>
    <div class="col-12"><label class="form-label small">Catatan</label><input class="form-control" name="notes" maxlength="255" placeholder="Varian, minimum order, atau info lain"></div><div class="col-12 text-end"><button class="btn btn-success" type="submit">Simpan penawaran</button></div></div>
  </form>
  <div class="small text-muted mt-2">Harga dibandingkan sebagai (harga listing + ongkir) ÷ isi kemasan, lalu disetarakan dengan basis satuan katalog.</div>
</div></div></div></div>

<script>
(function(){
  const base='<?= html_escape(site_url('purchase/database')) ?>';
  const csrf='<?= html_escape((string)($purchase_database_csrf ?? '')) ?>';
  const canDelete=<?= !empty($can_delete) ? 'true' : 'false' ?>;
  const canManage=<?= (!empty($can_create) || !empty($can_edit)) ? 'true' : 'false' ?>;
  const canEditOffers=<?= !empty($can_edit) ? 'true' : 'false' ?>;
  const offersModal=window.bootstrap?.Modal ? new window.bootstrap.Modal(document.getElementById('pdOffersModal')) : null;
  const esc=(v)=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
  const money=(v)=>'Rp '+Number(v||0).toLocaleString('id-ID',{minimumFractionDigits:2,maximumFractionDigits:2});
  const request=async(url,options={})=>{const r=await fetch(url,{credentials:'same-origin',...options});const d=await r.json();if(!r.ok||!d.ok)throw new Error(d.message||'Permintaan gagal');return d;};
  const post=async(url,body)=>request(url,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','X-Purchase-Mutation-Csrf':csrf},body:new URLSearchParams(body)});
  document.querySelectorAll('.online-eligible').forEach(el=>el.addEventListener('change',async function(){const row=this.closest('tr');this.disabled=true;try{await post(base+'/eligibility',{catalog_id:row.dataset.catalogId,online_eligible:this.checked?'1':'0'});}catch(e){this.checked=!this.checked;alert(e.message);}finally{this.disabled=false;}}));
  document.querySelectorAll('.js-pd-history').forEach(btn=>btn.addEventListener('click',async()=>{const row=btn.closest('tr'),detail=row.nextElementSibling;const opening=detail.hidden;detail.hidden=!opening;btn.setAttribute('aria-expanded',opening?'true':'false');btn.innerHTML=opening?'<i class="ri ri-arrow-up-s-line"></i> Tutup':'<i class="ri ri-history-line"></i> Rinci';if(!opening||detail.dataset.loaded==='1')return;detail.querySelector('td').innerHTML='<div class="text-muted small py-2">Memuat profil dan riwayat purchase...</div>';try{const d=await request(base+'/history?catalog_id='+encodeURIComponent(row.dataset.catalogId)),c=d.catalog||{},qty=Number(c.content_per_buy||0),qtyText=qty?qty.toLocaleString('id-ID',{maximumFractionDigits:4}):'-',content=[qtyText,c.content_uom||''].filter(Boolean).join(' '),buyUom=c.buy_uom||'',price=row.dataset.buyPrice?money(row.dataset.buyPrice):'Harga belum tercatat',profileName=c.profile_item_name||c.catalog_name||row.dataset.catalogName;const profile='<div class="pd-profile-summary"><div class="pd-profile-chip"><small>Profil item / bahan</small><strong>'+esc(profileName)+'</strong>'+(c.brand_name?'<div class="small text-muted">'+esc(c.brand_name)+'</div>':'')+(c.line_description?'<div class="small text-muted">'+esc(c.line_description)+'</div>':'')+'</div><div class="pd-profile-chip"><small>Harga terakhir mendapat isi</small><strong>'+esc(price)+(qty?' → '+esc(content)+(buyUom?' (1 '+esc(buyUom)+')':''):'')+'</strong></div></div>';const history=d.rows.length?'<div class="fw-bold mb-2">Riwayat harga · '+esc(row.dataset.catalogName)+'</div><div class="table-responsive"><table class="table table-sm mb-2"><thead><tr><th>Tanggal</th><th>Vendor</th><th>Qty</th><th>Harga / beli</th><th>HPP / satuan isi</th></tr></thead><tbody>'+d.rows.map(x=>'<tr><td>'+esc((x.movement_date||'-').slice(0,10))+'</td><td>'+esc(x.vendor_name||'-')+'</td><td>'+esc(x.qty_buy_delta||'-')+' '+esc(x.buy_uom||'')+'</td><td>'+money(x.price_per_buy)+'</td><td>'+money(x.unit_cost)+' / '+esc(x.content_uom||x.buy_uom||'unit')+'</td></tr>').join('')+'</tbody></table></div><div class="small text-muted">'+d.total+' transaksi tercatat.</div>':'<div class="alert alert-light mb-0">Belum ada riwayat purchase untuk barang ini.</div>';detail.querySelector('td').innerHTML=profile+history;detail.dataset.loaded='1';}catch(e){detail.querySelector('td').innerHTML='<div class="alert alert-danger mb-0">Riwayat gagal dimuat: '+esc(e.message)+'</div>';}}));
  const form=document.getElementById('pdOfferForm');
  if(!canManage)form.hidden=true;
  const reset=()=>{form.reset();form.elements.offer_id.value='';form.elements.shipping_fee.value='0';form.elements.package_content_qty.value='1';document.getElementById('pdOfferFormTitle').textContent='Tambah penawaran';};
  const loadOffers=async(catalogId)=>{const d=await request(base+'/offers/'+catalogId);const host=document.getElementById('pdOfferList');if(!d.offers.length){host.innerHTML='<div class="alert alert-light">Belum ada tautan online. Tambahkan satu atau beberapa toko di form.</div>';return;}host.innerHTML=d.offers.map(o=>{const edit=canEditOffers?'<button type="button" class="btn btn-sm btn-outline-primary js-edit-offer">Edit</button>':'';const del=canDelete?'<button type="button" class="btn btn-sm btn-outline-danger js-delete-offer">Hapus</button>':'';return '<article class="pd-offer"><div class="pd-offer-head"><div><strong>'+esc(o.shop_name)+'</strong>'+(o.listing_title?'<div class="small">'+esc(o.listing_title)+'</div>':'')+'<div class="small text-muted">'+money(o.price)+' + ongkir '+money(o.shipping_fee)+' · isi '+esc(o.package_content_qty)+' · <strong>'+money(o.normalized_unit_price)+' / basis</strong></div><a href="'+esc(o.product_url)+'" target="_blank" rel="noopener noreferrer">Buka produk <i class="ri-external-link-line"></i></a>'+(o.notes?'<div class="small text-muted">'+esc(o.notes)+'</div>':'')+'</div><div class="d-flex gap-1">'+edit+del+'</div></div><div class="d-none" data-offer="'+esc(JSON.stringify(o))+'"></div></article>';}).join('');
    host.querySelectorAll('.js-edit-offer').forEach(b=>b.onclick=()=>{const o=JSON.parse(b.closest('.pd-offer').querySelector('[data-offer]').dataset.offer);reset();for(const k of ['catalog_id','offer_id','shop_name','listing_title','product_url','price','shipping_fee','package_content_qty','notes'])form.elements[k].value=o[k]??'';document.getElementById('pdOfferFormTitle').textContent='Edit penawaran';form.scrollIntoView({behavior:'smooth',block:'nearest'});});
    host.querySelectorAll('.js-delete-offer').forEach(b=>b.onclick=async()=>{const o=JSON.parse(b.closest('.pd-offer').querySelector('[data-offer]').dataset.offer);if(!confirm('Nonaktifkan tautan penawaran ini?'))return;try{await post(base+'/offer/delete',{offer_id:o.id});await loadOffers(catalogId);location.reload();}catch(e){alert(e.message);}});
  };
  document.querySelectorAll('.js-pd-offers').forEach(btn=>btn.addEventListener('click',async()=>{if(!offersModal){alert('Komponen dialog belum termuat. Muat ulang halaman dan coba kembali.');return;}const row=btn.closest('tr'),id=row.dataset.catalogId;document.getElementById('pdOfferItemName').textContent=row.dataset.catalogName;form.elements.catalog_id.value=id;reset();form.elements.catalog_id.value=id;offersModal.show();document.getElementById('pdOfferList').innerHTML='<div class="text-muted">Memuat penawaran...</div>';try{await loadOffers(id);}catch(e){document.getElementById('pdOfferList').innerHTML='<div class="alert alert-danger">'+esc(e.message)+'</div>';}}));
  document.getElementById('pdOfferReset').addEventListener('click',reset);
  form.addEventListener('submit',async e=>{e.preventDefault();const button=form.querySelector('[type=submit]');button.disabled=true;try{await post(base+'/offer/save',Object.fromEntries(new FormData(form)));await loadOffers(form.elements.catalog_id.value);reset();location.reload();}catch(err){alert(err.message);}finally{button.disabled=false;}});
}());
</script>
