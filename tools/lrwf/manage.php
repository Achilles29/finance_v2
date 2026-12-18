<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/Claim.php';
$root = dirname(__DIR__,2);
define('BASEPATH',$root.'/system/');
require $root.'/application/libraries/DeploymentConfig.php';
$cfg = new DeploymentConfig();
$db = new PDO('mysql:host='.$cfg->get(DeploymentConfig::DB_HOST).';port='.$cfg->get(DeploymentConfig::DB_PORT,3306).';dbname='.$cfg->get(DeploymentConfig::DB_NAME).';charset=utf8mb4',$cfg->get(DeploymentConfig::DB_USER),$cfg->get(DeploymentConfig::DB_PASSWORD),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$action = $argv[1] ?? 'status';
if ($action === 'import') {
    require $root.'/application/libraries/SimpleSpreadsheetIO.php';
    $parsed = (new SimpleSpreadsheetIO())->parse_file($root.'/docs/lrwf/Peserta.xlsx');
    if (!$parsed['ok']) throw new RuntimeException($parsed['message']);
    $rows = []; $invalid = []; $duplicate = 0; $conflicts=[];
    foreach ($parsed['rows'] as $i=>$row) {
        $values = array_values($row);
        $phone = LrwfClaim::phone((string)($values[3] ?? ''));
        $name = trim((string)($values[1] ?? ''));
        if (!$phone || !$name) { $invalid[]=$i+2; continue; }
        if (isset($rows[$phone])) {
            $duplicate++;
            if ($rows[$phone] !== $name) $conflicts[]=[$i+2,$phone,$name];
            continue;
        }
        $rows[$phone]=$name;
    }
    $db->exec(file_get_contents($root.'/sql/2026-11-28a_lrwf_voucher.sql'));
    $db->beginTransaction();
    $q=$db->prepare('INSERT INTO evt_lrwf_participant (phone,participant_name) VALUES (?,?) ON DUPLICATE KEY UPDATE participant_name=VALUES(participant_name)');
    foreach ($rows as $phone=>$name) $q->execute([(string)$phone,$name]);
    $q=$db->prepare('INSERT IGNORE INTO evt_lrwf_import_conflict (source_row,phone,participant_name) VALUES (?,?,?)');
    foreach ($conflicts as $conflict) $q->execute($conflict);
    $db->commit();
    echo json_encode(['valid'=>count($rows),'duplicate'=>$duplicate,'conflicts'=>count($conflicts),'invalid_rows'=>$invalid]).PHP_EOL;
} elseif ($action === 'awards') {
    // Exactly three winners followed by seven favorites, using participant IDs.
    $ids=array_slice($argv,2);
    if (count($ids)!==10 || count(array_unique($ids))!==10 || count(array_filter($ids,'ctype_digit'))!==10) throw new RuntimeException('Provide 3 winner IDs followed by 7 favorite IDs.');
    $db->beginTransaction();
    if ($db->query('SELECT claims_open FROM evt_lrwf_settings WHERE id=1 FOR UPDATE')->fetchColumn() || $db->query('SELECT COUNT(*) FROM evt_lrwf_participant WHERE voucher_issue_id IS NOT NULL')->fetchColumn()) throw new RuntimeException('Awards cannot be changed after claims open or vouchers are issued.');
    $db->exec("UPDATE evt_lrwf_participant SET award='PARTICIPANT'");
    $q=$db->prepare('UPDATE evt_lrwf_participant SET award=? WHERE id=?');
    foreach ($ids as $i=>$id) { $q->execute([$i<3?'WINNER':'FAVORITE',$id]); if ($q->rowCount()!==1) throw new RuntimeException('Unknown or duplicate participant ID'); }
    $db->commit();
} elseif ($action === 'open' || $action === 'close') {
    $db->beginTransaction();
    $db->query('SELECT claims_open FROM evt_lrwf_settings WHERE id=1 FOR UPDATE');
    if ($action==='open' && (int)$db->query('SELECT COUNT(*) FROM evt_lrwf_import_conflict WHERE resolved=0')->fetchColumn()) throw new RuntimeException('Resolve duplicate participant phone numbers first.');
    if ($action==='open' && ((int)$db->query("SELECT COUNT(*) FROM evt_lrwf_participant WHERE award='WINNER'")->fetchColumn()!==3 || (int)$db->query("SELECT COUNT(*) FROM evt_lrwf_participant WHERE award='FAVORITE'")->fetchColumn()!==7)) throw new RuntimeException('Set all 10 awards first.');
    $db->exec('UPDATE evt_lrwf_settings SET claims_open='.($action==='open'?1:0).' WHERE id=1');
    $db->commit();
} elseif ($action === 'list') {
    foreach ($db->query('SELECT id,participant_name,award FROM evt_lrwf_participant ORDER BY id') as $r) echo $r['id']."\t".$r['participant_name']."\t".$r['award'].PHP_EOL;
} elseif ($action !== 'status') {
    throw new RuntimeException('Use import, list, awards, open, close, or status.');
}
echo 'Claims open: '.$db->query('SELECT claims_open FROM evt_lrwf_settings WHERE id=1')->fetchColumn().PHP_EOL;
foreach ($db->query('SELECT award,COUNT(*) total,COUNT(voucher_issue_id) claimed FROM evt_lrwf_participant GROUP BY award') as $r) echo $r['award'].': '.$r['total'].' (claimed '.$r['claimed'].')'.PHP_EOL;
