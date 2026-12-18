<?php
$e=static fn($v)=>html_escape((string)$v);
$n=static fn($v)=>rtrim(rtrim(number_format((float)$v,3,',','.'),'0'),',');
$money=static fn($v)=>'Rp '.number_format((float)$v,0,',','.');
$pct=static fn($v)=>$v===null?'Tanpa basis':number_format($v,2,',','.').'%';
$url=static function(array $changes=[])use($filters){return site_url('inventory/shrinkage').'?'.http_build_query(array_merge($filters,$changes));};
$component=$filters['domain']==='COMPONENT';
$lossValue=array_sum(array_intersect_key($report['totals'],array_flip(Shrinkage_policy::LOSS)));
$receivedValue=array_sum(array_intersect_key($report['totals'],array_flip(Shrinkage_policy::INBOUND)));
$location=static fn($r)=>$r['division'].' / '.(substr($r['location'],-6)==='_EVENT'?'Event':'Reguler');
$sourceName=static fn($table)=>[
    'pur_purchase_receipt'=>'Penerimaan PO','pur_store_request_fulfillment'=>'Penerimaan SR',
    'inv_stock_transfer'=>'Transfer divisi','inv_component_transfer'=>'Transfer component',
    'inv_component_batch'=>'Produksi component','pos_stock_commit'=>'Penjualan POS',
    'inv_stock_adjustment'=>'Adjustment bahan baku','inv_component_adjustment'=>'Adjustment component',
    'inv_division_stock_opening_snapshot'=>'Stok awal divisi','inv_component_monthly_opening'=>'Stok awal bulanan',
    'inv_component_opening'=>'Stok awal component',
][$table]??'Saldo awal / koreksi / lainnya';
?>
<link rel="stylesheet" href="<?= base_url('assets/css/shrinkage.css?v=20261108-lot') ?>">
<main class="sh-page">
  <header class="sh-hero"><div><span class="sh-eyebrow">STOK &amp; PERSEDIAAN / PENELUSURAN LOT</span><h1>Ke mana bahan kita pergi?</h1><p>Satu lot, satu jejak: masuk, dipakai, disusutkan, dan tersisa. Tidak lagi digabung berdasarkan profil.</p></div><div class="sh-period"><strong><?= $e($filters['from']) ?> &rarr; <?= $e($filters['to']) ?></strong><span>Lot dengan aktivitas pada rentang ini</span></div></header>
  <nav class="sh-tabs" aria-label="Jenis persediaan"><a class="<?= !$component?'active':'' ?>" href="<?= $e($url(['domain'=>'MATERIAL','page'=>1,'detail'=>''])) ?>">Bahan baku</a><a class="<?= $component?'active':'' ?>" href="<?= $e($url(['domain'=>'COMPONENT','page'=>1,'detail'=>''])) ?>">Component</a></nav>
  <form class="sh-filters" method="get" action="<?= site_url('inventory/shrinkage') ?>">
    <input type="hidden" name="domain" value="<?= $e($filters['domain']) ?>">
    <label>Aktivitas sejak<input type="date" name="from" value="<?= $e($filters['from']) ?>" required></label>
    <label>Sampai tanggal<input type="date" name="to" value="<?= $e($filters['to']) ?>" required></label>
    <label>Divisi<select name="division"><?php if($division_scope===null): ?><option value="0">Semua divisi</option><?php endif; ?><?php foreach($divisions as $d): ?><option value="<?= (int)$d['id'] ?>" <?= $filters['division']==$d['id']?'selected':'' ?>><?= $e($d['name']) ?></option><?php endforeach; ?></select></label>
    <label>Lokasi<select name="location"><option value="">Reguler &amp; event</option><option value="REGULAR" <?= $filters['location']==='REGULAR'?'selected':'' ?>>Reguler</option><option value="EVENT" <?= $filters['location']==='EVENT'?'selected':'' ?>>Event</option></select></label>
    <label class="sh-search">Cari bahan / component / lot<input type="search" name="q" value="<?= $e($filters['q']) ?>" placeholder="Misalnya fresh milk"></label>
    <label>Baris<select name="size"><?php foreach([15,30,60] as $size): ?><option <?= $filters['size']===$size?'selected':'' ?>><?= $size ?></option><?php endforeach; ?></select></label>
    <button type="submit" class="sh-button">Tampilkan</button><a class="sh-button secondary" href="<?= $e(site_url('inventory/shrinkage').'?domain='.$filters['domain']) ?>">Reset</a>
  </form>
  <div class="sh-cards">
    <article><span>LOT DITELUSURI</span><strong><?= number_format($report['total'],0,',','.') ?></strong><small>Lot berbeda tidak digabung, walau profilnya sama</small></article>
    <article><span>LOT MENGALAMI PENYUSUTAN</span><strong><?= number_format($report['loss_sources'],0,',','.') ?></strong><small>Akumulasi neto sejak lot masuk</small></article>
    <?php if($can_cost): ?><article class="loss"><span>NILAI PENYUSUTAN LOT</span><strong><?= $money($lossValue) ?></strong><small>Biaya alokasi lot, bukan harga jual</small></article><article><span>RASIO NILAI / LOT MASUK</span><strong><?= $pct(Shrinkage_policy::ratio($lossValue,$receivedValue)) ?></strong><small>Basis <?= $money($receivedValue) ?>; satuan berbeda tidak dijumlah</small></article><?php endif; ?>
  </div>
  <details class="sh-explainer"><summary>Angka sejak lot masuk hingga kondisi terkini, bukan total mutasi bulanan. Baca dasar perhitungan.</summary>
    <p>Filter tanggal memilih lot yang memiliki penerimaan, alokasi keluar, atau audit koreksi pada rentang tersebut. <strong>Semua angka pada baris tetap mengikuti seluruh riwayat neto lot hingga saat laporan dibuka</strong>, termasuk aktivitas sesudah rentang filter. Ini bukan rekonstruksi saldo pada tanggal akhir filter.</p>
    <p><strong>Masuk lot</strong> berasal dari penerimaan PO, SR/transfer, produksi, atau stok awal/koreksi. Penerimaan gudang tidak dihitung lagi sebagai pembelian divisi. Stok awal ditandai sebagai stok awal/masuk lainnya, bukan dianggap pembelian atau produksi baru.</p>
    <p><strong>Penyusutan lot = spoil + waste + penyesuaian minus + penyusutan lain yang dialokasikan ke lot tersebut.</strong> Rasio = penyusutan / jumlah masuk lot. Pemakaian POS, produksi, transfer keluar, dan koreksi teknis ditampilkan terpisah. Pembatalan mengikuti sisa alokasi yang masih sah; dokumen VOID tidak dihitung.</p>
    <p>Jika jenis adjustment lama tidak dapat dipastikan, kuantitas tetap masuk penyusutan dengan label <strong>belum terurai</strong>. Koreksi/selisih lot = masuk - seluruh alokasi keluar - saldo lot terkini; dapat berasal dari penutupan bulan atau repair, <strong>bukan otomatis spoil/waste</strong>. Adjustment tanpa alokasi lot ditandai terpisah, tidak dipaksakan ke profil atau lot lain.</p>
  </details>
  <?php if($report['coverage']): ?><details class="sh-warning"><summary><?= count($report['coverage']) ?> bahan/component memiliki selisih antara penyusutan ledger periode dan alokasi lot. Klik untuk periksa.</summary><p>Adjustment hitung fisik, data lama tanpa alokasi, atau pembatalan lintas periode dapat menyebabkan selisih. Bagian ini belum masuk rasio lot; bukan berarti penyusutan nol.</p><ul><?php foreach(array_slice($report['coverage'],0,30) as $gap): ?><li><?= $e($gap['name'].' / '.$gap['division']) ?>: <?= $n($gap['difference']) ?> <?= $e($gap['unit']) ?> (ledger dikurangi alokasi lot pada periode)</li><?php endforeach; ?></ul><?php if(count($report['coverage'])>30): ?><p>Persempit filter untuk memeriksa rincian lainnya.</p><?php endif; ?></details><?php endif; ?>
  <?php if($report['unresolved']): ?><div class="sh-warning"><?= (int)$report['unresolved'] ?> lot memiliki koreksi/selisih saldo atau jenis penyusutan belum terurai. Lihat rincian pada baris lot.</div><?php endif; ?>
  <?php if($can_cost && $report['missing_cost']): ?><div class="sh-warning"><?= (int)$report['missing_cost'] ?> penerimaan/alokasi bernilai biaya nol. Rasio rupiah mungkin belum lengkap; periksa juga kuantitasnya.</div><?php endif; ?>
  <div class="sh-table-wrap"><table class="sh-table"><thead><tr><th>Bahan / component &amp; lot</th><th>Masuk lot</th><th>Dipakai POS</th><th>Dipakai produksi</th><th>Spoil</th><th>Waste</th><th>Adjustment / susut lain</th><th>Total penyusutan</th><th>Keluar non-penyusutan</th><th>Sisa lot terkini</th><th>Rasio susut / masuk</th></tr></thead><tbody>
    <?php foreach($report['rows'] as $r): ?>
    <tr>
      <td><a class="sh-name" href="<?= $e($url(['detail'=>$r['key'],'detail_page'=>1])) ?>#detail"><?= $e($r['name']) ?></a><span><?= $e($location($r).' / '.$r['unit']) ?></span><small>Masuk <?= $e($r['receipt_date']) ?> &middot; <?= $e($sourceName($r['source_table'])) ?></small><small>Lot <?= $e($r['lot_no']) ?></small><a class="sh-detail" href="<?= $e($url(['detail'=>$r['key'],'detail_page'=>1])) ?>#detail"><?= (int)$r['records'] ?> jejak lot &rarr;</a></td>
      <td><strong><?= $n($r['received']) ?></strong><small><?= $e($r['receipt_label']) ?></small><?php if($can_cost): ?><small><?= $money($r['received']*$r['unit_cost']) ?></small><?php endif; ?></td>
      <?php foreach(['pos','production','spoil','waste'] as $bucket): ?><td><strong><?= $n($r['qty'][$bucket]) ?></strong><?php if($can_cost): ?><small><?= $money($r['value'][$bucket]) ?></small><?php endif; ?></td><?php endforeach; ?>
      <td><strong><?= $n($r['qty']['minus']+$r['qty']['process']+$r['qty']['discard']+$r['qty']['adjustment']) ?></strong><?php foreach(['minus','process','discard','adjustment'] as $bucket): if($r['qty'][$bucket]<=0.0001)continue; ?><small><?= $e(Shrinkage_policy::LABELS[$bucket]) ?> <?= $n($r['qty'][$bucket]) ?></small><?php endforeach; ?></td>
      <td class="<?= $r['loss']>0?'sh-loss':'' ?>"><strong>Akumulasi <?= $n($r['loss']) ?> <?= $e($r['unit']) ?></strong><small>Periode filter: <?= $n($r['period_loss']) ?> <?= $e($r['unit']) ?></small><?php if($can_cost): ?><small>Nilai akumulasi <?= $money($r['loss_value']) ?></small><?php endif; ?></td>
      <td><strong><?= $n($r['qty']['transfer_out']+$r['qty']['correction']+$r['qty']['other_out']) ?></strong><?php foreach(['transfer_out','correction','other_out'] as $bucket): if($r['qty'][$bucket]<=0.0001)continue; ?><small><?= $e(Shrinkage_policy::LABELS[$bucket]) ?> <?= $n($r['qty'][$bucket]) ?></small><?php endforeach; ?></td>
      <td><strong><?= $n($r['remaining']) ?> <?= $e($r['unit']) ?></strong><?php if($can_cost): ?><small><?= $money($r['remaining']*$r['unit_cost']) ?></small><?php endif; ?><?php if(abs($r['gap'])>0.0001): ?><span class="sh-loss">Koreksi/selisih <?= $n($r['gap']) ?></span><?php endif; ?></td>
      <td><strong><?= $pct($r['ratio_received']) ?></strong><small>Basis lot ini: <?= $n($r['received']) ?> <?= $e($r['unit']) ?></small><span><?= $pct($r['ratio_usage']) ?></span><small>vs pemakaian POS + produksi</small></td>
    </tr>
    <?php endforeach; ?>
    <?php if(!$report['rows']): ?><tr><td colspan="11">Tidak ada lot beraktivitas yang sesuai filter. Periksa peringatan alokasi jika ada.</td></tr><?php endif; ?>
  </tbody></table></div>
  <footer class="sh-pagination"><span><?= (int)$report['total'] ?> lot &middot; halaman <?= (int)$report['page'] ?> / <?= max(1,(int)ceil($report['total']/$filters['size'])) ?></span><?php if($report['page']>1): ?><a class="sh-button secondary" href="<?= $e($url(['page'=>$report['page']-1,'detail'=>''])) ?>">Sebelumnya</a><?php endif; ?><?php if($report['page']*$filters['size']<$report['total']): ?><a class="sh-button secondary" href="<?= $e($url(['page'=>$report['page']+1,'detail'=>''])) ?>">Berikutnya</a><?php endif; ?></footer>
  <?php if($report['detail']): $detail=$report['detail']; ?>
  <section id="detail" class="sh-detail-panel"><h2>Jejak lot: <?= $e($detail['name']) ?></h2><p><?= $e($location($detail).' / '.$detail['lot_no']) ?> &middot; <?= (int)$report['detail_count'] ?> penerimaan dan alokasi neto. Sisa <?= $n($detail['remaining']) ?> <?= $e($detail['unit']) ?>.</p>
    <?php if(abs($detail['gap'])>0.0001): ?><div class="sh-warning">Masuk <?= $n($detail['received']) ?> - alokasi keluar <?= $n($detail['allocated']) ?> - sisa <?= $n($detail['remaining']) ?> = koreksi/selisih <?= $n($detail['gap']) ?> <?= $e($detail['unit']) ?>. Selisih ini tidak dianggap penyusutan fisik.</div><?php endif; ?>
    <div class="sh-flow"><?php foreach(Shrinkage_policy::LABELS as $bucket=>$label): if(abs($detail['qty'][$bucket])<0.0001)continue; ?><div><span><?= $e($label) ?></span><strong><?= $n($detail['qty'][$bucket]) ?> <?= $e($detail['unit']) ?></strong></div><?php endforeach; ?></div>
    <div class="sh-table-wrap"><table class="sh-table detail"><thead><tr><th>Tanggal / referensi</th><th>Kategori</th><th>Kuantitas neto</th><?php if($can_cost): ?><th>Biaya lot</th><?php endif; ?><th>Sumber</th><th>Catatan</th></tr></thead><tbody>
      <?php foreach($report['details'] as $d): ?><tr><td><strong><?= $e($d['movement_date']) ?></strong><small><?= $e($d['movement_no']) ?></small></td><td><?= $e(Shrinkage_policy::LABELS[$d['bucket']]) ?></td><td><?= $n($d['amount']) ?> <?= $e($detail['unit']) ?></td><?php if($can_cost): ?><td><?= $money($d['amount_value']) ?></td><?php endif; ?><td><?= $e($sourceName($d['ref_table'])) ?><small>Referensi <?= $e($d['ref_id']??'-') ?></small></td><td><?= $e($d['notes']?:'-') ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <footer class="sh-pagination"><span>Halaman <?= (int)$report['detail_page'] ?> / <?= max(1,(int)ceil($report['detail_count']/50)) ?> &middot; 50 jejak per halaman</span><?php if($report['detail_page']>1): ?><a class="sh-button secondary" href="<?= $e($url(['detail_page'=>$report['detail_page']-1])) ?>#detail">Sebelumnya</a><?php endif; ?><?php if($report['detail_page']*50<$report['detail_count']): ?><a class="sh-button secondary" href="<?= $e($url(['detail_page'=>$report['detail_page']+1])) ?>#detail">Berikutnya</a><?php endif; ?></footer>
  </section>
  <?php endif; ?>
</main>
