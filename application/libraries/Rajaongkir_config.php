<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Rajaongkir_config
{
    private const FILE = '/var/lib/finance-secrets/runtime/rajaongkir.json';
    private const BASE_URL = 'https://rajaongkir.komerce.id/api/v1/';
    private const COURIERS = ['jne', 'jnt', 'sicepat', 'tiki', 'pos', 'lion', 'anteraja', 'wahana', 'ninja', 'ide', 'sap', 'ncs', 'rex', 'rpx', 'sentral', 'star', 'dse'];

    public static function load(): array
    {
        if (!is_file(self::FILE) || !is_readable(self::FILE)) return [];
        $data = json_decode((string)file_get_contents(self::FILE), true);
        return is_array($data) ? $data : [];
    }

    public static function public_settings(): array
    {
        $data = self::load();
        return [
            'has_key' => !empty($data['api_key']),
            'origin_id' => (int)($data['origin_id'] ?? 0),
            'origin_label' => (string)($data['origin_label'] ?? ''),
            'couriers' => array_values(array_intersect(self::COURIERS, (array)($data['couriers'] ?? []))),
        ];
    }

    public static function courier_options(): array
    {
        return self::COURIERS;
    }

    public static function save(array $input): void
    {
        $directory = dirname(self::FILE);
        if (!is_dir($directory) || !is_writable($directory)) throw new RuntimeException('Folder pengaturan privat tidak dapat ditulis.');
        $lock = fopen($directory . '/rajaongkir.lock', 'c');
        if (!$lock) throw new RuntimeException('Pengaturan RajaOngkir tidak dapat dikunci.');
        @chmod($directory . '/rajaongkir.lock', 0600);
        if (!flock($lock, LOCK_EX)) { fclose($lock); throw new RuntimeException('Pengaturan RajaOngkir tidak dapat dikunci.'); }
        $temporary = false;
        try {
            $current = self::load();
            $key = trim((string)($input['api_key'] ?? ''));
            if ($key === '') $key = (string)($current['api_key'] ?? '');
            if (!preg_match('/\A[A-Za-z0-9_-]{8,200}\z/D', $key)) throw new RuntimeException('API key tidak valid.');
            $originRaw = trim((string)($input['origin_id'] ?? '0'));
            if (!preg_match('/\A[0-9]{1,10}\z/D', $originRaw)) throw new RuntimeException('Pilih alamat asal dari hasil pencarian RajaOngkir.');
            $originId = (int)$originRaw;
            $originLabel = trim((string)($input['origin_label'] ?? ''));
            if ($originId < 0 || $originId > 2147483647 || mb_strlen($originLabel) > 255 || (($originId > 0) !== ($originLabel !== ''))) {
                throw new RuntimeException('Pilih alamat asal dari hasil pencarian RajaOngkir.');
            }
            $couriers = $input['couriers'] ?? [];
            if (!is_array($couriers)) throw new RuntimeException('Pilihan kurir tidak valid.');
            foreach ($couriers as $courier) {
                if (!is_string($courier) || !in_array($courier, self::COURIERS, true)) throw new RuntimeException('Pilihan kurir tidak valid.');
            }
            $data = ['api_key' => $key, 'origin_id' => $originId, 'origin_label' => $originLabel, 'couriers' => array_values(array_unique($couriers))];
            $temporary = tempnam($directory, '.rajaongkir-');
            if ($temporary === false || !chmod($temporary, 0600) || file_put_contents($temporary, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), LOCK_EX) === false || !rename($temporary, self::FILE)) {
                throw new RuntimeException('Pengaturan RajaOngkir gagal disimpan.');
            }
        } finally {
            if (is_string($temporary) && is_file($temporary)) @unlink($temporary);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public static function search(string $query): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 3 || mb_strlen($query) > 80) throw new RuntimeException('Masukkan minimal 3 karakter untuk mencari wilayah.');
        $key = (string)(self::load()['api_key'] ?? '');
        if ($key === '') throw new RuntimeException('Simpan API key terlebih dahulu.');
        if (!function_exists('curl_init')) throw new RuntimeException('cURL belum tersedia di server.');
        $url = self::BASE_URL . 'destination/domestic-destination?' . http_build_query(['search' => $query, 'limit' => 20, 'offset' => 0]);
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['key: ' . $key, 'Accept: application/json'], CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12, CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
        $body = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if (!is_string($body) || $status < 200 || $status >= 300) {
            if ($status === 401 || $status === 403) throw new RuntimeException('API key ditolak RajaOngkir. Periksa jenis Shipping Cost API key.');
            if ($status === 404) return [];
            throw new RuntimeException('RajaOngkir belum dapat dihubungi (HTTP ' . $status . ').');
        }
        $response = json_decode($body, true);
        if (!is_array($response) || !isset($response['data']) || !is_array($response['data'])) throw new RuntimeException('Respons RajaOngkir tidak valid.');
        $results = [];
        foreach ($response['data'] as $row) {
            $id = (int)($row['id'] ?? 0);
            $label = trim((string)($row['label'] ?? ''));
            if ($id > 0 && $label !== '' && mb_strlen($label) <= 255) $results[] = ['id' => $id, 'label' => $label];
        }
        return $results;
    }

    public static function rates(int $destination, int $weightGrams): array
    {
        $settings = self::load();
        $key = (string)($settings['api_key'] ?? '');
        $origin = (int)($settings['origin_id'] ?? 0);
        $couriers = array_values(array_intersect(self::COURIERS, (array)($settings['couriers'] ?? [])));
        if ($key === '' || $origin <= 0 || !$couriers) throw new RuntimeException('Layanan ongkir belum siap. Hubungi admin.');
        if ($destination <= 0 || $weightGrams <= 0 || $weightGrams > 10000000) throw new RuntimeException('Tujuan atau berat pengiriman tidak valid.');
        if (!function_exists('curl_init')) throw new RuntimeException('Layanan ongkir belum tersedia.');
        $curl = curl_init(self::BASE_URL . 'calculate/domestic-cost');
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['origin' => $origin, 'destination' => $destination, 'weight' => $weightGrams, 'courier' => implode(':', $couriers), 'price' => 'lowest']),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['key: ' . $key, 'Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if (!is_string($body) || $status < 200 || $status >= 300) throw new RuntimeException('Tarif belum tersedia untuk tujuan ini. Silakan coba lagi atau hubungi admin.');
        $response = json_decode($body, true);
        if (!is_array($response) || !isset($response['data']) || !is_array($response['data'])) throw new RuntimeException('Respons tarif pengiriman tidak valid.');
        $rates = [];
        foreach ($response['data'] as $row) {
            $code = strtolower(trim((string)($row['code'] ?? '')));
            $service = trim((string)($row['service'] ?? ''));
            $cost = $row['cost'] ?? null;
            if (!in_array($code, $couriers, true) || $service === '' || mb_strlen($service) > 100 || !is_numeric($cost) || (float)$cost <= 0 || (float)$cost > 100000000 || floor((float)$cost) != (float)$cost) continue;
            $rates[] = ['code' => $code, 'name' => mb_substr(trim((string)($row['name'] ?? strtoupper($code))), 0, 100), 'service' => $service, 'cost' => (int)$cost, 'etd' => mb_substr(trim((string)($row['etd'] ?? '')), 0, 100)];
        }
        return $rates;
    }
}
