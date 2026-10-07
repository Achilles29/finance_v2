<?php
$channels=['WA'=>'WhatsApp','TELEGRAM'=>'Telegram'];
$intervalOptions=[5=>'5 menit',10=>'10 menit',15=>'15 menit',30=>'30 menit',60=>'1 jam',120=>'2 jam',240=>'4 jam',1440=>'1 hari'];
$flashSuccess=$this->session->flashdata('success'); $flashError=$this->session->flashdata('error');
$eventGroups=[
  'transaksi'=>['label'=>'Transaksi','icon'=>'ri-receipt-line'],
  'absensi'=>['label'=>'Absensi','icon'=>'ri-calendar-check-line'],
  'stok'=>['label'=>'Persediaan','icon'=>'ri-archive-line'],
];
$events=Module_notification::events('WA');
$groupFor=static function(string $event):string {
  if (in_array($event,['SELF_ORDER','ONLINE_ORDER','DIVISION_REQUEST','DAILY_SALES'],true)) return 'transaksi';
  if (str_starts_with($event,'ATTENDANCE_')) return 'absensi';
  return 'stok';
};
?>
<style>
  .nc-page{--nc-ink:#392a30;--nc-muted:#786970;--nc-line:#eadbd7;--nc-wine:#781b36;color:var(--nc-ink)}
  .nc-hero{border-radius:18px;padding:1.2rem 1.45rem;color:#fff;background:linear-gradient(110deg,#481629,#811d3b 68%,#a3314b);box-shadow:0 10px 26px #58152920}
  .nc-hero h1{font-size:1.4rem;font-weight:800;letter-spacing:-.025em;margin:0}.nc-hero p{margin:.3rem 0 0;color:#f3e1e6}
  .nc-table-card{border:1px solid var(--nc-line);border-radius:16px;box-shadow:0 8px 24px #40242b0a;overflow:hidden;background:#fff}
  .nc-toolbar{padding:.85rem 1rem;background:#fff;border-bottom:1px solid var(--nc-line)}
  .nc-filter-btn{border:1px solid #e6d5d1;background:#fff;color:#5e4b52;border-radius:999px;padding:.38rem .8rem;font-size:.8rem;font-weight:700}
  .nc-filter-btn.active{background:#811d3b;border-color:#811d3b;color:#fff}
  .nc-table-wrap{max-height:calc(100vh - 390px);min-height:340px;overflow:auto}
  .nc-table{min-width:1040px;margin:0;font-size:.82rem}
  .nc-table thead th{position:sticky;top:0;z-index:2;background:#f8f1ef;color:#5f2838;border-bottom:1px solid #e5d3cf;text-transform:uppercase;letter-spacing:.035em;font-size:.72rem;white-space:nowrap;padding:.72rem .75rem}
  .nc-table td{padding:.7rem .75rem;vertical-align:middle;border-color:#eee5e2}
  .nc-table tbody tr:nth-child(even){background:#fbf9f8}.nc-table tbody tr:hover{background:#fff5ee}
  .nc-event-name{font-weight:750;color:#38282f}.nc-event-help{font-size:.73rem;color:var(--nc-muted);line-height:1.35;max-width:340px;margin-top:.18rem}
  .nc-channel-badge{display:inline-flex;align-items:center;gap:.35rem;font-size:.76rem;font-weight:700;color:#5b4850;white-space:nowrap}
  .nc-target-list{max-height:115px;min-width:205px;overflow:auto;border:1px solid #e9ddda;border-radius:9px;background:#fff;padding:.25rem .5rem}
  .nc-target-option{padding:.22rem 0;border-bottom:1px solid #f2ebe8}.nc-target-option:last-child{border:0}.nc-target-option label{font-size:.72rem;line-height:1.25;overflow-wrap:anywhere;cursor:pointer}
  .nc-table .form-select-sm{min-width:105px;font-size:.76rem}.nc-empty{font-size:.76rem;color:#9a6c1c;max-width:200px}
  @media(max-width:767px){.nc-hero{padding:1rem;border-radius:14px}.nc-hero h1{font-size:1.2rem}.nc-table-wrap{max-height:65vh;min-height:280px}.nc-toolbar{padding:.7rem}.nc-toolbar .form-control{min-width:100%}}
</style>
<main class="container-xxl py-3 nc-page">
  <section class="nc-hero mb-3"><div class="d-flex flex-wrap gap-3 justify-content-between align-items-center"><div><span class="badge rounded-pill text-bg-light mb-2"><i class="ri ri-shield-star-line me-1"></i>PUSAT ADMIN</span><h1>Pusat Pengaturan Notifikasi</h1><p>Kelola status, jadwal, dan penerima pesan WhatsApp serta Telegram.</p></div><div class="d-flex gap-2"><a class="btn btn-light btn-sm" href="<?= site_url('wa/settings#wa-notifications') ?>"><i class="ri ri-whatsapp-line me-1"></i>WA Bot</a><a class="btn btn-light btn-sm" href="<?= site_url('telegram/settings') ?>"><i class="ri ri-telegram-line me-1"></i>Telegram</a></div></div></section>
  <?php if($flashSuccess): ?><div class="alert alert-success alert-dismissible fade show"><?= html_escape($flashSuccess) ?><button class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div><?php endif; ?>
  <?php if($flashError): ?><div class="alert alert-danger alert-dismissible fade show"><?= html_escape($flashError) ?><button class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div><?php endif; ?>
  <?php if(!$ready): ?><div class="alert alert-warning">Skema belum lengkap. Terapkan migrasi notifikasi dasar serta migrasi ritme notifikasi sebelum mengatur kanal.</div><?php else: ?>
  <div class="alert alert-info py-2 small mb-3"><strong>Real-time</strong> mengirim event pada siklus worker berikutnya; <strong>Berkala</strong> mengatur pelepasan pesan atau pemeriksaan ulang. Daily Sales dikirim manual dari laporannya. Pemeriksaan kesehatan stok memiliki batas interval minimum 15 menit.</div>
  <form method="post" action="<?= site_url('notification-center/save') ?>">
    <input type="hidden" name="notification_center_csrf" value="<?= html_escape($csrf) ?>">
    <section class="nc-table-card">
      <div class="nc-toolbar d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex flex-wrap gap-2" role="group" aria-label="Filter kelompok notifikasi">
          <button class="nc-filter-btn active" type="button" data-nc-group="all">Semua</button>
          <?php foreach($eventGroups as $key=>$group): ?><button class="nc-filter-btn" type="button" data-nc-group="<?= html_escape($key) ?>"><i class="ri <?= html_escape($group['icon']) ?> me-1"></i><?= html_escape($group['label']) ?></button><?php endforeach; ?>
        </div>
        <input class="form-control form-control-sm" style="max-width:280px" type="search" id="nc-search" placeholder="Cari jenis notifikasi atau kanal..." aria-label="Cari notifikasi">
      </div>
      <div class="table-responsive nc-table-wrap"><table class="table table-hover align-middle nc-table">
        <thead><tr><th style="min-width:290px">Jenis Notifikasi</th><th>Kanal</th><th>Status</th><th>Ritme</th><th>Interval</th><th style="min-width:220px">Grup / Tujuan Penerima</th></tr></thead>
        <tbody>
        <?php foreach($events as $event=>$title): $groupKey=$groupFor($event); $help=Module_notification::event_help($event) ?: match($event){'SELF_ORDER','ONLINE_ORDER'=>'Notifikasi transaksi baru, bukan konfirmasi pembayaran.','DIVISION_REQUEST'=>'Dikirim setelah pengajuan PO/SR dibagikan.','DAILY_SALES'=>'Kirim manual dari laporan Daily Sales.','default'=>'Notifikasi operasional Finance.'}; foreach($channels as $channel=>$channelLabel): if(!isset($rules[$channel][$event])) continue; $rule=$rules[$channel][$event]; $prefix='notifications['.$channel.']['.$event.']'; $rowId='nc-'.$channel.'-'.$event; ?>
          <tr data-nc-row data-group="<?= html_escape($groupKey) ?>" data-search="<?= html_escape(mb_strtolower($title.' '.$channelLabel.' '.$help)) ?>">
            <td><div class="nc-event-name"><?= html_escape($title) ?><?php if($event==='DAILY_SALES'): ?> <span class="badge text-bg-secondary">Manual</span><?php endif; ?></div><div class="nc-event-help"><?= html_escape($help) ?></div></td>
            <td><span class="nc-channel-badge"><i class="ri <?= $channel==='WA'?'ri-whatsapp-line text-success':'ri-telegram-line text-info' ?>"></i><?= html_escape($channelLabel) ?></span></td>
            <td><div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" id="enabled-<?= html_escape($rowId) ?>" name="<?= html_escape($prefix) ?>[enabled]" value="1" <?= !empty($rule['is_enabled'])?'checked':'' ?>><label class="visually-hidden" for="enabled-<?= html_escape($rowId) ?>">Aktifkan <?= html_escape($title.' '.$channelLabel) ?></label></div></td>
            <td><select class="form-select form-select-sm" name="<?= html_escape($prefix) ?>[mode]" aria-label="Ritme <?= html_escape($title.' '.$channelLabel) ?>"><option value="REALTIME" <?= ($rule['delivery_mode']??'REALTIME')==='REALTIME'?'selected':'' ?>>Real-time</option><option value="PERIODIC" <?= ($rule['delivery_mode']??'REALTIME')==='PERIODIC'?'selected':'' ?>>Berkala</option></select></td>
            <td><select class="form-select form-select-sm" name="<?= html_escape($prefix) ?>[interval]" aria-label="Interval <?= html_escape($title.' '.$channelLabel) ?>"><?php foreach($intervalOptions as $minutes=>$label): ?><option value="<?= $minutes ?>" <?= (int)($rule['interval_minutes']??15)===$minutes?'selected':'' ?>><?= html_escape($label) ?></option><?php endforeach; ?></select></td>
            <td><?php if(!empty($targets[$channel])): ?><div class="nc-target-list" role="group" aria-label="Pilih tujuan <?= html_escape($title.' '.$channelLabel) ?>"><?php foreach($targets[$channel] as $key=>$target): $targetId='target-'.$channel.'-'.$event.'-'.substr(hash('sha256',(string)$key),0,10); ?><div class="form-check nc-target-option"><input class="form-check-input" type="checkbox" id="<?= html_escape($targetId) ?>" name="<?= html_escape($prefix) ?>[targets][]" value="<?= html_escape($key) ?>" <?= isset($rule['targets'][$key])?'checked':'' ?> <?= !empty($target['unavailable'])?'disabled':'' ?>><label class="form-check-label" for="<?= html_escape($targetId) ?>"><?= html_escape($target['label']) ?></label></div><?php endforeach; ?></div><?php else: ?><div class="nc-empty">Belum ada tujuan aktif. Tambahkan tujuan di pengaturan <?= html_escape($channelLabel) ?>.</div><?php endif; ?></td>
          </tr>
        <?php endforeach; endforeach; ?>
        <tr id="nc-no-results" hidden><td colspan="6" class="text-center text-muted py-4">Tidak ada jenis notifikasi yang cocok.</td></tr>
        </tbody></table></div>
    </section>
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mt-3"><span class="small text-muted">Perubahan ritme berlaku untuk pesan baru. Worker kanal harus aktif agar pesan terkirim.</span><button class="btn btn-primary" type="submit"><i class="ri ri-save-line me-1"></i>Simpan semua pengaturan</button></div>
  </form>
  <?php endif; ?>
</main>
<script>
(()=>{const rows=[...document.querySelectorAll('[data-nc-row]')],buttons=[...document.querySelectorAll('[data-nc-group]')],search=document.getElementById('nc-search'),empty=document.getElementById('nc-no-results');let group='all';function apply(){const q=(search?.value||'').trim().toLocaleLowerCase();let visible=0;for(const row of rows){const show=(group==='all'||row.dataset.group===group)&&(!q||row.dataset.search.includes(q));row.hidden=!show;if(show)visible++;}if(empty)empty.hidden=visible!==0;}buttons.forEach(button=>button.addEventListener('click',()=>{group=button.dataset.ncGroup;buttons.forEach(item=>item.classList.toggle('active',item===button));apply();}));search?.addEventListener('input',apply);})();
</script>
