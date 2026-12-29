<?php
declare(strict_types=1);

namespace PrestaShopCloudPrint;

use Cloudprint;
use Configuration;
use Db;
use Language;
use OrderState;
use Shop;
use Tools;
use Validate;

final class Settings
{
    private readonly string $flowKey;
    private readonly string $uiKey;

    public function __construct(
        private readonly Cloudprint $module,
        private readonly Client $client,
        private readonly int $employee,
        private readonly int $language,
        private readonly int $sessionId = 0
    ) {
        $this->flowKey = 'flow_' . $employee;
        $this->uiKey = 'ui_' . $employee;
    }

    public function shops(): array
    {
        if (!$this->module->getPermission('configure')) {
            throw new PrintError('forbidden');
        }
        $shops = [];
        foreach (Shop::getShops(true) as $shop) {
            $id = (int) $shop['id_shop'];
            if ($this->module->canShop($id)) {
                $shops[$id] = $shop['name'];
            }
        }

        return $shops;
    }

    public function connect(int $shop): array
    {
        $connection = Store::get($shop, 'connection');
        $start = $this->client->connect($this->returnUrl($shop), $shop);
        $flow = $start['flow'];
        Store::set($shop, $this->flowKey, $flow + [
            'session' => $this->sessionId, 'expires' => time() + 600, 'previous' => $connection['link']['id'] ?? '',
        ]);

        return ['flow' => $flow['id'], 'authorize' => $start['authorize']];
    }

    private function returnUrl(int $shop): string
    {
        // Direct connections use the admin origin, even when the storefront is on another domain.
        $secure = Tools::usingSecureMode();
        $host = self::browserHost(Tools::getHttpHost(), $secure);
        if (Endpoints::direct()) {
            return ($secure ? 'https://' : 'http://') . $host;
        }
        foreach (array_unique([$shop, ...Shop::getShops(true, null, true)]) as $candidate) {
            $store = new Shop((int) $candidate);
            $domain = $secure ? $store->domain_ssl : $store->domain;
            if ($domain && self::browserHost($domain, $secure) === $host && $this->module->isEnabledForShop((int) $candidate)) {
                return $store->getBaseURL() . 'index.php?fc=module&module=cloudprint&controller=finish';
            }
        }

        throw new PrintError('checkSettings');
    }

    private static function browserHost(string $host, bool $secure): string
    {
        $host = strtolower($host);
        $default = $secure ? ':443' : ':80';

        return str_ends_with($host, $default) ? substr($host, 0, -strlen($default)) : $host;
    }

    public function claim(int $shop): ?string
    {
        $pending = Store::get($shop, $this->flowKey);
        if (!$pending || ($pending['session'] ?? null) !== $this->sessionId || $pending['expires'] < time()) {
            return null;
        }
        $connection = Store::get($shop, 'connection') ?? [];
        if (($connection['link']['id'] ?? '') !== $pending['previous']) {
            Store::consumeFlow($shop, $this->flowKey, $pending);
            throw new PrintError('stale');
        }
        $claim = $this->client->claim($pending);
        if (in_array($claim['status'], ['cancelled', 'failed'], true)) {
            Store::consumeFlow($shop, $this->flowKey, $pending);

            return $claim['status'] === 'failed' ? 'failed' : 'cancelled';
        }
        if ($claim['status'] !== 'connected') {
            return null;
        }

        $new = ['link' => $claim];
        $old = $connection['link'] ?? [];
        $same = $old && ($old['route'] ?? null) === $claim['route'] && $old['account'] === $claim['account']
            && $old['demo'] === $claim['demo'];
        if ($same) {
            $new['printer'] = $connection['printer'] ?? '';
        }
        Store::consumeFlow($shop, $this->flowKey, $pending);
        Store::replaceConnection($shop, $connection, $new);
        if (!$same) {
            Store::set($shop, 'auto_status', 0);
        }
        if ($old) {
            $this->client->disconnect($old);
        }

        return 'connected';
    }

    public function disconnect(int $shop): void
    {
        $connection = Store::get($shop, 'connection') ?? [];
        if (!empty($connection['link'])) {
            $this->client->disconnect($connection['link']);
        }
        Store::replaceConnection($shop, $connection, null);
        Store::set($shop, $this->flowKey, null);
        Store::set($shop, 'auto_status', 0);
    }

    public function printer(int $shop, string $printer): void
    {
        $connection = Store::get($shop, 'connection') ?? [];
        $link = $connection['link'] ?? [];
        if (!isset($this->client->printers($link)[$printer])) {
            throw new PrintError('accountPrinter');
        }
        Store::replaceConnection($shop, $connection, ['link' => $link, 'printer' => $printer]);
    }

    public function ui(string $choice): void
    {
        Store::set(0, $this->uiKey, Languages::supported($choice));
    }

    public function automatic(int $shop, int $state): void
    {
        if ($state && (empty(Store::get($shop, 'connection')['printer']) || !Validate::isLoadedObject(new OrderState($state)))) {
            throw new PrintError('firstSave');
        }
        Store::set($shop, 'auto_status', $state);
    }

    public function layout(int $shop, string $language, array $fields, array $features): array
    {
        if ($language !== '' && !isset(Languages::NAMES[$language])) {
            throw new PrintError('forbidden');
        }
        $selected = array_map('intval', array_filter($features, 'is_scalar'));

        return [
            'language' => $language,
            'fields' => array_values(array_intersect(Documents::OPTIONS, array_filter($fields, 'is_string'))),
            'features' => array_values(array_intersect(array_keys($this->features($shop)), $selected)),
        ];
    }

    private function features(int $shop): array
    {
        $prefix = _DB_PREFIX_;
        $rows = Db::getInstance()->executeS(
            "SELECT f.id_feature, l.name FROM {$prefix}feature_shop f
             JOIN {$prefix}feature_lang l ON l.id_feature=f.id_feature
             WHERE f.id_shop=$shop AND l.id_lang=$this->language ORDER BY l.name"
        );

        return array_column($rows, 'name', 'id_feature');
    }

    public static function connectionVersion(int $shop, array $connection): string
    {
        return hash('sha256', $shop . '/' . ($connection['link']['id'] ?? '') . '/' . ($connection['printer'] ?? ''));
    }

    public function page(int $shop): array
    {
        $connection = Store::get($shop, 'connection') ?? [];
        $link = $connection['link'] ?? [];
        $recent = $this->module->canOrder() ? Db::getInstance()->executeS(
            'SELECT id_order, reference FROM ' . _DB_PREFIX_ . "orders WHERE id_shop=$shop ORDER BY id_order DESC LIMIT 20"
        ) : [];

        return [
            'connectionVersion' => self::connectionVersion($shop, $connection),
            'linkName' => ($link['name'] ?? '') ?: ($link['account'] ?? ''),
            'connected' => (bool) $link,
            'printer' => $connection['printer'] ?? '',
            'layout' => Store::get($shop, 'layout') ?? [],
            'features' => $this->features($shop),
            'preference' => Store::get(0, $this->uiKey),
            'storeLanguage' => Language::getIsoById(Configuration::get('PS_LANG_DEFAULT', null, null, $shop)),
            'states' => OrderState::getOrderStates($this->language),
            'state' => Store::get($shop, 'auto_status'),
            'recent' => $recent,
            'printers' => [],
        ];
    }
}
