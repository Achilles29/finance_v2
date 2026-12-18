<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
date_default_timezone_set('Asia/Jakarta');
require dirname(__DIR__,2).'/application/libraries/DeploymentConfig.php';
$root=dirname(__DIR__,2);
define('BASEPATH',$root.'/system/');define('FCPATH',$root.'/');
require $root.'/application/libraries/Website_visitor_detail.php';
$lock=fopen('/var/lib/finance-secrets/runtime/website-analytics.lock','c');
if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) exit;
$since=date('Y-m-d',strtotime('-89 days'));
$secret=random_bytes(32);
$cfg=new DeploymentConfig();
$db=new PDO('mysql:host='.$cfg->get(DeploymentConfig::DB_HOST).';port='.$cfg->get(DeploymentConfig::DB_PORT,3306).';dbname='.$cfg->get(DeploymentConfig::DB_NAME).';charset=utf8mb4',$cfg->get(DeploymentConfig::DB_USER),$cfg->get(DeploymentConfig::DB_PASSWORD),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
foreach (['landing'=>'namuacoffee.com','member'=>'member.namuacoffee.com','core'=>'core.namuacoffee.com'] as $site=>$host) {
$data=[]; $visitors=[]; $days=[];
$shop=[];
$details=[];
$detail=static function(string $day,string $page,string $ip,string $ua,string $at,string $name='Anonim',string $source='')use(&$details):void{
    if(!filter_var($ip,FILTER_VALIDATE_IP))$ip='';
    $device=Website_visitor_detail::device($ua);
    $key=hash('sha256',implode('|',[$name,$page,$ip,...array_values($device),$source]));
    if(!isset($details[$day][$key]))$details[$day][$key]=['name'=>$name,'page'=>$page,'ip'=>$ip,'hits'=>0,'last_seen'=>$at,'source'=>$source]+$device;
    $details[$day][$key]['hits']++;
    $details[$day][$key]['last_seen']=max($details[$day][$key]['last_seen'],$at);
};
$add=static function(string $day,string $dimension,string $bucket,string $visitor='') use (&$data,&$visitors): void {
    $key=$day.'|'.$dimension.'|'.$bucket;
    $data[$key]=($data[$key]??0)+1;
    if ($visitor!=='') $visitors[$key][$visitor]=true;
};
$files=$site==='core'?[]:(glob('/www/wwwlogs/'.$host.'.log*')?:[]);
foreach ($files as $file) {
    if (!is_file($file) || !is_readable($file)) continue;
    $compressed=str_ends_with($file,'.gz');
    $fh=$compressed?gzopen($file,'rb'):fopen($file,'rb');
    if (!$fh) throw new RuntimeException('Unable to read access log');
    while (($line=$compressed?gzgets($fh):fgets($fh))!==false) {
        if (!preg_match('~^(\S+) \S+ \S+ \[([^\]]+)\] "GET ([^ ]+) HTTP/[^"]+" (200|204|304) \d+ "([^"]*)" "([^"]*)"~',$line,$m)) continue;
        $path=parse_url($m[3],PHP_URL_PATH);
        $page=$site==='landing'?match(rtrim((string)$path,'/')) {
            '', '/index.php','/home.php'=>'Beranda',
            '/roastery','/roastery.php','/roastery/index.php'=>'Roastery',
            '/links','/links.php'=>'Links',
            '/flipbook','/flipbook.php'=>'Menu Book',
            '/gowes-vol9'=>'Gowes',
            '/lrwf'=>'LRWF',
            default=>null,
        }:null;
        if ($site==='member' && preg_match('~^/(?:index\.php/)?(member|login|register|profile|poin|stamp|voucher|redeem|transaksi|roastery-orders|order|online-order|loyalitas|card)(?:/([a-z_-]{1,40}))?/?$~i',(string)$path,$route)) {
            if (!in_array(strtolower($route[2]??''),['api','data','search','ajax','do_login','logout'],true)) $page='/'.strtolower($route[1]).(!empty($route[2])?'/'.strtolower($route[2]):'');
        }
        if ($site==='member' && $path==='/') $page='/';
        $ua=$m[6];
        if (!$ua || $ua==='-' || preg_match('/bot|spider|crawl|preview|headless|curl|wget|python|scanner|facebookexternalhit|bingpreview|uptime|monitoring/i',$ua)) continue;
        $dt=DateTimeImmutable::createFromFormat('d/M/Y:H:i:s O',$m[2]);
        if (!$dt) continue;
        $dt=$dt->setTimezone(new DateTimeZone('Asia/Jakarta')); $day=$dt->format('Y-m-d');
        if ($day<$since || $day>date('Y-m-d')) continue;
        $refHost=strtolower((string)parse_url($m[5],PHP_URL_HOST));
        $refPath=rtrim((string)parse_url($m[5],PHP_URL_PATH),'/');
        $internal=in_array($refHost,[$host,'www.'.$host],true);
        if ($site==='landing' && $path==='/__visit-event' && $m[4]==='204' && $internal) {
            parse_str((string)parse_url($m[3],PHP_URL_QUERY),$query);
            $event=$query['e']??'';
            if (is_string($event) && in_array($event,['roastery_product','roastery_add','roastery_checkout','roastery_payment','home_roastery','home_order','home_member','home_whatsapp'],true)) {
                $days[$day]=true;$add($day,'event',$event);
                if (in_array($event,['roastery_add','roastery_checkout'],true) && $dt->getTimestamp()<intdiv(time(),60)*60) {
                    $key=$dt->format('Y-m-d H:i:00').'|'.$event;
                    $shop[$key]=($shop[$key]??0)+1;
                }
            }
            continue;
        }
        if ($page===null || $m[4]==='204') continue;
        $days[$day]=true;
        // Daily estimates only: no raw IP, UA, query or identifier is persisted.
        $visitor=hash_hmac('sha256',$day.'|'.$m[1].'|'.$ua,$secret);
        $add($day,'all','all',$visitor);$add($day,'page',$page,$visitor);
        $add($day,'hour',$dt->format('H'));
        $device=preg_match('/iPad|Tablet|Android(?!.*Mobile)/i',$ua)?'Tablet':(preg_match('/Mobile|iPhone|Android/i',$ua)?'Mobile':'Desktop');
        $add($day,'device',$device);
        $source=match(true) {
            $internal=>'Internal',
            $refHost===''=>'Direct / tidak diketahui',
            preg_match('/(^|\.)google\.[a-z.]+$/',$refHost)===1 || preg_match('/(^|\.)(bing|duckduckgo|yahoo)\.com$/',$refHost)===1=>'Search',
            preg_match('/(^|\.)(instagram|facebook|tiktok|whatsapp|threads)\.com$/',$refHost)===1 || $refHost==='wa.me'=>'Social / chat',
            default=>'Referral lainnya',
        };
        $add($day,'source',$source);
        $detail($day,$page,$m[1],$ua,$dt->format('Y-m-d H:i:s'),'Anonim',$source);
        if ($page==='Roastery') {
            $add($day,'roastery_source',$source);
            if ($internal && in_array($refPath,['','/index.php','/home.php'],true)) $add($day,'journey','Beranda ke Roastery');
        }
    }
    $compressed?gzclose($fh):fclose($fh);
}
if ($site==='core') {
    $root=dirname(__DIR__,2);
    if (!defined('BASEPATH')) {define('BASEPATH',$root.'/system/');define('FCPATH',$root.'/');}
    require_once $root.'/application/libraries/Access_event_log.php';
    foreach ((new Access_event_log())->eventsBetween($since.' 00:00:00',date('Y-m-d',strtotime('+1 day')).' 00:00:00') as $e) {
        $day=substr($e['event_at'],0,10);$days[$day]=true;
        $page=(string)($e['page_code']??'');
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{0,99}$/iD',$page)) $page='Halaman lainnya';
        $visitor=(string)$e['user_id'];
        $add($day,'all','all',$visitor);$add($day,'page',$page,$visitor);$add($day,'hour',substr($e['event_at'],11,2));
        $ua=(string)($e['user_agent']??'');
        $add($day,'device',preg_match('/iPad|Tablet|Android(?!.*Mobile)/i',$ua)?'Tablet':(preg_match('/Mobile|iPhone|Android/i',$ua)?'Mobile':'Desktop'));
        $detail($day,$page,(string)($e['ip_address']??''),$ua,(string)$e['event_at'],(string)$e['username'],'Audit akun');
    }
}
if (!$days) continue;
$db->beginTransaction();
try {
    $old=$db->prepare("SELECT hits FROM web_traffic_site_daily WHERE site=? AND metric_date=? AND dimension='all' AND bucket='all'");
    foreach (array_keys($days) as $day) {
        $old->execute([$site,$day]);
        if ((int)$old->fetchColumn() > ($data[$day.'|all|all']??0)) unset($days[$day]);
    }
    if (!$days) { $db->rollBack(); continue; }
    $del=$db->prepare('DELETE FROM web_traffic_site_daily WHERE site=? AND metric_date=?');
    foreach (array_keys($days) as $day) $del->execute([$site,$day]);
    $q=$db->prepare('INSERT INTO web_traffic_site_daily(site,metric_date,dimension,bucket,hits,visitor_estimate) VALUES (?,?,?,?,?,?)');
    foreach ($data as $key=>$hits) if (isset($days[substr($key,0,10)])) $q->execute([$site,...explode('|',$key,3),$hits,count($visitors[$key]??[])]);
    $q=$db->prepare('INSERT IGNORE INTO web_traffic_shop_event(event_minute,event_code,hits) VALUES (?,?,?)');
    foreach($shop as $key=>$hits) $q->execute([...explode('|',$key,2),$hits]);
    $dates=array_keys($days);sort($dates);
    $q=$db->prepare('INSERT INTO web_traffic_site_refresh VALUES (?,NOW(),?,?) ON DUPLICATE KEY UPDATE refreshed_at=NOW(),first_date=VALUES(first_date),last_date=VALUES(last_date)');
    $q->execute([$site,reset($dates),end($dates)]);
    $db->commit();
    foreach(array_keys($days) as $day) if(isset($details[$day])) Website_visitor_detail::writeDay($site,$day,array_values($details[$day]));
    echo $site.': '.count($days).' days, '.count($data)." aggregate rows\n";
} catch(Throwable $e) { if($db->inTransaction())$db->rollBack();throw $e; }
}
Website_visitor_detail::prune($since);
$db->prepare('DELETE FROM web_traffic_member_daily WHERE metric_date<?')->execute([$since]);
$locationUpdate=$db->prepare('UPDATE web_traffic_member_daily SET network_country=? WHERE last_ip=? AND network_country IS NULL');
foreach($db->query("SELECT DISTINCT last_ip FROM web_traffic_member_daily WHERE last_ip IS NOT NULL AND network_country IS NULL")->fetchAll(PDO::FETCH_COLUMN) as $ip) $locationUpdate->execute([Website_visitor_detail::networkLocation($ip),$ip]);
