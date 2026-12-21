<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

interface Transport
{
    public function request(string $url, string $secret, ?array $payload = null, string $key = ''): array;
}
