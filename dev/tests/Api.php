<?php
declare(strict_types=1);

use PrestaShopCloudPrint\Endpoints;
use PrestaShopCloudPrint\PrintError;
use PrestaShopCloudPrint\Store;
use PrestaShopCloudPrint\Transport;

// Only the HTTP boundary is substituted. Order, PDF, permissions and SQL are real PrestaShop.
final class Api implements Transport
{
    public const FIRST = 'c4311f00-0d45-4dd7-b110-ec00d553f163';
    public const SECOND = '875f63cf-4292-40c5-97e6-8898fa2cd662';
    public const OTHER = '037867bd-d3d8-4589-b270-b7165d303ae8';

    public const API = 'http://api.test';
    public const ACCOUNT = 'http://account.test';
    public const PUBLIC_URL = 'http://sign-in.test';
    public const INTERNAL_URL = 'http://bridge.test';

    public static array $offlineRequests = [];
    public string $returnOrigin;
    public string $apiOrigin = self::API;
    public string $accountOrigin = self::ACCOUNT;
    public array $urls = [];
    public ?array $tokenResponse = null;
    public array $jobs = [];
    public array $requests = [];
    public string $fault = '';
    public ?Closure $onPrint = null;
    public ?Closure $onClaim = null;
    public ?Closure $onPrinters = null;
    public int $pages = 0;
    public array $claim = ['status' => 'connected', 'account' => 'warehouse', 'demo' => true];

    public function __construct()
    {
        $this->returnOrigin = 'http://' . getenv('PS_DOMAIN');
    }

    public static function configureDemo(): void
    {
        putenv('CPPS_MODE=demo');
        putenv('CPPS_PUBLIC_URL=' . self::PUBLIC_URL);
        putenv('CPPS_CONNECTOR_API=' . self::INTERNAL_URL);
        putenv('CPPS_DEMO_API_URL=' . self::API);
        putenv('CPPS_DEMO_ACCOUNT_URL=' . self::ACCOUNT);
        putenv('CPPS_DEMO_ORIGINS=' . implode(',', [self::API, self::ACCOUNT, self::PUBLIC_URL, self::INTERNAL_URL]));
    }

    public static function connection(bool $other = false): array
    {
        $endpoints = new Endpoints();

        return [
            'printer' => $other ? self::OTHER : self::FIRST,
            'link' => [
                'id' => str_repeat($other ? 'c' : 'a', 48),
                'secret' => str_repeat($other ? 'd' : 'b', 64),
                'account' => $other ? 'workshop' : 'warehouse',
                'route' => $endpoints->route,
                'service' => $endpoints->service,
                'demo' => $endpoints->demo,
            ],
        ];
    }

    public function request(string $url, string $secret, ?array $payload = null, string $key = ''): array
    {
        $this->urls[] = $url;
        $route = hash('sha256', $this->apiOrigin . "\n" . $this->accountOrigin);
        if (str_ends_with($url, '/flows')) {
            if (str_ends_with($url, '/developer-api/v1/stores/flows')) {
                check($payload['platform'] === 'prestashop' && $payload['store'] === '2', 'Wrong shop');
                check($payload['origin'] === $this->returnOrigin && !isset($payload['return']), 'Unexpected admin origin');
                check($payload['route'] === $route && strlen($secret) === 64, 'Invalid direct request');
                return ['id' => str_repeat('f', 48)];
            }
            check(strlen($secret) === 64 && count($payload) === 2 && $payload['route'] === $route, 'Invalid flow request');
            check($payload['return'] === $this->returnOrigin . '/index.php?fc=module&module=cloudprint&controller=finish', 'Return URL');

            return ['id' => str_repeat('f', 48)];
        }
        if (str_ends_with($url, '/claim')) {
            $this->onClaim?->__invoke();

            return $this->claim + ['route' => $route];
        }
        if (str_ends_with($url, '/disconnect')) {
            return ['ok' => true];
        }
        if (str_ends_with($url, '/token')) {
            if ($this->fault === 'token422') {
                throw new PrintError('checkPaper', 422);
            }

            $account = str_contains($url, str_repeat('f', 48)) ? $this->claim['account']
                : (str_contains($url, str_repeat('c', 48)) ? 'workshop' : 'warehouse');

            return $this->tokenResponse ?? [
                'token' => $this->fault === 'token' ? '' : $account, 'ttl' => 60, 'route' => $route,
            ];
        }

        check(str_starts_with($url, $this->apiOrigin . '/api/v1/'), 'Unexpected API origin');
        if (str_contains($url, '/printers?limit=100')) {
            $this->onPrinters?->__invoke();
            ++$this->pages;
            $next = str_ends_with($url, '&cursor=0');
            $printer = $secret === 'workshop' ? self::OTHER : ($next ? self::SECOND : self::FIRST);

            return [
                'printers' => [['printer_id' => $printer, 'name' => '<Device>', 'status' => 'online']],
                'next_cursor' => $this->fault === 'loop' || (!$next && $secret !== 'workshop') ? '0' : null,
            ];
        }
        check(str_ends_with($url, '/print-jobs/from-base64') && strlen($key) === 36, 'Missing idempotency key');
        check($payload['document_format'] === 'pdf' && $payload['copies'] === 1, 'Expected one PDF');
        check([$payload['media_width_mm'], $payload['media_height_mm']] === [210, 297], 'Expected A4');
        check(($secret === 'workshop') === ($payload['printer_id'] === self::OTHER), 'Wrong account');
        $this->requests[] = [$secret, $key, $payload];
        $this->onPrint?->__invoke();
        if (in_array($this->fault, ['400', '413', '415', '422', '409'], true)) {
            throw new PrintError($this->fault === '409' ? 'checkJob' : 'checkPaper', (int) $this->fault);
        }
        $this->jobs[$key] ??= [Store::uuid(), $payload];
        [$receipt, $saved] = $this->jobs[$key];
        check($saved === $payload, 'Retry changed the payload');

        return match ($this->fault) {
            'lost' => throw new PrintError('network', 503),
            'missing' => ['print_job_id' => $receipt],
            'wrong' => ['print_job_id' => $receipt, 'printer_id' => self::OTHER],
            'bad' => ['print_job_id' => 'invalid', 'printer_id' => $saved['printer_id']],
            default => ['print_job_id' => $receipt, 'printer_id' => strtoupper($saved['printer_id'])],
        };
    }
}
