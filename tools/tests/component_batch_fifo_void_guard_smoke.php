<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$source = (string)file_get_contents($root . '/application/models/Production_model.php');
$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
};

$detailStart = strpos($source, 'public function component_batch_usage_detail(');
$detailEnd = strpos($source, 'public function void_component_batch(', $detailStart === false ? 0 : $detailStart);
$guardStart = strpos($source, 'private function guard_component_batch_void_usage(');
$guardEnd = strpos($source, 'private function reverse_component_movement_row(', $guardStart === false ? 0 : $guardStart);
$check($detailStart !== false && $detailEnd !== false && $guardStart !== false && $guardEnd !== false,
    'batch detail and final void guard methods are present');

$detail = substr($source, $detailStart, $detailEnd - $detailStart);
$guard = substr($source, $guardStart, $guardEnd - $guardStart);
$check(strpos($detail, "->where('l.source_table', 'inv_component_batch')") !== false
    && strpos($detail, "->where('l.source_id', \$batchId)") !== false,
    'batch detail checks actual FIFO issues tied to this batch lot');
$check(strpos($detail, 'if (' . '$canVoid' . ' && !empty($movementUsages))') === false
    && strpos($detail, 'if (' . '$canVoid' . ' && !empty($batchUsages))') === false,
    'unrelated movements and batch inputs do not falsely disable void');
$check(strpos($detail, "\$usage['source_table']") !== false
    && strpos($detail, "'inv_component_batch:' . (int)(\$usage['id'] ?? 0)") !== false,
    'usage detail lists only movements and batches whose FIFO issues used this output lot');
$check(strpos($guard, "->where('l.source_table', 'inv_component_batch')") !== false
    && strpos($guard, "->where('l.source_id', \$headerId)") !== false
    && strpos($guard, "->where('il.status', 'POSTED')") !== false,
    'final guard blocks only posted FIFO issues allocated from this batch lot');
$check(strpos($guard, 'movement_no, movement_date, movement_type') === false
    && strpos($guard, "->where('i.source_kind', 'COMPONENT')") === false,
    'final guard does not treat generic later movement/input references as proof of batch-lot usage');

echo "Component batch FIFO void guard: 6 checks PASS.\n";
