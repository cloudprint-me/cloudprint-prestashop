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
        if ($this->demo) {
            $this->api = self::demoOrigin((string) getenv('CPPS_DEMO_API_URL'));
            $account = self::demoOrigin((string) getenv('CPPS_DEMO_ACCOUNT_URL'));
        } else {
            if (getenv('CPPS_DEMO_API_URL') !== false || getenv('CPPS_DEMO_ACCOUNT_URL') !== false
                || getenv('CPPS_DEMO_ORIGINS') !== false) {
                throw new PrintError('checkSettings');
            }
            $this->api = self::origin('CPPS_API_URL', 'https://public-api.cloudprint.me');
            $account = self::origin('CPPS_ACCOUNT_URL', 'https://my.cloudprint.me');
        }
        if (self::direct()) {
            $this->publicUrl = $account . '/account-api/v1/stores';
            $this->connector = $this->api . '/developer-api/v1/stores';
        } else {
            $this->publicUrl = $this->connectorUrl((string) $public);
            $this->connector = $internal === false ? $this->publicUrl : $this->connectorUrl($internal);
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

    private static function demoOrigin(string $url, string $error = 'checkSettings'): string
    {
        $url = rtrim($url, '/');
        $host = (string) parse_url($url, PHP_URL_HOST);
        // Keep demo traffic local even if a public origin was included in the allowlist.
        $local = preg_match('/^[a-z][a-z0-9-]*$/iD', $host) || str_ends_with($host, '.test')
            || $host === '[::1]' || (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && str_starts_with($host, '127.'));
        if (!$local || !preg_match('~^http://(?:[a-z0-9.-]+|\[[a-f0-9:]+\])(?::[1-9][0-9]{0,4})?$~iD', $url)
            || !filter_var($url, FILTER_VALIDATE_URL)
            || !in_array($url, explode(',', (string) getenv('CPPS_DEMO_ORIGINS')), true)) {
            throw new PrintError($error);
        }

        return $url;
    }

    private function connectorUrl(string $url): string
    {
        if ($this->demo) {
            return self::demoOrigin($url, 'missingService');
        }

        $url = rtrim($url, '/');
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || !filter_var($url, FILTER_VALIDATE_URL)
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
