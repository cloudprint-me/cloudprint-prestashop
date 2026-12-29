<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

final class Client
{
    private array $printers = [];

    public function __construct(private readonly Transport $http = new CurlTransport())
    {
    }

    public function connect(string $return, int $shop = 1): array
    {
        $endpoints = new Endpoints();
        $secret = bin2hex(random_bytes(32));
        $request = ['route' => $endpoints->route];
        if (Endpoints::direct()) {
            $origin = preg_replace('~^(https?://[^/]+).*~', '$1', $return);
            $request += ['origin' => $origin, 'platform' => 'prestashop', 'store' => (string) $shop];
        } else {
            $request['return'] = $return;
        }
        $response = $this->http->request($endpoints->connector . '/flows', $secret, $request);
        $flow = [
            'id' => $response['id'] ?? null, 'secret' => $secret, 'demo' => $endpoints->demo,
            'route' => $endpoints->route, 'service' => $endpoints->service,
        ];
        $this->validateFlow($flow);

        return ['flow' => $flow, 'authorize' => $endpoints->publicUrl . '/authorize'];
    }

    public function claim(array $flow): array
    {
        $endpoints = new Endpoints();
        $endpoints->check($flow);
        $claim = $this->flow($endpoints, $flow, 'claim');
        $status = $claim['status'] ?? '';
        if ($status === 'connected') {
            if (($claim['route'] ?? null) !== $flow['route']) {
                throw new PrintError('reconnect');
            }
            $link = [
                'status' => $status, 'id' => $flow['id'], 'secret' => $flow['secret'],
                'account' => $claim['account'] ?? null, 'demo' => $claim['demo'] ?? null,
                'route' => $flow['route'], 'service' => $flow['service'],
                'name' => is_string($claim['name'] ?? null) ? $claim['name'] : '',
            ];
            self::account($link);

            return $link;
        }
        if (!in_array($status, ['pending', 'consent', 'verifying', 'cancelled', 'failed'], true)) {
            throw new PrintError('unexpected');
        }

        return ['status' => $status];
    }

    public function disconnect(array $link): void
    {
        $endpoints = new Endpoints();
        if (($link['service'] ?? null) !== $endpoints->service) {
            // A different connector must never receive the old credential.
            return;
        }
        if (($this->flow($endpoints, $link, 'disconnect')['ok'] ?? null) !== true) {
            throw new PrintError('unexpected');
        }
    }

    public static function account(array $link): string
    {
        $endpoints = self::accountEndpoints($link);

        return hash('sha256', $endpoints->route . "\n" . $link['account']);
    }

    private static function accountEndpoints(array $link): Endpoints
    {
        if (!is_string($link['account'] ?? null) || $link['account'] === '' || strlen($link['account']) > 157) {
            throw new PrintError('connectPrinter');
        }
        $endpoints = new Endpoints();
        $endpoints->check($link);

        return $endpoints;
    }

    public function printers(array $link): array
    {
        $account = self::account($link);
        $this->validateFlow($link);
        $cacheKey = $link['id'] . '/' . $account;
        if (isset($this->printers[$cacheKey])) {
            return $this->printers[$cacheKey];
        }

        $result = $seen = [];
        $cursor = null;
        do {
            $query = $cursor === null ? '' : '&cursor=' . rawurlencode($cursor);
            $page = $this->api($link, '/api/v1/printers?limit=100' . $query);
            if (!is_array($page['printers'] ?? null) || !array_is_list($page['printers'])
                || !array_key_exists('next_cursor', $page)) {
                throw new PrintError('printerList');
            }
            foreach ($page['printers'] as $item) {
                if (!self::uuid($item['printer_id'] ?? null) || !is_string($item['name'] ?? null)
                    || !in_array($item['status'] ?? null, ['online', 'offline', 'unknown'], true)
                    || !is_string($item['agent_name'] ?? '')) {
                    throw new PrintError('printerList');
                }
                $result[$item['printer_id']] = $item;
            }
            $cursor = $page['next_cursor'];
            if ($cursor !== null) {
                if (!is_string($cursor) || $cursor === '' || isset($seen[$cursor])) {
                    throw new PrintError('printerList');
                }
                $seen[$cursor] = true;
            }
        } while ($cursor !== null);

        return $this->printers[$cacheKey] = $result;
    }

    public function print(array $link, array $job, string $filename): string
    {
        $response = $this->api($link, '/api/v1/print-jobs/from-base64', [
            'printer_id' => $job['printer'],
            'document_base64' => $job['bytes'],
            'document_format' => 'pdf',
            'document_filename' => $filename,
            'copies' => 1,
            'orientation' => 'portrait',
            'media_width_mm' => 210,
            'media_height_mm' => 297,
        ], $job['token']);
        if (!self::uuid($response['print_job_id'] ?? null) || !self::uuid($response['printer_id'] ?? null)
            || strcasecmp($job['printer'], $response['printer_id']) !== 0) {
            throw new PrintError('jobReceipt');
        }

        return $response['print_job_id'];
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $value);
    }

    private function validateFlow(array $flow): void
    {
        if (!is_string($flow['id'] ?? null) || !preg_match('/^[a-f0-9]{48}$/D', $flow['id'])
            || !is_string($flow['secret'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $flow['secret'])) {
            throw new PrintError('reconnect');
        }
    }

    private function flow(Endpoints $endpoints, array $link, string $operation): array
    {
        $this->validateFlow($link);

        return $this->http->request($endpoints->connector . '/flows/' . $link['id'] . '/' . $operation, $link['secret'], []);
    }

    private function api(array $link, string $path, ?array $payload = null, string $key = ''): array
    {
        $endpoints = self::accountEndpoints($link);
        $grant = $this->flow($endpoints, $link, 'token');
        if (($grant['route'] ?? null) !== $endpoints->route) {
            throw new PrintError('reconnect');
        }
        $token = $grant['token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new PrintError('token');
        }

        try {
            return $this->http->request($endpoints->api . $path, $token, $payload, $key);
        } catch (PrintError $error) {
            // Only a definitive rejection of the print POST can release a reservation.
            if ($key !== '' && in_array($error->getCode(), [400, 413, 415, 422], true)) {
                throw new PrintError('checkPaper', $error->getCode(), documentRejected: true);
            }

            throw $error;
        }
    }
}
