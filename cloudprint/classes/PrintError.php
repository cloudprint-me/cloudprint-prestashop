<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

use PrestaShopLogger;
use RuntimeException;
use Throwable;

final class PrintError extends RuntimeException
{
    public function __construct(string $reason, int $status = 0, public readonly bool $documentRejected = false)
    {
        parent::__construct($reason, $status);
    }

    public static function message(Throwable $error, array $labels): string
    {
        if ($error instanceof self && isset($labels[$error->getMessage()])) {
            return $labels[$error->getMessage()];
        }

        self::log($error);

        return $labels['failed'];
    }

    public static function log(Throwable $error, ?int $order = null): void
    {
        // Driver and template exceptions may contain credentials, SQL or a complete PDF.
        $reason = $error instanceof self ? $error->getMessage() : $error::class;
        try {
            PrestaShopLogger::addLog('CloudPrint: ' . $reason, 2, null, $order ? 'Order' : null, $order);
        } catch (Throwable) {
            // A database outage must not turn a print failure into a failed order transition.
            error_log('CloudPrint: ' . $reason);
        }
    }
}
