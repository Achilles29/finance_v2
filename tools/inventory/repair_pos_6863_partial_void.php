<?php
declare(strict_types=1);
// Scoped recovery of the two audited, never-posted appends. Default rolls back.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
date_default_timezone_set('Asia/Jakarta');
$root = dirname(__DIR__, 2);
define('BASEPATH', $root . '/system/');
define('APPPATH', $root . '/application/');
define('FCPATH', $root . '/');
define('ENVIRONMENT', 'production');
function log_message($level, $message): void { if ($level === 'error') fwrite(STDERR, $message . "\n"); }
function is_php($v): bool { return version_compare(PHP_VERSION, $v, '>='); }
function show_error($message = '', ...$args): void { throw new RuntimeException((string)$message); }
$context = new stdClass();
function &get_instance() { return $GLOBALS['context']; }
class RecoveryLoader
{
    public function database(): void {}
    public function library(string $name): void
    {
        $ci = get_instance(); $key = strtolower($name);
        if (isset($ci->$key)) return;
        require_once APPPATH . 'libraries/' . $name . '.php';
        $ci->$key = new $name();
    }
    public function model(string $name): void
    {
        $ci = get_instance();
        if (isset($ci->$name)) return;
        require_once APPPATH . 'models/' . $name . '.php';
        $ci->$name = new $name();
    }
}
$context->load = new RecoveryLoader();
require APPPATH . 'config/database.php';
require BASEPATH . 'core/Model.php';
require BASEPATH . 'database/DB.php';
$db['default']['db_debug'] = false;
$context->db = DB($db['default'], true);
$db = $context->db;
$apply = in_array('--apply', $argv, true);
$report = ['mode'=>$apply?'apply':'rollback-test','order_id'=>6863,'snapshot_ids'=>[8379,8381]];
$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$rows = static function (string $sql, array $params=[]): array {
    $query = get_instance()->db->query($sql,$params);
    if (!$query) throw new RuntimeException('Recovery SQL failed: '.json_encode(get_instance()->db->error()));
    return $query->result_array();
};
try {
    $db->trans_begin();
    $order = $rows('SELECT id,order_no,status,stock_commit_status FROM pos_order WHERE id=6863 FOR UPDATE')[0] ?? [];
    $assert(($order['order_no']??'')==='POS-20261028-0003' && ($order['status']??'')==='PAID', 'Order identity/status changed; stop.');
    $snapshots = $rows('SELECT * FROM pos_stock_commit WHERE order_id=6863 ORDER BY id FOR UPDATE');
    $lines = $rows('SELECT * FROM pos_stock_commit_line WHERE order_id=6863 ORDER BY id FOR UPDATE');
    $targets = array_values(array_filter($snapshots, static fn($s)=>in_array((int)$s['id'],[8379,8381],true)));
    $targetLines = array_values(array_filter($lines, static fn($l)=>in_array((int)$l['commit_id'],[8379,8381],true)));
    $assert(count($targets)===2 && count($targetLines)===18, 'Expected two snapshots and 18 ingredient lines.');
    $netChicken = static fn(): float => (float)$rows("SELECT COALESCE(SUM(m.qty_out-m.qty_in),0) qty
        FROM inv_component_movement_log m JOIN pos_stock_commit s ON s.id=m.source_id
        WHERE s.order_id=6863 AND m.source_table IN ('pos_stock_commit','pos_stock_commit_reversal')
        AND m.component_id=86 AND m.movement_date='2026-10-28'")[0]['qty'];
    if (count(array_filter($targets,static fn($s)=>$s['commit_status']==='COMMITTED'))===2) {
        $assert(abs($netChicken()-17)<0.0001, 'Previously repaired order does not reconcile.');
        $db->trans_rollback(); echo "Already repaired; net chicken usage 17. No changes.\n"; exit(0);
    }
    foreach ($targets as $s) {
        $assert($s['commit_status']==='DRAFT' && substr($s['created_at'],0,10)==='2026-10-28' && !$s['committed_at'], 'Snapshot no longer an unposted original draft.');
    }
    foreach ($targetLines as $l) {
        $assert(in_array((int)$l['order_line_id'],[24671,24673],true)
            && in_array($l['movement_ref_type']??'NONE',['','NONE'],true) && empty($l['movement_ref_id'])
            && (float)$l['reversed_qty']===0.0, 'Target line already posted/reversed or belongs to another item.');
    }
    $assert(!$rows('SELECT id FROM pos_runtime_job WHERE snapshot_id IN (8379,8381)'), 'Target acquired a runtime job; stop to avoid races.');
    $assert(!$rows("SELECT id FROM inv_component_movement_log WHERE source_table='pos_stock_commit' AND source_id IN (8379,8381)"), 'Unexpected existing component movements.');
    $assert(!$rows("SELECT id FROM inv_material_fifo_issue_log WHERE source_table='pos_stock_commit' AND source_id IN (8379,8381)"), 'Unexpected existing material issues.');
    $assert(!$rows("SELECT id FROM inv_stock_deficit WHERE source_table='pos_stock_commit' AND source_id IN (8379,8381)"), 'Unexpected existing deficits.');
    $assert(abs($netChicken()-2)<0.0001, 'Original chicken usage is not 2; re-audit required.');
    $sale = $rows("SELECT id,product_id,qty,line_status FROM pos_order_line WHERE id IN (24671,24673) AND order_id=6863 FOR UPDATE");
    $assert(count($sale)===2 && array_sum(array_column($sale,'qty'))==15.0, 'Sales quantity changed.');
    foreach ($sale as $s) $assert((int)$s['product_id']===257 && !in_array($s['line_status'],['VOID','REFUNDED_FULL'],true), 'Sales line no longer active.');
    $report['before'] = ['order'=>$order,'snapshots'=>$snapshots,'lines'=>$lines];
    $report['before']['component_stock'] = $rows("SELECT * FROM inv_component_monthly_stock WHERE month_key='2026-10-01' AND division_id=3 AND component_id IN (28,47,50,86,87)");
    if ($apply) {
        $dir = '/var/lib/finance-secrets/repairs';
        if (!is_dir($dir) && !mkdir($dir,0700,true)) throw new RuntimeException('Cannot create private audit directory.');
        $path = $dir . '/pos-6863-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.json';
        $assert(file_put_contents($path,json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR))!==false,'Cannot save before audit.');
        $report['audit_file']=$path;
    }
    $context->load->library('PosOrderStockService');
    $report['recovered_state']=$context->posorderstockservice->synchronize_order_stock_status(6863);
    foreach ([8379,8381] as $id) {
        // Preserve the original recipe and line IDs; the normal writer is idempotent.
        $posted = $context->posorderstockservice->post_commit_snapshot($id,['actor_employee_id'=>0]);
        $assert(!empty($posted['ok']), 'Posting failed: '.json_encode($posted));
        $assert((int)$posted['posted_lines']===9, 'Expected exactly nine ingredient lines.');
        $again = $context->posorderstockservice->post_commit_snapshot($id,['actor_employee_id'=>0]);
        $assert(!empty($again['ok']) && (int)$again['posted_lines']===0 && (int)$again['skipped_lines']===9, 'Writer is not idempotent.');
        $marked=$context->posstockcommitservice->mark_committed($id);
        $assert(!empty($marked['ok']), 'Cannot finalize snapshot.');
        $report['posting'][$id]=$posted;
    }
    $report['final_state']=$context->posorderstockservice->synchronize_order_stock_status(6863);
    $assert($report['final_state']==='POSTED' && abs($netChicken()-17)<0.0001,'Net chicken must be 17 and order POSTED.');
    $untouched = array_values(array_filter($lines,static fn($l)=>!in_array((int)$l['commit_id'],[8379,8381],true)));
    $assert($untouched===$rows('SELECT * FROM pos_stock_commit_line WHERE order_id=6863 AND commit_id NOT IN (8379,8381) ORDER BY id'), 'An unrelated snapshot line changed.');
    $report['deficits']=$rows("SELECT stock_domain,component_id,material_id,requested_qty,issued_qty,qty_remaining FROM inv_stock_deficit WHERE source_table='pos_stock_commit' AND source_id IN (8379,8381)");
    $report['chicken_net_out']=$netChicken();
    $context->load->model('Production_model');
    $matrix = $context->Production_model->component_daily_matrix(['month'=>'2026-10','division_id'=>3,'q'=>'QUARTER CHICKEN FRIED'],0);
    $matrixOut = 0.0;
    foreach ($matrix['rows'] as $row) {
        if ((int)$row['component_id'] === 86) {
            $matrixOut += (float)($row['days']['2026-10-28']['out'] ?? 0);
        }
    }
    $report['matrix_out_2026_10_28'] = $matrixOut;
    $assert(abs($matrixOut-17)<0.0001, 'Matrix usage must also be 17.');
    $context->load->library('PosAvailabilityRebuildService');
    $report['availability']=$context->posavailabilityrebuildservice->handle_inventory_changes([13,170,206,209],[28,47,50,86,87],['event_source'=>'POS_PARTIAL_VOID_REPAIR','event_id'=>6863]);
    $assert(!empty($report['availability']['ok']), 'Availability rebuild could not be queued.');
    $db->insert('pos_order_state_log',['order_id'=>6863,'from_status'=>'PAID','to_status'=>'PAID',
        'event_code'=>'STOCK_APPEND_REPAIR','actor_employee_id'=>null,
        'notes'=>'Audited partial-void recovery: post snapshots 8379,8381 only; 15 Ayam Bumbu Ireng; original movement date 2026-10-28.']);
    $assert($db->trans_status(), 'Transaction failed.');
    if ($apply) {
        $assert($db->trans_commit(),'Commit failed.');
        $report['committed']=true;
        file_put_contents($path,json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    } else $db->trans_rollback();
    unset($report['before']);
    unset($report['availability']['results'], $report['availability']['product_ids']);
    echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $e) {
    $db->trans_rollback();
    fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString()."\n"); exit(1);
}
