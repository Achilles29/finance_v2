<?php
/** Render-only fixture: no application bootstrap, credentials, database or network. */
define('BASEPATH', dirname(__DIR__, 2) . '/system/');
define('APPPATH', dirname(__DIR__, 2) . '/application/');
require APPPATH . 'libraries/Module_notification.php';
class Telegram_config { public static function value(string $key): string { return 'example_finance_bot'; } }
function html_escape($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function base_url(string $path): string { return 'file://' . dirname(__DIR__, 2) . '/' . $path; }
function site_url(string $path): string { return 'https://fixture.invalid/' . $path; }
class TelegramSettingsFixture {
    public $load;
    public $session;
    public $Module_notification_model;
    public function __construct() {
        $this->session = new class { public function flashdata($key) { return null; } };
        $this->Module_notification_model = new class {
            public function ready() { return true; }
            public function rules($channel) {
                $rules = [];
                foreach (Module_notification::events('TELEGRAM') as $event => $title) {
                    $rules[$event] = ['title'=>$title, 'is_enabled'=>1, 'targets'=>['chat:1'=>['destination'=>'-123','label'=>'Grup internal']], 'last_worker_at'=>date('Y-m-d H:i:s')];
                }
                return $rules;
            }
            public function available_targets($channel, $all) { return ['chat:1'=>['label'=>'Grup internal']]; }
            public function recent($channel) { return []; }
        };
        $this->load = new class {
            public function model($model) {}
            public function view($view, $data) { extract($data); include APPPATH . 'views/' . $view . '.php'; }
        };
    }
    public function render(bool $readonly): void {
        $can_edit = $can_test = $can_target_create = !$readonly;
        $can_guide = $enabled = $token_configured = $secret_configured = $webhook_url_configured = true;
        $webhook_url = 'https://fixture.invalid/telegram_webhook';
        $active_target_count = 1;
        $targets = [['id'=>1,'title'=>'Grup internal','chat_id'=>'-123','target_type'=>'GROUP','allow_commands'=>1]];
        $discovered_targets = [['candidate_key'=>'opaque-fixture','title'=>'Kandidat baru','chat_id'=>'-456','target_type'=>'GROUP']];
        $settings_csrf = $test_csrf = $bot_check_csrf = $target_discovery_csrf = $discovered_target_save_csrf = $webhook_install_csrf = $webhook_check_csrf = 'fixture-csrf';
        $test_request_id = 'fixture-request';
        include APPPATH . 'views/telegram/settings.php';
    }
}
$fixture = new TelegramSettingsFixture();
function &get_instance() { return $GLOBALS['fixture']; }
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="<?= base_url('assets/vendor/css/core.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/theme-custom.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
</head><body><?php $fixture->render(in_array('--readonly', $argv, true)); ?>
<script src="<?= base_url('assets/vendor/js/bootstrap.js') ?>"></script>
</body></html>
