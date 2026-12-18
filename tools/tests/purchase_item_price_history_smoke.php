<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$controller = (string)file_get_contents($root . '/application/controllers/Purchase.php');
$model = (string)file_get_contents($root . '/application/models/Purchase_model.php');
$view = (string)file_get_contents($root . '/application/views/purchase/item_price_history.php');
$checks = 0;
$failures = [];
$check = static function (bool $condition, string $message) use (&$checks, &$failures): void {
    $checks++;
    if (!$condition) {
        $failures[] = $message;
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        return;
    }
    echo 'PASS: ' . $message . PHP_EOL;
};

$check($controller !== '' && $model !== '' && $view !== '', 'purchase price-history source files are readable');
$check(strpos($controller, '$this->Purchase_model->get_item_price_history($itemId, $limit, $offset)') !== false && strpos($controller, "'has_more' => (\$offset + \$returned) < \$total") !== false, 'controller delegates bounded pages and returns an explicit next-page signal');
$check(strpos($model, 'public function get_item_price_history(int $itemId, int $limit = 20, int $offset = 0): array') !== false && strpos($model, 'LIMIT {$limit} OFFSET {$offset}') !== false, 'purchase model exposes bounded, offset-based price-history reader');
$check(strpos($model, "FROM pur_purchase_receipt_line rl") !== false && strpos($model, "r.status = 'POSTED'") !== false, 'posted purchase receipt remains the detailed price-history source when present');
$check(strpos($model, 'rl.item_id = ? OR pol.item_id = ?') !== false && strpos($model, 'pol.unit_price') !== false, 'receipt query safely resolves both receipt and PO item identities with PO price');
$check(strpos($model, 'rl.qty_content_received / NULLIF(rl.qty_buy_received, 0)') !== false, 'HPP per isi derives from actual receipt conversion before fallbacks');
$check(strpos($model, "FROM pur_purchase_order_line pol") !== false && strpos($model, "po.status = 'PAID'") !== false && strpos($model, "'PAID_PURCHASE_ORDER' AS source_type") !== false, 'paid purchase orders are the primary operating source without requiring a receipt');
$check(strpos($model, 'receipt_line.purchase_order_line_id = pol.id') !== false && strpos($model, "receipt.status = 'POSTED'") !== false, 'a posted receipt suppresses its matching paid PO row to prevent duplicate history');
$check(strpos($model, "'LEGACY_LEDGER' AS source_type") !== false && strpos($model, 'AND l.receipt_line_id IS NULL') !== false, 'legacy ledger remains a non-duplicating fallback only');
$check(strpos($model, 'LIMIT {$limit}') !== false && strpos($model, 'min(200, max(5, $limit))') !== false, 'reader enforces a bounded result size');
$check(strpos($model, 'public function list_purchase_price_comparisons(array $filters = []): array') !== false && strpos($model, 'array_slice($history, 1, 5)') !== false && strpos($model, "'price_basis'] = \$isMaterial ? 'HPP / satuan isi' : 'Harga / satuan beli'") !== false, 'comparison monitor uses up to five prior purchases and distinct material/non-material price bases');
$check(strpos($model, "COALESCE(i.is_material,0)=1") !== false && strpos($model, "COALESCE(i.is_material,0)=0") !== false, 'comparison basis follows the explicit master is_material flag');
$check(strpos($model, "'change_status'] = !\$validBasis") !== false && strpos($model, "'DRASTIC'") !== false && strpos($model, "'ATTENTION'") !== false, 'missing conversion is not treated as HPP and thresholds distinguish attention from drastic increases');
$check(strpos($model, 'v.vendor_name AS vendor_name') !== false && strpos($model, "'PURCHASE_RECEIPT' AS source_type") !== false, 'history includes vendor attribution for posted receipts');
$check(strpos($view, 'r.source_type === \'PURCHASE_RECEIPT\'') !== false && strpos($view, "r.source_type === 'PAID_PURCHASE_ORDER'") !== false && strpos($view, '<th>Sumber</th>') !== false, 'UI identifies receipt, paid PO, and legacy-ledger rows');
$check(
    strpos($view, 'id="iph-state"') !== false
        && strpos($view, 'id="iph-retry-btn"') !== false
        && strpos($view, 'id="iph-load-more-btn"') !== false
        && strpos($view, 'AbortController') !== false
        && strpos($view, 'offset: String(offset)') !== false,
    'responsive UI has clear initial/loading/empty/error states, retry, and guarded load-more pagination'
);
$routes = (string)file_get_contents($root . '/application/config/routes.php');
$check(strpos($routes, "purchase/item-price-search'") !== false && strpos($view, "site_url('purchase/item-price-search')") !== false && strpos($view, "site_url('purchase/item-price-history/data')") !== false && strpos($view, "event.key === 'Enter'") !== false && strpos($view, 'searchItems[Math.max(0, activeSearchIndex)]') !== false && strpos($view, 'new AbortController()') !== false && strpos($view, 'requestId !== searchRequestSerial') !== false && strpos($view, 'json.message') !== false, 'search supports Enter and keyboard selection, explicit endpoints, and actionable API errors');
$check(strpos($controller, '(int)$this->input->get(\'item_id\', true)') !== false && strpos((string)file_get_contents($root . '/application/views/purchase/price_monitor_index.php'), '\'?item_id=\' . (int)$row[\'id\']') !== false, 'monitor history links preselect the item through an explicit query parameter');
$monitorView = (string)file_get_contents($root . '/application/views/purchase/price_monitor_index.php');
$notifications = (string)file_get_contents($root . '/application/libraries/Module_notification.php');
$notificationModel = (string)file_get_contents($root . '/application/models/Module_notification_model.php');
$featureAccess = (string)file_get_contents($root . '/application/config/feature_access.php');
$check(strpos($monitorView, 'HPP per satuan isi') !== false && strpos($monitorView, 'harga per satuan beli') !== false && strpos($monitorView, 'average_previous_5') !== false, 'monitor UI labels material HPP separately from non-material purchase price');
$check(strpos($notifications, "'PURCHASE_PRICE_SPIKE'") !== false && strpos($notificationModel, "'PURCHASE_PRICE_SPIKE'") !== false && strpos($featureAccess, 'price_monitor_index') !== false, 'price-spike notification and monitor route are registered in settings and access matrix');

if ($failures !== []) {
    fwrite(STDERR, count($failures) . " purchase item-price-history check(s) failed.\n");
    exit(1);
}
echo 'All ' . $checks . " purchase item-price-history checks passed.\n";
