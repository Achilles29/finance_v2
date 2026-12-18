<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/application/libraries/DeploymentConfig.php';

$apply = in_array('--apply', $argv, true);
$month = '2026-10-01';
$asOf = date('Y-m-d');
$config = new DeploymentConfig();
$db = new mysqli(
    $config->get(DeploymentConfig::DB_HOST),
    $config->get(DeploymentConfig::DB_USER),
    $config->get(DeploymentConfig::DB_PASSWORD),
    $config->get(DeploymentConfig::DB_NAME),
    (int)$config->get(DeploymentConfig::DB_PORT, 3306)
);
if ($db->connect_errno) {
    fwrite(STDERR, "Database connection failed.\n");
    exit(1);
}
$db->set_charset('utf8mb4');

$targetSql = <<<'SQL'
SELECT s.id,s.profile_name,s.item_id,s.material_id,s.buy_uom_id,s.content_uom_id,s.profile_key,
       s.closing_qty_content stock_qty,s.total_value stock_value,s.avg_cost_per_content,
       COALESCE(l.qty,0) lot_qty,l.ids
FROM inv_warehouse_monthly_stock s
LEFT JOIN (
    SELECT l.item_id,l.material_id,l.buy_uom_id,l.content_uom_id,l.profile_key,
           SUM(l.qty_balance) qty,GROUP_CONCAT(l.id ORDER BY l.id DESC) ids
    FROM inv_material_fifo_lot l
    WHERE l.location_scope='WAREHOUSE' AND l.receipt_date<=?
      AND (COALESCE(l.source_table,'')='WAREHOUSE_PROFILE'
        OR (UPPER(COALESCE(l.status,'OPEN'))='OPEN' AND NOT EXISTS (
            SELECT 1 FROM inv_material_fifo_lot a
            WHERE a.location_scope='WAREHOUSE' AND a.source_table='WAREHOUSE_PROFILE'
              AND a.item_id<=>l.item_id AND a.material_id<=>l.material_id
              AND a.buy_uom_id<=>l.buy_uom_id AND a.content_uom_id=l.content_uom_id
              AND a.profile_key<=>l.profile_key
        )))
    GROUP BY l.item_id,l.material_id,l.buy_uom_id,l.content_uom_id,l.profile_key
) l ON l.item_id<=>s.item_id AND l.material_id<=>s.material_id
   AND l.buy_uom_id<=>s.buy_uom_id AND l.content_uom_id=s.content_uom_id
   AND l.profile_key<=>s.profile_key
WHERE s.month_key=?
  AND (ABS(s.closing_qty_content-COALESCE(l.qty,0))>0.0001
    OR ABS(s.total_value-COALESCE((SELECT SUM(x.qty_balance*x.unit_cost)
        FROM inv_material_fifo_lot x WHERE FIND_IN_SET(x.id,l.ids)),0))>1)
ORDER BY s.id
SQL;
$stmt = $db->prepare($targetSql);
$stmt->bind_param('ss', $asOf, $month);
$stmt->execute();
$targets = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$report = ['mode' => $apply ? 'apply' : 'dry-run', 'profiles' => count($targets), 'absolute_qty_gap' => 0.0, 'rows' => []];
foreach ($targets as $target) {
    $gap = round((float)$target['stock_qty'] - (float)$target['lot_qty'], 4);
    $report['absolute_qty_gap'] += abs($gap);
    $report['rows'][] = ['id' => (int)$target['id'], 'name' => $target['profile_name'], 'qty_gap' => $gap];
}
$report['absolute_qty_gap'] = round($report['absolute_qty_gap'], 4);
if (!$apply) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit(0);
}
if (count($targets) !== 13 || abs($report['absolute_qty_gap'] - 62156.0) > 0.0001) {
    fwrite(STDERR, "Safety stop: mismatch target differs from audited 13-profile set. Run dry-run and investigate.\n");
    exit(2);
}

