<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Pure calculations: never changes availability, prices or stock. */
class Upsell_policy
{
    public static function key(string $domain, int $id, int $division, string $scope, int $uom): string
    {
        return implode('|',[$domain,$id,$division,$scope,$uom]);
    }

    public static function can_trigger(bool $mainRecipePath, bool $packaging, string $mode): bool
    {
        // Legacy INCLUDE rules must never bypass the product recipe's MAIN role.
        return $mainRecipePath && !$packaging && in_array($mode,['AUTO','INCLUDE'],true);
    }

    public static function lot_signal(array $lot, array $rule, string $today): array
    {
        $age = max(0,(int)((strtotime($today)-strtotime($lot['receipt_date']))/86400));
        $idle = max(0,(int)((strtotime($today)-strtotime(substr((string)($lot['last_used'] ?: $lot['receipt_date']),0,10)))/86400));
        $expiry = !empty($lot['expiry_date']) ? (int)((strtotime($lot['expiry_date'])-strtotime($today))/86400) : null;
        $reasons=[];
        if ($age >= (int)$rule['age_days']) $reasons[]='Umur lot '.$age.' hari';
        if ($idle >= (int)$rule['idle_days']) $reasons[]='Tidak keluar '.$idle.' hari';
        if ($expiry !== null && $expiry >= 0 && $expiry <= (int)$rule['near_expiry_days']) $reasons[]='Kedaluwarsa '.($expiry===0?'hari ini':$expiry.' hari lagi');
        $eligible = ($lot['status']??'OPEN')==='OPEN' && (float)$lot['qty_balance']>0.0001 && $lot['receipt_date']<=$today && ($expiry===null || $expiry>=0);
        return ['eligible'=>$eligible,'trigger'=>$eligible && $rule['trigger_mode']!=='EXCLUDE' && (bool)$reasons,
            'age'=>$age,'idle'=>$idle,'expiry_days'=>$expiry,'reasons'=>$reasons,
            'score'=>($expiry!==null && $expiry>=0 && $expiry<=(int)$rule['near_expiry_days']?1000:0)
                + min(300,100*$age/max(1,(int)$rule['age_days'])) + min(200,50*$idle/max(1,(int)$rule['idle_days']))];
    }

    public static function reconciliation(?float $monthly, float $openLots): string
    {
        if ($monthly===null) return 'MISSING';
        return abs($monthly-$openLots)<=0.01 ? 'MATCH' : 'MISMATCH';
    }

    public static function coverage(float $stock, float $used, int $observedDays, int $threshold): array
    {
        // No demand history is not infinite cover: age/idle rules handle it.
        $days=($used>0.0001 && $observedDays>=7) ? max(0,$stock)/($used/min(30,$observedDays)) : null;
        return ['days'=>$days,'trigger'=>$threshold>0 && $days!==null && $days>$threshold];
    }

    public static function capacity(array $requirements, array $supply): int
    {
        if (!$requirements) return 0;
        $capacity=PHP_INT_MAX;
        foreach ($requirements as $key=>$qty) {
            if ($qty<=0) return 0;
            $capacity=min($capacity,(int)floor(max(0,(float)($supply[$key]??0))/$qty+0.000001));
        }
        return max(0,$capacity);
    }

    public static function allocate(array $rows, array $supply): array
    {
        // Allocate a shared pool once, including ingredients shared across divisions.
        foreach ($rows as &$row) {
            $row['target']=0;
            if ($row['state']!=='READY') continue;
            $qty=min((int)$row['capacity'],(int)$row['trigger_capacity'],self::capacity($row['requirements'],$supply));
            $row['target']=max(0,$qty);
            foreach ($row['requirements'] as $key=>$amount) $supply[$key]=max(0,($supply[$key]??0)-$qty*$amount);
        }
        unset($row);
        return $rows;
    }
}
