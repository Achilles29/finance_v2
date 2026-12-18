<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Credentials stay outside the webroot, database and Git. Existing env wins. */
class Telegram_config
{
    public static function value(string $key): string
    {
        $env = getenv($key);
        if (is_string($env) && $env !== '') return $env;
        static $settings;
        if ($settings === null) {
            $file = '/var/lib/finance-secrets/telegram/runtime.json';
            $settings = is_readable($file) ? json_decode((string)file_get_contents($file), true) : [];
            if (!is_array($settings)) $settings = [];
        }
        return is_string($settings[$key] ?? null) ? $settings[$key] : '';
    }
}
