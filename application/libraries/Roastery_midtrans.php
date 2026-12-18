<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Midtrans Core API adapter for Roastery checkout. Keys stay server-side. */
class Roastery_midtrans
{
    private const CALLBACK = 'https://core.namuacoffee.com/roastery-checkout/midtrans-callback';
    private $ci;

    public function __construct()
    {
        $this->ci = get_instance();
    }

    private function config(): array
    {
        if (!$this->ci->db->table_exists('pos_online_food_setting')) throw new RuntimeException('Pengaturan QRIS belum tersedia.');
        $row = $this->ci->db->select('midtrans_server_key, midtrans_is_production')
            ->get_where('pos_online_food_setting', ['id' => 1])->row_array();
        $key = trim((string)($row['midtrans_server_key'] ?? ''));
        if ($key === '') throw new RuntimeException('Pengaturan Midtrans belum tersedia.');
        return ['server_key' => $key, 'production' => !empty($row['midtrans_is_production'])];
    }

    protected function request(string $method, string $path, ?array $body = null): array
    {
        $config = $this->config();
        $base = $config['production'] ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
        $headers = ['Accept: application/json', 'Content-Type: application/json'];
        if ($method === 'POST') $headers[] = 'X-Override-Notification: ' . self::CALLBACK;
        $curl = curl_init($base . $path);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC, CURLOPT_USERPWD => $config['server_key'] . ':', CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
        if ($method === 'POST') {
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }
        $response = curl_exec($curl);
        $code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        $decoded = is_string($response) ? json_decode($response, true) : null;
        return ['http_status' => $code, 'data' => is_array($decoded) ? $decoded : null];
    }

    public function charge(string $orderId, int $amount): array
    {
        if (!preg_match('/\ANR-[A-Z0-9]{20,40}\z/D', $orderId) || $amount <= 0 || $amount > 1000000000) throw new InvalidArgumentException('Data pembayaran tidak valid.');
        return $this->request('POST', '/v2/charge', ['payment_type' => 'qris', 'transaction_details' => ['order_id' => $orderId, 'gross_amount' => $amount]]);
    }

    public function status(string $orderId): array
    {
        if (!preg_match('/\ANR-[A-Z0-9]{20,40}\z/D', $orderId)) throw new InvalidArgumentException('Nomor pembayaran tidak valid.');
        return $this->request('GET', '/v2/' . rawurlencode($orderId) . '/status');
    }

    public function verify_notification(array $payload, string $orderId, int $expectedAmount): bool
    {
        $signature = (string)($payload['signature_key'] ?? '');
        $statusCode = (string)($payload['status_code'] ?? '');
        $gross = (string)($payload['gross_amount'] ?? '');
        if (($payload['order_id'] ?? '') !== $orderId || !preg_match('/\A[0-9]{3}\z/D', $statusCode)
            || !preg_match('/\A[0-9]+(?:\.00)?\z/D', $gross) || (float)$gross !== (float)$expectedAmount
            || !preg_match('/\A[0-9a-f]{128}\z/Di', $signature) || strtolower((string)($payload['payment_type'] ?? '')) !== 'qris') return false;
        $expected = hash('sha512', $orderId . $statusCode . $gross . $this->config()['server_key']);
        return hash_equals($expected, strtolower($signature));
    }

    public static function qr_url(array $response, bool $production): ?string
    {
        $host = $production ? 'api.midtrans.com' : 'api.sandbox.midtrans.com';
        foreach ((array)($response['actions'] ?? []) as $action) {
            if (($action['name'] ?? '') !== 'generate-qr-code') continue;
            $url = (string)($action['url'] ?? '');
            $parts = parse_url($url);
            if (is_array($parts) && ($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') === $host
                && empty($parts['user']) && empty($parts['pass']) && empty($parts['port'])
                && preg_match('#\A/v2/qris/[A-Za-z0-9-]+/qr-code\z#D', (string)($parts['path'] ?? '')) && !isset($parts['query']) && !isset($parts['fragment'])) return $url;
        }
        return null;
    }

    public function production(): bool
    {
        return $this->config()['production'];
    }
}
