<?php
defined('BASEPATH') OR exit('No direct script access allowed');

final class Website_visitor_detail
{
    const DIRECTORY='/var/lib/finance-secrets/runtime/website-visitor-detail';

    public static function device(string $ua): array
    {
        if ($ua==='' || $ua==='-') return ['device'=>'Tidak diketahui','os'=>'Tidak diketahui','browser'=>'Tidak diketahui'];
        $device=preg_match('/iPad|Tablet|Android(?!.*Mobile)/i',$ua)?'Tablet':(preg_match('/Mobile|iPhone|Android/i',$ua)?'Mobile':'Desktop');
        $os='Lainnya';
        foreach(['iOS'=>'/iphone|ipad|ipod/i','Android'=>'/android/i','Windows'=>'/windows/i','macOS'=>'/mac os|macintosh/i','Linux'=>'/linux/i'] as $name=>$pattern) if(preg_match($pattern,$ua)){$os=$name;break;}
        $browser='Lainnya';
        foreach(['Edge'=>'/edg[a-z]*\//i','Opera'=>'/opr\/|opera/i','Samsung Internet'=>'/samsungbrowser/i','Chrome'=>'/chrome|crios/i','Firefox'=>'/firefox|fxios/i','Safari'=>'/safari/i'] as $name=>$pattern) if(preg_match($pattern,$ua)){$browser=$name;break;}
        return ['device'=>$device,'os'=>$os,'browser'=>$browser];
    }

    // Only CLI collection performs offline country lookups. Never send visitor IPs to a third party.
    public static function networkLocation(string $ip): string
    {
        if (!filter_var($ip,FILTER_VALIDATE_IP)) return 'Tidak diketahui';
        if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)) return 'Jaringan lokal / reserved';
        static $cache=[];
        if (isset($cache[$ip])) return $cache[$ip];
        $result='Lokasi tidak tersedia';
        $binary=str_contains($ip,':')?'/usr/bin/geoiplookup6':'/usr/bin/geoiplookup';
        if (PHP_SAPI==='cli' && function_exists('exec') && is_executable($binary)) {
            $lines=[];$status=1;
            exec($binary.' '.escapeshellarg($ip).' 2>/dev/null',$lines,$status);
            if ($status===0 && preg_match('/:\s*[A-Z]{2},\s*(.+)$/',implode(' ',$lines),$m)) $result=mb_substr(trim($m[1]),0,100);
        }
        return $cache[$ip]=$result;
    }

    public static function writeDay(string $site,string $day,array $rows): void
    {
        if (PHP_SAPI!=='cli' || !in_array($site,['landing','member','core'],true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day)) return;
        $dir=self::DIRECTORY;
        if (is_link($dir) || (!is_dir($dir) && !mkdir($dir,0700,true))) throw new RuntimeException('Private visitor snapshot unavailable');
        usort($rows,static fn($a,$b)=>strcmp($b['last_seen'],$a['last_seen']));
        $rows=array_slice($rows,0,500);
        $file=$dir.'/'.$site.'-'.$day.'.json';
        $cached=[];
        if(!is_link($file)&&is_readable($file)){
            $old=json_decode((string)file_get_contents($file),true);
            foreach(is_array($old)?$old:[] as $row) if(!empty($row['ip'])&&!empty($row['location'])&&$row['location']!=='Lokasi tidak tersedia')$cached[$row['ip']]=$row['location'];
        }
        foreach($rows as &$row) $row['location']=$cached[$row['ip']]??self::networkLocation($row['ip']);
        unset($row);
        if(isset($old)&&$old===$rows)return;
        $tmp=tempnam($dir,'.visitor-');
        if (!$tmp) throw new RuntimeException('Visitor snapshot unavailable');
        try {
            if(file_put_contents($tmp,json_encode($rows,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),LOCK_EX)===false || !chmod($tmp,0600) || !rename($tmp,$file)) throw new RuntimeException('Visitor snapshot failed');
        } finally {if(is_file($tmp))unlink($tmp);}
    }

    public static function read(string $site,string $from,string $today): array
    {
        if(!in_array($site,['landing','member','core'],true))return [];
        $rows=[];
        for($day=$today;$day>=$from && count($rows)<500;$day=date('Y-m-d',strtotime($day.' -1 day'))) {
            $file=self::DIRECTORY.'/'.$site.'-'.$day.'.json';
            if(is_link($file)||!is_readable($file))continue;
            $batch=json_decode((string)file_get_contents($file),true);
            if(is_array($batch))array_push($rows,...$batch);
        }
        return array_slice($rows,0,500);
    }

    public static function prune(string $before): void
    {
        if(PHP_SAPI!=='cli')return;
        foreach(glob(self::DIRECTORY.'/*.json')?:[] as $file) if(!is_link($file)&&preg_match('/^(landing|member|core)-(\d{4}-\d{2}-\d{2})\.json$/D',basename($file),$m)&&$m[2]<$before)unlink($file);
    }
}
