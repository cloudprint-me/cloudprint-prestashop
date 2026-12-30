<?php
/**
 * Copyright (c) 2026 CAR SOLUTIONS NETWORK SPÓŁKA Z OGRANICZONĄ ODPOWIEDZIALNOŚCIĄ
 * Licensed under the Academic Free License version 3.0
 * SPDX-License-Identifier: AFL-3.0
 */
declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

use PrestaShopCloudPrint\Client;
use PrestaShopCloudPrint\Documents;
use PrestaShopCloudPrint\Languages;
use PrestaShopCloudPrint\PrintError;
use PrestaShopCloudPrint\PrintJobs;
use PrestaShopCloudPrint\Store;
use PrestaShop\PrestaShop\Core\Grid\Action\Bulk\Type\ButtonBulkAction;

require_once __DIR__ . '/classes/Transport.php';
require_once __DIR__ . '/classes/CurlTransport.php';
require_once __DIR__ . '/classes/Endpoints.php';
require_once __DIR__ . '/classes/Client.php';
require_once __DIR__ . '/classes/PrintError.php';
require_once __DIR__ . '/classes/PackingSlip.php';
require_once __DIR__ . '/classes/PrintJobs.php';
require_once __DIR__ . '/classes/OrderPrinting.php';
require_once __DIR__ . '/classes/Settings.php';
require_once __DIR__ . '/classes/store.php';
require_once __DIR__ . '/classes/documents.php';
require_once __DIR__ . '/classes/Languages.php';

class Cloudprint extends Module
{
    public function __construct()
    {
        $this->name = 'cloudprint';
        $this->version = '1.0.0';
        $this->author = 'CloudPrint';
        $this->author_uri = 'https://cloudprint.me/';
        $this->tab = 'shipping_logistics';
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '9.2.0', 'max' => '9.2.99'];
        $this->tabs = [['class_name' => 'AdminCloudPrint', 'name' => 'CloudPrint', 'visible' => false]];
        parent::__construct();
        $this->displayName = $this->trans('CloudPrint - Print invoices and packing slips', [], 'Modules.Cloudprint.Admin');
        $this->description = $this->trans(
            'Preview order PDFs and print invoices or delivery slips. Print packing slips in batches or automatically when orders reach a status you choose. Printing requires a connector.',
            [],
            'Modules.Cloudprint.Admin'
        );
    }

    public function install()
    {
        if (!parent::install()) {
            return false;
        }
        if (Store::install() && $this->registerHook([
            'displayAdminOrderSide', 'actionOrderGridDefinitionModifier', 'displayBackOfficeHeader', 'actionOrderStatusPostUpdate',
        ])) {
            return true;
        }

        parent::uninstall();

        return false;
    }

    public function uninstall(): bool
    {
        return parent::uninstall() && Store::uninstall();
    }

    public function url(array $query = []): string
    {
        return $this->context->link->getAdminLink('AdminCloudPrint', true, [], $query);
    }

    public function getContent()
    {
        Tools::redirectAdmin($this->url());
    }

    public function ui(): string
    {
        $employee = $this->context->employee;
        $choice = $employee && $employee->id ? Store::get(0, 'ui_' . (int) $employee->id) : null;

        return Languages::supported($choice)
            ?? Languages::supported($employee && $employee->id_lang ? Language::getIsoById($employee->id_lang) : '')
            ?? Languages::browser($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '') ?? 'en';
    }

    public function formToken(): string
    {
        $key = 'cpps_form_' . (int) $this->context->employee->id;
        $cookie = $this->context->cookie;
        if (!$cookie->$key) {
            $cookie->$key = bin2hex(random_bytes(32));
            $cookie->write();
        }

        return $cookie->$key;
    }

    public function canOrder(string $permission = 'view'): bool
    {
        $employee = $this->context->employee;
        if (!$employee || !$employee->id || !$this->getPermission('view', $employee)) {
            return false;
        }
        if ($employee->isSuperAdmin()) {
            return true;
        }
        $rights = Profile::getProfileAccess($employee->id_profile, Tab::getIdFromClassName('AdminOrders'));

        return !empty($rights['view']) && !empty($rights[$permission]);
    }

    public function canShop(int $shop): bool
    {
        $employee = $this->context->employee;

        return $shop > 0 && $employee && $employee->id
            && ($employee->isSuperAdmin() || in_array($shop, $employee->getAssociatedShops(), true))
            && in_array($shop, array_map('intval', Shop::getContextListShopID()), true)
            && $this->isEnabledForShop($shop);
    }

    public function isEnabledForShop(int $shop): bool
    {
        return (bool) Db::getInstance()->getValue(
            'SELECT id_module FROM ' . _DB_PREFIX_ . 'module_shop WHERE id_module=' . (int) $this->id . ' AND id_shop=' . $shop
        );
    }

    public function hookDisplayAdminOrderSide($params): string
    {
        if (!$this->canOrder()) {
            return '';
        }
        $order = new Order((int) $params['id_order']);
        if (!$order->id || !$this->canShop((int) $order->id_shop)) {
            return '';
        }
        $labels = Languages::labels($this->ui());
        $url = Documents::text($this->url(['order_id' => $order->id]));

        return '<div class="card cp-order-card"><div class="card-header"><img alt="" src="'
            . Documents::text($this->_path) . 'views/assets/logo.svg"> CloudPrint</div><div class="card-body">'
            . '<a class="btn btn-primary" href="' . $url . '">' . Documents::text($labels['orderPrinting']) . '</a></div></div>';
    }

    public function hookDisplayBackOfficeHeader(): void
    {
        if (!in_array(Tools::getValue('controller'), ['AdminOrders', 'AdminCloudPrint'], true)) {
            return;
        }
        $this->context->controller->addCSS($this->_path . 'views/assets/admin.css');
        $this->context->controller->addJS($this->_path . 'views/assets/orders.js');
    }

    public function hookActionOrderGridDefinitionModifier($params): void
    {
        if (!$this->canOrder('edit')) {
            return;
        }
        $labels = Languages::labels($this->ui());
        $params['definition']->getBulkActions()->add((new ButtonBulkAction('cloudprint'))
            ->setName('CloudPrint · ' . $labels['batch'])
            ->setIcon('print')
            ->setOptions([
                'class' => 'cp-bulk',
                'attributes' => ['data-url' => $this->url(), 'data-csrf' => $this->formToken()],
            ]));
    }

    public function hookActionOrderStatusPostUpdate($params): void
    {
        $id = (int) ($params['id_order'] ?? 0);
        $state = (int) ($params['newOrderStatus']->id ?? 0);
        if (!$id || !$state || $state === (int) ($params['oldOrderStatus']->id ?? 0)) {
            return;
        }
        try {
            $order = new Order($id);
            $shop = (int) $order->id_shop;
            if (!$order->id || !$this->isEnabledForShop($shop) || $state !== (int) Store::get($shop, 'auto_status')) {
                return;
            }
            // PrestaShop 9.2 calls this hook before adding the current history row.
            if (Db::getInstance()->getValue(
                'SELECT id_order_history FROM ' . _DB_PREFIX_ . "order_history WHERE id_order=$id AND id_order_state=$state",
                false
            )) {
                return;
            }
            (new PrintJobs(new Client()))->automatic($order, $state);
        } catch (Throwable $error) {
            PrintError::log($error, $id);
        }
    }
}
