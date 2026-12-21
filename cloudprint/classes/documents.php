<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

use Configuration;
use Context;
use Currency;
use Db;
use Hook;
use Language;
use Module;
use Order;
use OrderInvoice;
use OrderReturn;
use OrderSlip;
use PDF;
use PrestaShopBundle\Entity\Repository\ShipmentRepository;
use Shop;
use Tools;

final class Documents
{
    public const OPTIONS = ['productPhoto', 'location', 'productFields', 'customerNote'];

    public static function text(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function language(int $shop, ?array $layout = null): string
    {
        $layout ??= Store::get($shop, 'layout') ?? [];
        $shopLang = Language::getIsoById(Configuration::get('PS_LANG_DEFAULT', null, null, $shop));

        return Languages::supported($layout['language'] ?? '')
            ?? Languages::supported($shopLang) ?? 'en';
    }

    public static function list(Order $order, array $labels): array
    {
        $documents = ['packing' => $labels['slip']];
        $deliveries = 0;
        foreach ($order->getInvoicesCollection() as $invoice) {
            if ($invoice->number) {
                $number = $invoice->getInvoiceNumberFormatted($order->id_lang, $order->id_shop);
                $documents['invoice-' . $invoice->id] = $labels['invoice'] . ' · ' . $number . ' · ' . substr($invoice->date_add, 0, 10);
            }
            if ($invoice->delivery_number) {
                ++$deliveries;
                $documents['delivery-' . $invoice->id] = $labels['delivery'] . ' #' . $invoice->delivery_number
                    . ' · ' . substr((string) $invoice->delivery_date, 0, 10);
            }
        }
        if ($deliveries > 1) {
            $documents['deliveries-' . $order->id] = $labels['delivery'] . ' · '
                . str_replace('{number}', $order->reference, $labels['orderNumber']);
        }
        $db = Db::getInstance();
        $orderId = (int) $order->id;
        $shipments = $db->executeS(
            'SELECT id_shipment, COALESCE(shipped_at,packed_at,date_add) AS date FROM ' . _DB_PREFIX_ . "shipment
             WHERE id_order=$orderId AND deleted=0 AND cancelled_at IS NULL
             AND (packed_at IS NOT NULL OR shipped_at IS NOT NULL) ORDER BY id_shipment"
        );
        foreach ($shipments as $row) {
            $id = $row['id_shipment'];
            $documents['shipment-' . $id] = $labels['shipment'] . ' #' . $id . ' · ' . substr($row['date'], 0, 10);
        }
        $returns = $db->executeS(
            'SELECT id_order_return, date_add FROM ' . _DB_PREFIX_ . "order_return WHERE id_order=$orderId"
            . ' AND id_customer=' . (int) $order->id_customer . ' AND state >= 2 AND state <> 4 ORDER BY id_order_return'
        );
        foreach ($returns as $row) {
            $id = $row['id_order_return'];
            $documents['return-' . $id] = $labels['return'] . ' #' . $id . ' · ' . substr($row['date_add'], 0, 10);
        }
        foreach ($order->getOrderSlipsCollection() as $slip) {
            $documents['credit-' . $slip->id] = $labels['credit'] . ' #' . $slip->id . ' · ' . substr($slip->date_add, 0, 10);
        }

        return $documents;
    }

    public static function packing(Order $order, ?array $layout = null): string
    {
        $shop = (int) $order->id_shop;
        $layout ??= Store::get($shop, 'layout') ?? [];

        return self::inShop($order, static fn () => (new PackingSlip($order, self::language($shop, $layout), $layout))->render());
    }

    public static function render(Order $order, string $key, Module $module, ?array $layout = null): string
    {
        if ($key === 'packing') {
            return self::packing($order, $layout);
        }
        if (!isset(self::list($order, Languages::labels('en'))[$key])) {
            throw new PrintError('missingDocument');
        }

        return self::inShop($order, static function () use ($order, $key, $module): string {
            [$kind, $id] = explode('-', $key);
            [$object, $template] = self::native($order, $kind, (int) $id, $module);
            $bytes = (new PDF($object, $template, Context::getContext()->smarty))->render(false);
            if (!is_string($bytes) || !str_starts_with($bytes, '%PDF-')) {
                throw new PrintError('missingDocument');
            }

            return $bytes;
        }, true);
    }

    private static function inShop(Order $order, callable $render, bool $orderLanguage = false): string
    {
        $context = Context::getContext();
        $previousShop = $context->shop;
        $language = $context->language;
        $locale = $context->currentLocale;
        $currency = $context->currency;
        $mode = Shop::getContext();
        $previousId = $mode === Shop::CONTEXT_SHOP ? Shop::getContextShopID() : Shop::getContextShopGroupID();
        try {
            Shop::setContext(Shop::CONTEXT_SHOP, (int) $order->id_shop);
            $context->shop = new Shop((int) $order->id_shop);
            if ($orderLanguage) {
                $context->language = new Language((int) $order->id_lang);
                $context->currency = Currency::getCurrencyInstance((int) $order->id_currency);
                // displayPrice uses the controller's cached locale before consulting the language.
                $context->currentLocale = null;
                $context->currentLocale = Tools::getContextLocale($context);
                $context->getTranslator();
            }

            return $render();
        } finally {
            Shop::setContext($mode, $previousId);
            $context->shop = $previousShop;
            $context->language = $language;
            $context->currentLocale = $locale;
            $context->currency = $currency;
            if ($orderLanguage) {
                $context->getTranslator();
            }
        }
    }

    private static function native(Order $order, string $kind, int $id, Module $module): array
    {
        if ($kind === 'deliveries') {
            return [$order->getDeliverySlipsCollection(), PDF::TEMPLATE_DELIVERY_SLIP];
        }
        if ($kind === 'shipment') {
            $repository = $module->get(ShipmentRepository::class);
            $shipment = $repository->findByOrderAndShipmentId((int) $order->id, $id);
            if (!$shipment || $shipment->getCancelledAt() || (!$shipment->getPackedAt() && !$shipment->getShippedAt())) {
                throw new PrintError('missingDocument');
            }

            return [[[
                'shipment' => $shipment,
                'order' => $order,
                'order_invoice_collection' => $order->getInvoicesCollection(),
            ]], PDF::TEMPLATE_SHIPMENT_DELIVERY_SLIP];
        }

        [$object, $type] = match ($kind) {
            'invoice' => [new OrderInvoice($id), PDF::TEMPLATE_INVOICE],
            'delivery' => [new OrderInvoice($id), PDF::TEMPLATE_DELIVERY_SLIP],
            'return' => [new OrderReturn($id), PDF::TEMPLATE_ORDER_RETURN],
            'credit' => [new OrderSlip($id), PDF::TEMPLATE_ORDER_SLIP],
        };
        if (!$object->id || (int) $object->id_order !== (int) $order->id) {
            throw new PrintError('missingDocument');
        }
        if ($object instanceof OrderInvoice && !$object->shop_address) {
            // Pre-fill the address in memory so the core does not repair other invoices during preview.
            $object->shop_address = OrderInvoice::getCurrentFormattedShopAddress((int) $order->id_shop);
        }
        if ($kind === 'invoice') {
            Hook::exec('actionPDFInvoiceRender', ['order_invoice_list' => [$object]]);
        }

        return [$object, $type];
    }
}
