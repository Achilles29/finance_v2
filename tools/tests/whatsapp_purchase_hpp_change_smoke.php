<?php
declare(strict_types=1);

// Exercise the real formatter without bootstrapping CI, a database, or message delivery.
define('BASEPATH', dirname(__DIR__, 2) . '/system/');
define('APPPATH', dirname(__DIR__, 2) . '/application/');
class MY_Controller { public $db; }
require dirname(__DIR__, 2) . '/application/controllers/Whatsapp.php';

$controller = (new ReflectionClass(Whatsapp::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod(Whatsapp::class, 'waPurchasePriceChangeNote');
$method->setAccessible(true);
$base = [
    'line_kind' => 'MATERIAL', 'unit_price' => 110000, 'content_per_buy' => 1000,
    'previous_unit_price' => 100000, 'previous_content_per_buy' => 1000,
    'content_uom_code' => 'GR', 'buy_uom_code' => 'PACK',
];
$note = static fn(array $overrides = []): string => $method->invoke($controller, array_replace($base, $overrides));
$count = 0;
$check = static function (bool $ok, string $label) use (&$count): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    $count++;
    echo "PASS: {$label}\n";
};
$check(strpos($note(), 'HPP naik Rp 10,00/GR (10,00%)') !== false, 'Increase includes nominal delta, unit and percentage');
$check(strpos($note(), 'Rp 100,00') !== false && strpos($note(), 'Rp 110,00/GR') !== false, 'Previous and current HPP remain visible');
$check(strpos($note(['unit_price' => 90000]), 'HPP turun Rp 10,00/GR (10,00%)') !== false, 'Decrease includes positive magnitude and correct direction');
$check($note(['unit_price' => 100000]) === '', 'Unchanged HPP has no change note');
$check($note(['unit_price' => 200000, 'content_per_buy' => 2000]) === '', 'A different pack price with identical HPP has no note');
$check(strpos($note(['unit_price' => 100000, 'content_per_buy' => 500]), 'HPP naik Rp 100,00/GR (100,00%)') !== false, 'Content changes affect HPP even if pack price stays fixed');
$check($note(['previous_unit_price' => null]) === '', 'First purchase has no invented comparison');
foreach ([0, -1, null] as $factor) {
    $check($note(['content_per_buy' => $factor]) === '', 'Invalid current content factor is skipped');
    $check($note(['previous_content_per_buy' => $factor]) === '', 'Invalid previous content factor is skipped');
}
$fromZero = $note(['previous_unit_price' => 0]);
$check(strpos($fromZero, 'HPP naik Rp 110,00/GR') !== false && strpos($fromZero, '%') === false, 'Zero baseline has nominal change without undefined percentage');
$check(strpos($note(['unit_price' => 0]), 'HPP turun Rp 100,00/GR (100,00%)') !== false, 'Decrease to zero is retained');
$check(strpos($note(['unit_price' => 100001]), 'HPP naik Rp 0,001/GR') !== false, 'Sub-cent HPP changes are not hidden');
$check($note(['unit_price' => 100000.00001]) === '', 'Floating-point noise is not a price change');
$check(strpos($note(['line_kind' => 'ITEM', 'report_material_id' => 42]), 'HPP naik') !== false, 'Items linked to materials still use content HPP');
$check(strpos($note(['line_kind' => 'ITEM']), 'Harga satuan naik Rp 10.000,00/PACK (10,00%)') !== false, 'Non-material purchases keep buy-unit comparison');

$source = file_get_contents(dirname(__DIR__, 2) . '/application/controllers/Whatsapp.php')
    . file_get_contents(dirname(__DIR__, 2) . '/application/libraries/Operational_message_reports.php');
$check(strpos($source, "return \$this->buildWaPurchaseReport(\$date);") !== false
    && strpos($source, "->where('po.request_date', \$date)") !== false
    && strpos($source, 'waPurchasePriceChangeNote($item)') !== false,
    'Dated purchase reports all use the same formatter');
$check(strpos($source, 'prev_po.request_date < po.request_date') !== false
    && strpos($source, 'prev_po.id<po.id') !== false
    && strpos($source, 'prev_l.id<l.id') !== false,
    'Historical comparison excludes future purchases and orders same-day purchases');
// Capture the actual correlated SELECTs before the report reaches other sections.
class PurchaseQueryCaptured extends RuntimeException {}
class PurchaseComparisonCaptureDb
{
    public array $selects = [];
    private int $gets = 0;
    public function table_exists($table): bool { return true; }
    public function select($sql, ...$args): self
    {
        if (strpos($sql, ' AS previous_') !== false) $this->selects[] = $sql;
        return $this;
    }
    public function get(): self
    {
        if (++$this->gets === 2) throw new PurchaseQueryCaptured();
        return $this;
    }
    public function row_array(): array { return []; }
    public function __call($method, $args): self { return $this; }
}
$capture = new PurchaseComparisonCaptureDb();
$controller->db = $capture;
$reportMethod = new ReflectionMethod(Whatsapp::class, 'buildWaPurchaseReport');
$reportMethod->setAccessible(true);
try { $reportMethod->invoke($controller, '2026-10-29'); } catch (PurchaseQueryCaptured $e) {}
$check(count($capture->selects) === 2, 'Capture real report SQL for previous price and content');

$fixture = new PDO('sqlite::memory:');
$fixture->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$fixture->exec('CREATE TABLE pur_purchase_order (id INTEGER, request_date TEXT, status TEXT)');
$fixture->exec('CREATE TABLE mst_item (id INTEGER, material_id INTEGER)');
$fixture->exec('CREATE TABLE pur_purchase_order_line (id INTEGER, purchase_order_id INTEGER,
    item_id INTEGER, material_id INTEGER, line_kind TEXT, profile_key TEXT,
    brand_name TEXT, snapshot_brand_name TEXT, content_uom_id INTEGER,
    buy_uom_id INTEGER, unit_price REAL, content_per_buy REAL)');
$fixture->exec("INSERT INTO mst_item VALUES (148,206), (88,100), (121,146), (649,NULL)");
$insert = $fixture->prepare('INSERT INTO pur_purchase_order_line VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
$add = static function (int $id, string $date, array $overrides = []) use ($fixture, $insert): void {
    $row = array_replace([
        'item' => 148, 'material' => 206, 'kind' => null, 'profile' => 'profile-' . $id,
        'brand' => 'NO MERK', 'content_uom' => 11, 'buy_uom' => 3,
        'price' => 13000, 'content' => 1000, 'status' => 'PAID',
    ], $overrides);
    $fixture->prepare('INSERT INTO pur_purchase_order VALUES (?,?,?)')->execute([$id, $date, $row['status']]);
    $insert->execute([$id,$id,$row['item'],$row['material'],$row['kind'],$row['profile'],
        $row['brand'],$row['brand'],$row['content_uom'],$row['buy_uom'],$row['price'],$row['content']]);
};
$add(1, '2026-10-20', ['price' => 15000, 'profile' => 'same-as-current']);
$add(2, '2026-10-28');
$add(3, '2026-10-29', ['price' => 15000, 'profile' => 'same-as-current']);
$add(4, '2026-10-30', ['price' => 99999]);
// SQLite IS is the equivalent of MySQL's NULL-safe equality operator.
$comparisonSql = str_replace('<=>', 'IS', implode(', ', $capture->selects));
$lookup = $fixture->prepare("SELECT l.unit_price,l.content_per_buy,l.material_id,l.line_kind,
    'GR' AS content_uom_code, {$comparisonSql}
    FROM pur_purchase_order_line l JOIN pur_purchase_order po ON po.id=l.purchase_order_id
    LEFT JOIN mst_item i ON i.id=l.item_id WHERE l.id=?");
$previous = static function (int $id) use ($lookup): array {
    $lookup->execute([$id]);
    return $lookup->fetch(PDO::FETCH_ASSOC);
};
$check((float)$previous(3)['previous_unit_price'] === 13000.0, 'Newest different profile wins over older identical profile');
$check(strpos($method->invoke($controller, $previous(3)), 'HPP naik Rp 2,00/GR (15,38%)') !== false, 'TIMUN regression: SQL and formatter detect actual increase');
$check((float)$previous(2)['previous_unit_price'] === 15000.0, 'Yesterday uses its own historical baseline, never future prices');
$add(5, '2026-10-28', ['price' => 999, 'brand' => 'OTHER']);
$add(6, '2026-10-28', ['price' => 999, 'content_uom' => 99]);
$add(7, '2026-10-28', ['price' => 999, 'status' => 'VOID']);
$add(8, '2026-10-28', ['price' => 999, 'status' => 'REJECTED']);
$check((float)$previous(3)['previous_unit_price'] === 13000.0, 'Other brands/units and void/rejected orders cannot become the baseline');
$add(9, '2026-10-22', ['item'=>88,'material'=>100,'brand'=>'ROYCO','price'=>45000]);
$add(10, '2026-10-29', ['item'=>88,'material'=>100,'brand'=>'ROYCO','price'=>10000,'content'=>220]);
$check(strpos($method->invoke($controller, $previous(10)), 'HPP naik Rp 0,45/GR (1,01%)') !== false, 'KALDU regression: different pack sizes compare per content unit');
$add(11, '2026-08-14', ['item'=>121,'material'=>146,'brand'=>'AJINOMOTO','price'=>13000,'content'=>250,'profile'=>'msg-old']);
$add(12, '2026-10-23', ['item'=>121,'material'=>146,'brand'=>'AJINOMOTO','price'=>16000,'content'=>250]);
$add(13, '2026-10-29', ['item'=>121,'material'=>146,'brand'=>'AJINOMOTO','price'=>13000,'content'=>250,'profile'=>'msg-old']);
$check(strpos($method->invoke($controller, $previous(13)), 'HPP turun Rp 12,00/GR (18,75%)') !== false, 'MSG regression: previous equal-price profile does not mask decrease');
$add(14, '2026-10-29', ['price'=>15000]);
$check((float)$previous(14)['previous_unit_price'] === 15000.0
    && $method->invoke($controller, $previous(14)) === '', 'Same-day chronological comparison suppresses unchanged prices');
$add(15, '2026-10-22', ['item'=>null,'material'=>100,'brand'=>'NO ITEM','price'=>45000]);
$add(16, '2026-10-29', ['item'=>null,'material'=>100,'brand'=>'NO ITEM','price'=>10000,'content'=>220]);
$check((float)$previous(16)['previous_unit_price'] === 45000.0, 'Material identity fallback works without item IDs');
$add(17, '2026-10-22', ['item'=>649,'material'=>null,'brand'=>'PLASTIC','price'=>15000]);
$add(18, '2026-10-28', ['item'=>649,'material'=>null,'brand'=>'PLASTIC','price'=>20000,'buy_uom'=>99]);
$add(19, '2026-10-29', ['item'=>649,'material'=>null,'brand'=>'PLASTIC','price'=>17000]);
$check((float)$previous(19)['previous_unit_price'] === 15000.0, 'Non-material prices compare only matching purchase units');
echo "OK: {$count} checks; isolated in-memory fixtures, no production writes or notifications sent.\n";
