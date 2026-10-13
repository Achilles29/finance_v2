<?php
declare(strict_types=1);

define('BASEPATH', dirname(__DIR__, 2) . '/system/');
class CI_Model { public $db; }
require dirname(__DIR__, 2) . '/application/models/Master_model.php';

final class AutoCodeFixtureDb
{
    private array $rows;
    private array $filters = [];

    public function __construct(array $rows) { $this->rows = $rows; }
    public function where(string $field, string $value): self { $this->filters[$field] = $value; return $this; }
    public function count_all_results(string $table): int
    {
        $field = (string)array_key_first($this->filters);
        $value = (string)($this->filters[$field] ?? '');
        $this->filters = [];
        return count(array_filter($this->rows, static fn(array $row): bool => strcasecmp((string)($row[$field] ?? ''), $value) === 0));
    }
}

$model = (new ReflectionClass(Master_model::class))->newInstanceWithoutConstructor();
$model->db = new AutoCodeFixtureDb([
    ['component_code' => 'SET'],
    ['component_code' => 'SET01'],
]);

$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
};

$check($model->is_auto_code_candidate('SET', 'Setiyawan'), 'browser-generated initials are recognized as automatic');
$check(!$model->is_auto_code_candidate('SETIYAWAN-OPS', 'Setiyawan'), 'a manually edited code is not treated as automatic');
$check($model->generate_unique_code('mst_component', 'component_code', 'Setiyawan') === 'SET02',
    'server selects the next unused suffix when automatic initials already exist');

echo "Master automatic code collision: 3 checks PASS.\n";
