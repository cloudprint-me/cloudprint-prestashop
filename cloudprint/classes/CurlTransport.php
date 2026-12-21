<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

final class CurlTransport implements Transport
{
    public function request(string $url, string $secret, ?array $payload = null, string $key = ''): array
    {
        if ($secret === '' || preg_match('/[\x00-\x20\x7f]/', $secret . $key)) {
            throw new PrintError('token');
        }

        $headers = ['Authorization: Bearer ' . $secret, 'Accept: application/json'];
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
        ];
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_THROW_ON_ERROR);
        }
        if ($key !== '') {
            $headers[] = 'Idempotency-Key: ' . $key;
        }

        $curl = curl_init($url);
        if (!$curl || !curl_setopt_array($curl, $options + [CURLOPT_HTTPHEADER => $headers])) {
            throw new PrintError('network');
        }
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if (!is_string($body) || $status < 200 || $status >= 300) {
            throw new PrintError(match ($status) {
                401, 403, 410 => 'reconnect',
                409 => 'checkJob',
                413, 415, 422 => 'checkPaper',
                429 => 'retry',
                default => 'network',
            }, $status);
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new PrintError('unexpected');
        }

        return $data;
    }
}
