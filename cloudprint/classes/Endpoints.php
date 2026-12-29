<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

final class Endpoints
{
    public readonly bool $demo;
    public readonly string $api;
    public readonly string $publicUrl;
    public readonly string $connector;
    public readonly string $service;
    public readonly string $route;

    public static function direct(): bool
    {
        return getenv('CPPS_PUBLIC_URL') === false && getenv('CPPS_CONNECTOR_API') === false;
    }

    public function __construct()
    {
        $this->demo = getenv('CPPS_MODE') === 'demo';
        $public = getenv('CPPS_PUBLIC_URL');
        $internal = getenv('CPPS_CONNECTOR_API');
        $direct = self::direct();
        $this->api = $this->demo ? ($direct ? 'http://demo-cloudprint:8080' : 'http://demo-cloudprint:8199')
            : self::origin('CPPS_API_URL', 'https://public-api.cloudprint.me');
        $account = $this->demo ? ($direct ? 'http://localhost:28481' : 'http://127.0.0.1:8199')
            : self::origin('CPPS_ACCOUNT_URL', 'https://my.cloudprint.me');
        if ($direct) {
            $this->publicUrl = $account . '/account-api/v1/stores';
            $this->connector = $this->api . '/developer-api/v1/stores';
        } else {
            $this->publicUrl = $this->connectorUrl((string) $public);
            $this->connector = $internal === false ? $this->publicUrl : $this->connectorUrl($internal, true);
        }
        // Only the fingerprint of the two CloudPrint origins crosses the service boundary.
        $this->route = hash('sha256', $this->api . "\n" . $account);
        $this->service = hash('sha256', $this->publicUrl . "\n" . $this->connector);
    }

    private static function origin(string $variable, string $default): string
    {
        $url = getenv($variable);
        if ($url === false) {
            return $default;
        }
        if (!preg_match('~^https://(?:[a-z0-9.-]+|\[[a-f0-9:]+\])(?::[1-9][0-9]{0,4})?/?$~iD', $url)
            || !filter_var($url, FILTER_VALIDATE_URL)) {
            throw new PrintError('checkSettings');
        }

        return preg_replace('~:443$~', '', strtolower(rtrim($url, '/')));
    }

    private function connectorUrl(string $url, bool $internal = false): string
    {
        $url = rtrim($url, '/');
        $parts = parse_url($url);
        $allowed = $this->demo
            ? (($parts['scheme'] ?? '') === 'http' && (in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)
                || ($internal && $url === 'http://connector:8198')))
            : ($parts['scheme'] ?? '') === 'https';
        if (!$allowed || !filter_var($url, FILTER_VALIDATE_URL)
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts ?: []))) {
            throw new PrintError('missingService');
        }

        return $url;
    }

    public function check(array $link): void
    {
        if (($link['demo'] ?? null) !== $this->demo) {
            throw new PrintError('mismatchedMode');
        }
        if (($link['route'] ?? null) !== $this->route || ($link['service'] ?? null) !== $this->service) {
            throw new PrintError('reconnect');
        }
    }
}
