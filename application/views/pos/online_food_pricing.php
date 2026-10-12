<?php
$filters = is_array($filters ?? null) ? $filters : [];
$rows = is_array($list['rows'] ?? null) ? $list['rows'] : [];
$options = is_array($options ?? null) ? $options : [];
$platformSettings = is_array($platform_settings ?? null) ? $platform_settings : [];
$labels = ['grab' => 'GrabFood', 'shopee' => 'ShopeeFood', 'gofood' => 'GoFood'];
$fmt = static function ($n): string { return 'Rp ' . number_format((float)$n, 0, ',', '.'); };
$renderRows = static function () use ($rows, $fmt): void {
    foreach ($rows as $row):
        $packsJson = json_encode($row['packaging'] ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
        $packs = (array)($row['packaging'] ?? []);
        $defaultPackId = (int)($packs[0]['id'] ?? 0);
        ?>
        <tr data-price="<?php echo (float)$row['selling_price']; ?>" data-hpp="<?php echo (float)$row['hpp_live_total']; ?>" data-hpp-complete="<?php echo (int)$row['hpp_live_complete']; ?>" data-packs="<?php echo html_escape((string)$packsJson); ?>" data-product-id="<?php echo (int)$row['id']; ?>">
          <td class="ofp-product"><strong><?php echo html_escape((string)$row['product_name']); ?></strong><small><?php echo html_escape((string)($row['division_name'] ?? 'Tanpa divisi')); ?></small></td>
          <td class="ofp-money"><strong><?php echo $fmt($row['selling_price']); ?></strong><small>HPP Live <?php echo $fmt($row['hpp_live_total']); ?></small><small class="ofp-source"><?php echo html_escape((string)$row['hpp_live_source']); ?></small></td>
          <td class="ofp-pack"><select class="form-select form-select-sm" data-pack-select><option value="">Tanpa packaging</option><?php foreach ($packs as $index => $pack): ?><option value="<?php echo (int)$pack['id']; ?>" <?php echo (int)$pack['id'] === $defaultPackId ? 'selected' : ''; ?>><?php echo html_escape((string)$pack['name']); ?> · <?php echo $fmt($pack['price']); ?></option><?php endforeach; ?></select><small data-pack-detail></small></td>
          <td class="ofp-total"><strong data-total><?php echo $fmt($row['selling_price']); ?></strong><small data-hpp-total>HPP + packaging <?php echo $fmt($row['hpp_live_total']); ?></small></td>
          <?php foreach (['grab', 'shopee', 'gofood'] as $key): ?>
            <td class="ofp-result" data-platform-cell="<?php echo $key; ?>"><strong data-list-price>-</strong><small data-cash>-</small><small data-delta>-</small><small data-detail></small></td>
          <?php endforeach; ?>
        </tr>
    <?php endforeach;
};
?>
<style>
  .ofp .ofp-hero h4{color:#fff!important}
  .ofp-pane-settings{flex:0 0 auto;margin-bottom:.3rem}.ofp-pane-settings .ofp-rate-grid{align-items:stretch}.ofp-pane-settings .ofp-toolbar{margin-top:.3rem}
  .ofp-table-scroll{display:block;flex:1 1 0%;height:0;min-height:180px;overflow:auto;overscroll-behavior:contain}
  .ofp{--ink:#282e2a;--muted:#747a74;--line:#e7e1d7;--leaf:#1b654f;color:var(--ink);height:100%;min-height:0;flex:1 1 auto;display:flex;flex-direction:column;gap:.45rem;overflow:hidden}
  .ofp-card{background:#fff;border:1px solid var(--line);border-radius:16px;box-shadow:0 10px 25px rgba(42,39,31,.05)}
  .ofp-hero{flex:0 0 auto;padding:.8rem 1.15rem;background:linear-gradient(115deg,#173e36,#27745a 62%,#d2a74b);color:#fff;position:relative;overflow:hidden}.ofp-hero:after{content:"";position:absolute;right:-45px;top:-115px;width:250px;height:250px;border:1px solid #ffffff30;border-radius:50%;box-shadow:0 0 0 30px #ffffff0c,0 0 0 65px #ffffff0b}.ofp-hero h4{color:#fff;font-weight:900;margin:0 0 .15rem;letter-spacing:-.03em;font-size:1.12rem}.ofp-hero .ofp-muted{color:#ffffffdb;max-width:1000px}
  .ofp-muted{font-size:.77rem;color:var(--muted);line-height:1.4}.ofp-pad{padding:.65rem .8rem}.ofp-settings-intro{flex:0 0 auto;padding:.45rem .75rem}.ofp-title{font-weight:900;font-size:.94rem;margin:0 0 .15rem}.ofp-rate-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.4rem}.ofp-rate{border:1px solid var(--line);border-radius:10px;padding:.38rem .5rem;background:#fffdfa;min-width:0}.ofp-rate h6{font-weight:900;margin:0 0 .25rem;font-size:.78rem}.ofp-label{display:block;font-size:.65rem;font-weight:850;color:#606760;margin:0 0 .12rem}.ofp-rate .form-control,.ofp-rate .form-select{padding:.25rem .4rem;min-height:30px;font-size:.76rem}.ofp-filter{display:grid;grid-template-columns:minmax(180px,2fr) minmax(150px,1fr) minmax(140px,1fr) auto auto;gap:.5rem;align-items:end}.ofp-filter .form-control,.ofp-filter .form-select{min-height:34px;padding:.35rem .5rem;font-size:.8rem}
  .ofp-results{flex:1 1 0;min-height:0;display:flex;flex-direction:column;overflow:hidden}.ofp-tabs{display:flex;gap:.4rem;border-bottom:1px solid var(--line);margin-bottom:.35rem;flex:0 0 auto}.ofp-tab{border:0;background:transparent;padding:.42rem .72rem;font-weight:850;color:#72766e;border-bottom:3px solid transparent}.ofp-tab.active{color:var(--leaf);border-color:var(--leaf)}.ofp-pane{display:none}.ofp-pane.active{display:flex;flex:1 1 0%;min-height:0;flex-direction:column;overflow:hidden}.ofp-pane-tools{flex:0 0 auto;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.4rem;margin-bottom:.3rem}.ofp-table-scroll{flex:1 1 0%;height:0;min-height:180px;overflow:auto;border:1px solid var(--line);border-radius:10px;overscroll-behavior:contain}.ofp-table{margin:0;min-width:1040px;white-space:normal;font-size:.76rem}.ofp-table th{position:sticky;top:0;z-index:3;background:#ede6d9;color:#3c453e;font-size:.68rem;text-transform:uppercase;letter-spacing:.025em;vertical-align:middle}.ofp-table td{vertical-align:middle;border-color:#ebe6de}.ofp-table tbody tr:nth-child(even){background:#f5f6f3}.ofp-table tbody tr:hover{background:#edf5ee}.ofp-table small{display:block;color:var(--muted);font-size:.67rem;margin-top:.12rem;line-height:1.23}.ofp-table .ofp-product{min-width:175px}.ofp-table .ofp-product strong{display:block}.ofp-table .ofp-product small{color:#52715e}.ofp-table .ofp-money,.ofp-total{min-width:125px}.ofp-table .ofp-pack{min-width:175px}.ofp-table .ofp-pack .form-select{min-width:165px;font-size:.72rem;padding:.35rem}.ofp-result{min-width:150px;text-align:right}.ofp-result strong{display:block;font-size:.84rem;color:#155e48;white-space:nowrap}.ofp-result [data-cash]{color:#353f37!important}.ofp-delta-positive{color:#16834e!important;font-weight:850}.ofp-delta-negative{color:#bf2638!important;font-weight:850}.ofp-source{font-style:italic}
  .ofp-toolbar{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;justify-content:space-between}.ofp-pane-settings{flex:0 0 auto;margin-bottom:.3rem}.ofp-pane-settings .ofp-rate-grid{align-items:stretch}.ofp-pane-settings .ofp-toolbar{margin-top:.3rem}.ofp-note{padding:.38rem .55rem;background:#f5f2e9;border-radius:8px;color:#675d48;font-size:.7rem;line-height:1.3}.ofp-promo-area{max-height:92px;overflow:auto;flex:0 0 auto}.ofp-pager{flex:0 0 auto}
  @media(max-width:900px){.ofp-rate-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.ofp-filter{grid-template-columns:repeat(2,minmax(0,1fr))}}
  @media(max-width:1199.98px){.content-wrapper:has(.ofp){height:calc(100dvh - 60px)}}
  @media(max-width:600px){.ofp-pad{padding:.5rem}.ofp-filter{grid-template-columns:1fr 1fr}.ofp-hero{padding:.55rem .75rem}.ofp-rate-grid{grid-template-columns:repeat(3,minmax(185px,1fr));overflow-x:auto}.ofp-pane-settings .ofp-rate-grid{overflow-x:auto}.ofp{gap:.35rem}.ofp-results{padding:.45rem!important}.ofp-table-scroll{min-height:140px}}
</style>
<style>
  .ofp{gap:.28rem}
  .ofp-hero{padding:.45rem .8rem}
  .ofp-hero h4{font-size:1rem;margin-bottom:0}
  .ofp-hero .ofp-muted{font-size:.69rem;line-height:1.2}
  .ofp-settings-intro{padding:.28rem .55rem;min-height:0}
  .ofp-card.ofp-pad{padding:.45rem .55rem}
  .ofp-filter{gap:.35rem;margin-bottom:.35rem!important}
  .ofp-filter .form-control,.ofp-filter .form-select{min-height:30px;padding:.25rem .45rem}
  .ofp-tabs{margin-bottom:.2rem}
  .ofp-tab{padding:.3rem .6rem}
  .ofp-rate{padding:.25rem .4rem}
  .ofp-rate h6{font-size:.72rem;margin-bottom:.12rem}
  .ofp-rate .form-control,.ofp-rate .form-select{min-height:27px;padding:.15rem .35rem}
  .ofp-table-scroll{min-height:260px}
  .ofp-table{table-layout:auto;min-width:1160px;font-size:.72rem}
  .ofp-table th,.ofp-table td{padding:.38rem .45rem}
  .ofp-table td{line-height:1.2}
  .ofp-table .ofp-product{min-width:205px;max-width:255px}
  .ofp-table .ofp-product strong{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;overflow-wrap:anywhere}
  .ofp-table .ofp-product small,.ofp-table .ofp-money small,.ofp-table .ofp-total small,.ofp-table .ofp-result small{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:1;overflow:hidden;overflow-wrap:anywhere}
  .ofp-table .ofp-money,.ofp-table .ofp-total{min-width:130px}
  .ofp-table .ofp-pack{min-width:210px;max-width:260px}
  .ofp-table .ofp-pack .form-select{min-width:195px;max-width:100%;white-space:normal}
  .ofp-result{min-width:155px}
  .ofp-result small{max-width:220px;margin-left:auto;overflow-wrap:anywhere}
  .ofp-pane-tools{margin-bottom:.18rem}
  .ofp-pager{margin-top:.15rem!important}
  @media(max-width:700px){.ofp-hero{padding:.4rem .6rem}.ofp-hero .ofp-muted{max-width:100%;}.ofp-settings-intro{align-items:flex-start!important;gap:.3rem}.ofp-table-scroll{min-height:200px}.ofp-table{min-width:1080px}}
</style>
<style>
  html:has(.ofp),body:has(.ofp){height:auto!important;min-height:100%!important;overflow-x:hidden!important;overflow-y:auto!important}
  .layout-wrapper:has(.ofp){display:block!important;height:auto!important;min-height:100dvh!important;overflow:visible!important}
  .layout-container:has(.ofp){display:block!important;height:auto!important;min-height:100dvh!important;overflow:visible!important}
  .layout-page:has(.ofp){display:block!important;width:auto!important;height:auto!important;min-height:100dvh!important;margin-left:280px!important;overflow:visible!important}
  .content-wrapper:has(.ofp){display:block!important;height:auto!important;min-height:calc(100dvh - 68px)!important;max-height:none!important;overflow:visible!important;animation:none!important;transform:none!important}
  .finance-page-shell:has(.ofp){display:block!important;height:auto!important;min-height:0!important;overflow:visible!important;transform:none!important;padding-block:.65rem!important}
  .ofp{height:auto!important;min-height:0!important;flex:none!important;overflow:visible!important}
  .ofp-results{display:block!important;flex:none!important;min-height:0!important;overflow:visible!important}
  .ofp-pane.active{display:flex!important;flex-direction:column;height:calc(100dvh + 140px);min-height:500px;overflow:visible!important}
  .ofp-pane-tools,.ofp-pane-settings,.ofp-note,.ofp-toolbar,.ofp-pager{flex:0 0 auto}
  .ofp-table-scroll{display:block;flex:1 1 auto;height:0!important;max-height:none!important;min-height:100px!important;overflow:auto!important;overscroll-behavior:auto}
  .ofp-table-scroll{position:relative;isolation:isolate;scrollbar-gutter:stable both-edges;overflow-y:scroll!important}
  .ofp-table{border-collapse:separate!important;border-spacing:0!important}
  .ofp-table thead{position:sticky;top:0;z-index:19}
  .ofp-table thead th{position:sticky!important;top:0;z-index:20;background:#ede6d9!important;background-clip:padding-box;box-shadow:0 1px 0 #cfc6b8}
  .ofp-table th:nth-child(4),.ofp-table td.ofp-total{width:165px;min-width:165px}
  .ofp-table td.ofp-total strong,.ofp-table td.ofp-total small{white-space:nowrap}
  .ofp-result{min-width:220px}
  .ofp-table .ofp-result small{max-width:none!important;white-space:normal;-webkit-line-clamp:2}
  .content-wrapper:has(.ofp) .content-footer{position:relative}
  @media(max-width:1199.98px){.layout-page:has(.ofp){margin-left:0!important;width:100%!important}.ofp-pane.active{height:calc(100dvh + 220px)}}
  .ofp-settings-layout{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.55rem;align-items:stretch}
  .ofp-rate-grid{grid-template-columns:repeat(3,minmax(0,1fr));min-width:0}
  .ofp-rate .row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.35rem;margin:0}
  .ofp-rate .row>[class*="col-"]{width:auto;padding:0}
  .ofp-settings-actions{display:flex;flex-direction:column;justify-content:center;align-items:stretch;gap:.35rem;min-width:155px}
  .ofp-settings-actions .btn{white-space:nowrap}
  .ofp-settings-actions [data-ofp-recalc-status]{max-width:155px;text-align:center}
  .ofp-pane-settings{margin-bottom:.45rem}
  .ofp-pane-settings .ofp-toolbar{display:none}
  @media(max-width:850px){.ofp-settings-layout{grid-template-columns:1fr}.ofp-rate-grid{grid-template-columns:repeat(3,minmax(190px,1fr));overflow-x:auto}.ofp-settings-actions{flex-direction:row;justify-content:flex-start;align-items:center;flex-wrap:wrap}.ofp-settings-actions [data-ofp-recalc-status]{max-width:none}.ofp-result{min-width:205px}}
  @media(max-width:700px){.ofp-pane.active{height:calc(100dvh + 220px);min-height:600px}.ofp-table-scroll{min-height:90px!important}}
  @media(max-height:650px){.ofp-pane.active{height:calc(100dvh + 110px);min-height:430px}}
  @media(max-width:600px){.ofp-settings-actions{position:sticky;left:0;background:#fff;padding:.35rem 0}}
</style>

<div class="container-xxl py-2 ofp">
  <header class="ofp-card ofp-hero"><h4>Harga Ideal Online Food</h4><div class="ofp-muted">Kalkulator harga marketplace terpisah dari Online Food mandiri Namua. Pengaturan berlaku massal untuk produk aktif; HPP menggunakan resolver live POS dan menandai fallback bila recipe live belum lengkap.</div></header>
  <?php if ($this->session->flashdata('success')): ?><div class="alert alert-success py-2 mb-0"><?php echo html_escape((string)$this->session->flashdata('success')); ?></div><?php endif; ?>
  <?php if ($this->session->flashdata('error')): ?><div class="alert alert-danger py-2 mb-0"><?php echo html_escape((string)$this->session->flashdata('error')); ?></div><?php endif; ?>

  <section class="ofp-card ofp-pad ofp-results">
    <form method="get" action="<?php echo site_url('pos/online-food/pricing'); ?>" class="ofp-filter mb-2">
      <div><label class="ofp-label" for="ofp_q">Cari produk</label><input class="form-control" id="ofp_q" name="q" value="<?php echo html_escape((string)($filters['q'] ?? '')); ?>" placeholder="Nama produk"></div>
      <div><label class="ofp-label" for="ofp_division">Divisi</label><select class="form-select" id="ofp_division" name="division_id"><option value="0">Semua divisi</option><?php foreach (($options['divisions'] ?? []) as $item): ?><option value="<?php echo (int)$item['id']; ?>" <?php echo (int)($filters['division_id'] ?? 0) === (int)$item['id'] ? 'selected' : ''; ?>><?php echo html_escape((string)$item['name']); ?></option><?php endforeach; ?></select></div>
      <div><label class="ofp-label" for="ofp_visibility">Produk</label><select class="form-select" id="ofp_visibility" name="visibility"><option value="ALL">Semua aktif</option><option value="ONLINE" <?php echo ($filters['visibility'] ?? '') === 'ONLINE' ? 'selected' : ''; ?>>Aktif online</option></select></div>
      <div class="d-flex gap-2"><button class="btn btn-sm btn-primary">Filter</button><a class="btn btn-sm btn-outline-secondary" href="<?php echo site_url('pos/online-food/pricing'); ?>">Reset filter</a></div>
    </form>
    <div class="ofp-tabs" role="tablist"><button type="button" class="ofp-tab active" data-tab="default">Harga Default</button><button type="button" class="ofp-tab" data-tab="promo">Simulasi Promo</button><button type="button" class="ofp-tab" data-tab="safe">Harga Aman / BEP</button></div>
    <?php foreach (['default' => 'Harga Pasang Default', 'promo' => 'Harga untuk Menjaga Net saat Promo', 'safe' => 'Harga Minimum agar Net Menutup HPP Live'] as $tab => $title): ?>
      <div class="ofp-pane <?php echo $tab === 'default' ? 'active' : ''; ?>" data-pane="<?php echo $tab; ?>">
        <?php $tabRates = is_array($platformSettings[$tab] ?? null) ? $platformSettings[$tab] : []; ?>
        <form method="post" class="ofp-pane-settings">
          <div class="ofp-settings-layout"><div class="ofp-rate-grid">
            <?php foreach ($labels as $key => $label): $rate = $tabRates[$key] ?? ['fee' => $key === 'shopee' ? 25 : 10, 'markup' => 12, 'fee_basis' => 'LIST']; ?>
              <section class="ofp-rate"><h6><?php echo html_escape($label); ?></h6><div class="row g-2 align-items-end">
                <?php if ($tab === 'default' && $key !== 'shopee'): ?><div class="col-4"><label class="ofp-label" for="markup_<?php echo $tab . '_' . $key; ?>">Markup (%)</label><input class="form-control ofp-markup" id="markup_<?php echo $tab . '_' . $key; ?>" name="settings[<?php echo $tab; ?>][<?php echo $key; ?>][markup]" type="number" min="0" max="500" step="0.01" value="<?php echo html_escape((string)$rate['markup']); ?>"></div><?php endif; ?>
                <div class="col-6"><label class="ofp-label" for="fee_<?php echo $tab . '_' . $key; ?>"><?php echo $key === 'shopee' ? 'Potongan gabungan ShopeeFood (%)' : 'Potongan efektif sampai cair (%)'; ?></label><input class="form-control ofp-fee" id="fee_<?php echo $tab . '_' . $key; ?>" name="settings[<?php echo $tab; ?>][<?php echo $key; ?>][fee]" type="number" min="0" max="100" step="0.01" value="<?php echo html_escape((string)$rate['fee']); ?>"></div>
                <?php if ($key === 'shopee'): ?><div class="col-6 ofp-muted">Dari harga jual, termasuk biaya dan pajak. Harga pasang dihitung otomatis agar target cair tercapai.</div><?php elseif ($tab === 'promo'): ?><div class="col-6"><label class="ofp-label" for="basis_<?php echo $tab . '_' . $key; ?>">Potongan dihitung dari</label><select class="form-select ofp-basis" id="basis_<?php echo $tab . '_' . $key; ?>" name="settings[<?php echo $tab; ?>][<?php echo $key; ?>][fee_basis]"><option value="LIST" <?php echo ($rate['fee_basis'] ?? 'LIST') === 'LIST' ? 'selected' : ''; ?>>Harga pasang</option><option value="AFTER_PROMO" <?php echo ($rate['fee_basis'] ?? '') === 'AFTER_PROMO' ? 'selected' : ''; ?>>Harga setelah diskon</option></select></div><?php endif; ?>
              </div></section>
            <?php endforeach; ?>
          </div><div class="ofp-settings-actions"><button class="btn btn-sm btn-outline-success" type="submit">Simpan pengaturan</button><button type="button" class="btn btn-sm btn-outline-primary" data-ofp-recalculate>Hitung ulang</button><span class="ofp-muted" data-ofp-recalc-status aria-live="polite"></span></div></div>
        </form>
        <?php if ($tab === 'promo'): ?>
          <div class="ofp-note mb-1">Masukkan diskon promo dan porsi yang ditanggung merchant. Harga pasang dihitung mundur agar uang cair minimal menutup Harga + Packaging. Potongan efektif penyedia sudah mencakup komponen biaya/pajak dari settlement; tidak ditambahkan lagi sebagai pajak terpisah.</div>
          <div class="ofp-toolbar mb-1"><span class="ofp-muted">Diskon promo diterapkan berurutan; harga dihitung untuk setiap produk dan penyedia.</span><button type="button" class="btn btn-sm btn-outline-success" id="ofp_add_promo">+ Tambah promo</button></div><div class="ofp-promo-area" id="ofp_promos"></div>
        <?php elseif ($tab === 'safe'): ?>
          <div class="ofp-note mb-1">Harga impas agar uang cair menutup HPP live + HPP packaging. ShopeeFood menggunakan satu potongan gabungan termasuk biaya dan pajak. Biaya tambahan di luar potongan yang diisi belum diperhitungkan.</div>
        <?php endif; ?>
        <div class="ofp-pane-tools"><strong><?php echo html_escape($title); ?> <span class="ofp-muted">(<?php echo count($rows); ?> produk)</span></strong><label class="ofp-muted">Baris <select class="form-select form-select-sm d-inline-block ms-1 ofp-page-size" style="width:auto"><option>25</option><option selected>50</option><option>100</option><option value="all">Semua</option></select></label><?php if ($tab === 'promo'): ?><label class="ofp-muted">Pembulatan <select class="form-select form-select-sm d-inline-block ms-1" style="width:auto" id="ofp_rounding"><option value="1">Rp1</option><option value="100">Rp100</option><option value="500" selected>Rp500</option><option value="1000">Rp1.000</option></select></label><?php endif; ?></div>
        <div class="ofp-table-scroll"><table class="table ofp-table"><thead><tr><th>Produk / Divisi</th><th>Harga / HPP Live</th><th>Packaging</th><th>Harga Total</th><?php foreach ($labels as $key => $label): ?><th class="text-end"><?php echo html_escape($label); ?></th><?php endforeach; ?></tr></thead><tbody class="ofp-body"><?php $renderRows(); ?></tbody></table></div>
        <div class="ofp-pager ofp-muted mt-1"></div>
      </div>
    <?php endforeach; ?>
    <div class="ofp-muted mt-2">Sumber syarat: <a href="https://www.grab.com/id/merchant/food/merchant-terms/" target="_blank" rel="noopener">Grab merchant</a>, <a href="https://help.shopee.co.id/portal/1/article/157929-Bagaimana-cara-mendapatkan-Faktur-Biaya-Layanan-dan-Iklan-untuk-Merchant-ShopeeFood" target="_blank" rel="noopener">invoice ShopeeFood</a>, <a href="https://www.gojek.com/id-id/terms-and-condition/gofood-sop" target="_blank" rel="noopener">GoFood merchant</a>. Persentase potongan efektif mengikuti pengaturan dan settlement masing-masing merchant.</div>
  </section>
</div>

<script src="<?php echo base_url('assets/js/online-food-pricing-calc.js'); ?>?v=20261006f"></script>
<script>
(() => {
  const calc=window.OnlineFoodPricingCalc, keys=['grab','shopee','gofood'];
  const money=n=>'Rp '+new Intl.NumberFormat('id-ID',{maximumFractionDigits:0}).format(Math.max(0,Math.round(Number(n)||0)));
  const signed=n=>(Number(n)>=0?'+ ':'− ')+money(Math.abs(Number(n)||0));
  const setting=(mode,key,field)=>{const input=document.getElementById(`${field}_${mode}_${key}`);return input?input.value:'';};
  const fees=mode=>Object.fromEntries(keys.map(k=>[k,Math.min(100,Math.max(0,Number(setting(mode,k,'fee'))||0))]));
  const markups=mode=>Object.fromEntries(keys.map(k=>[k,Math.max(0,Number(setting(mode,k,'markup'))||0)]));
  const bases=mode=>Object.fromEntries(keys.map(k=>[k,k==='shopee'?'LIST':setting(mode,k,'basis')||'LIST']));
  const promos=()=>[...document.querySelectorAll('.ofp-promo-row')].map(row=>({name:row.querySelector('[data-name]').value.trim(),kind:row.querySelector('[data-kind]').value,value:Number(row.querySelector('[data-value]').value)||0,merchant:Number(row.querySelector('[data-merchant]').value)||0}));
  function packList(row){try{return JSON.parse(row.dataset.packs||'[]');}catch(e){return[];}}
  function selectedPack(row){const select=row.querySelector('[data-pack-select]');return packList(row).find(p=>String(p.id)===select.value)||{price:0,cost:0,name:''};}
  function updateRow(row,mode){
    const base=Number(row.dataset.price)||0,hppLive=Number(row.dataset.hpp)||0,pack=selectedPack(row),total=base+Number(pack.price||0),hpp=hppLive+Number(pack.cost||0),feesByPlatform=fees(mode),markupByPlatform=markups(mode),feeBases=bases(mode),activePromos=mode==='promo'?promos():[];
    row.querySelector('[data-total]').textContent=money(total);row.querySelector('[data-hpp-total]').textContent='HPP + packaging '+money(hpp);
    row.querySelector('[data-pack-detail]').textContent=pack.name?`Jual ${money(pack.price)} · HPP ${money(pack.cost)}`:'Tanpa packaging';
    const defaultMarkups=markups('default');
    for(const key of keys){
      const cell=row.querySelector(`[data-platform-cell="${key}"]`),fee=feesByPlatform[key],markup=markupByPlatform[key];
      let listPrice=calc.roundUp(total*(1+markup/100),500),result=calc.evaluate(listPrice,fee,'LIST',[]);
      if(mode==='promo'){
        listPrice=activePromos.length?calc.solvePrice(total,fee,feeBases[key],activePromos,Number(document.getElementById('ofp_rounding').value)||500):calc.roundUp(total*(1+defaultMarkups[key]/100),Number(document.getElementById('ofp_rounding').value)||500);
        result=listPrice===null?null:calc.evaluate(listPrice,fee,feeBases[key],activePromos);
      }
      if(mode==='safe'){
        listPrice=hpp>0?calc.solvePrice(hpp,fee,'LIST',[],500):null;
        result=listPrice===null?null:calc.evaluate(listPrice,fee,'LIST',[]);
      }
      if(key==='shopee'){
        const target=mode==='safe'?hpp:total,step=mode==='promo'?(Number(document.getElementById('ofp_rounding').value)||500):500;
        listPrice=mode==='safe'&&hpp<=0?null:calc.solvePrice(target,fee,'LIST',activePromos,step);
        result=listPrice===null?null:calc.evaluate(listPrice,fee,'LIST',activePromos);
      }
      const price=cell.querySelector('[data-list-price]'),cash=cell.querySelector('[data-cash]'),delta=cell.querySelector('[data-delta]'),detail=cell.querySelector('[data-detail]');
      if(listPrice===null||result===null){price.textContent=mode==='safe'&&hpp<=0?'HPP tidak tersedia':'Target cair tidak tercapai';cash.textContent='Tidak dapat dihitung';delta.textContent='';delta.className='';detail.textContent='';continue;}
      price.textContent=money(listPrice);
      if(mode==='safe'){
        cash.textContent=`Uang cair ${money(result.net)}`;delta.textContent=`Selisih vs HPP ${signed(result.net-hpp)}`;delta.className=result.net<hpp?'ofp-delta-negative':'ofp-delta-positive';detail.textContent='Batas impas setelah fee';
      }else if(mode==='promo'){
        cash.textContent=`Uang cair ${money(result.net)}`;delta.textContent=`Selisih vs target ${signed(result.net-total)} · ditanggung merchant ${money(result.merchantDiscount)}`;delta.className=result.net<total?'ofp-delta-negative':'ofp-delta-positive';
        detail.textContent=`Diskon total ${money(result.discount)} · potongan efektif ${fee}%`;
      }else{
        cash.textContent=`Uang cair ${money(result.net)}`;delta.textContent=`Selisih vs biaya ${signed(result.net-total)}`;delta.className=result.net<total?'ofp-delta-negative':'ofp-delta-positive';
        detail.textContent=`Markup ${markup}% · potongan efektif ${fee}%`;
      }
      if(mode==='safe')delta.textContent+=` · impas setelah fee`;
      else if(mode==='default'){
        const shownMarkup=key==='shopee'?(total>0?new Intl.NumberFormat('id-ID',{maximumFractionDigits:2}).format((listPrice/total-1)*100):'0'):markup;
        delta.textContent+=` · markup ${shownMarkup}% · potongan ${fee}%`;
      }
      else delta.textContent+=` · fee ${feeBases[key]==='LIST'?'sebelum':'setelah'} promo`;
      detail.textContent='';
    }
  }
  function renderPages(){document.querySelectorAll('.ofp-pane').forEach(pane=>{const select=pane.querySelector('.ofp-page-size'),v=select.value,limit=v==='all'?Infinity:Number(v),rows=[...pane.querySelectorAll('.ofp-body tr[data-price]')],count=Number.isFinite(limit)?Math.max(1,Math.ceil(rows.length/limit)):1;let page=Math.min(Number(pane.dataset.page||1),count);pane.dataset.page=page;rows.forEach((row,i)=>row.style.display=!Number.isFinite(limit)||(i>=(page-1)*limit&&i<page*limit)?'':'none');const pager=pane.querySelector('.ofp-pager');pager.innerHTML=`${rows.length} produk · halaman ${page}/${count} `+(page>1?`<button type="button" class="btn btn-sm btn-outline-secondary" data-page="${page-1}">Sebelumnya</button> `:'')+(page<count?`<button type="button" class="btn btn-sm btn-outline-secondary" data-page="${page+1}">Berikutnya</button>`:'');});}
  function renderAll(){document.querySelectorAll('.ofp-pane').forEach(pane=>{const mode=pane.dataset.pane;pane.querySelectorAll('.ofp-body tr[data-price]').forEach(row=>updateRow(row,mode));});renderPages();}
  document.querySelectorAll('[data-pack-select]').forEach(select=>select.addEventListener('change',()=>{const id=select.closest('tr').dataset.productId;document.querySelectorAll(`[data-product-id="${CSS.escape(id)}"] [data-pack-select]`).forEach(other=>{if(other!==select)other.value=select.value;});renderAll();}));
  document.querySelectorAll('[data-ofp-recalculate]').forEach(button=>button.addEventListener('click',event=>{event.preventDefault();const status=button.closest('.ofp-settings-actions').querySelector('[data-ofp-recalc-status]');try{renderAll();status.textContent=`Selesai: ${document.querySelectorAll('.ofp-pane[data-pane="default"] .ofp-body tr[data-price]').length} produk dihitung.`;}catch(error){status.textContent='Hitung ulang gagal. Muat ulang halaman dan periksa konsol browser.';console.error('Online food pricing recalculation failed',error);}}));
  document.querySelectorAll('.ofp-pane-settings input,.ofp-pane-settings select,#ofp_rounding').forEach(input=>{input.addEventListener('input',renderAll);input.addEventListener('change',renderAll);});
  document.querySelectorAll('.ofp-page-size').forEach(select=>select.addEventListener('change',()=>{const pane=select.closest('.ofp-pane');pane.dataset.page=1;renderPages();}));
  document.querySelectorAll('.ofp-tab').forEach(tab=>tab.addEventListener('click',()=>{document.querySelectorAll('.ofp-tab').forEach(x=>x.classList.toggle('active',x===tab));document.querySelectorAll('.ofp-pane').forEach(pane=>pane.classList.toggle('active',pane.dataset.pane===tab.dataset.tab));}));
  document.querySelectorAll('.ofp-pager').forEach(pager=>pager.addEventListener('click',e=>{const button=e.target.closest('[data-page]');if(!button)return;const pane=pager.closest('.ofp-pane');pane.dataset.page=button.dataset.page;renderPages();}));
  document.getElementById('ofp_add_promo').addEventListener('click',()=>{const row=document.createElement('div');row.className='ofp-promo-row';row.innerHTML='<div><label class="ofp-label">Nama promo</label><input class="form-control" data-name placeholder="Contoh: promo akhir pekan"></div><div><label class="ofp-label">Jenis</label><select class="form-select" data-kind><option value="PERCENT">Persen</option><option value="FIXED">Nominal</option></select></div><div><label class="ofp-label">Diskon</label><input class="form-control" data-value type="number" min="0" step="1" value="0"></div><div><label class="ofp-label">Ditanggung merchant (%)</label><input class="form-control" data-merchant type="number" min="0" max="100" value="100"></div><button type="button" class="btn btn-outline-danger btn-sm">Hapus</button>';row.querySelector('button').addEventListener('click',()=>{row.remove();renderAll();});row.addEventListener('input',renderAll);row.addEventListener('change',renderAll);document.getElementById('ofp_promos').append(row);renderAll();});
  renderAll();
})();
</script>
