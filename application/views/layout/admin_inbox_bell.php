<?php
$inboxCi =& get_instance();
$inboxToken=(string)$inboxCi->session->userdata('admin_inbox_csrf');
if (!preg_match('/\A[a-f0-9]{64}\z/D',$inboxToken)) {
  $inboxToken=bin2hex(random_bytes(32));
  $inboxCi->session->set_userdata('admin_inbox_csrf',$inboxToken);
}
?>
<style>
  .admin-inbox-bell .admin-inbox-bell-button{width:40px;height:40px;border-radius:14px;color:#725f66!important;display:grid;place-items:center;transition:background .18s,color .18s}
  .admin-inbox-bell .admin-inbox-bell-button:hover,.admin-inbox-bell.show .admin-inbox-bell-button{background:#f8e9e9;color:#8a1735!important}
  .admin-inbox-bell .dropdown-menu{border-radius:18px!important;box-shadow:0 18px 48px #32121f26!important}
  .admin-inbox-bell-list{max-height:min(62vh,440px);overflow:auto}
  .admin-inbox-bell-row{display:block;padding:.8rem 1rem;border-bottom:1px solid #f1e9e4;color:inherit;text-decoration:none;transition:background .15s}
  .admin-inbox-bell-row:hover{background:#fff7f1;color:inherit}.admin-inbox-bell-row.is-unread{background:#fffaf3}
  .admin-inbox-bell-row strong{display:block;font-size:.82rem;color:#33252b;line-height:1.3}.admin-inbox-bell-row span{display:block;font-size:.76rem;color:#76686e;margin-top:.25rem;line-height:1.35}
  .admin-inbox-bell-row .admin-inbox-new{display:inline-block;margin-top:.4rem;color:#a31d39;font-weight:800;font-size:.62rem;letter-spacing:.06em}
  @media(max-width:575px){.admin-inbox-bell .dropdown-menu{position:fixed!important;top:58px!important;right:8px!important;left:auto!important;transform:none!important}}
</style>
<div class="dropdown admin-inbox-bell" data-inbox-poll="<?= html_escape(site_url('admin-inbox/poll')) ?>"
 data-inbox-url="<?= html_escape(site_url('admin-inbox')) ?>" data-inbox-read="<?= html_escape(site_url('admin-inbox/read')) ?>"
 data-inbox-read-all="<?= html_escape(site_url('admin-inbox/read-all')) ?>" data-inbox-read-selected="<?= html_escape(site_url('admin-inbox/read-selected')) ?>"
 data-inbox-csrf="<?= html_escape($inboxToken) ?>">
  <button class="btn btn-link nav-link p-0 position-relative admin-inbox-bell-button" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Kotak masuk notifikasi">
    <i class="ri ri-notification-3-line" style="font-size:1.25rem"></i>
    <span class="badge rounded-pill bg-danger position-absolute top-0 start-100 translate-middle" data-inbox-badge hidden>0</span>
  </button>
  <div class="dropdown-menu dropdown-menu-end border-0 p-0 overflow-hidden" style="width:min(390px,calc(100vw - 24px))">
    <div class="d-flex justify-content-between align-items-center px-3 py-3 border-bottom" style="background:linear-gradient(110deg,#fff9f5,#f8eeee)">
      <div><div class="fw-bold text-dark">Kotak Masuk</div><div class="small text-muted">Pusat notifikasi Superadmin</div></div>
      <span class="badge rounded-pill bg-danger-subtle text-danger" data-inbox-count-label>0 belum dibaca</span>
    </div>
    <div data-inbox-bell-list class="admin-inbox-bell-list"><div class="px-3 py-4 small text-muted text-center">Memuat notifikasi…</div></div>
    <div class="d-flex gap-2 p-2 border-top"><button type="button" class="btn btn-sm btn-light flex-grow-1" data-inbox-read-all><i class="ri ri-check-double-line me-1"></i>Tandai semua dibaca</button><a href="<?= site_url('admin-inbox') ?>" class="btn btn-sm btn-outline-danger flex-grow-1">Buka kotak masuk <i class="ri ri-arrow-right-line"></i></a></div>
  </div>
</div>
