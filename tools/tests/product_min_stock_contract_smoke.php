<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$checks = [];
$check = static function (bool $ok, string $message) use (&$checks): void {
    $checks[] = [$ok, $message];
};
$read = static function (string $path) use ($root): string {
    $content = file_get_contents($root . '/' . $path);
    return is_string($content) ? $content : '';
};

$schema = $read('sql/baseline/2026-09-05_clean_install_schema.sql');
$migration = $read('sql/2026-10-20d_product_min_stock.sql');
$master = $read('application/controllers/Master.php');
$posModel = $read('application/models/Pos_model.php');
$posController = $read('application/controllers/Pos.php');
$dashboard = $read('application/controllers/Dashboard.php');
$notification = $read('application/models/Module_notification_model.php');
$productionView = $read('application/views/production/component_master_index.php');
$productionModel = $read('application/models/Production_model.php');
$catalog = json_decode($read('tools/db/migration_catalog.json'), true);

$check((bool)preg_match('/CREATE TABLE `mst_product` \([\s\S]*?`min_stock` decimal\(18,4\) NOT NULL DEFAULT 10\.0000/', $schema), 'clean-install schema defines product minimum stock default');
$check(str_contains($schema, '`min_stock` decimal(18,4) NOT NULL DEFAULT 0.0000') && (bool)preg_match('/CREATE TABLE `mst_component` \([\s\S]*?`min_stock` decimal\(18,4\)/', $schema), 'component minimum stock remains in clean-install schema');
$check(str_contains($migration, 'ADD COLUMN IF NOT EXISTS `min_stock` DECIMAL(18,4) NOT NULL DEFAULT 0.0000'), 'upgrade migration is additive and rerunnable');
$check(str_contains($read('sql/2026-10-20e_set_product_component_min_stock.sql'), "c.component_type = 'PREPARE'") && str_contains($read('sql/2026-10-20e_set_product_component_min_stock.sql'), "u.code)) = 'PRS'"), 'threshold data migration scopes components to prepare portions');
$check(str_contains($master, "'name' => 'min_stock', 'label' => 'Stok Minimum (satuan jual)'"), 'product CRUD exposes minimum stock');
$check(str_contains($master, "'key' => 'min_stock', 'label' => 'Min Stok'"), 'component CRUD list exposes its existing minimum stock');
$check(str_contains($productionView, 'name="min_stock"') && str_contains($productionView, "form.querySelector('[name=\"min_stock\"]').value = row.min_stock || '0'"), 'production component modal supports create and edit');
$check(str_contains($productionView, 'applyPreparePortionMinimumDefault') && str_contains($productionView, 'uomCode === \'PRS\''), 'new PREPARE portions default to a minimum of ten');
$check(str_contains($productionModel, "'min_stock' => round(") && str_contains($productionModel, 'Stok minimum tidak boleh negatif.'), 'production component endpoint saves and validates the threshold');
$check(str_contains($posModel, "'p.min_stock'"), 'stock-live query reads the product threshold');
$check(str_contains($posController, "'stock_level_status' =>") && str_contains($posController, "'CRITICAL'"), 'POS stock monitoring computes critical level separately');
$check(str_contains($dashboard, 'p.min_stock > 0 AND pac.estimated_available_qty <= p.min_stock'), 'dashboard purchase analysis uses configured product threshold');
$check(str_contains($dashboard, "required_qty'] += ") && str_contains($dashboard, "shortage_qty'] = max(0.0"), 'purchase need aggregates gross material demand before deducting stock once');
$check(str_contains($dashboard, 'product_demand_qty') && str_contains($dashboard, 'min_stock') && str_contains($dashboard, 'missingUnits'), 'component replenishment includes product demand and component reserve');
$check(str_contains($notification, 'p.min_stock > 0 AND c.estimated_available_qty <= p.min_stock'), 'scheduled purchase suggestion uses configured product threshold');
$registered = is_array($catalog) && in_array('sql/2026-10-20d_product_min_stock.sql', array_column($catalog['migrations'] ?? [], 'path'), true);
$check($registered, 'migration is registered in deployment catalog');
$dataMigrationRegistered = is_array($catalog) && in_array('sql/2026-10-20e_set_product_component_min_stock.sql', array_column($catalog['migrations'] ?? [], 'path'), true);
$check($dataMigrationRegistered, 'threshold data migration is registered in deployment catalog');

$failed = 0;
foreach ($checks as [$ok, $message]) {
    echo ($ok ? 'PASS: ' : 'FAIL: ') . $message . PHP_EOL;
    if (!$ok) $failed++;
}
echo 'Product minimum stock contract: ' . (count($checks) - $failed) . '/' . count($checks) . ' checks passed.' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
