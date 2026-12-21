<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

use Db;

final class Store
{
    private static function table(string $suffix): string
    {
        return _DB_PREFIX_ . 'cloudprint_' . $suffix;
    }

    private static function quote(string $value): string
    {
        return "'" . pSQL($value, true) . "'";
    }

    private static function write(string $sql, string $error = 'storeSave'): void
    {
        if (!Db::getInstance()->execute($sql)) {
            throw new PrintError($error);
        }
    }

    public static function install(): bool
    {
        $db = Db::getInstance();
        $tables = [
            'config' => 'shop INT NOT NULL, setting VARCHAR(64) NOT NULL, value MEDIUMTEXT NOT NULL,
                PRIMARY KEY(shop, setting)',
            'preview' => 'token CHAR(36) PRIMARY KEY, shop INT NOT NULL, employee INT NOT NULL, order_id INT NOT NULL,
                document VARCHAR(64) NOT NULL, bytes MEDIUMBLOB NOT NULL, created DATETIME NOT NULL,
                account VARCHAR(160) NOT NULL, receipt VARCHAR(128) NOT NULL, job_token CHAR(36) NOT NULL, INDEX(created)',
            'job' => 'shop INT NOT NULL, purpose VARCHAR(128) NOT NULL, token CHAR(36) NOT NULL,
                account VARCHAR(160) NOT NULL, printer VARCHAR(80) NOT NULL, bytes MEDIUMBLOB NOT NULL,
                receipt VARCHAR(128) NOT NULL, attempts INT UNSIGNED NOT NULL DEFAULT 0,
                auto_state INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY(shop,purpose)',
        ];
        foreach ($tables as $name => $columns) {
            $table = self::table($name);
            if (!$db->execute("CREATE TABLE IF NOT EXISTS $table ($columns) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
                return false;
            }
        }

        return true;
    }

    public static function uninstall(): bool
    {
        $tables = array_map(self::table(...), ['preview', 'job', 'config']);

        return Db::getInstance()->execute('DROP TABLE IF EXISTS ' . implode(',', $tables));
    }

    public static function get(int $shop, string $key): mixed
    {
        $table = self::table('config');
        $value = Db::getInstance()->getValue(
            "SELECT value FROM $table WHERE shop=$shop AND setting=" . self::quote($key),
            false
        );

        return $value === false ? null : json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    }

    public static function set(int $shop, string $key, mixed $value): void
    {
        $table = self::table('config');
        $setting = self::quote($key);
        $json = self::quote(json_encode($value, JSON_THROW_ON_ERROR));
        self::write("INSERT INTO $table (shop,setting,value) VALUES ($shop,$setting,$json)
            ON DUPLICATE KEY UPDATE value=VALUES(value)");
    }

    public static function consumeFlow(int $shop, string $key, array $flow): void
    {
        $table = self::table('config');
        $expected = self::quote(json_encode($flow, JSON_THROW_ON_ERROR));
        self::write("UPDATE $table SET value='null' WHERE shop=$shop AND setting=" . self::quote($key)
            . " AND BINARY value=$expected");
        if (!Db::getInstance()->Affected_Rows()) {
            throw new PrintError('stale');
        }
    }

    public static function replaceConnection(int $shop, array $original, ?array $value): void
    {
        $table = self::table('config');
        $expected = self::quote(json_encode($original ?: null, JSON_THROW_ON_ERROR));
        $newValue = self::quote(json_encode($value, JSON_THROW_ON_ERROR));
        self::write("INSERT INTO $table (shop,setting,value) VALUES ($shop,'connection','null')
            ON DUPLICATE KEY UPDATE shop=shop");
        self::write("UPDATE $table SET value=$newValue WHERE shop=$shop AND setting='connection' AND BINARY value=$expected");
        if (!Db::getInstance()->Affected_Rows() && ($expected !== $newValue || (self::get($shop, 'connection') ?? []) !== $original)) {
            throw new PrintError('stale');
        }
    }

    public static function uuid(): string
    {
        $raw = random_bytes(16);
        $raw[6] = chr(ord($raw[6]) & 15 | 64);
        $raw[8] = chr(ord($raw[8]) & 63 | 128);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($raw), 4));
    }

    public static function preview(
        int $shop,
        int $employee,
        int $order,
        string $document,
        string $bytes,
        string $account,
        string $receipt,
        ?string $pendingToken = null
    ): string {
        $table = self::table('preview');
        self::write("DELETE FROM $table WHERE created < NOW() - INTERVAL 30 MINUTE");
        $token = self::uuid();
        $values = implode(',', array_map(self::quote(...), [
            $document, self::encoded($bytes), $account, $receipt, $pendingToken ?? $token,
        ]));
        self::write("INSERT INTO $table (token,shop,employee,order_id,document,bytes,account,receipt,job_token,created)
            VALUES ('$token',$shop,$employee,$order,$values,NOW())");

        return $token;
    }

    public static function readPreview(int $shop, int $employee, int $order, string $document, string $token): array
    {
        $table = self::table('preview');
        $row = Db::getInstance()->getRow(
            "SELECT bytes,account,receipt,job_token FROM $table WHERE shop=$shop AND employee=$employee AND order_id=$order"
            . ' AND BINARY document=' . self::quote($document) . ' AND BINARY token=' . self::quote($token)
            . ' AND created >= NOW() - INTERVAL 30 MINUTE',
            false
        );
        if (!$row) {
            throw new PrintError('previewExpired');
        }
        $row['bytes'] = self::pdf($row['bytes']);

        return $row;
    }

    public static function pdf(string $encoded): string
    {
        $bytes = base64_decode($encoded, true);
        if (!is_string($bytes) || !str_starts_with($bytes, '%PDF-')) {
            throw new PrintError('missingDocument');
        }

        return $bytes;
    }

    private static function encoded(string $pdf): string
    {
        $bytes = base64_encode($pdf);
        if (strlen($bytes) > 16777215 || !str_starts_with($pdf, '%PDF-')) {
            throw new PrintError('saveJob');
        }

        return $bytes;
    }

    public static function job(int $shop, string $purpose): array
    {
        $table = self::table('job');

        return Db::getInstance()->getRow(
            "SELECT * FROM $table WHERE shop=$shop AND purpose=" . self::quote($purpose),
            false
        ) ?: [];
    }

    public static function documentJob(int $shop, int $order, string $document, string $account): array
    {
        if ($account === '') {
            return [];
        }
        $job = self::job($shop, "$order-$document");
        if ($job && $job['account'] !== $account) {
            throw new PrintError('otherAccount');
        }

        return $job;
    }

    public static function reserve(
        int $shop,
        string $purpose,
        array $connection,
        string $printer,
        string $pdf,
        string $token,
        string $repeat,
        int $autoState = 0
    ): array {
        $table = self::table('job');
        $config = self::table('config');
        $expected = self::quote(json_encode($connection, JSON_THROW_ON_ERROR));
        $current = "FROM $config WHERE shop=$shop AND setting='connection' AND BINARY value=$expected";
        if ($autoState) {
            $current .= " AND EXISTS (SELECT 1 FROM $config WHERE shop=$shop AND setting='auto_status' AND value='$autoState')";
        }
        $key = "shop=$shop AND purpose=" . self::quote($purpose);
        $account = self::quote(Client::account($connection['link']));
        $printer = self::quote($printer);
        $bytes = self::quote(self::encoded($pdf));
        $token = self::quote($token);
        // One slot per document. Only the holder of its current receipt can replace a confirmed job.
        // Check the connection and automatic rule inside the write, after printer lookup and PDF rendering.
        if ($repeat !== '') {
            self::write("UPDATE $table SET token=$token,account=$account,printer=$printer,bytes=$bytes,receipt='',attempts=0,auto_state=$autoState
                WHERE $key AND BINARY account=$account AND BINARY receipt=" . self::quote($repeat) . " AND EXISTS (SELECT 1 $current)", 'saveJob');
        } else {
            self::write("INSERT INTO $table (shop,purpose,token,account,printer,bytes,receipt,auto_state)
                SELECT $shop," . self::quote($purpose) . ",$token,$account,$printer,$bytes,'',$autoState $current
                ON DUPLICATE KEY UPDATE token=token", 'saveJob');
        }
        if (!Db::getInstance()->Affected_Rows() && self::get($shop, 'connection') !== $connection) {
            throw new PrintError('stale');
        }

        return self::job($shop, $purpose) ?: throw new PrintError('stale');
    }

    private static function pendingKey(array $job): string
    {
        return 'shop=' . (int) $job['shop'] . ' AND purpose=' . self::quote($job['purpose'])
            . ' AND token=' . self::quote($job['token']) . " AND receipt=''";
    }

    public static function beginAttempt(array $job): ?string
    {
        $table = self::table('job');
        self::write("UPDATE $table SET attempts=attempts+1 WHERE " . self::pendingKey($job), 'saveJob');
        if (Db::getInstance()->Affected_Rows()) {
            return null;
        }
        $current = self::job((int) $job['shop'], $job['purpose']);
        if (($current['token'] ?? '') === $job['token'] && $current['receipt'] !== '') {
            return $current['receipt'];
        }

        throw new PrintError('stale');
    }

    public static function rejectFirstAttempt(array $job, array $previous): void
    {
        $table = self::table('job');
        // A retry or a concurrent submit may already have succeeded. Never discard such a job.
        $where = self::pendingKey($job) . ' AND attempts=1';
        if (!$previous) {
            self::write("DELETE FROM $table WHERE $where", 'saveJob');

            return;
        }

        self::write("UPDATE $table SET bytes='',token=" . self::quote($previous['token'])
            . ',printer=' . self::quote($previous['printer']) . ',receipt=' . self::quote($previous['receipt'])
            . ',auto_state=' . (int) $previous['auto_state'] . ',attempts=' . (int) $previous['attempts']
            . " WHERE $where", 'saveJob');
    }

    public static function confirm(int $shop, string $purpose, string $token, string $receipt): void
    {
        $table = self::table('job');
        self::write("UPDATE $table SET bytes='',receipt=" . self::quote($receipt)
            . " WHERE shop=$shop AND purpose=" . self::quote($purpose)
            . ' AND token=' . self::quote($token) . " AND receipt=''", 'storeReceipt');
        if (!Db::getInstance()->Affected_Rows()) {
            $current = self::job($shop, $purpose);
            if (($current['token'] ?? '') !== $token || $current['receipt'] !== $receipt) {
                throw new PrintError('storeReceipt');
            }
        }
    }
}