$db->begin_transaction();
try {
    $lockStock = $db->prepare('SELECT closing_qty_content,total_value,avg_cost_per_content FROM inv_warehouse_monthly_stock WHERE id=? AND month_key=? FOR UPDATE');
    $lockLot = $db->prepare('SELECT id,qty_balance,qty_out,unit_cost FROM inv_material_fifo_lot WHERE id=? AND location_scope="WAREHOUSE" FOR UPDATE');
    $updateLot = $db->prepare('UPDATE inv_material_fifo_lot SET qty_out=?,qty_balance=?,status=?,updated_at=NOW() WHERE id=?');
    $insertLot = $db->prepare('INSERT INTO inv_material_fifo_lot (lot_no,location_scope,receipt_date,division_id,destination_type,item_id,material_id,buy_uom_id,content_uom_id,profile_key,qty_in,qty_out,qty_balance,unit_cost,source_table,source_id,status,created_at,updated_at) VALUES (?,"WAREHOUSE",?,NULL,"GUDANG",?,?,?,?,?,?,0,?,?,"INVENTORY_SYSTEM_BALANCE_REPAIR",?,"OPEN",NOW(),NOW())');
    $audit = $db->prepare('INSERT INTO inv_stock_cutoff_event (stock_domain,event_date,period_month,location_scope,destination_type,item_id,material_id,content_uom_id,profile_key,lot_id,direction,qty,unit_cost,total_value,source_table,source_id,notes,created_at) VALUES ("MATERIAL",?, ?,"WAREHOUSE","GUDANG",?,?,?,?,?,?,?,?,?,"inv_warehouse_monthly_stock",?,?,NOW())');
    $auditCount = 0;
    foreach ($targets as $target) {
        $stockId = (int)$target['id'];
        $lockStock->bind_param('is', $stockId, $month);
        $lockStock->execute();
        $stock = $lockStock->get_result()->fetch_assoc();
        if (!$stock || abs((float)$stock['closing_qty_content'] - (float)$target['stock_qty']) > 0.0001
            || abs((float)$stock['total_value'] - (float)$target['stock_value']) > 0.01) {
            throw new RuntimeException('Monthly snapshot changed; aborting repair.');
        }
        $gap = round((float)$stock['closing_qty_content'] - (float)$target['lot_qty'], 4);
        if (abs($gap) <= 0.0001) {
            continue;
        }

        $eventDate = $asOf;
        $period = $month;
        $itemId = (int)$target['item_id'];
        $materialId = $target['material_id'] === null ? null : (int)$target['material_id'];
        $uomId = (int)$target['content_uom_id'];
        $profileKey = (string)$target['profile_key'];
        $sourceId = $stockId;
        if ($gap < 0) {
            $remaining = abs($gap);
            foreach (array_filter(array_map('intval', explode(',', (string)$target['ids']))) as $lotId) {
                if ($remaining <= 0.0001) break;
                $lockLot->bind_param('i', $lotId);
                $lockLot->execute();
                $lot = $lockLot->get_result()->fetch_assoc();
                if (!$lot) throw new RuntimeException('FIFO lot changed; aborting repair.');
                $take = round(min($remaining, (float)$lot['qty_balance']), 4);
                if ($take <= 0) continue;
                $qtyOut = round((float)$lot['qty_out'] + $take, 4);
                $qtyBalance = round((float)$lot['qty_balance'] - $take, 4);
                $status = $qtyBalance > 0.0001 ? 'OPEN' : 'CLOSED';
                $updateLot->bind_param('dssi', $qtyOut, $qtyBalance, $status, $lotId);
                $updateLot->execute();
                $direction = 'OUT';
                $qty = $take;
                $unitCost = (float)$lot['unit_cost'];
                $totalValue = round($qty * $unitCost, 2);
                $notes = 'Audit repair FIFO-only: disamakan dengan saldo bulanan sistem atas instruksi user. Saldo stok dan movement tidak diubah; kelebihan dikurangi LIFO.';
                $audit->bind_param('ssiiisisdddis', $eventDate, $period, $itemId, $materialId, $uomId, $profileKey, $lotId, $direction, $qty, $unitCost, $totalValue, $sourceId, $notes);
                $audit->execute();
                if ($audit->affected_rows !== 1) throw new RuntimeException('Failed to record FIFO OUT audit.');
                $remaining = round($remaining - $take, 4);
                $auditCount++;
            }
            if ($remaining > 0.0001) throw new RuntimeException('Not enough FIFO balance for decrease.');
        } else {
            $qty = $gap;
            $unitCost = round((float)$stock['avg_cost_per_content'], 6);
            if ($unitCost <= 0 && (float)$stock['closing_qty_content'] > 0) {
                $unitCost = round((float)$stock['total_value'] / (float)$stock['closing_qty_content'], 6);
            }
            $lotNo = 'SYS-RECON-' . date('Ymd') . '-' . $stockId;
            $receiptDate = $asOf;
            $buyUomId = (int)$target['buy_uom_id'];
            $balance = $qty;
            $insertLot->bind_param('ssiiiisdddi', $lotNo, $receiptDate, $itemId, $materialId, $buyUomId, $uomId, $profileKey, $qty, $balance, $unitCost, $sourceId);
            $insertLot->execute();
            $lotId = (int)$db->insert_id;
            if ($lotId <= 0) throw new RuntimeException('Failed to create balancing FIFO lot.');
            $direction = 'IN';
            $totalValue = round($qty * $unitCost, 2);
            $notes = 'Audit repair FIFO-only: disamakan dengan saldo bulanan sistem atas instruksi user. Saldo stok dan movement tidak diubah; lot koreksi memakai HPP rata-rata saldo.';
            $audit->bind_param('ssiiisisdddis', $eventDate, $period, $itemId, $materialId, $uomId, $profileKey, $lotId, $direction, $qty, $unitCost, $totalValue, $sourceId, $notes);
            $audit->execute();
            if ($audit->affected_rows !== 1) throw new RuntimeException('Failed to record FIFO IN audit.');
            $auditCount++;
        }
    }
    $db->commit();
    $report['audit_events'] = $auditCount;
    $report['stock_snapshots_or_movements_changed'] = false;
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $exception) {
    $db->rollback();
    fwrite(STDERR, 'Repair rolled back: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
