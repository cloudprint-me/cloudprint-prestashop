<?php
declare(strict_types=1);

use PrestaShopCloudPrint\Client;
use PrestaShopCloudPrint\Documents;
use PrestaShopCloudPrint\Languages;
use PrestaShopCloudPrint\OrderPrinting;
use PrestaShopCloudPrint\PrintError;
use PrestaShopCloudPrint\PrintJobs;
use PrestaShopCloudPrint\Settings;
use PrestaShopCloudPrint\Store;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminCloudPrintController extends ModuleAdminController
{
    private array $page = [];
    private array $labels;
    private int $employeeId;
    private Client $client;
    private PrintJobs $jobs;
    private OrderPrinting $printing;

    public function initContent()
    {
        parent::initContent();
        header('Cache-Control: no-store');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        $this->employeeId = (int) $this->context->employee->id;
        $this->labels = Languages::labels($this->module->ui());
        $this->client = new Client();
        $this->jobs = new PrintJobs($this->client);
        $this->printing = new OrderPrinting($this->module, $this->client, $this->jobs, $this->employeeId);
        try {
            $this->dispatchAction();
        } catch (Throwable $error) {
            if ($error instanceof PrintError && $error->getMessage() === 'forbidden') {
                throw new AccessDeniedHttpException($this->labels['forbidden']);
            }
            $this->page['error'] ??= PrintError::message($error, $this->labels);
        }

        if ($this->context->cookie->cpps_notice) {
            $this->page['notice'] = (string) $this->context->cookie->cpps_notice;
            unset($this->context->cookie->cpps_notice);
        }
        $this->renderScreen();
    }

    private function dispatchAction(): void
    {
        if (!$this->employeeId || !$this->module->getPermission('view')) {
            throw new PrintError('forbidden');
        }
        $op = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!is_string($_POST['cp_csrf'] ?? null) || !hash_equals($this->module->formToken(), $_POST['cp_csrf'])) {
                throw new PrintError('forbidden');
            }
            $op = $this->value('cp_op');
        }

        if ($op === 'batch' || $op === 'batch_send') {
            $this->page = $this->printing->batch((array) Tools::getValue('orders', []), $this->labels, $op === 'batch_send' ? $_POST : null);
        } elseif ($this->value('order_id') !== '') {
            $order = $this->printing->order((int) $this->value('order_id'), in_array($op, ['send', 'auto_retry'], true));
            $this->orderScreen($order, $op);
        } else {
            $this->settings($op);
        }
    }

    private function orderScreen(Order $order, string $op): void
    {
        $id = (int) $order->id;
        $shop = (int) $order->id_shop;
        $docs = Documents::list($order, $this->labels);
        $doc = $this->value('document') ?: 'packing';
        if (!isset($docs[$doc])) {
            throw new PrintError('missingDocument');
        }
        $query = ['order_id' => $id, 'document' => $doc];
        $this->page['recover'] = $this->module->url($query);
        $connection = Store::get($shop, 'connection') ?? [];
        $link = $connection['link'] ?? [];
        if ($this->value('file') !== '') {
            $preview = Store::readPreview($shop, $this->employeeId, $id, $doc, $this->value('file'));
            if ($preview['account'] !== ($link ? Client::account($link) : '')) {
                throw new PrintError('previewExpired');
            }
            $this->pdf($preview['bytes'], "$doc-$id.pdf");
        }
        if ($op === 'send') {
            $receipt = $this->jobs->sendPreview(
                $order, $this->employeeId, $doc, $this->value('preview'), $this->value('printer'), $this->value('repeat')
            );
            $this->back($query, 'accepted', $receipt);
        }

        $auto = $this->printing->automaticJob($order, $link);
        if ($op === 'auto_retry') {
            if (!$auto || $auto['state'] !== (int) $this->value('state')) {
                throw new PrintError('stale');
            }
            $this->back($query, 'accepted', $this->jobs->retryAutomatic($order, $auto['state']));
        }

        $this->page += [
            'order' => $id, 'docs' => $docs, 'document' => $doc, 'query' => $query,
            'autoJob' => $auto, 'connected' => (bool) $link, 'printers' => [],
            'settingsUrl' => $this->module->getPermission('configure')
                ? $this->module->url(['shop_id' => $shop, 'resume' => $id, 'document' => $doc]) : '',
            'orderUrl' => $this->context->link->getAdminLink('AdminOrders', true, ['route' => 'admin_orders_view', 'orderId' => $id]),
            'edit' => $this->module->canOrder('edit'),
        ];
        $this->page += $this->printing->preview($order, $doc, $connection);
        if ($link && $this->page['edit']) {
            $this->page['printers'] = $this->client->printers($link);
        }
    }

    private function settings(string $op): void
    {
        $settings = new Settings(
            $this->module,
            $this->client,
            $this->employeeId,
            (int) $this->context->language->id,
            (int) $this->context->cookie->session_id
        );
        $shops = $settings->shops();
        $shop = (int) Tools::getValue('shop_id', array_key_first($shops));
        if (!isset($shops[$shop])) {
            throw new PrintError('forbidden');
        }
        $resume = (int) $this->value('resume');
        $query = ['shop_id' => $shop, 'resume' => $resume, 'document' => $this->value('document')];
        $this->page = ['shop' => $shop, 'shops' => $shops, 'query' => $query];
        if ($resume && (int) $this->printing->order($resume)->id_shop === $shop) {
            $this->page['return'] = $this->module->url(['order_id' => $resume, 'document' => $query['document']]);
        }

        try {
            if (in_array($op, ['connect', 'disconnect', 'printer', 'auto', 'test'], true)) {
                $version = Settings::connectionVersion($shop, Store::get($shop, 'connection') ?? []);
                if ($this->value('connection_version') !== $version) {
                    throw new PrintError('stale');
                }
            }
            if ($op === 'connect') {
                $this->page += $settings->connect($shop);

                return;
            }
            if ($op !== '') {
                $this->saveSettings($settings, $shop, $op, $query);
            }
            $notice = $settings->claim($shop);
            if ($notice !== null) {
                $this->page[$notice === 'failed' ? 'error' : 'notice'] = $this->labels[$notice];
            }
        } catch (PrintError $error) {
            if ($error->getMessage() === 'forbidden') {
                throw $error;
            }
            $this->page['error'] ??= PrintError::message($error, $this->labels);
        }

        $this->page += $settings->page($shop);
        $link = Store::get($shop, 'connection')['link'] ?? [];
        if ($link) {
            $test = $this->jobs->testJob($shop, $this->employeeId, $link);
            $this->page['testKey'] = $test['receipt'] ?? '';
            $this->page['testPending'] = $test && !$test['receipt'];
            $this->page['printers'] = $this->client->printers($link);
        }
    }

    private function saveSettings(Settings $settings, int $shop, string $op, array $query): never
    {
        switch ($op) {
            case 'disconnect':
                $settings->disconnect($shop);
                $this->back($query, 'disconnected');
            case 'printer':
                $settings->printer($shop, $this->value('printer'));
                $this->back($query, 'saved');
            case 'ui':
                $settings->ui($this->value('ui'));
                $this->back($query);
            case 'auto':
                $settings->automatic($shop, (int) $this->value('state'));
                $this->back($query);
            case 'test':
                $receipt = $this->jobs->test($shop, $this->employeeId, $this->value('request_id'));
                $this->back($query, 'testAccepted', $receipt);
            case 'layout':
                $layout = $settings->layout(
                    $shop, $this->value('language'), (array) Tools::getValue('fields', []), (array) Tools::getValue('features', [])
                );
                if ($this->value('preview_layout') === '1') {
                    $example = $this->printing->order((int) $this->value('example'));
                    if ((int) $example->id_shop !== $shop) {
                        throw new PrintError('forbidden');
                    }
                    $this->pdf(Documents::packing($example, $layout), 'packing-preview.pdf');
                }
                Store::set($shop, 'layout', $layout);
                if (isset($this->page['return'])) {
                    $query = ['order_id' => $query['resume'], 'document' => $query['document']];
                }
                $this->back($query, 'layoutSaved');
            default:
                throw new PrintError('forbidden');
        }
    }

    private function value(string $key): string
    {
        $value = Tools::getValue($key, '');

        return is_string($value) ? $value : '';
    }

    private function back(array $query, string $notice = '', string $suffix = ''): never
    {
        if ($notice !== '') {
            $this->context->cookie->cpps_notice = trim($this->labels[$notice] . ' ' . $suffix);
        }
        Tools::redirectAdmin($this->module->url($query));
        exit;
    }

    private function pdf(string $bytes, string $filename): never
    {
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $filename . '"');
        echo $bytes;
        exit;
    }

    private function renderScreen(): void
    {
        $ui = $this->module->ui();
        $l = $this->labels;
        $p = $this->page;
        $e = [Documents::class, 'text'];
        $url = fn (array $query = []) => $this->module->url($query);
        $assets = $this->module->getPathUri() . 'views/assets/';
        $csrf = $this->module->formToken();
        ob_start();
        require _PS_MODULE_DIR_ . 'cloudprint/views/templates/admin/screen.php';
        $this->content .= ob_get_clean();
        $this->context->smarty->assign('content', $this->content);
    }
}
