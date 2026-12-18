<?php
$e=static fn($v)=>html_escape((string)$v);
$n=static fn($v)=>number_format((float)$v,0,',','.');
$qty=static fn($v)=>rtrim(rtrim(number_format((float)$v,3,',','.'),'0'),',');
$states=['READY'=>'Siap ditawarkan','PRODUCE'=>'Perlu produksi','BLOCKED'=>'Terkendala bahan / POS','VERIFY'=>'Perlu verifikasi'];
$counts=array_count_values(array_column($analysis['rows'],'state'));
$success=$this->session->flashdata('success');$error=$this->session->flashdata('error');
?>
<link rel="stylesheet" href="<?= base_url('assets/css/upsell.css?v=20261031c') ?>">
<main class="up-page container-fluid py-3">
  <section class="up-hero">
    <div><div class="up-eyebrow">PENJUALAN &amp; PESANAN / STOCK-LED SELLING</div><h1>Stok bergerak.<br><span>Penjualan terarah.</span></h1><p>Tawarkan menu yang membantu menghabiskan stok lama, dengan alasan dan kapasitas yang jelas.</p></div>
    <div class="up-hero-side"><span class="up-live">Analisis stok saat halaman dimuat</span><strong>Prioritas Upsell</strong><span><?= $e($analysis['as_of']) ?> WIB</span><a href="<?= site_url('pos/upsell') ?>" class="up-light-button">Perbarui analisis &rarr;</a></div>
  </section>
  <?php if($success): ?><div class="alert alert-success mt-3"><?= $e($success) ?></div><?php endif; ?>
  <?php if($error): ?><div class="alert alert-danger mt-3"><?= $e($error) ?></div><?php endif; ?>
  <?php if(!$analysis['ready']): ?><div class="alert alert-warning mt-3">Modul belum siap. Terapkan migrasi upsell dan multi-jam notifikasi.</div><?php else: ?>
  <div class="up-stats">
    <article><span>SIAP DITAWARKAN</span><strong><?= $n($counts['READY']??0) ?></strong><small>kombinasi menu dan lokasi</small></article>
    <article><span>PERLU TINDAK LANJUT</span><strong><?= $n(($counts['BLOCKED']??0)+($counts['PRODUCE']??0)) ?></strong><small>siapkan bahan atau produksi</small></article>
    <article><span>VERIFIKASI DATA</span><strong><?= $n($counts['VERIFY']??0) ?></strong><small>jangan dijadikan target dahulu</small></article>
    <article><span>LOT AKTIF DIPERIKSA</span><strong><?= $n(count(array_filter($analysis['lots'],static fn($l)=>$l['status']==='OPEN'))) ?></strong><small>dibandingkan saldo bulan berjalan</small></article>
  </div>
  <nav class="up-tabs" aria-label="Bagian upsell" role="tablist">
    <button type="button" role="tab" aria-controls="up-priority" data-up-tab="priority" aria-selected="true">01 / Prioritas hari ini</button>
    <button type="button" role="tab" aria-controls="up-lots" data-up-tab="lots" aria-selected="false">02 / Stok pemicu</button>
    <button type="button" role="tab" aria-controls="up-evaluation" data-up-tab="evaluation" aria-selected="false">03 / Evaluasi perputaran</button>
    <button type="button" role="tab" aria-controls="up-rules" data-up-tab="rules" aria-selected="false">04 / Aturan &amp; cara baca</button>
  </nav>
  <div class="up-filters" id="up-filters">
    <label>Cari produk / bahan<input type="search" id="up-search" placeholder="Contoh: ayam, espresso, susu..."></label>
    <label>Divisi<select id="up-division"><option value="">Semua divisi yang diizinkan</option><?php foreach($analysis['divisions'] as $id=>$name): ?><option value="<?= (int)$id ?>"><?= $e($name) ?></option><?php endforeach; ?></select></label>
    <label>Lokasi<select id="up-scope"><option value="">Reguler &amp; event</option><option value="REGULAR">Reguler</option><option value="EVENT">Event</option></select></label>
    <label id="up-state-label">Status<select id="up-state"><option value="">Semua status</option><?php foreach($states as $key=>$label): ?><option value="<?= $e($key) ?>"><?= $e($label) ?></option><?php endforeach; ?></select></label>
    <label id="up-lot-state-label" hidden>Status lot<select id="up-lot-state"><option value="active">Lot terbuka (aktif)</option><option value="CLOSED">Lot tertutup / historis</option><option value="VERIFY">Perlu verifikasi</option><option value="">Semua termasuk historis</option></select></label>
    <button type="button" class="up-button secondary" id="up-reset">Reset filter</button>
  </div>
  <section id="up-priority" data-up-panel="priority" role="tabpanel">
    <div class="up-note"><strong>Pemicu hanya Bahan Utama (MAIN) pada resep produk.</strong> Bahan pendamping tetap membatasi kapasitas, tetapi tidak memicu upsell. Bahan di dalam component MAIN dapat memicu koordinasi produksi, bukan langsung penjualan. Target berbagi stok mengikuti prioritas seluruh daftar; angka 0 berarti stok yang sama sudah dialokasikan ke menu lebih tinggi. Tetap periksa kondisi fisik.</div>
    <div class="up-table-wrap"><table class="up-table"><thead><tr><th>Menu &amp; divisi</th><th>Alasan diprioritaskan</th><th>Penjualan selesai</th><th>Kapasitas / target</th><th>Tindakan tim</th></tr></thead><tbody>
    <?php foreach($analysis['rows'] as $r): ?>
      <tr data-up-row data-kind="priority" data-division="<?= (int)$r['division_id'] ?>" data-scope="<?= $e($r['scope']) ?>" data-state="<?= $e($r['state']) ?>" data-search="<?= $e(mb_strtolower($r['product_name'].' '.implode(' ',array_column($r['triggers'],'name')))) ?>">
        <td><strong class="up-product"><?= $e($r['product_name']) ?></strong><span class="up-sub"><?= $e($r['division']) ?> / <?= $r['scope']==='EVENT'?'Event':'Reguler' ?></span><span class="up-status <?= strtolower($r['state']) ?>"><?= $e($states[$r['state']]) ?></span></td>
        <td><strong><?= $e($r['trigger']['name']) ?></strong><span class="up-sub"><?= $e(implode(' / ',array_slice($r['trigger']['reasons'],0,2))) ?></span><details><summary>Lihat bahan &amp; lot terkait</summary><?php foreach($r['triggers'] as $trigger): ?><p class="up-detail"><strong><?= $e($trigger['name']) ?></strong><?= $trigger['indirect']?' (melalui produksi component)':'' ?><br><?= $e(implode(', ',$trigger['lots'])) ?><br><?= $e(implode(' / ',$trigger['reasons'])) ?></p><?php endforeach; ?></details></td>
        <td><div class="up-number"><?= $qty($r['sales7']) ?> <small>/ 7 hari</small></div><span class="up-sub"><?= $qty($r['sales30']) ?> / 30 hari</span><small>Qty aktif, setelah void/refund</small></td>
        <td><div class="up-number"><?= $r['state']==='VERIFY'?'Periksa':$n($r['capacity']) ?> <small>kapasitas</small></div><span class="up-target">Target bersama: <?= $n($r['target']) ?></span><small>Kapasitas mandiri tidak dijumlahkan antar menu.</small></td>
        <td><?php if($r['state']==='READY'): ?><strong><?= $r['target']>0?'Tawarkan lebih dulu':'Alternatif menu' ?></strong><span class="up-sub"><?= $r['target']>0?'Arahkan pilihan pelanggan ke menu ini; gunakan lot FIFO yang sesuai.':'Berbagi bahan dengan prioritas di atas. Jangan jumlahkan kapasitasnya.' ?></span><?php elseif($r['state']==='PRODUCE'): ?><strong>Koordinasikan produksi</strong><span class="up-sub">Stok pemicu masih berupa bahan/component perantara. Penjualan produk yang sudah jadi belum tentu menghabiskannya.</span><?php elseif($r['state']==='VERIFY'): ?><strong>Cocokkan stok dahulu</strong><span class="up-sub">Saldo dan lot berbeda, ada defisit, unit resep tidak cocok, atau konsumsi POS belum tercatat. Target ditahan.</span><?php else: ?><strong>Siapkan bahan pendamping</strong><span class="up-sub"><?= $e(implode(', ',array_slice($r['blockers'],0,4))) ?></span><small>Resep lengkap belum tersedia atau produk disetel habis di POS.</small><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>
  <section id="up-lots" data-up-panel="lots" role="tabpanel" hidden>
    <div class="up-note"><strong>Stok aktif, bukan saldo historis.</strong> Hanya lot OPEN menjadi persediaan; lot CLOSED dapat dilihat melalui filter historis dan tidak dihitung untuk upsell. Pembanding: sisa stok bulan <?= $e(date('m/Y',strtotime($analysis['month']))) ?> saat ini, bukan stok awal. Umur dihitung dari tanggal penerimaan lot, bukan usia fisik yang sudah diverifikasi. Opening/repair belum tentu tanggal produksi asli.</div>
    <div class="up-table-wrap"><table class="up-table lots"><thead><tr><th>Bahan / component</th><th>Divisi &amp; lot</th><th>Saldo lot ini</th><th>Cocokkan bulan ini</th><th>Umur / tidak keluar</th><th>Kedaluwarsa &amp; alasan</th></tr></thead><tbody>
    <?php foreach($analysis['lots'] as $lot): ?>
      <tr data-up-row data-kind="lots" data-status="<?= $e($lot['reconciliation']) ?>" data-division="<?= (int)$lot['division_id'] ?>" data-scope="<?= $e($lot['scope']) ?>" data-search="<?= $e(mb_strtolower($lot['name'].' '.$lot['lot_no'])) ?>">
        <td><strong><?= $e($lot['name']) ?></strong><span class="up-sub"><?= $lot['domain']==='MATERIAL'?'Bahan baku':'Component' ?></span><span class="up-status <?= $lot['reconciliation']==='MATCH'?'ready':'verify' ?>"><?= ['MATCH'=>'Saldo sesuai','VERIFY'=>'Perlu verifikasi','CLOSED'=>'Historis / tidak dihitung'][$lot['reconciliation']] ?></span><?php if(!$lot['eligible']): ?><span class="up-sub">Tidak untuk ditawarkan</span><?php endif; ?></td>
        <td><strong><?= $e($lot['division']) ?> / <?= $lot['scope']==='EVENT'?'Event':'Reguler' ?></strong><span class="up-sub"><?= $e($lot['lot_no']) ?></span><small>Tercatat <?= $e($lot['receipt_date']) ?><br>Sumber: <?= $e($lot['source_table']?:'Tidak tercatat') ?> / <?= $e($lot['status']) ?></small></td>
        <td><strong class="up-number"><?= $qty($lot['qty_balance']) ?> <?= $e($lot['unit']) ?></strong><?php if($can_cost): ?><span class="up-sub">Rp <?= $n($lot['value']) ?></span><?php endif; ?></td>
        <td><strong>Sisa bulan ini: <?= $lot['monthly_qty']===null?'Belum ada':$qty($lot['monthly_qty']).' '.$e($lot['unit']) ?></strong><span class="up-sub">Total lot OPEN: <?= $qty($lot['open_lot_qty']) ?></span><small>Total bahan, divisi, lokasi &amp; satuan yang sama; bukan per lot dan jangan dijumlah antar baris.</small><details><summary>Per profil &amp; cakupan</summary><p>Profil saldo bulan ini: <?= $lot['profile_monthly_qty']===null?'Tidak tercatat':$qty($lot['profile_monthly_qty']) ?><br>Profil lot OPEN: <?= $qty($lot['profile_lot_qty']) ?><br>Cakupan: <?= $lot['coverage_days']===null?'Riwayat belum cukup':$qty($lot['coverage_days']).' hari' ?></p></details></td>
        <td><strong><?= (int)$lot['age'] ?> hari umur lot</strong><span class="up-sub"><?= (int)$lot['idle'] ?> hari tidak keluar</span></td>
        <td><strong><?= $lot['expiry_date']?$e($lot['expiry_date']):'Belum tercatat' ?></strong><span class="up-sub"><?= $e(implode(' / ',$lot['reasons'])) ?></span><?php if($can_edit): ?><button type="button" class="up-link" data-rule-source="<?= (int)$lot['source_id'] ?>" data-rule-domain="<?= $e($lot['domain']) ?>" data-rule-division="<?= (int)$lot['division_id'] ?>">Atur pemicu ini &rarr;</button><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>
  <section id="up-evaluation" data-up-panel="evaluation" role="tabpanel" hidden>
    <div class="up-note"><strong>Evaluasi stok bulan <?= $e(date('m/Y',strtotime($analysis['month']))) ?> sampai sekarang.</strong> Keluar mengikuti matrix bulanan dan tidak selalu berarti penjualan. Perubahan lain (neto) = sisa - awal - masuk + keluar; dapat mencakup koreksi/waste. Pemakaian 7 hari hanya POS + produksi yang masih POSTED, dibanding 7 hari sebelumnya; keduanya berakhir kemarin. Ini tren aktual, bukan bukti kenaikan akibat upsell.</div>
    <div class="up-table-wrap"><table class="up-table evaluation"><thead><tr><th>Bahan &amp; lokasi</th><th>Awal bulan</th><th>Masuk</th><th>Keluar matrix</th><th>Perubahan lain (neto)</th><th>Sisa sekarang</th><th>Pemakaian 7 vs 7 hari</th><th>Cakupan stok</th></tr></thead><tbody>
      <?php foreach($analysis['evaluation'] as $r): ?>
      <tr data-up-row data-kind="evaluation" data-division="<?= (int)$r['division_id'] ?>" data-scope="<?= $e($r['scope']) ?>" data-search="<?= $e(mb_strtolower($r['name'])) ?>">
        <td><strong><?= $e($r['name']) ?></strong><span class="up-sub"><?= $e($r['division']) ?> / <?= $r['scope']==='EVENT'?'Event':'Reguler' ?> / <?= $e($r['unit']) ?></span><small><?= $r['domain']==='MATERIAL'?'Bahan baku':'Component' ?></small></td>
        <td><?= $qty($r['opening']) ?></td><td><?= $qty($r['incoming']) ?></td><td><?= $qty($r['outgoing']) ?></td><td><?= $qty($r['qty']-$r['opening']-$r['incoming']+$r['outgoing']) ?></td>
        <td><strong><?= $qty($r['qty']) ?></strong><span class="up-sub">Lot OPEN: <?= $qty($r['open_lot_qty']) ?></span><?php if($r['reconciliation']==='VERIFY'): ?><span class="up-status verify">Verifikasi dahulu</span><?php endif; ?></td>
        <td><strong><?= $qty($r['used7']) ?></strong><span class="up-sub">Sebelumnya <?= $qty($r['previous7']) ?></span><small>Selisih <?= $r['used7']>$r['previous7']?'+':'' ?><?= $qty($r['used7']-$r['previous7']) ?> <?= $e($r['unit']) ?></small></td>
        <td><strong><?= $r['coverage_days']===null?'Belum cukup data':$qty($r['coverage_days']).' hari' ?></strong><?php if($r['overstock']): ?><span class="up-status produce">Stok menumpuk</span><?php endif; ?><small>Rata-rata pemakaian maks. 30 hari penuh; bukan batas kedaluwarsa.</small></td>
      </tr>
      <?php endforeach; ?>
    </tbody></table></div>
  </section>
  <div id="up-empty" class="up-empty" hidden>Tidak ada kandidat yang cocok. Coba reset filter atau tinjau batas hari pada tab Aturan.</div>
  <footer class="up-pagination" id="up-pagination"><span id="up-range" aria-live="polite"></span><label>Baris <select id="up-size"><option>15</option><option>30</option><option>60</option></select></label><button type="button" id="up-prev" class="up-button secondary">Sebelumnya</button><button type="button" id="up-next" class="up-button secondary">Berikutnya</button></footer>
  <section id="up-rules" data-up-panel="rules" role="tabpanel" hidden>
    <div class="up-rule-grid">
      <article class="up-rule-card"><h2>Cara rekomendasi bekerja</h2>
        <p>Lot OPEN yang masih tersisa dipetakan ke resep produk aktif, tanpa batas hanya 30 hari. <strong>Hanya role MAIN / Bahan Utama yang boleh menjadi pemicu</strong>, termasuk component yang berperan MAIN. SUPPORT, GARNISH, SAUCE, TOPPING, OPTIONAL, dan OTHER tidak memicu upsell. Kemasan juga tidak menjadi pemicu. Aturan dapat menonaktifkan pemicu, tetapi tidak mengubah role resep.</p>
        <ol><li>Umur lot, lama tidak keluar, kedaluwarsa dekat, <strong>atau stok menumpuk</strong> melewati batas perhatian.</li><li>Lot aktif dicocokkan dengan sisa bulan berjalan per profil, satuan, divisi, dan lokasi. Ketidakcocokan menahan target, bukan memperbaiki stok otomatis.</li><li>Kapasitas memakai stok lot yang belum kedaluwarsa dan semua bahan wajib pada resep, termasuk pendamping. Bahan di dalam formula component MAIN tetap memerlukan proses produksi sebelum bisa dijual.</li><li>Target dialokasikan dari persediaan bersama, tanpa memesan atau memotong stok.</li></ol>
        <p><strong>Cakupan stok = sisa / rata-rata pemakaian harian.</strong> Basis maksimal 30 hari penuh sampai kemarin, minimal 7 hari sejak lot pertama tercatat. Hanya pemakaian POS dan produksi POSTED; transfer, waste, dan koreksi tidak dianggap permintaan. Tanpa pemakaian, cakupan tidak dihitung; aturan umur/tidak keluar tetap berlaku. Default menumpuk: cakupan lebih dari 30 hari, bukan umur harus 30 hari.</p>
        <p><strong>Batas hari bukan standar keamanan pangan.</strong> Kedaluwarsa kosong bukan jaminan aman. Umur lot bukan bukti umur fisik; stok opening/repair perlu pemeriksaan. Tidak keluar mencakup pemakaian/transfer, bukan hanya penjualan.</p>
        <p>Penjualan 7/30 hari adalah konteks, bukan klaim hasil upsell. Notifikasi dapat diatur di <a href="<?= site_url('notification-center') ?>">Notification Center</a>, jenis <strong>Prioritas upsell per divisi</strong>.</p>
      </article>
      <article class="up-rule-card"><h2>Aturan pemicu</h2><?php if($can_edit): ?>
        <form method="post" action="<?= site_url('pos/upsell/rules/save') ?>" id="up-rule-form">
          <input type="hidden" name="upsell_csrf" value="<?= $e($csrf) ?>">
          <label>Jenis<select name="rule[stock_domain]" id="up-rule-domain"><option value="MATERIAL">Bahan baku</option><option value="COMPONENT">Component</option></select></label>
          <label>Bahan / component<select name="rule[source_id]" id="up-rule-source"><option value="0">Default semua bahan pada jenis ini</option><?php foreach($analysis['sources'] as $source): ?><option value="<?= (int)$source['id'] ?>" data-domain="<?= $e($source['domain']) ?>"><?= $e($source['name']) ?></option><?php endforeach; ?></select></label>
          <label>Divisi<select name="rule[division_id]" id="up-rule-division"><?php if($division_scope===null): ?><option value="0">Default semua divisi</option><?php endif; ?><?php foreach($analysis['divisions'] as $id=>$name): ?><option value="<?= (int)$id ?>"><?= $e($name) ?></option><?php endforeach; ?></select></label>
          <label>Peran pemicu<select name="rule[trigger_mode]"><option value="AUTO">Aktif: hanya Bahan Utama (MAIN)</option><option value="EXCLUDE">Jangan jadikan pemicu</option></select></label>
          <div class="up-days"><label>Umur lot (hari)<input name="rule[age_days]" type="number" min="1" max="3650" required value="14"></label><label>Tidak keluar (hari)<input name="rule[idle_days]" type="number" min="1" max="3650" required value="7"></label><label>Mendekati kedaluwarsa (hari)<input name="rule[near_expiry_days]" type="number" min="0" max="3650" required value="3"></label></div>
          <label>Cakupan stok berlebih (hari)<input name="rule[coverage_days]" type="number" min="0" max="3650" required value="30"><small>Memicu saat cakupan melebihi batas ini, meskipun lot baru. Isi 0 untuk menonaktifkan pemicu stok menumpuk.</small></label>
          <p id="up-rule-origin" class="up-note"></p><button type="submit" class="up-button">Simpan aturan</button><small>Perubahan tercatat dalam audit. Tidak mengubah resep, harga, atau stok.</small>
        </form>
      <?php else: ?><p>Akses Anda hanya melihat rekomendasi. Perubahan batas hari dan pemicu memerlukan hak edit Prioritas Upsell.</p><?php endif; ?></article>
    </div>
  </section>
  <script type="application/json" id="up-rules-data"><?= json_encode($analysis['rules'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?></script>
  <?php endif; ?>
</main>
<script src="<?= base_url('assets/js/upsell.js?v=20261031d') ?>" defer></script>
