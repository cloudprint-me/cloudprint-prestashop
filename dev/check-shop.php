<?php
declare(strict_types=1);

// Run before extracting files, installing PrestaShop or loading its database configuration.
if (PHP_SAPI !== 'cli' || getenv('CPPS_MODE') !== 'demo') {
    exit(1);
}

$domain = (string) getenv('PS_DOMAIN');
if ($domain === 'shop.test' && getenv('DB_NAME') === 'prestashop_ci') {
    return;
}

// The local shop must use an IPv4 loopback address (127/8) and an explicit port.
if (getenv('DB_NAME') !== 'prestashop'
    || !preg_match('/^([^:]+):([1-9][0-9]{0,4})$/D', $domain, $parts)
    || (int) $parts[2] > 65535
    || !filter_var($parts[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
    || !str_starts_with($parts[1], '127.')) {
    exit(1);
}
