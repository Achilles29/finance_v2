<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$controller = (string)file_get_contents($root . '/application/controllers/Master.php');
$view = (string)file_get_contents($root . '/application/views/master/index.php');
$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
};

$check(strpos($controller, 'parent_division_id') !== false && strpos($controller, 'parent_classification_id') !== false,
    'product filter options carry division/classification parent relationships');
$check(strpos($controller, "'parent_classification_id'] !== \$classificationId") !== false,
    'server clears invalid category/classification combinations');
$check(strpos($view, 'data-product-taxonomy-filter="division"') !== false
    && strpos($view, 'data-product-taxonomy-filter="classification"') !== false
    && strpos($view, 'data-product-taxonomy-filter="category"') !== false,
    'three taxonomy selects are explicitly identified');
$check(strpos($view, "classificationFilter.value = ''") !== false && strpos($view, "categoryFilter.value = ''") !== false
    && strpos($view, 'option.dataset.parentDivision') !== false
    && strpos($view, 'option.dataset.parentClassification') !== false,
    'changing a parent clears descendants and filters available options');
$check(strpos($view, 'function initMasterAjax()') < strpos($view, 'var refreshProductFilters = function (changed)')
    && strpos($view, 'initMasterAjax();') !== false,
    'cascading filters are reinitialized after AJAX content replacement');

echo "Master product cascading filters: 5 checks PASS.\n";
