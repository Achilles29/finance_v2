<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** Display-only address. Never use forwarded headers for authorization or rate limits. */
class Online_shop_visitor_ip
{
    private const CLOUDFLARE = [
        '173.245.48.0/20','103.21.244.0/22','103.22.200.0/22','103.31.4.0/22','141.101.64.0/18',
        '108.162.192.0/18','190.93.240.0/20','188.114.96.0/20','197.234.240.0/22','198.41.128.0/17',
        '162.158.0.0/15','104.16.0.0/13','104.24.0.0/14','172.64.0.0/13','131.0.72.0/22',
        '2400:cb00::/32','2606:4700::/32','2803:f800::/32','2405:b500::/32','2405:8100::/32','2a06:98c0::/29','2c0f:f248::/32'
    ];
    public static function address(string $remote, string $forwarded): string
    {
        if (!filter_var($remote,FILTER_VALIDATE_IP)) return '';
        if (filter_var($forwarded,FILTER_VALIDATE_IP)) foreach (self::CLOUDFLARE as $cidr) if (self::contains($cidr,$remote)) return $forwarded;
        return $remote;
    }
    private static function contains(string $cidr, string $ip): bool
    {
        [$network,$prefix]=explode('/',$cidr,2); $a=@inet_pton($network); $b=@inet_pton($ip);
        if ($a===false || $b===false || strlen($a)!==strlen($b)) return false;
        $bits=(int)$prefix; $whole=intdiv($bits,8); $rest=$bits%8;
        if (substr($a,0,$whole)!==substr($b,0,$whole)) return false;
        return $rest===0 || ((ord($a[$whole]) ^ ord($b[$whole])) & (0xff << (8-$rest)))===0;
    }
}
