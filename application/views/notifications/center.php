<?php
$channels=['WA'=>'WhatsApp','TELEGRAM'=>'Telegram'];
$intervalOptions=[5=>'5 menit',10=>'10 menit',15=>'15 menit',30=>'30 menit',60=>'1 jam',120=>'2 jam',240=>'4 jam',1440=>'1 hari'];
$flashSuccess=$this->session->flashdata('success'); $flashError=$this->session->flashdata('error');
$eventGroups=[
  'transaksi'=>['label'=>'Transaksi','icon'=>'ri-receipt-line'],
  'operasional'=>['label'=>'Operasional','icon'=>'ri-settings-3-line'],
  'absensi'=>['label'=>'Absensi','icon'=>'ri-calendar-check-line'],
  'stok'=>['label'=>'Stok & Produksi','icon'=>'ri-archive-line'],
];
$events=Module_notification::events('WA');
$groupFor=static function(string $event):string {
  if (in_array($event,['SELF_ORDER','ONLINE_ORDER','POS_ORDER_INCOMING','DIVISION_REQUEST','DAILY_SALES'],true)) return 'transaksi';
  if (str_starts_with($event,'ATTENDANCE_')) return 'absensi';
  if (in_array($event,['PROCUREMENT_PENDING','POS_CASHIER_SESSION_HEALTH'],true)) return 'operasional';
  return 'stok';
};
?>
<style>
  .nc-page{--nc-ink:#392a30;--nc-muted:#786970;--nc-line:#eadbd7;color:var(--nc-ink)}
  .nc-hero{border-radius:16px;padding:1rem 1.3rem;color:#fff!important;background:linear-gradient(110deg,#431326,#781b35 68%,#9a2943);box-shadow:0 10px 26px #58152920}
  .nc-hero h1,.nc-hero p,.nc-hero .nc-kicker{color:#fff!important;text-shadow:0 1px 2px #35101c80}.nc-hero h1{font-size:1.4rem;font-weight:800;letter-spacing:-.025em;margin:0}.nc-hero p{margin:.25rem 0 0;font-size:.9rem}
  .nc-kicker{font-size:.7rem;letter-spacing:.09em;font-weight:800;opacity:1!important}
  .nc-table-card{border:1px solid var(--nc-line);border-radius:15px;box-shadow:0 8px 24px #40242b0a;overflow:hidden;background:#fff}
  .nc-toolbar{padding:.8rem 1rem;background:#fff;border-bottom:1px solid var(--nc-line)}
  .nc-filter-btn{border:1px solid #e6d5d1;background:#fff;color:#5e4b52;border-radius:999px;padding:.38rem .8rem;font-size:.8rem;font-weight:700}
  .nc-filter-btn.active{background:#811d3b;border-color:#811d3b;color:#fff}
  .nc-table-wrap{max-height:calc(100vh - 360px);min-height:340px;overflow:auto}
  .nc-table{width:100%;min-width:1050px;table-layout:fixed;margin:0;font-size:.82rem}
  .nc-table thead th{position:sticky;top:0;z-index:3;background:#f8f1ef;color:#5f2838;border-bottom:1px solid #e5d3cf;text-transform:uppercase;letter-spacing:.035em;font-size:.72rem;white-space:nowrap;padding:.68rem .75rem}
  .nc-table tbody th,.nc-table td{padding:.55rem .7rem;vertical-align:middle;border-color:#eee5e2}
  .nc-table tbody tr:nth-child(even){background:#fbf9f8}.nc-table tbody tr:hover{background:#fff5ee}
  .nc-event-name,.nc-event-help{max-width:100%;white-space:normal;overflow-wrap:anywhere;word-break:normal}
  .nc-event-name{font-weight:750;color:#38282f}.nc-event-help{width:100%;font-size:.72rem;color:var(--nc-muted);line-height:1.35;margin-top:.2rem}
  .nc-channel-cell{min-width:370px}.nc-channel-config{display:grid;grid-template-columns:72px minmax(112px,1fr) minmax(92px,.8fr);gap:.45rem;align-items:center}
  .nc-channel-heading{font-size:.69rem;font-weight:800;text-transform:uppercase;letter-spacing:.04em;margin-bottom:.3rem;display:flex;align-items:center;gap:.35rem}
  .nc-channel-heading .wa{color:#13794b}.nc-channel-heading .tg{color:#1688a8}
  .nc-enable{display:flex;align-items:center;gap:.35rem;font-size:.7rem;font-weight:700;white-space:nowrap}
  .nc-enable input{margin:0!important;width:2em;height:1em;cursor:pointer;opacity:1!important;pointer-events:auto!important}
  .nc-channel-config .form-select{min-width:0;font-size:.72rem;padding:.3rem 1.6rem .3rem .45rem}
  .nc-recipient{grid-column:1/-1;border-top:1px dashed #eaded9;padding-top:.32rem}
  .nc-recipient summary{display:inline-flex;align-items:center;gap:.3rem;color:#713347;font-size:.72rem;font-weight:700;cursor:pointer;list-style:none}
  .nc-recipient summary::-webkit-details-marker{display:none}.nc-recipient summary:before{content:'+';font-size:.9rem;line-height:1;border:1px solid #d9c2c6;border-radius:4px;width:16px;height:16px;text-align:center}
  .nc-recipient[open] summary:before{content:'−'}
  .nc-target-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.2rem .55rem;max-height:115px;overflow:auto;margin-top:.35rem;padding:.4rem;border:1px solid #e9ddda;border-radius:8px;background:#fff}
  .nc-target-option{display:flex;align-items:flex-start;gap:.35rem;min-width:0}.nc-target-option input{flex:0 0 auto;margin:.08rem 0 0!important;width:1em;height:1em;cursor:pointer;opacity:1!important;pointer-events:auto!important;accent-color:#811d3b;position:relative;z-index:1}
  .nc-target-option label{font-size:.7rem;line-height:1.25;overflow-wrap:anywhere;cursor:pointer;pointer-events:auto}
  .nc-empty{font-size:.7rem;color:#9a6c1c}.nc-manual{font-size:.63rem;vertical-align:middle}
  @media(max-width:767px){.nc-hero{padding:.9rem 1rem}.nc-hero h1{font-size:1.2rem}.nc-table-wrap{max-height:68vh;min-height:280px}.nc-toolbar{padding:.65rem}.nc-toolbar .form-control{min-width:100%}.nc-channel-cell{min-width:330px}.nc-channel-config{grid-template-columns:67px minmax(105px,1fr) minmax(83px,.75fr)}}
</style>
<main class="container-xxl py-3 nc-page">
  <section class="nc-hero mb-3"><div class="d-flex flex-wrap gap-3 justify-content-between align-items-center"><div><div class="nc-kicker mb-1">PUSAT ADMIN · NOTIFIKASI</div><h1>Pusat Pengaturan Notifikasi</h1><p>Atur penerima WhatsApp dan Telegram berdampingan untuk setiap jenis laporan.</p></div><div class="d-flex gap-2"><a class="btn btn-light btn-sm" href="<?= site_url('wa/settings#wa-notifications') ?>"><i class="ri ri-whatsapp-line me-1"></i>WA Bot</a><a class="btn btn-light btn-sm" href="<?= site_url('telegram/settings') ?>"><i class="ri ri-telegram-line me-1"></i>Telegram</a></div></div></section>
  <?php if($flashSuccess): ?><div class="alert alert-success alert-dismissible fade show"><?= html_escape($flashSuccess) ?><button class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div><?php endif; ?>
  <?php if($flashError): ?><div class="alert alert-danger alert-dismissible fade show"><?= html_escape($flashError) ?><button class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div><?php endif; ?>
  <?php if(!$ready): ?><div class="alert alert-warning">Skema belum lengkap. Terapkan migrasi notifikasi dasar serta migrasi ritme notifikasi sebelum mengatur kanal.</div><?php else: ?>
  <div class="alert alert-info py-2 small mb-3"><strong>Real-time</strong> dikirim pada siklus worker berikutnya; <strong>Berkala</strong> mengatur pemeriksaan/pengulangan. Daily Sales tetap dikirim manual. Pilih tujuan dengan membuka <strong>Pilih grup/tujuan</strong> di kolom kanal.</div>
  <form method="post" action="<?= site_url('notification-center/save') ?>">
    <input type="hidden" name="notification_center_csrf" value="<?= html_escape($csrf) ?>">
    <section class="nc-table-card">
      <div class="nc-toolbar d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex flex-wrap gap-2" role="group" aria-label="Filter kelompok notifikasi">
          <button class="nc-filter-btn active" type="button" data-nc-group="all">Semua</button>
          <?php foreach($eventGroups as $key=>$group): ?><button class="nc-filter-btn" type="button" data-nc-group="<?= html_escape($key) ?>"><i class="ri <?= html_escape($group['icon']) ?> me-1"></i><?= html_escape($group['label']) ?></button><?php endforeach; ?>
        </div>
        <input class="form-control form-control-sm" style="max-width:280px" type="search" id="nc-search" placeholder="Cari notifikasi..." aria-label="Cari notifikasi">
      </div>
      <div class="table-responsive nc-table-wrap"><table class="table table-hover align-middle nc-table">
        <colgroup><col style="width:30%"><col style="width:35%"><col style="width:35%"></colgroup>
        <thead><tr><th style="min-width:310px">Jenis Notifikasi</th><th class="nc-channel-cell"><span class="nc-channel-heading"><i class="ri ri-whatsapp-line wa"></i>WhatsApp</span></th><th class="nc-channel-cell"><span class="nc-channel-heading"><i class="ri ri-telegram-line tg"></i>Telegram</span></th></tr></thead>
        <tbody>
        <?php foreach($events as $event=>$title): $groupKey=$groupFor($event); $help=Module_notification::event_help($event) ?: match($event){'SELF_ORDER','ONLINE_ORDER'=>'Notifikasi transaksi baru, bukan konfirmasi pembayaran.','DIVISION_REQUEST'=>'Dikirim setelah pengajuan PO/SR dibagikan.','DAILY_SALES'=>'Kirim manual dari laporan Daily Sales.','default'=>'Notifikasi operasional Finance.'}; ?>
          <tr data-nc-row data-group="<?= html_escape($groupKey) ?>" data-search="<?= html_escape(mb_strtolower($title.' '.$help)) ?>">
            <th scope="row"><div class="nc-event-name"><?= html_escape($title) ?><?php if($event==='DAILY_SALES'): ?> <span class="badge text-bg-secondary nc-manual">MANUAL</span><?php endif; ?></div><div class="nc-event-help"><?= html_escape($help) ?></div></th>
            <?php foreach($channels as $channel=>$channelLabel): if(!isset($rules[$channel][$event])): ?><td class="text-muted small">Tidak tersedia</td><?php continue; endif; $rule=$rules[$channel][$event]; $prefix='notifications['.$channel.']['.$event.']'; $rowId='nc-'.$channel.'-'.$event; ?>
            <td class="nc-channel-cell">
              <div class="nc-channel-config">
                <label class="nc-enable" for="enabled-<?= html_escape($rowId) ?>"><input type="checkbox" id="enabled-<?= html_escape($rowId) ?>" name="<?= html_escape($prefix) ?>[enabled]" value="1" <?= !empty($rule['is_enabled'])?'checked':'' ?>>Aktif</label>
                <select class="form-select form-select-sm" name="<?= html_escape($prefix) ?>[mode]" aria-label="Ritme <?= html_escape($title.' '.$channelLabel) ?>"><option value="REALTIME" <?= ($rule['delivery_mode']??'REALTIME')==='REALTIME'?'selected':'' ?>>Real-time</option><option value="PERIODIC" <?= ($rule['delivery_mode']??'REALTIME')==='PERIODIC'?'selected':'' ?>>Berkala</option></select>
                <select class="form-select form-select-sm" name="<?= html_escape($prefix) ?>[interval]" aria-label="Interval <?= html_escape($title.' '.$channelLabel) ?>"><?php foreach($intervalOptions as $minutes=>$label): ?><option value="<?= $minutes ?>" <?= (int)($rule['interval_minutes']??15)===$minutes?'selected':'' ?>><?= html_escape($label) ?></option><?php endforeach; ?></select>
                <details class="nc-recipient"><summary>Pilih grup/tujuan penerima</summary>
                  <?php if(!empty($targets[$channel])): ?><div class="nc-target-list" role="group" aria-label="Pilih grup/tujuan <?= html_escape($title.' '.$channelLabel) ?>"><?php foreach($targets[$channel] as $key=>$target): $targetId='target-'.$channel.'-'.$event.'-'.substr(hash('sha256',(string)$key),0,10); ?><div class="nc-target-option"><input type="checkbox" id="<?= html_escape($targetId) ?>" name="<?= html_escape($prefix) ?>[targets][]" value="<?= html_escape($key) ?>" <?= isset($rule['targets'][$key])?'checked':'' ?> <?= !empty($target['unavailable'])?'disabled':'' ?>><label for="<?= html_escape($targetId) ?>"><?= html_escape($target['label']) ?><?= !empty($target['unavailable'])?' (ID tidak valid)':'' ?></label></div><?php endforeach; ?></div><?php else: ?><div class="nc-empty mt-1">Belum ada tujuan aktif. Tambahkan di pengaturan <?= html_escape($channelLabel) ?>.</div><?php endif; ?>
                </details>
              </div>
            </td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
        <tr id="nc-no-results" hidden><td colspan="3" class="text-center text-muted py-4">Tidak ada jenis notifikasi yang cocok.</td></tr>
        </tbody></table></div>
    </section>
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mt-3"><span class="small text-muted">Pengaturan tiap kanal tersimpan per event. Worker WA/Telegram harus aktif agar pesan dikirim.</span><button class="btn btn-primary" type="submit"><i class="ri ri-save-line me-1"></i>Simpan semua pengaturan</button></div>
  </form>
  <?php endif; ?>
</main>
<script>
(()=>{const rows=[...document.querySelectorAll('[data-nc-row]')],buttons=[...document.querySelectorAll('[data-nc-group]')],search=document.getElementById('nc-search'),empty=document.getElementById('nc-no-results');let group='all';function apply(){const q=(search?.value||'').trim().toLocaleLowerCase();let visible=0;for(const row of rows){const show=(group==='all'||row.dataset.group===group)&&(!q||row.dataset.search.includes(q));row.hidden=!show;if(show)visible++;}if(empty)empty.hidden=visible!==0;}buttons.forEach(button=>button.addEventListener('click',()=>{group=button.dataset.ncGroup;buttons.forEach(item=>item.classList.toggle('active',item===button));apply();}));search?.addEventListener('input',apply);})();
</script>
