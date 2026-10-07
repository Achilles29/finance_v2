<?php
$rows=is_array($rows ?? null)?$rows:[];
$unread=(int)($unread_count ?? 0);
$readCount=(int)($read_count ?? 0);
$filter=(string)($filter ?? 'UNREAD');
$page=max(1,(int)($page ?? 1));
$pages=max(1,(int)($pages ?? 1));
$totalRows=max(0,(int)($total_rows ?? 0));
$perPage=max(1,(int)($per_page ?? 50));
$visibleUnread=count(array_filter($rows,static fn($row)=>empty($row['read_at'])));
?>
<style>
  .admin-inbox-page{--inbox-ink:#30252a;--inbox-muted:#817178;--inbox-line:#eadfd9;--inbox-red:#8a1735;--inbox-cream:#fffaf5}
  .admin-inbox-hero{position:relative;overflow:hidden;border-radius:22px;padding:clamp(1.2rem,3vw,2rem);color:#fff!important;background:linear-gradient(112deg,#551629 0%,#8a1735 55%,#b8494b 100%);box-shadow:0 16px 38px rgba(80,20,41,.18)}
  .admin-inbox-hero:after{content:"";position:absolute;width:260px;height:260px;border:1px solid rgba(255,255,255,.13);border-radius:50%;right:-65px;top:-145px;box-shadow:0 0 0 30px rgba(255,255,255,.035),0 0 0 65px rgba(255,255,255,.025)}
  .admin-inbox-hero h1,.admin-inbox-hero p,.admin-inbox-hero .badge{position:relative;color:#fff!important}.admin-inbox-hero h1{font-size:clamp(1.35rem,3vw,2rem);font-weight:800;letter-spacing:-.035em;margin:0}.admin-inbox-hero p{color:rgba(255,255,255,.9)!important;max-width:680px;margin:.5rem 0 0}.admin-inbox-hero .badge{background:rgba(255,255,255,.16)!important}
  .admin-inbox-stat{height:100%;border:1px solid var(--inbox-line);border-radius:16px;background:#fff;padding:1rem 1.1rem;box-shadow:0 6px 20px rgba(60,34,35,.04)}
  .admin-inbox-stat .value{font-size:1.65rem;font-weight:800;color:var(--inbox-ink);line-height:1.1}.admin-inbox-stat .label{font-size:.72rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--inbox-muted)}
  .admin-inbox-list{border:1px solid var(--inbox-line);border-radius:14px;background:#fff;max-height:min(72vh,900px);overflow-y:auto;overscroll-behavior:contain;scrollbar-gutter:stable}.admin-inbox-row{display:grid;grid-template-columns:24px 42px minmax(0,1fr) auto;gap:.75rem;align-items:start;padding:1rem 1.1rem;border-bottom:1px solid #f0e9e5}.admin-inbox-row:last-child{border-bottom:0}.admin-inbox-row.is-unread{background:linear-gradient(90deg,#fff4e8,#fff 52%)}.admin-inbox-select{padding-top:.55rem}.admin-inbox-select input{width:1.05rem;height:1.05rem;cursor:pointer;accent-color:var(--inbox-red)}
  .admin-inbox-icon{width:40px;height:40px;border-radius:13px;background:#f7e8e9;color:var(--inbox-red);display:grid;place-items:center;font-size:1.15rem}.admin-inbox-row h3{font-size:.95rem;font-weight:750;color:var(--inbox-ink);margin:0}.admin-inbox-row p{font-size:.84rem;color:#685b60;margin:.28rem 0 .5rem}.admin-inbox-meta{font-size:.72rem;color:var(--inbox-muted)}
  .admin-inbox-bell-list{max-height:420px;overflow:auto}.admin-inbox-bell-row{display:block;padding:.75rem 1rem;border-bottom:1px solid #f1e9e4;color:inherit;text-decoration:none}.admin-inbox-bell-row:hover{background:#fff8f2;color:inherit}.admin-inbox-bell-row strong{display:block;font-size:.81rem}.admin-inbox-bell-row span{display:block;font-size:.75rem;color:#76686e;margin-top:.2rem}
  @media(max-width:575.98px){.admin-inbox-row{grid-template-columns:20px 34px minmax(0,1fr);gap:.6rem;padding:.85rem}.admin-inbox-icon{width:34px;height:34px}.admin-inbox-row .admin-inbox-actions{grid-column:3}.admin-inbox-hero{border-radius:17px}}
</style>
<main class="admin-inbox-page" id="adminInboxPage" data-inbox-poll="<?= html_escape(site_url('admin-inbox/poll')) ?>" data-inbox-read="<?= html_escape(site_url('admin-inbox/read')) ?>" data-inbox-read-all="<?= html_escape(site_url('admin-inbox/read-all')) ?>" data-inbox-read-selected="<?= html_escape(site_url('admin-inbox/read-selected')) ?>" data-inbox-csrf="<?= html_escape((string)($admin_inbox_csrf ?? '')) ?>">
  <section class="admin-inbox-hero mb-3">
    <div class="position-relative" style="z-index:1"><span class="badge rounded-pill mb-2"><i class="ri ri-shield-star-line me-1"></i>ADMIN ONLY</span><h1>Kotak Masuk Operasional</h1><p>Satu tempat untuk meninjau pengajuan, perubahan stok penting, dan peringatan operasional.</p></div>
  </section>
  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="admin-inbox-stat"><div class="label">Belum dibaca</div><div class="value" data-inbox-page-count><?= number_format($unread) ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="admin-inbox-stat"><div class="label">Pengajuan absensi</div><div class="value"><?= count(array_filter($rows,static fn($r)=>$r['event_code']==='ATTENDANCE_PENDING')) ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="admin-inbox-stat"><div class="label">Pengajuan divisi</div><div class="value"><?= count(array_filter($rows,static fn($r)=>$r['event_code']==='DIVISION_REQUEST_PENDING')) ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="admin-inbox-stat"><div class="label">Peringatan stok</div><div class="value"><?= count(array_filter($rows,static fn($r)=>in_array($r['event_code'],['STOCK_DEFICIT_ACTIVE','STOCK_ADJUSTMENT_POSTED'],true))) ?></div></div></div>
  </div>
  <section class="card border-0 shadow-sm rounded-4">
    <div class="card-header bg-white border-0 d-flex flex-wrap gap-3 justify-content-between align-items-center p-3 p-lg-4">
      <div><h2 class="h5 fw-bold mb-1">Aktivitas penting</h2><div class="small text-muted">Notifikasi terselesaikan otomatis ketika sumbernya tidak lagi aktif.</div></div>
      <div class="d-flex flex-wrap gap-2 align-items-center"><div class="btn-group btn-group-sm" role="group" aria-label="Filter status pesan"><a class="btn <?= $filter==='UNREAD'?'btn-danger':'btn-outline-secondary' ?>" href="<?= site_url('admin-inbox?filter=unread') ?>">Belum dibaca <span class="badge <?= $filter==='UNREAD'?'text-bg-light text-danger':'text-bg-secondary' ?> ms-1"><?= number_format($unread) ?></span></a><a class="btn <?= $filter==='READ'?'btn-danger':'btn-outline-secondary' ?>" href="<?= site_url('admin-inbox?filter=read') ?>">Sudah dibaca <span class="badge <?= $filter==='READ'?'text-bg-light text-danger':'text-bg-secondary' ?> ms-1"><?= number_format($readCount) ?></span></a></div><?php if($filter==='UNREAD'): ?><label class="small text-muted d-flex gap-2 align-items-center mb-0"><input class="form-check-input m-0" type="checkbox" data-inbox-select-all <?= $visibleUnread===0?'disabled':'' ?>>Pilih semua di halaman</label><button type="button" class="btn btn-sm btn-outline-primary" data-inbox-read-selected disabled><i class="ri ri-check-line me-1"></i>Tandai pilihan dibaca</button><button type="button" class="btn btn-sm btn-outline-secondary" data-inbox-read-all <?= $unread===0?'disabled':'' ?>><i class="ri ri-check-double-line me-1"></i>Tandai semua dibaca</button><?php endif; ?></div>
    </div>
    <div class="card-body pt-0"><div class="admin-inbox-list" data-inbox-page-list data-inbox-filter="<?= html_escape($filter) ?>">
      <?php if (!$rows): ?><div class="text-center py-5"><div class="display-6 text-muted mb-2"><i class="ri ri-inbox-2-line"></i></div><div class="fw-bold"><?= $filter==='UNREAD'?'Tidak ada pesan belum dibaca':'Belum ada pesan yang ditandai dibaca' ?></div><div class="small text-muted"><?= $filter==='UNREAD'?'Semua pesan yang belum dibaca akan muncul di sini.':'Pesan hanya masuk ke tab ini setelah Anda menandainya dibaca.' ?></div></div><?php endif; ?>
      <?php foreach ($rows as $row): $unreadRow=empty($row['read_at']); $icon=match((string)$row['event_code']){'ATTENDANCE_PENDING'=>'ri-calendar-check-line','DIVISION_REQUEST_PENDING'=>'ri-file-list-3-line','STOCK_ADJUSTMENT_POSTED'=>'ri-equalizer-line',default=>'ri-alert-line'}; ?>
      <article class="admin-inbox-row <?= $unreadRow?'is-unread':'' ?>" data-inbox-row="<?= (int)$row['id'] ?>">
        <div class="admin-inbox-select"><?php if($unreadRow): ?><input type="checkbox" aria-label="Pilih <?= html_escape((string)$row['title']) ?>" data-inbox-select="<?= (int)$row['id'] ?>"><?php endif; ?></div>
        <div class="admin-inbox-icon"><i class="ri <?= $icon ?>"></i></div>
        <div><h3><?= html_escape((string)$row['title']) ?><?php if($unreadRow): ?> <span class="badge rounded-pill bg-danger-subtle text-danger">Baru</span><?php endif; ?></h3><p><?= html_escape((string)$row['message']) ?></p><div class="admin-inbox-meta"><?= html_escape(date('d M Y H:i',strtotime((string)$row['updated_at']))) ?> · <?= html_escape(str_replace('_',' ',(string)$row['event_code'])) ?></div></div>
        <div class="admin-inbox-actions d-flex gap-2"><a class="btn btn-sm btn-outline-danger" href="<?= html_escape((string)$row['target_url']) ?>">Buka <i class="ri ri-arrow-right-up-line"></i></a><?php if($unreadRow): ?><button type="button" class="btn btn-sm btn-light" data-inbox-mark="<?= (int)$row['id'] ?>" title="Tandai dibaca" aria-label="Tandai dibaca"><i class="ri ri-check-line"></i></button><?php endif; ?></div>
      </article>
      <?php endforeach; ?>
    </div><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-1 pt-3"><div class="small text-muted">Menampilkan <?= $totalRows ? (($page-1)*$perPage+1).'–'.min($totalRows,$page*$perPage) : '0' ?> dari <?= number_format($totalRows) ?> pesan · 50 per halaman</div><?php if($pages>1): ?><nav aria-label="Pagination kotak masuk"><ul class="pagination pagination-sm mb-0"><?php $base='admin-inbox?filter='.strtolower($filter).'&page='; ?><li class="page-item <?= $page<=1?'disabled':'' ?>"><a class="page-link" href="<?= site_url($base.max(1,$page-1)) ?>" aria-label="Sebelumnya">‹</a></li><?php for($p=max(1,$page-2);$p<=min($pages,$page+2);$p++): ?><li class="page-item <?= $p===$page?'active':'' ?>"><a class="page-link" href="<?= site_url($base.$p) ?>"><?= $p ?></a></li><?php endfor; ?><li class="page-item <?= $page>=$pages?'disabled':'' ?>"><a class="page-link" href="<?= site_url($base.min($pages,$page+1)) ?>" aria-label="Berikutnya">›</a></li></ul></nav><?php endif; ?></div></div>
  </section>
</main>
