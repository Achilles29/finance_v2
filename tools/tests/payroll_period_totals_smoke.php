<?php
declare(strict_types=1);

function html_escape($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function site_url($path): string { return '/' . $path; }
final class PayrollTotalsView {
    public $load;
    public function __construct() { $this->load = new class { public function view(...$args): void {} }; }
    public function render(array $data): DOMXPath {
        extract($data);
        ob_start();
        require dirname(__DIR__, 2) . '/application/views/payroll/payroll_periods.php';
        $html = ob_get_clean();
        $document = new DOMDocument();
        @$document->loadHTML($html);
        return new DOMXPath($document);
    }
}
function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function cell(DOMXPath $xpath, string $tab, int $column): string {
    $node = $xpath->query("//*[@id='$tab']//tfoot/tr/*[$column]")->item(0);
    check($node !== null, "Missing footer $tab/$column");
    return trim($node->textContent);
}
$row = [
    'employee_name_snapshot' => 'Test', 'basic_total' => 100, 'allowance_total' => 20,
    'meal_total' => 10, 'overtime_total' => 30, 'manual_addition_total' => 5,
    'late_deduction_total' => 1, 'alpha_deduction_total' => 2, 'manual_deduction_total' => 7,
    'cash_advance_cut' => 3, 'gross_pay' => 165, 'net_pay_raw' => 155,
    'net_pay' => 160, 'rounding_adjustment' => 5, 'contract_fixed_total' => 120,
    'fixed_actual_total' => 117, 'contract_vs_actual_diff' => -3, 'attendance_net_total' => 155,
];
$rows = [$row, array_replace($row, ['contract_fixed_total' => null, 'contract_vs_actual_diff' => null])];
$data = ['period_detail_id' => 15, 'period_detail_rows' => $rows, 'period_breakdown_rows' => $rows,
    'period_rows' => [['id' => 15, 'period_code' => '2026-10', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'status' => 'FINALIZED', 'employee_count' => 2, 'net_pay_total' => 320]]];
$view = new PayrollTotalsView();
$xpath = $view->render($data);
check($xpath->query('//tfoot')->length === 3, 'All three payroll tables have totals');
check($xpath->query("//*[@id='payroll-tab-summary']//tfoot/tr/*")->length === 9, 'Summary columns aligned');
check($xpath->query("//*[@id='payroll-tab-breakdown']//tfoot/tr/*")->length === 16, 'Breakdown columns aligned');
check(cell($xpath, 'payroll-tab-periods', 2) === '2', 'Period employee count');
check(cell($xpath, 'payroll-tab-periods', 3) === '320,00', 'Period net total');
foreach ([2 => '330,00', 4 => '234,00', 6 => '10,00', 7 => '320,00', 8 => '0,00'] as $col => $expected) {
    check(cell($xpath, 'payroll-tab-summary', $col) === $expected, 'Summary total column ' . $col);
}
check(strpos(cell($xpath, 'payroll-tab-summary', 3), '1/2 data tersedia') !== false, 'Missing contracts identified');
check(strpos(cell($xpath, 'payroll-tab-summary', 5), '-3,00') === 0, 'Signed difference preserved');
foreach ([2 => '200,00', 3 => '40,00', 4 => '20,00', 5 => '60,00', 6 => '10,00', 7 => '330,00', 8 => '2,00', 9 => '4,00', 10 => '8,00', 11 => '6,00', 13 => '234,00', 15 => '10,00', 16 => '320,00'] as $col => $expected) {
    check(cell($xpath, 'payroll-tab-breakdown', $col) === $expected, 'Breakdown total column ' . $col);
}
$empty = $view->render(['period_detail_id' => 15]);
check(cell($empty, 'payroll-tab-summary', 7) === '0,00', 'Empty summary total');
check(cell($empty, 'payroll-tab-breakdown', 16) === '0,00', 'Empty breakdown total');
echo "PASS: payroll totals, column alignment, partial contracts, signed values and empty tables.\n";
