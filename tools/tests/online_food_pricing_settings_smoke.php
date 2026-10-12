<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('BASEPATH', __DIR__);
class MY_Controller {
    public $db, $input, $session, $load, $Online_food_pricing_model;
    public $current_user = ['id' => 1];
    public array $rendered = [];
    protected function require_permission($page, $action): void {}
    protected function render($view, $data): void { $this->rendered = $data; }
}
function redirect($url): void {}
require dirname(__DIR__, 2) . '/application/controllers/Pos.php';
class PricingSettingsController extends Pos { public function __construct() {} }
class PricingSettingsDb {
    public array $config = [];
    public int $writes = 0;
    public function table_exists($table): bool { return $table === 'sys_app_config'; }
    public function field_exists($field, $table): bool { return true; }
    public function select($fields): self { return $this; }
    public function from($table): self { return $this; }
    public function where($key, $value): self { return $this; }
    public function limit($limit): self { return $this; }
    public function get(): self { return $this; }
    public function row_array(): array { return ['config_value' => json_encode($this->config)]; }
    public function update($table, $row): void {
        $this->config = json_decode($row['config_value'], true);
        $this->writes++;
    }
}
$controller = new PricingSettingsController();
$controller->db = new PricingSettingsDb();
$controller->input = new class {
    public array $payload = [];
    public string $verb = 'GET';
    public function method($upper): string { return $this->verb; }
    public function post($key, $clean) { return $this->payload; }
    public function get($key, $clean) { return null; }
};
$controller->session = new class {
    public array $messages = [];
    public function set_flashdata($key, $value): void { $this->messages[$key] = $value; }
};
$controller->load = new class {
    public function model($name): void {}
    public function library($name, $params, $alias): void {}
};
$controller->Online_food_pricing_model = new class {
    public function products($filters): array { return ['rows' => []]; }
    public function filter_options(): array { return []; }
};
$check = static function ($ok, $message): void { if (!$ok) throw new RuntimeException($message); };
$controller->online_food_pricing();
$defaults = $controller->rendered['platform_settings'];
foreach (['default', 'promo', 'safe'] as $mode) {
    $check($defaults[$mode]['shopee']['fee'] === 25, 'New settings must default Shopee to 25%');
}
$controller->db->config = $defaults;
$controller->input->verb = 'POST';
foreach (['default', 'promo', 'safe'] as $mode) {
    $before = $controller->db->config;
    $rates = $before[$mode];
    foreach ($rates as $key => &$rate) {
        if ($key === 'shopee' || $mode !== 'default') unset($rate['markup']);
    }
    unset($rate);
    $rates['shopee']['fee'] = 35;
    $rates['shopee']['fee_basis'] = 'AFTER_PROMO';
    $controller->input->payload = [$mode => $rates];
    $writes = $controller->db->writes;
    $controller->online_food_pricing();
    $after = $controller->db->config;
    $check($controller->db->writes === $writes + 1, $mode . ' saves without hidden markup inputs');
    $check($after[$mode]['shopee']['fee'] == 35 && $after[$mode]['shopee']['fee_basis'] === 'LIST', 'Shopee saves combined deduction on selling price');
    foreach (array_diff(['default', 'promo', 'safe'], [$mode]) as $other) {
        $check($before[$other] === $after[$other], 'Saving one tab must preserve other tabs');
    }
}
$writes = $controller->db->writes;
$controller->input->payload['safe']['shopee']['fee'] = 'invalid';
$controller->online_food_pricing();
$check($controller->db->writes === $writes, 'Invalid rate must not overwrite settings');
echo "PASS: actual pricing controller defaults, save all tabs without markup, combined Shopee basis and input rejection. No database writes.\n";
