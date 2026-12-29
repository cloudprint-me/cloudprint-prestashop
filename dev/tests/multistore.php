<?php
declare(strict_types=1);

use PrestaShopCloudPrint\Client;
use PrestaShopCloudPrint\Languages;
use PrestaShopCloudPrint\Store;

$prefix = _DB_PREFIX_;
$first = (int) demoOrder('CPFULL')->id;
$second = (int) demoOrder('CPNEW')->id;
$originalJob = Store::job(1, "$second-packing");
check($db->execute("INSERT INTO {$prefix}shop (id_shop_group,name,id_category,theme_name,active,deleted)
    SELECT id_shop_group,'CP second',id_category,theme_name,1,0 FROM {$prefix}shop WHERE id_shop=1"), 'Create shop');
$other = (int) $db->Insert_ID();
$db->insert('shop_url', [
    'id_shop' => $other, 'domain' => 'second.invalid', 'domain_ssl' => 'second.invalid',
    'physical_uri' => '/', 'virtual_uri' => '', 'main' => 1, 'active' => 1,
]);
$db->insert('module_shop', ['id_module' => $module->id, 'id_shop' => $other, 'enable_device' => 7]);
$db->update('orders', ['id_shop' => $other], 'id_order=' . $second);
(new Order($second))->clearCache();
Shop::setContext(Shop::CONTEXT_SHOP, 1);
Shop::resetStaticCache();
Shop::cacheShops(true);
Store::set(1, 'connection', Api::connection());
Store::set($other, 'connection', Api::connection(true));
Store::set(1, 'layout', ['language' => 'en']);
Store::set($other, 'layout', ['language' => 'ru']);
$initial = count($api->jobs);
fails('forbidden', fn () => $printing->batch([$first, $second], $labels, []));
check(count($api->jobs) === $initial, 'Invalid batch dispatched partially');
Shop::setContext(Shop::CONTEXT_ALL);
$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = 'SECOND.INVALID:443';
$api->returnOrigin = 'https://second.invalid';
check(isset($settings->connect($other)['flow']), 'Default HTTPS port or domain case blocked the return URL');
$_SERVER['HTTP_HOST'] = 'second.invalid:444';
fails('checkSettings', fn () => $settings->connect($other));
unset($_SERVER['HTTPS']);
$_SERVER['HTTP_HOST'] = getenv('PS_DOMAIN');
$api->returnOrigin = 'http://' . $_SERVER['HTTP_HOST'];
$previousShop = $c->shop;
$previousLanguage = $c->language;
$batch = $printing->batch([$first, $second], $labels);
check(count($batch['batchPrinters']) === 2, 'Expected one printer list per store');
check($batch['batchPrinters'][1]['selected'] === Api::FIRST && $batch['batchPrinters'][$other]['selected'] === Api::OTHER, 'Wrong shop defaults');
check(Shop::getContext() === Shop::CONTEXT_ALL && $c->shop === $previousShop && $c->language === $previousLanguage, 'Leaked shop context');
$tokens = array_column($batch['batch'], 'token');
$send = ['preview' => [$first => $tokens[0], $second => $tokens[1]], 'printer' => [1 => Api::FIRST, $other => Api::OTHER]];
$sent = $printing->batch([$first, $second], $labels, $send);
check(count(array_column($sent['batch'], 'receipt')) === 2 && count($api->jobs) === $initial + 2, 'Mixed-shop dispatch');
check(Store::job(1, "$first-packing")['account'] === Client::account(Api::connection()['link']), 'Wrong first account');
check(Store::job($other, "$second-packing")['account'] === Client::account(Api::connection(true)['link']), 'Wrong second account');
check(Store::job(1, "$second-packing") === $originalJob, 'Job copied to wrong store');
check(str_contains(pdfText(Store::readPreview($other, 1, $second, 'packing', $tokens[1])['bytes']), Languages::labels('ru')['slip']), 'Wrong packing language');
$profile = (int) $db->getValue("SELECT MAX(id_profile)+1 FROM {$prefix}profile");
$db->insert('profile', ['id_profile' => $profile]);
$db->execute("INSERT INTO {$prefix}module_access (id_profile,id_authorization_role)
    SELECT $profile,id_authorization_role FROM {$prefix}authorization_role WHERE slug='ROLE_MOD_MODULE_CLOUDPRINT_READ'");
$db->execute("INSERT INTO {$prefix}access (id_profile,id_authorization_role)
    SELECT $profile,id_authorization_role FROM {$prefix}authorization_role WHERE slug='ROLE_MOD_TAB_ADMINORDERS_READ'");
$admin = $c->employee;
$c->employee = clone $admin;
$c->employee->id_profile = $profile;
check($module->canOrder() && !$module->canOrder('edit'), 'Read-only profile');
check($module->canShop(1) && !$module->canShop($other), 'Employee shop restriction');
fails('forbidden', fn () => $settings->shops());
fails('forbidden', fn () => $printing->order($first, true));
fails('forbidden', fn () => $printing->order($second));
check($module->hookDisplayAdminOrderSide(['id_order' => $second]) === '', 'Foreign order button');
$c->employee = $admin;
Shop::setContext(Shop::CONTEXT_SHOP, 1);

$html = renderAdmin($batch);
check(str_contains($html, 'name="printer[1]"') && str_contains($html, 'name="printer[' . $other . ']"'), 'Missing batch printer');
check(str_contains($html, 'name="preview[' . $second . ']"'), 'Missing batch preview');
$html = renderAdmin($sent);
check(!str_contains($html, 'name="orders[]"') && str_contains($html, $sent['batch'][$first]['receipt']), 'Receipt permits another batch submission');
