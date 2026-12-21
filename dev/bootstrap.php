<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('CPPS_MODE') !== 'demo' || getenv('PS_DOMAIN') !== '127.0.0.1:8197') {
    exit(1);
}

require getcwd() . '/config/config.inc.php';
if (!in_array(_DB_NAME_, ['prestashop', 'prestashop_ci'], true) || _DB_SERVER_ !== 'db') {
    throw new RuntimeException('Run only in the isolated demo shop.');
}

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function demoOrder(string $reference): Order
{
    $id = Db::getInstance()->getValue(
        'SELECT id_order FROM ' . _DB_PREFIX_ . "orders WHERE reference='" . pSQL($reference) . "' AND id_shop=1"
    );
    check((bool) $id, 'Run dev/fixtures.php first');

    return new Order((int) $id);
}

$kernel = new AdminKernel('prod', false);
$kernel->boot();
$c = Context::getContext();
$c->shop = new Shop(1);
$c->language = new Language(1);
$c->employee = new Employee(1);
$c->currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));
Shop::setContext(Shop::CONTEXT_SHOP, 1);
$module = Module::getInstanceByName('cloudprint');
check($module instanceof Cloudprint && $module->isEnabledForShop(1), 'Install cloudprint.zip first');
$db = Db::getInstance();
check($module->version === $db->getValue('SELECT version FROM ' . _DB_PREFIX_ . "module WHERE name='cloudprint'"), 'Install the matching module archive');
