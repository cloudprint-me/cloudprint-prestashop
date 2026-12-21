<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

use Order;

final class PrintJobs
{
    public function __construct(private readonly Client $client)
    {
    }

    public function sendPreview(
        Order $order,
        int $employee,
        string $document,
        string $token,
        string $printer,
        string $repeat = ''
    ): string {
        $shop = (int) $order->id_shop;
        $id = (int) $order->id;
        $preview = Store::readPreview($shop, $employee, $id, $document, $token);
        $connection = Store::get($shop, 'connection') ?? [];
        $link = $connection['link'] ?? [];
        if ($preview['account'] !== Client::account($link) || $preview['receipt'] !== $repeat) {
            throw new PrintError('previewExpired');
        }

        $purpose = "$id-$document";
        $job = Store::documentJob($shop, $id, $document, $preview['account']);
        $previous = null;
        if (!$job && ($repeat !== '' || $preview['job_token'] !== $token)) {
            throw new PrintError('previewExpired');
        }
        if (!$job || ($repeat !== '' && $repeat === $job['receipt'] && $token !== $job['token'])) {
            if (!isset($this->client->printers($link)[$printer])) {
                throw new PrintError('accountPrinter');
            }
            $previous = $job;
            $job = Store::reserve($shop, $purpose, $connection, $printer, $preview['bytes'], $token, $repeat);
        }
        if ($job['token'] !== $preview['job_token']) {
            throw new PrintError('previewExpired');
        }
        if ($job['receipt'] === '' && ($job['printer'] !== $printer
            || !hash_equals($job['bytes'], base64_encode($preview['bytes'])))) {
            throw new PrintError('retryOriginal');
        }

        return $this->submit($link, $job, "$document-$id.pdf", $previous);
    }

    public function automatic(Order $order, int $state): void
    {
        $shop = (int) $order->id_shop;
        if ($state < 1 || (int) Store::get($shop, 'auto_status') !== $state) {
            return;
        }

        $connection = Store::get($shop, 'connection') ?? [];
        if (empty($connection['printer'])) {
            throw new PrintError('firstSave');
        }
        $link = $connection['link'];
        $previous = Store::documentJob($shop, (int) $order->id, 'packing', Client::account($link));
        if ($previous && ($previous['receipt'] === '' || (int) $previous['auto_state'] === $state)) {
            return;
        }

        $token = Store::uuid();
        $job = Store::reserve(
            $shop, "$order->id-packing", $connection, $connection['printer'], Documents::packing($order),
            $token, $previous['receipt'] ?? '', $state
        );
        if ($job['token'] === $token) {
            $this->submit($link, $job, "packing-$order->id.pdf", $previous);
        }
    }

    public function retryAutomatic(Order $order, int $state): string
    {
        $shop = (int) $order->id_shop;
        $link = Store::get($shop, 'connection')['link'] ?? [];
        $job = Store::job($shop, "$order->id-packing");
        if (!$job || $state < 1 || (int) $job['auto_state'] !== $state) {
            throw new PrintError('stale');
        }

        return $this->submit($link, $job, "packing-$order->id.pdf", null);
    }

    public function testJob(int $shop, int $employee, array $link): array
    {
        $purpose = $this->testPurpose($employee, $link);

        return Store::job($shop, $purpose);
    }

    public function test(int $shop, int $employee, string $previous): string
    {
        $connection = Store::get($shop, 'connection') ?? [];
        $link = $connection['link'] ?? [];
        $purpose = $this->testPurpose($employee, $link);
        $job = Store::job($shop, $purpose);
        $original = null;
        if (!$job || ($previous !== '' && $previous === $job['receipt'])) {
            $printer = $connection['printer'] ?? '';
            if ($printer === '' || !isset($this->client->printers($link)[$printer])) {
                throw new PrintError('firstSave');
            }
            $language = Documents::language($shop);
            $title = Languages::labels($language)['testPage'];
            $pdf = PackingSlip::page($title, '<p>PrestaShop · A4</p>', $language);
            $original = $job;
            $job = Store::reserve($shop, $purpose, $connection, $printer, $pdf, Store::uuid(), $previous);
        }

        return $this->submit($link, $job, 'cloudprint-test.pdf', $original);
    }

    private function testPurpose(int $employee, array $link): string
    {
        return "test-$employee-" . hash('sha256', Client::account($link));
    }

    private function submit(array $link, array $job, string $filename, ?array $previous): string
    {
        if ($job['account'] !== Client::account($link)) {
            throw new PrintError('otherAccount');
        }
        if ($job['receipt'] !== '') {
            return $job['receipt'];
        }
        Store::pdf($job['bytes']);
        $confirmed = Store::beginAttempt($job);
        if ($confirmed !== null) {
            return $confirmed;
        }
        try {
            $receipt = $this->client->print($link, $job, $filename);
        } catch (PrintError $error) {
            if ($error->documentRejected && $previous !== null) {
                Store::rejectFirstAttempt($job, $previous);
            }

            throw $error;
        }
        Store::confirm((int) $job['shop'], $job['purpose'], $job['token'], $receipt);

        return $receipt;
    }
}
