<?php
declare(strict_types=1);
define('BASEPATH', __DIR__);
require dirname(__DIR__, 2) . '/application/libraries/PosOrderStockService.php';
$checks = 0;
$check = static function (bool $ok, string $name) use (&$checks): void {
    if (!$ok) throw new RuntimeException($name);
    $checks++;
    echo "PASS: $name\n";
};
$posted = ['commit_status'=>'COMMITTED','remaining_qty'=>1,'pending_qty'=>0];
$reversed = ['commit_status'=>'REVERSED','remaining_qty'=>0,'pending_qty'=>0];
$draft = ['commit_status'=>'DRAFT','remaining_qty'=>15,'pending_qty'=>15];
$status = static fn($rows, $order='CONFIRMED', $active=true) => PosOrderStockService::aggregate_order_stock_status($order,$rows,$active);
$check($status([$posted,$posted,$reversed]) === 'POSTED', 'Fully reversing one append does not reverse the whole order');
$check($status([$posted,$reversed,$draft],'PAID') === 'PENDING', 'Paid order with 15 unposted portions remains recoverable');
$check($status([$reversed,$draft,$posted]) === 'PENDING', 'Snapshot ordering does not affect aggregation');
$check($status([$reversed], 'CONFIRMED', true) === 'PENDING', 'Active order remains appendable after old stock was reversed');
$check($status([$reversed], 'VOID', false) === 'REVERSED', 'Full void remains terminal');
$check($status([$posted,$draft], 'REFUND_FULL', false) === 'REVERSED', 'Full refund blocks even pending snapshots');
$check($status([$posted,$reversed], 'REFUND_PARTIAL') === 'POSTED', 'Partial refund retains other posted stock');
foreach (['QUEUED','PROCESSING','FAILED'] as $s) {
    $check($status([$posted,$reversed,array_replace($draft,['commit_status'=>$s])]) === $s, 'Unposted ' . $s . ' is not hidden by a reversed snapshot');
}
$check($status([array_replace($posted,['commit_status'=>'PARTIAL_REVERSED'])]) === 'POSTED', 'Posted residual of partial reversal stays posted');
$check($status([array_replace($draft,['commit_status'=>'PARTIAL_REVERSED'])]) === 'PENDING', 'Unposted residual of partial reversal stays pending');
$check($status([]) === 'NOT_REQUIRED', 'Recipe-free active order remains stock-free');
$check($status([$reversed], 'CONFIRMED', false) === 'REVERSED', 'No active lines or remaining stock is reversed');
$source = file_get_contents(dirname(__DIR__,2).'/application/models/Pos_model.php');
$check(substr_count($source, '->synchronize_order_stock_status($orderId)') === 2, 'Void and refund finalize aggregate status after line updates');
echo "OK: $checks checks; no database or notifications.\n";
