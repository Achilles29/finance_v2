<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
$root=dirname(__DIR__,2);
define('BASEPATH',$root.'/system/');
require __DIR__.'/Claim.php';
require $root.'/application/libraries/DeploymentConfig.php';
require $root.'/application/libraries/Product_sheet_client.php';
require $root.'/application/libraries/SimpleSpreadsheetIO.php';
$sheet='1bEXtbAV7y2bXeh3yvcv-ncXHaiiVWSLZKJZ-piCtNvc';
$api=new Product_sheet_client();
$meta=$api->metadataForSpreadsheet($sheet);
$winners=$api->valuesForSpreadsheet($sheet,"'Juara 1,2,3'!A6:Y")['values'];
$finalists=$api->valuesForSpreadsheet($sheet,"'6 karya kurasi'!A6:V")['values'];
$normal=static fn($s)=>mb_strtolower(preg_replace('/\s+/u',' ',trim((string)$s)));
$rows=[];
foreach ((new SimpleSpreadsheetIO())->parse_file($root.'/docs/lrwf/Peserta.xlsx')['rows'] as $r) {
    $v=array_values($r);
    $key=$normal($v[4]);
    if (!$key || isset($rows[$key])) throw new RuntimeException('Duplicate title');
    $rows[$key]=['name'=>trim($v[1]),'school'=>$v[2],'phone'=>LrwfClaim::phone((string)$v[3]),'title'=>trim($v[4]),'score'=>(int)$v[11],'award'=>'PARTICIPANT','rank'=>0,'reason'=>'Peserta umum'];
}
foreach ($winners as $v) {
    $key=$normal($v[4]??''); $rank=(int)($v[24]??0);
    if (!isset($rows[$key]) || $rank<1 || $rank>3) throw new RuntimeException('Official winner mismatch');
    $rows[$key]['award']='WINNER'; $rows[$key]['rank']=$rank; $rows[$key]['reason']='Juara resmi';
}
foreach ($finalists as $v) {
    $key=$normal($v[4]??'');
    if (!isset($rows[$key])) throw new RuntimeException('Finalist mismatch');
    if ($rows[$key]['award']==='WINNER') continue;
    $rows[$key]['award']='FAVORITE'; $rows[$key]['reason']='Finalis kurasi';
}
$remaining=array_filter($rows,fn($r)=>$r['award']==='PARTICIPANT');
uasort($remaining,fn($a,$b)=>($b['score']<=>$a['score'])?:strcmp($a['title'],$b['title']));
foreach (array_slice(array_keys($remaining),0,3) as $key) {
    $rows[$key]['award']='FAVORITE'; $rows[$key]['reason']='Nilai kurasi tertinggi di luar finalis';
}
$counts=array_count_values(array_column($rows,'award'));
if (count($rows)!==22 || ($counts['WINNER']??0)!==3 || ($counts['FAVORITE']??0)!==7) throw new RuntimeException('Unexpected award counts');
usort($rows,fn($a,$b)=>(['WINNER'=>0,'FAVORITE'=>1,'PARTICIPANT'=>2][$a['award']]<=>['WINNER'=>0,'FAVORITE'=>1,'PARTICIPANT'=>2][$b['award']])?:($a['rank']<=>$b['rank'])?:($b['score']<=>$a['score'])?:strcmp($a['title'],$b['title']));
$values=[['No','Kategori','Nama peserta','Sekolah / Instansi','Judul karya','Nilai kurasi','Voucher (Rp)','Dasar pemilihan']];
foreach ($rows as $i=>$r) {
    if (!$r['phone']) throw new RuntimeException('Invalid phone');
    $values[]=[$i+1,$r['award']==='WINNER'?'Juara '.$r['rank']:($r['award']==='FAVORITE'?'Favorit':'Peserta'),$r['name'],$r['school'],$r['title'],$r['score'],$r['award']==='WINNER'?0:($r['award']==='FAVORITE'?100000:50000),$r['reason']];
}
if (!in_array('--apply',$argv,true)) {
    foreach ($values as $v) echo implode(' | ',array_map(fn($s)=>preg_replace('/\s+/u',' ',(string)$s),$v)).PHP_EOL;
    exit;
}
$c=new DeploymentConfig();
$db=new PDO('mysql:host='.$c->get(DeploymentConfig::DB_HOST).';port='.$c->get(DeploymentConfig::DB_PORT,3306).';dbname='.$c->get(DeploymentConfig::DB_NAME).';charset=utf8mb4',$c->get(DeploymentConfig::DB_USER),$c->get(DeploymentConfig::DB_PASSWORD),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if ($db->query('SELECT claims_open FROM evt_lrwf_settings WHERE id=1')->fetchColumn() || $db->query('SELECT COUNT(*) FROM evt_lrwf_participant WHERE voucher_issue_id IS NOT NULL')->fetchColumn()) throw new RuntimeException('Claims already issued/open');
// Preserve registration identities even where two participants share a phone.
$indexes=$db->query('SHOW INDEX FROM evt_lrwf_participant')->fetchAll(PDO::FETCH_ASSOC);
foreach ($indexes as $idx) if ($idx['Key_name']==='phone' && (int)$idx['Non_unique']===0) {
    $db->exec('ALTER TABLE evt_lrwf_participant DROP INDEX phone, ADD UNIQUE KEY uk_lrwf_phone_name (phone,participant_name)');
    break;
}
$db->beginTransaction();
try {
    if ($db->query('SELECT claims_open FROM evt_lrwf_settings WHERE id=1 FOR UPDATE')->fetchColumn()) throw new RuntimeException('Claims open');
    $q=$db->prepare('INSERT INTO evt_lrwf_participant (phone,participant_name,award) VALUES (?,?,?) ON DUPLICATE KEY UPDATE award=VALUES(award)');
    foreach ($rows as $r) $q->execute([$r['phone'],$r['name'],$r['award']]);
    if ((int)$db->query('SELECT COUNT(*) FROM evt_lrwf_participant')->fetchColumn()!==22) throw new RuntimeException('Participant count mismatch');
    $db->exec('UPDATE evt_lrwf_import_conflict SET resolved=1');
    $title='Daftar Voucher LRWF';
    foreach ($meta['sheets'] as $s) if ($s['properties']['title']===$title) throw new RuntimeException('Output tab already exists; refusing overwrite');
    $gid=random_int(100000000,999999999);
    $cells=array_map(fn($r)=>['values'=>array_map(fn($v)=>['userEnteredValue'=>is_int($v)?['numberValue'=>$v]:['stringValue'=>(string)$v]],$r)],$values);
    $api->batchForSpreadsheet($sheet,[
        ['addSheet'=>['properties'=>['sheetId'=>$gid,'title'=>$title,'gridProperties'=>['rowCount'=>100,'columnCount'=>8,'frozenRowCount'=>1]]]],
        ['updateCells'=>['start'=>['sheetId'=>$gid,'rowIndex'=>0,'columnIndex'=>0],'rows'=>$cells,'fields'=>'userEnteredValue']],
        ['repeatCell'=>['range'=>['sheetId'=>$gid,'startRowIndex'=>0,'endRowIndex'=>1],'cell'=>['userEnteredFormat'=>['backgroundColor'=>['red'=>0.35,'green'=>0.12,'blue'=>0.16],'textFormat'=>['bold'=>true,'foregroundColor'=>['red'=>1,'green'=>1,'blue'=>1]]]],'fields'=>'userEnteredFormat']],
        ['repeatCell'=>['range'=>['sheetId'=>$gid,'startRowIndex'=>1,'endRowIndex'=>count($values),'startColumnIndex'=>6,'endColumnIndex'=>7],'cell'=>['userEnteredFormat'=>['numberFormat'=>['type'=>'NUMBER','pattern'=>'"Rp" #,##0']]],'fields'=>'userEnteredFormat.numberFormat']],
        ['autoResizeDimensions'=>['dimensions'=>['sheetId'=>$gid,'dimension'=>'COLUMNS','startIndex'=>0,'endIndex'=>8]]],
    ]);
    $db->exec('UPDATE evt_lrwf_settings SET claims_open=1 WHERE id=1');
    $db->commit();
    echo "Spreadsheet: https://docs.google.com/spreadsheets/d/$sheet/edit#gid=$gid\n";
    echo json_encode($counts)." claims_open=1\n";
} catch (Throwable $e) {
    $db->rollBack(); throw $e;
}
