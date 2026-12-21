<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

final class Client
{
    private array $printers = [];

    public function __construct(private readonly Transport $http = new CurlTransport())
    {
    }

    public function publicUrl(): string
    {
        $url = rtrim((string) getenv('CPPS_PUBLIC_URL'), '/');
        $parts = parse_url($url);
        $local = getenv('CPPS_MODE') === 'demo'
            && in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)
            && ($parts['scheme'] ?? '') === 'http';
        if (!filter_var($url, FILTER_VALIDATE_URL) || (!$local && ($parts['scheme'] ?? '') !== 'https')
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts ?: []))) {
            throw new PrintError('missingService');
        }

        return $url;
    }

    public function connect(string $region, string $return): array
    {
        if (!in_array($region, ['by', 'me'], true)) {
            throw new PrintError('selectRegion');
        }
        $this->publicUrl();
        $secret = bin2hex(random_bytes(32));
        $response = $this->connector('/flows', $secret, ['region' => $region, 'return' => $return]);
        $flow = ['id' => $response['id'] ?? null, 'secret' => $secret, 'region' => $region];
        $this->validateFlow($flow);

        return $flow;
    }

    public function claim(array $flow): array
    {
        $claim = $this->flow($flow, 'claim');
        $status = $claim['status'] ?? '';
        if ($status === 'connected') {
            self::account($claim);
            if ($claim['region'] !== ($flow['region'] ?? null)) {
                throw new PrintError('unexpected');
            }

            return [
                'status' => $status, 'id' => $flow['id'], 'secret' => $flow['secret'],
                'account' => $claim['account'], 'region' => $claim['region'], 'demo' => $claim['demo'],
                'name' => is_string($claim['name'] ?? null) ? $claim['name'] : '',
            ];
        }
        if (!in_array($status, ['pending', 'consent', 'verifying', 'cancelled', 'failed'], true)) {
            throw new PrintError('unexpected');
        }

        return ['status' => $status];
    }

    public function disconnect(array $link): void
    {
        if (($this->flow($link, 'disconnect')['ok'] ?? null) !== true) {
            throw new PrintError('unexpected');
        }
    }

    public static function account(array $link): string
    {
        if (!is_string($link['account'] ?? null) || $link['account'] === '' || strlen($link['account']) > 157
            || !in_array($link['region'] ?? null, ['by', 'me'], true)) {
            throw new PrintError('connectPrinter');
        }
        if (($link['demo'] ?? null) !== (getenv('CPPS_MODE') === 'demo')) {
            throw new PrintError('mismatchedMode');
        }

        return $link['region'] . '/' . $link['account'];
    }

    public function printers(array $link): array
    {
        self::account($link);
        $this->validateFlow($link);
        if (isset($this->printers[$link['id']])) {
            return $this->printers[$link['id']];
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

        return $this->printers[$link['id']] = $result;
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

    private function connector(string $path, string $secret, array $data = []): array
    {
        $url = rtrim(getenv('CPPS_CONNECTOR_API') ?: $this->publicUrl(), '/');

        return $this->http->request($url . $path, $secret, $data);
    }

    private function flow(array $link, string $operation): array
    {
        $this->validateFlow($link);

        return $this->connector('/flows/' . $link['id'] . '/' . $operation, $link['secret']);
    }

    private function api(array $link, string $path, ?array $payload = null, string $key = ''): array
    {
        self::account($link);
        $token = $this->flow($link, 'token')['token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new PrintError('token');
        }
        $host = $link['demo'] ? 'http://demo-cloudprint:8199' : 'https://public-api.cloudprint.' . $link['region'];

        try {
            return $this->http->request($host . $path, $token, $payload, $key);
        } catch (PrintError $error) {
            // Only a definitive rejection of the print POST can release a reservation.
            if ($key !== '' && in_array($error->getCode(), [400, 413, 415, 422], true)) {
                throw new PrintError('checkPaper', $error->getCode(), documentRejected: true);
            }

            throw $error;
        }
    }
}
