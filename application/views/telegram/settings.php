<?php
$commandBot = trim(Telegram_config::value('FINANCE_TELEGRAM_BOT_USERNAME')) ?: 'username_bot';
$botCheck = (array)($bot_check ?? []);
$webhookCheck = (array)($webhook_check ?? []);
$discoveredTargets = (array)($discovered_targets ?? []);
$activeTargets = max(0, (int)($active_target_count ?? 0));
$isEnabled = !empty($enabled);
$tokenReady = !empty($token_configured);
$secretReady = !empty($secret_configured);
$webhookUrlReady = !empty($webhook_url_configured);
$serverReady = $tokenReady && $secretReady && $webhookUrlReady;

$checkSucceeded = static function (array $check): bool {
    if (array_key_exists('ok', $check)) {
        return $check['ok'] === true || $check['ok'] === 1 || $check['ok'] === '1';
    }

    $status = strtoupper(trim((string)($check['status'] ?? '')));
    return in_array($status, ['OK', 'READY', 'SUCCESS', 'VERIFIED', 'CONNECTED'], true);
};

$botReady = $checkSucceeded($botCheck);
$botDetails = is_array($botCheck['bot'] ?? null) ? $botCheck['bot'] : [];
$botDisplayName = trim((string)($botDetails['first_name'] ?? ''));
$botUsername = trim((string)($botDetails['username'] ?? ''));
$webhookDetails = is_array($webhookCheck['webhook'] ?? null) ? $webhookCheck['webhook'] : [];
$webhookReady = $checkSucceeded($webhookCheck)
    && !empty($webhookDetails['configured'])
    && !empty($webhookDetails['url_matches_configured']);
$canEnable = $serverReady && $activeTargets > 0;
$canChangeSwitch = !empty($can_edit) && ($isEnabled || $canEnable);
$canCheckBotNow = !empty($can_test) && $serverReady;
$canDiscoverNow = !empty($can_test) && $serverReady;
$canInstallWebhookNow = !empty($can_edit) && $serverReady;
$canCheckWebhookNow = !empty($can_test) && $serverReady;
$canSendTestNow = !empty($can_test) && $serverReady && $activeTargets > 0;
$discoveryExpiresLabel = '';
if (!empty($discovery_expires_at)) {
    $discoveryExpiresLabel = (new DateTimeImmutable('@' . (int)$discovery_expires_at))
        ->setTimezone(new DateTimeZone('Asia/Jakarta'))
        ->format('d-m-Y H:i') . ' WIB';
}

if (!$serverReady) {
    $nextTitle = 'Minta admin server melengkapi 3 konfigurasi';
    $nextText = 'Token bot, webhook secret, dan URL webhook kanonis harus berstatus Siap sebelum setup dilanjutkan.';
} elseif ($activeTargets < 1 && $discoveredTargets) {
    $nextTitle = 'Simpan target tepercaya';
    $nextText = 'Periksa nama dan tipe kandidat, lalu simpan hanya grup atau channel yang benar-benar Anda kenal.';
} elseif (!$botReady && $activeTargets < 1) {
    $nextTitle = 'Periksa bot';
    $nextText = 'Tambahkan bot ke grup atau channel internal tepercaya, kirim /menu, lalu klik Periksa Bot.';
} elseif ($activeTargets < 1 && !$discoveredTargets) {
    $nextTitle = 'Temukan grup atau channel';
    $nextText = 'Setelah /menu dikirim di Telegram, klik Temukan. Hasil penemuan hanya tersedia sementara.';
} elseif (!$isEnabled) {
    $nextTitle = 'Kirim test saat bot masih nonaktif';
    $nextText = 'Kirim pesan test ke target aktif. Setelah pesan diterima, nyalakan Bot aktif dan simpan.';
} elseif ($webhookCheck && !$webhookReady) {
    $nextTitle = 'Pasang dan periksa webhook';
    $nextText = 'Klik Pasang Webhook, lalu klik Periksa Status Webhook sampai status verifikasi hijau.';
} else {
    $nextTitle = 'Kelola laporan dan tujuan pengiriman';
    $nextText = 'Atur penerima di tab Notifikasi. Jenis laporan dan jam kirim dikelola melalui Notification Center.';
}

