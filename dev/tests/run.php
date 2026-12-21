<?php
declare(strict_types=1);

use PrestaShopCloudPrint\PrintError;

function fails(string $key, callable $action): void
{
    try {
        $action();
    } catch (PrintError $error) {
        check($error->getMessage() === $key, 'Expected ' . $key . ', got ' . $error->getMessage());

        return;
    }
    throw new RuntimeException('Missing failure: ' . $key);
}

if (getenv('COVERAGE_FILE') && !ini_get('pcov.enabled')) {
    throw new RuntimeException('Enable PCOV to measure module coverage.');
}
if (ini_get('pcov.enabled')) {
    \pcov\start();
}
ob_start();
require dirname(__DIR__) . '/verify.php';
require __DIR__ . '/Api.php';

putenv('CPPS_PUBLIC_URL=http://127.0.0.1:8198');
putenv('CPPS_CONNECTOR_API=http://127.0.0.1:1');
$db->execute('START TRANSACTION');
try {
    require __DIR__ . '/template.php';
    require __DIR__ . '/history.php';
    require __DIR__ . '/jobs.php';
    require __DIR__ . '/settings.php';
    require __DIR__ . '/admin.php';
    require __DIR__ . '/multistore.php';
    require __DIR__ . '/rejections.php';
    require __DIR__ . '/recovery.php';
    require __DIR__ . '/endpoints.php';
} finally {
    $db->execute('ROLLBACK');
}
ob_end_flush();
echo "Regression tests passed.\n";
if (ini_get('pcov.enabled')) {
    require __DIR__ . '/coverage.php';
}
