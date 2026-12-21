<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

use Cloudprint;
use Order;
use Shop;
use Throwable;

final class OrderPrinting
{
    public function __construct(
        private readonly Cloudprint $module,
        private readonly Client $client,
        private readonly PrintJobs $jobs,
        private readonly int $employee
    ) {
    }

    public function order(int $id, bool $write = false): Order
    {
        if (!$this->module->canOrder($write ? 'edit' : 'view')) {
            throw new PrintError('forbidden');
        }
        $order = new Order($id);
        if (!$order->id || !$this->module->canShop((int) $order->id_shop)) {
            throw new PrintError('forbidden');
        }

        return $order;
    }

    public function preview(Order $order, string $document, array $connection): array
    {
        $id = (int) $order->id;
        $shop = (int) $order->id_shop;
        $account = empty($connection['link']) ? '' : Client::account($connection['link']);
        $job = Store::documentJob($shop, $id, $document, $account);
        $pending = $job && $job['receipt'] === '';
        $bytes = $pending ? Store::pdf($job['bytes']) : Documents::render($order, $document, $this->module);
        $receipt = $job['receipt'] ?? '';
        $token = Store::preview(
            $shop, $this->employee, $id, $document, $bytes, $account, $receipt, $pending ? $job['token'] : null
        );
        $query = ['order_id' => $id, 'document' => $document];

        return [
            'token' => $token,
            'file' => $this->module->url($query + ['file' => $token]),
            'receipt' => $receipt,
            'pending' => $pending,
            'automatic' => !empty($job['auto_state']),
            'printer' => $pending ? $job['printer'] : ($connection['printer'] ?? ''),
        ];
    }

    public function automaticJob(Order $order, array $link): array
    {
        $job = Store::job((int) $order->id_shop, "$order->id-packing");
        if (!$link || empty($job['auto_state']) || $job['account'] !== Client::account($link)) {
            return [];
        }

        return ['receipt' => $job['receipt'], 'state' => (int) $job['auto_state']];
    }

    public function batch(array $selected, array $labels, ?array $send = null): array
    {
        if (!$selected) {
            throw new PrintError('forbidden');
        }
        $rows = $printers = [];
        foreach ($this->selectedOrders($selected) as $id => $order) {
            $shop = (int) $order->id_shop;
            try {
                if ($send !== null) {
                    $rows[$id] = ['receipt' => $this->sendBatchItem($order, $send)];
                    continue;
                }
                $connection = Store::get($shop, 'connection') ?? [];
                $row = $this->batchPreview($order, $connection);
                if (isset($row['token']) && !$row['pending']) {
                    $printers[$shop] ??= $this->batchPrinters($shop, $connection);
                }
                $rows[$id] = $row;
            } catch (Throwable $error) {
                $rows[$id] = ['error' => PrintError::message($error, $labels)];
            }
        }

        return ['batch' => $rows, 'batchPrinters' => $printers];
    }

    private function selectedOrders(array $selected): array
    {
        // Check the entire selection before rendering or dispatching even the first item.
        $orders = [];
        foreach ($selected as $value) {
            if (!is_scalar($value) || !ctype_digit((string) $value)) {
                throw new PrintError('forbidden');
            }
            $id = (int) $value;
            $orders[$id] ??= $this->order($id, true);
        }

        return $orders;
    }

    private function batchPreview(Order $order, array $connection): array
    {
        if (empty($connection['link'])) {
            throw new PrintError('connectPrinter');
        }
        $previous = Store::documentJob((int) $order->id_shop, (int) $order->id, 'packing', Client::account($connection['link']));
        if (empty($previous['receipt'])) {
            return $this->preview($order, 'packing', $connection);
        }

        return ['receipt' => $previous['receipt']];
    }

    private function batchPrinters(int $shop, array $connection): array
    {
        $list = $this->client->printers($connection['link']);
        if (!$list) {
            throw new PrintError('noPrinters');
        }

        return ['name' => (new Shop($shop))->name, 'selected' => $connection['printer'] ?? '', 'list' => $list];
    }

    private function sendBatchItem(Order $order, array $send): string
    {
        $shop = (int) $order->id_shop;
        $link = Store::get($shop, 'connection')['link'] ?? [];
        $job = Store::documentJob($shop, (int) $order->id, 'packing', Client::account($link));
        $printer = $job['printer'] ?? $send['printer'][$shop] ?? '';
        $token = $send['preview'][$order->id] ?? '';
        if (!is_string($token) || !is_string($printer)) {
            throw new PrintError('previewExpired');
        }

        return $this->jobs->sendPreview($order, $this->employee, 'packing', $token, $printer);
    }
}