$statusBadge = static function (bool $ready, string $readyText = 'Siap', string $pendingText = 'Belum siap'): string {
    $class = $ready ? 'bg-success' : 'bg-secondary';
    $text = $ready ? $readyText : $pendingText;
    return '<span class="badge ' . $class . '">' . html_escape($text) . '</span>';
};
?>
<link rel="stylesheet" href="<?= html_escape(base_url('assets/css/telegram-settings.css')) ?>">
<div class="container-xxl py-3 tg-settings" id="telegram-settings">
<header class="tg-settings-header">
<div><div class="tg-settings-eyebrow">Integrasi & laporan</div><h4>Pengaturan Telegram</h4><p>Kelola koneksi bot, tujuan chat, dan pengiriman laporan dari satu tempat.</p></div>
<div class="d-flex flex-wrap gap-2"><a class="btn btn-sm btn-outline-primary" href="<?= html_escape(site_url('notification-center')) ?>">Notification Center</a><?php if (!empty($can_guide)): ?><a class="btn btn-sm btn-light border" href="<?= html_escape(site_url('telegram/guide')) ?>"><i class="ri-question-line"></i> Panduan</a><?php endif; ?></div>
</header>
  <?php if ($flash = $this->session->flashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= html_escape($flash) ?></div>
  <?php endif; ?>
  <?php if ($flash = $this->session->flashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= html_escape($flash) ?></div>
  <?php endif; ?>


<div class="tg-settings-summary mb-3">
<div><span>Bot terpasang</span><strong class="text-break">@<?= html_escape($commandBot) ?></strong></div>
<div><span>Status pengiriman</span><strong><?= $statusBadge($isEnabled, 'Aktif', 'Nonaktif') ?></strong></div>
<div><span>Tujuan aktif</span><strong><?= $activeTargets ?> chat</strong></div>
<div><span>Konfigurasi server</span><strong><?= $statusBadge($serverReady, 'Lengkap', 'Belum lengkap') ?></strong></div>
</div>
<div class="card border-0 shadow-sm tg-settings-shell">
<div class="card-header bg-transparent p-0"><ul class="nav nav-tabs tg-settings-tabs" id="telegram-settings-tabs" role="tablist" aria-label="Kelompok pengaturan Telegram">
<li class="nav-item" role="presentation"><button class="nav-link active" id="tg-settings-overview-tab" data-bs-toggle="tab" data-bs-target="#tg-settings-overview" type="button" role="tab" aria-controls="tg-settings-overview" aria-selected="true"><i class="ri-dashboard-line" aria-hidden="true"></i> Ringkasan</button></li>
<li class="nav-item" role="presentation"><button class="nav-link" id="tg-settings-connection-tab" data-bs-toggle="tab" data-bs-target="#tg-settings-connection" type="button" role="tab" aria-controls="tg-settings-connection" aria-selected="false"><i class="ri-links-line" aria-hidden="true"></i> Koneksi Bot</button></li>
<li class="nav-item" role="presentation"><button class="nav-link" id="tg-settings-targets-tab" data-bs-toggle="tab" data-bs-target="#tg-settings-targets" type="button" role="tab" aria-controls="tg-settings-targets" aria-selected="false"><i class="ri-group-line" aria-hidden="true"></i> Tujuan Chat</button></li>
<li class="nav-item" role="presentation"><button class="nav-link" id="tg-settings-test-tab" data-bs-toggle="tab" data-bs-target="#tg-settings-test" type="button" role="tab" aria-controls="tg-settings-test" aria-selected="false"><i class="ri-send-plane-line" aria-hidden="true"></i> Tes Pesan</button></li>
<li class="nav-item" role="presentation"><button class="nav-link" id="tg-settings-notifications-tab" data-bs-toggle="tab" data-bs-target="#tg-settings-notifications" type="button" role="tab" aria-controls="tg-settings-notifications" aria-selected="false"><i class="ri-notification-3-line" aria-hidden="true"></i> Notifikasi</button></li>
<li class="nav-item" role="presentation"><button class="nav-link" id="tg-settings-server-tab" data-bs-toggle="tab" data-bs-target="#tg-settings-server" type="button" role="tab" aria-controls="tg-settings-server" aria-selected="false"><i class="ri-server-line" aria-hidden="true"></i> Admin Server</button></li>
</ul></div>
<div class="card-body tab-content" id="telegram-settings-content">
<section class="tab-pane fade show active" id="tg-settings-overview" role="tabpanel" aria-labelledby="tg-settings-overview-tab" tabindex="0">
<div class="row g-3">
<div class="col-lg-5">            <div class="card h-100 border">
              <div class="card-header bg-transparent fw-semibold">Status pengiriman bot</div>
              <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3"><span>Status saat ini</span><?= $statusBadge($isEnabled, 'Aktif', 'Nonaktif') ?></div>
                <?php if (!empty($can_edit)): ?>
                  <form method="post" action="<?= html_escape(site_url('telegram/settings')) ?>">
                    <input type="hidden" name="tg_settings_csrf" value="<?= html_escape($settings_csrf ?? '') ?>">
                    <input type="hidden" name="enabled" value="0">
                    <div class="form-check form-switch mb-3">
                      <input class="form-check-input" id="tg-enabled" type="checkbox" name="enabled" value="1" <?= $isEnabled ? 'checked' : '' ?> <?= $canChangeSwitch ? '' : 'disabled' ?>>
                      <label class="form-check-label" for="tg-enabled">Bot aktif</label>
                    </div>
                    <button class="btn btn-primary" type="submit" <?= $canChangeSwitch ? '' : 'disabled' ?>>Simpan switch</button>
                  </form>
                  <?php if (!$isEnabled && !$canEnable): ?><div class="form-text">Tiga status server dan minimal satu target aktif harus siap.</div><?php endif; ?>
                <?php else: ?>
                  <p class="text-muted mb-0">Anda tidak memiliki izin mengubah switch.</p>
                <?php endif; ?>
              </div>
            </div>
</div>
<div class="col-lg-7"><div class="card border h-100"><div class="card-body">
<div class="tg-settings-eyebrow mb-2">Langkah berikutnya</div><h5 class="fw-bold"><?= html_escape($nextTitle) ?></h5><p class="text-muted"><?= html_escape($nextText) ?></p>
<div class="tg-settings-shortcuts"><a href="#tg-settings-connection" data-tg-open="connection">Periksa koneksi <i class="ri-arrow-right-line"></i></a><a href="#tg-settings-targets" data-tg-open="targets">Kelola tujuan chat <i class="ri-arrow-right-line"></i></a><a href="<?= html_escape(site_url('telegram/log')) ?>">Lihat log pengiriman <i class="ri-arrow-right-line"></i></a></div>
</div></div></div></div>
<div class="alert alert-light border mt-3 mb-0 small"><strong>Dua jenis pengiriman, satu bot.</strong> Balasan perintah dikirim ke chat yang meminta laporan. Notifikasi otomatis mengikuti tujuan dan jadwal di Notification Center. Jangan membuat jadwal ganda untuk laporan yang sama.</div>
</section>
<section class="tab-pane fade" id="tg-settings-connection" role="tabpanel" aria-labelledby="tg-settings-connection-tab" tabindex="0">
        <div class="row g-3 mb-3">
          <div class="col-lg-7">
            <div class="card h-100 border">
              <div class="card-header bg-transparent fw-semibold">1. Status server</div>
              <div class="card-body">
                <p class="text-muted small">Lanjutkan setelah ketiganya hijau. Nilai credential tidak pernah ditampilkan.</p>
                <ul class="list-group list-group-flush">
                  <li class="list-group-item px-0 d-flex justify-content-between align-items-center gap-3"><span>Token bot</span><?= $statusBadge($tokenReady) ?></li>
                  <li class="list-group-item px-0 d-flex justify-content-between align-items-center gap-3"><span>Webhook secret</span><?= $statusBadge($secretReady) ?></li>
                  <li class="list-group-item px-0 d-flex justify-content-between align-items-center gap-3"><span>URL webhook kanonis</span><?= $statusBadge($webhookUrlReady) ?></li>
                </ul>
              </div>
            </div>
          </div>
          <div class="col-lg-5">
            <div class="card h-100 border">
              <div class="card-header bg-transparent fw-semibold">2. Periksa bot</div>
              <div class="card-body d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center mb-2"><span>Status aman</span><?= $statusBadge($botReady, 'Terverifikasi', 'Belum terverifikasi') ?></div>
                <?php if ($botReady && $botUsername !== ''): ?>
                  <div class="alert alert-success py-2 small" role="status">
                    Bot dikenali: <strong><?= html_escape($botDisplayName !== '' ? $botDisplayName : $botUsername) ?></strong>
                    (@<?= html_escape($botUsername) ?>)
                  </div>
                <?php endif; ?>
                <p class="text-muted small">Pemeriksaan hanya menampilkan hasil verifikasi, bukan token atau respons mentah Telegram.</p>
                <form class="mt-auto" method="post" action="<?= html_escape(site_url('telegram/setup_check_bot')) ?>">
                  <input type="hidden" name="tg_bot_check_csrf" value="<?= html_escape($bot_check_csrf ?? '') ?>">
                  <button class="btn btn-primary" type="submit" <?= $canCheckBotNow ? '' : 'disabled' ?>>Periksa Bot</button>
                </form>
                <?php if (empty($can_test)): ?><div class="form-text">Anda tidak memiliki izin pemeriksaan.</div><?php elseif (!$serverReady): ?><div class="form-text">Tunggu tiga status server menjadi hijau.</div><?php endif; ?>
              </div>
            </div>
          </div>
        </div>

        <div class="card border mb-3">
          <div class="card-header bg-transparent fw-semibold">Webhook & penerimaan perintah</div>
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
              <div>
                <div class="fw-semibold">Status webhook</div>
                <div class="text-muted small">Hanya hasil verifikasi aman yang ditampilkan. URL Telegram lain, error mentah, update, pesan, dan data pengirim tidak ditampilkan.</div>
              </div>
              <?= $statusBadge($webhookReady, 'Terverifikasi', 'Belum terverifikasi') ?>
            </div>
            <div class="d-flex flex-wrap gap-2">
              <form method="post" action="<?= html_escape(site_url('telegram/setup_install_webhook')) ?>">
                <input type="hidden" name="tg_webhook_install_csrf" value="<?= html_escape($webhook_install_csrf ?? '') ?>">
                <button class="btn btn-primary" type="submit" <?= $canInstallWebhookNow ? '' : 'disabled' ?>>Pasang Webhook</button>
              </form>
              <form method="post" action="<?= html_escape(site_url('telegram/setup_check_webhook')) ?>">
                <input type="hidden" name="tg_webhook_check_csrf" value="<?= html_escape($webhook_check_csrf ?? '') ?>">
                <button class="btn btn-outline-primary" type="submit" <?= $canCheckWebhookNow ? '' : 'disabled' ?>>Periksa Status Webhook</button>
              </form>
            </div>
            <?php if (empty($can_edit) && empty($can_test)): ?><div class="form-text">Anda tidak memiliki izin memasang atau memeriksa webhook.</div><?php endif; ?>
          </div>
        </div>


</section>
<section class="tab-pane fade" id="tg-settings-targets" role="tabpanel" aria-labelledby="tg-settings-targets-tab" tabindex="0">
  <div class="alert alert-warning border-warning shadow-sm" role="alert">
    <div class="d-flex gap-2">
      <i class="ri-shield-user-line fs-4" aria-hidden="true"></i>
      <div><strong>Gunakan hanya grup internal atau akun pribadi tepercaya.</strong><br>Target yang disetujui dapat membaca laporan stok, keuangan dan absensi. Penemuan chat bukan pemberian izin otomatis. Jangan menyetujui akun atau grup yang tidak Anda kenal.</div>
    </div>
  </div>

<div class="card border mb-3"><div class="card-header bg-transparent d-flex justify-content-between align-items-center flex-wrap gap-2"><h5 class="mb-0">Tujuan aktif <span class="badge bg-secondary"><?= $activeTargets ?></span></h5><a class="btn btn-sm btn-outline-primary" href="<?= html_escape(site_url('telegram')) ?>">Kelola tujuan & izin</a></div><div class="card-body">
<?php if (empty($targets)): ?><p class="text-muted mb-0">Belum ada tujuan aktif. Temukan dan setujui chat di bawah.</p><?php else: ?>
<div class="row g-2"><?php foreach ((array)$targets as $target): ?><div class="col-md-6"><div class="tg-settings-target"><div><strong><?= html_escape($target['title'] ?? 'Tanpa nama') ?></strong><div class="small text-muted"><?= html_escape($target['target_type'] ?? '') ?> &middot; <?= html_escape($target['chat_id'] ?? '') ?></div></div><span class="badge <?= !empty($target['allow_commands']) ? 'bg-success' : 'bg-secondary' ?>"><?= !empty($target['allow_commands']) ? 'Perintah aktif' : 'Tanpa perintah' ?></span></div></div><?php endforeach; ?></div><?php endif; ?></div></div>        <div class="card border mb-3">
          <div class="card-header bg-transparent fw-semibold">Temukan chat baru</div>
          <div class="card-body">
            <div class="d-flex align-items-start justify-content-between flex-wrap gap-2 mb-3">
              <div>
                <p class="mb-1">Kirim <code>/menu@<?= html_escape($commandBot) ?></code> di grup, atau <code>/start</code> di chat pribadi. Setelah itu klik Temukan.</p>
                <?php if ($discoveryExpiresLabel !== ''): ?><div class="text-muted small">Kandidat tersedia sampai <?= html_escape($discoveryExpiresLabel) ?>.</div><?php endif; ?>
              </div>
              <form method="post" action="<?= html_escape(site_url('telegram/setup_discover_targets')) ?>">
                <input type="hidden" name="tg_target_discovery_csrf" value="<?= html_escape($target_discovery_csrf ?? '') ?>">
                <button class="btn btn-outline-primary" type="submit" <?= $canDiscoverNow ? '' : 'disabled' ?>><i class="ri-search-line me-1"></i>Temukan</button>
              </form>
            </div>

            <?php if ($discoveredTargets): ?>
              <div class="row g-2">
                <?php foreach ($discoveredTargets as $candidate): ?>
                  <?php
                  $candidate = (array)$candidate;
                  $candidateKey = (string)($candidate['candidate_key'] ?? '');
                  ?>
                  <div class="col-md-6">
                    <div class="border rounded p-3 h-100 d-flex flex-column">
                      <div class="fw-semibold"><?= html_escape($candidate['title'] ?? 'Tanpa nama') ?></div>
                      <div class="small text-muted mb-1"><?= html_escape($candidate['target_type'] ?? '-') ?></div>
                      <code class="small mb-3"><?= html_escape($candidate['chat_id'] ?? '-') ?></code>
                      <form class="mt-auto" method="post" action="<?= html_escape(site_url('telegram/setup_save_discovered_target')) ?>">
                        <input type="hidden" name="tg_discovered_target_save_csrf" value="<?= html_escape($discovered_target_save_csrf ?? '') ?>">
                        <input type="hidden" name="candidate_key" value="<?= html_escape($candidateKey) ?>">
                        <button class="btn btn-outline-success btn-sm" type="submit" <?= !empty($can_target_create) && $candidateKey !== '' ? '' : 'disabled' ?>>Simpan target ini</button>
                      </form>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="text-muted small">Belum ada kandidat. Grup, channel, dan chat pribadi yang baru mengirim perintah ke bot akan ditampilkan di sini.</div>
            <?php endif; ?>
            <?php if (empty($can_target_create)): ?><div class="form-text mt-2">Anda tidak memiliki izin membuat target.</div><?php endif; ?>
          </div>
        </div>


</section>
<section class="tab-pane fade" id="tg-settings-test" role="tabpanel" aria-labelledby="tg-settings-test-tab" tabindex="0">
<div class="row g-3"><div class="col-lg-8">            <div class="card h-100 border">
              <div class="card-header bg-transparent fw-semibold">Kirim pesan percobaan</div>
              <div class="card-body">
                <?php if (!empty($can_test)): ?>
                  <form method="post" action="<?= html_escape(site_url('telegram/test_send')) ?>">
                    <input type="hidden" name="tg_test_send_csrf" value="<?= html_escape($test_csrf ?? '') ?>">
                    <input type="hidden" name="request_id" value="<?= html_escape($test_request_id ?? '') ?>">
                    <div class="mb-2">
                      <label class="form-label" for="tg-test-target">Target aktif</label>
                      <select class="form-select" id="tg-test-target" name="target_id" required <?= $canSendTestNow ? '' : 'disabled' ?>>
                        <option value="">Pilih target</option>
                        <?php foreach ((array)($targets ?? []) as $target): ?>
                          <?php $target = (array)$target; ?>
                          <option value="<?= (int)($target['id'] ?? 0) ?>"><?= html_escape($target['title'] ?? 'Tanpa nama') ?> (<?= html_escape($target['chat_id'] ?? '-') ?>)</option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="mb-3">
                      <label class="form-label" for="tg-test-message">Pesan test</label>
                      <textarea class="form-control" id="tg-test-message" name="message" rows="3" maxlength="1000" required <?= $canSendTestNow ? '' : 'disabled' ?>>Test Telegram dari Finance App</textarea>
                    </div>
                    <button class="btn btn-success" type="submit" <?= $canSendTestNow ? '' : 'disabled' ?>><i class="ri-send-plane-line me-1"></i>Kirim Test</button>
                  </form>
                  <?php if (!$canSendTestNow): ?><div class="form-text">Pastikan konfigurasi server siap dan simpan minimal satu target aktif terlebih dahulu. Switch tidak perlu dinyalakan untuk melakukan test.</div><?php endif; ?>
                <?php else: ?>
                  <p class="text-muted mb-0">Anda tidak memiliki izin mengirim test.</p>
                <?php endif; ?>
              </div>
            </div>
</div><div class="col-lg-4"><aside class="alert alert-light border small"><h6 class="fw-bold">Periksa sebelum mengirim</h6><p>Pilih chat yang benar. Pesan percobaan langsung dikirim ke tujuan yang dipilih, bukan ke semua penerima.</p><p>Test dapat dilakukan meskipun switch bot nonaktif. Untuk balasan perintah dan notifikasi otomatis, switch harus aktif.</p><a href="<?= html_escape(site_url('telegram/log')) ?>">Lihat hasil pengiriman</a></aside></div></div>
</section>
<section class="tab-pane fade" id="tg-settings-notifications" role="tabpanel" aria-labelledby="tg-settings-notifications-tab" tabindex="0">
<?php $this->load->view('notifications/settings', [
'notification_channel' => 'TELEGRAM', 'notification_can_edit' => !empty($can_edit),
'notification_csrf_name' => 'tg_settings_csrf', 'notification_csrf' => (string)($settings_csrf ?? ''),
'notification_action' => 'telegram/notification-settings',
]); ?>
</section>
<section class="tab-pane fade" id="tg-settings-server" role="tabpanel" aria-labelledby="tg-settings-server-tab" tabindex="0">
<div class="tg-settings-admin">        <h5 class="fw-bold">Tugas admin server</h5>
        <p>Hanya konfigurasi berikut yang dikerjakan di server. Token dan webhook secret adalah password, sehingga nilainya tidak boleh dimasukkan, disalin, atau ditampilkan melalui UI aplikasi.</p>
        <ul>
          <li><code>FINANCE_TELEGRAM_BOT_TOKEN</code> - token yang diserahkan pemilik bot melalui saluran aman.</li>
          <li><code>FINANCE_TELEGRAM_WEBHOOK_SECRET</code> - credential terpisah untuk memverifikasi panggilan webhook.</li>
          <li><code>FINANCE_TELEGRAM_WEBHOOK_URL</code> - URL HTTPS kanonis aplikasi yang berakhir dengan <code>/telegram_webhook</code>.</li>
        </ul>
        <?php if (!empty($webhook_url)): ?>
          <p class="mb-1">URL kanonis yang diharapkan aplikasi:</p>
          <div class="bg-light border rounded p-3 mb-3"><code class="text-break"><?= html_escape($webhook_url) ?></code></div>
        <?php endif; ?>
        <p>Pastikan ketiga environment tersedia pada PHP-FPM dan CLI/cron, lalu reload proses terkait setelah konfigurasi berubah. Pemeriksaan bot dan webhook selanjutnya dilakukan melalui tab Koneksi Bot.</p>
        <p class="mb-1">Contoh worker dengan penguncian agar pengiriman tidak tumpang tindih:</p>
        <pre class="bg-dark text-white rounded p-3 small mb-0"><code>* * * * * &lt;APP_ROOT&gt;/scripts/telegram/run_worker.sh</code></pre>
<p class="small text-muted mt-3 mb-0">Konfigurasi rahasia juga dapat disimpan di file privat server di luar webroot. Jangan menaruh token di repository. Gunakan hanya satu server penerima webhook untuk satu bot.</p></div>
</section>
</div></div></div>
<script src="<?= html_escape(base_url('assets/js/telegram-settings.js')) ?>" defer></script>
