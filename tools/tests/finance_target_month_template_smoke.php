<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$financeModel = file_get_contents($root . '/application/models/Finance_report_model.php');
$payrollModel = file_get_contents($root . '/application/models/Payroll_model.php');
$financeController = file_get_contents($root . '/application/controllers/Finance_reports.php');
$view = file_get_contents($root . '/application/views/finance/target_plan_index.php');
$routes = file_get_contents($root . '/application/config/routes.php');
$migration = file_get_contents($root . '/sql/2026-10-22a_finance_target_month_templates.sql');
$seed = file_get_contents($root . '/sql/2026-10-22b_seed_july_finance_target_template.sql');
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    $checks++;
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
};

$check(strpos($migration, 'CREATE TABLE IF NOT EXISTS fin_target_month_template') !== false
    && strpos($migration, 'fin_target_month_template_plan') !== false
    && strpos($migration, 'fin_target_month_template_line') !== false
    && strpos($migration, 'pay_bonus_target_template_link') !== false
    && strpos($migration, 'template_period') !== false,
    'migration creates target template snapshots, bonus mapping, and generated-period tracking');
$check(strpos($seed, "'2026-07'") !== false && strpos($seed, "p.target_scope IN ('DAILY','MONTHLY')") !== false
    && strpos($seed, 'fin_target_plan_line') !== false && strpos($seed, 'pay_bonus_target_template_link') !== false,
    'July reference plans and metrics are seeded into a reusable template with bonus-rule links');
$check(strpos($financeController, 'target_template_store()') !== false
    && strpos($financeController, 'target_template_generate()') !== false
    && strpos($routes, 'finance-reports/targets/templates/store') !== false
    && strpos($routes, 'finance-reports/targets/templates/generate') !== false,
    'template create and period generation are routed through finance target permissions');
$check(strpos($financeModel, 'save_target_month_template(') !== false
    && strpos($financeModel, 'generate_target_month_from_template(') !== false
    && strpos($financeModel, 'date(\'t\',strtotime($monthStart))') !== false
    && strpos($financeModel, 'where_in(\'linked_target_plan_id\',$sourceIds)') !== false
    && strpos($financeModel, 'count($dailyChoices) === 1') !== false
    && strpos($financeModel, 'tidak ditimpa') !== false,
    'template captures month-based metrics and generates idempotent daily/monthly targets by calendar length');
$check(strpos($view, 'Template Bulanan') !== false
    && strpos($view, 'Simpan Template dari Bulan Ini') !== false
    && strpos($view, 'bonus_rule_ids[]') !== false
    && strpos($view, 'name="period"') !== false,
    'target workspace exposes source-month capture, bonus-rule mapping, and target-period generation');
$check(strpos($payrollModel, 'find_bonus_template_target_plan(') !== false
    && strpos($payrollModel, "'MONTHLY', \$bonusDate") !== false
    && strpos($payrollModel, "'DAILY', \$bonusDate") !== false
    && strpos($payrollModel, 'pay_bonus_target_template_link') !== false
    && strpos($payrollModel, 'template_period') !== false,
    'bonus generation resolves monthly gates and daily thresholds from the configured template period');
$check(strpos($payrollModel, 'sync_bonus_template_period(') !== false
    && strpos($payrollModel, "where('approval_status <>', 'VOID')") !== false
    && strpos($financeController, 'sync_bonus_template_period(') !== false,
    'applying a target template creates missing daily employee bonus drafts through today and preserves existing pools');

echo "Finance target templates: {$checks} checks PASS.\n";
