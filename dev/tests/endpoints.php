<?php
declare(strict_types=1);

use PrestaShopCloudPrint\Client;
use PrestaShopCloudPrint\Endpoints;
use PrestaShopCloudPrint\OrderPrinting;
use PrestaShopCloudPrint\PrintJobs;
use PrestaShopCloudPrint\Settings;
use PrestaShopCloudPrint\Store;

$api = new Api();
$client = new Client($api);
$return = $api->returnOrigin . '/index.php?fc=module&module=cloudprint&controller=finish';
putenv('CPPS_API_URL=https://ignored.invalid');
putenv('CPPS_ACCOUNT_URL=https://ignored.invalid');
foreach ([false, true] as $direct) {
    Api::configureDemo();
    if ($direct) {
        putenv('CPPS_PUBLIC_URL');
        putenv('CPPS_CONNECTOR_API');
    }
    foreach (['CPPS_DEMO_API_URL', 'CPPS_DEMO_ACCOUNT_URL', 'CPPS_DEMO_ORIGINS'] as $name) {
        $value = getenv($name);
        foreach ([$name, "$name=", "$name=http://outside.test", "$name=https://live.test"] as $change) {
            putenv($change);
            fails('checkSettings', fn () => $client->connect($return, 2));
        }
        putenv("$name=$value");
    }
}
foreach (['http://external.example.org', 'http://192.0.2.1', 'https://api.test', 'http://user@api.test', 'http://api.test/path'] as $bad) {
    putenv('CPPS_DEMO_ORIGINS=' . $bad . ',' . Api::ACCOUNT);
    putenv('CPPS_DEMO_API_URL=' . $bad);
    fails('checkSettings', fn () => $client->connect($return, 2));
}
putenv('CPPS_MODE');
fails('checkSettings', fn () => $client->connect($return, 2));
Api::configureDemo();
putenv('CPPS_PUBLIC_URL');
fails('missingService', fn () => $client->connect($return, 2));
putenv('CPPS_PUBLIC_URL=' . Api::PUBLIC_URL);
putenv('CPPS_CONNECTOR_API=http://outside.test');
fails('missingService', fn () => $client->connect($return, 2));
check(!$api->urls, 'Incomplete demo configuration sent credentials');

Api::configureDemo();
$start = $client->connect($return);
check($start['authorize'] === Api::PUBLIC_URL . '/authorize', 'Demo authorization origin');
check($api->urls === [Api::INTERNAL_URL . '/flows'], 'Demo used an external service');
$flow = $start['flow'];
putenv('CPPS_CONNECTOR_API');
putenv('CPPS_PUBLIC_URL');
fails('reconnect', fn () => $client->claim($flow));
$direct = $client->connect($return, 2);
check($direct['authorize'] === Api::ACCOUNT . '/account-api/v1/stores/authorize', 'Direct demo authorization');
check(end($api->urls) === Api::API . '/developer-api/v1/stores/flows', 'Direct demo flow');
$demoLink = $client->claim($direct['flow']);
check(count($client->printers($demoLink)) === 2, 'Direct demo printers');
$before = count($api->urls);
putenv('CPPS_DEMO_ACCOUNT_URL');
fails('checkSettings', fn () => $client->printers($demoLink));
fails('checkSettings', fn () => $client->disconnect($demoLink));
check(count($api->urls) === $before, 'Incomplete demo reused credentials');

putenv('CPPS_MODE');
putenv('CPPS_DEMO_API_URL');
putenv('CPPS_DEMO_ORIGINS');
putenv('CPPS_PUBLIC_URL=https://connector.example.test');
putenv('CPPS_CONNECTOR_API');
putenv('CPPS_API_URL');
putenv('CPPS_ACCOUNT_URL');
fails('mismatchedMode', fn () => $client->claim($flow));
$api->apiOrigin = 'https://public-api.cloudprint.me';
$api->accountOrigin = 'https://my.cloudprint.me';
$api->claim['demo'] = false;
putenv('CPPS_PUBLIC_URL');
$builtin = $client->connect($return, 2);
check($builtin['authorize'] === 'https://my.cloudprint.me/account-api/v1/stores/authorize', 'Account endpoint');
check(end($api->urls) === 'https://public-api.cloudprint.me/developer-api/v1/stores/flows', 'Store endpoint');
putenv('CPPS_PUBLIC_URL=https://connector.example.test');
$flow = $client->connect($return)['flow'];
check(end($api->urls) === 'https://connector.example.test/flows', 'Unexpected connector URL');
$api->claim['api'] = 'https://ignored.invalid';
$link = $client->claim($flow);
$identity = Client::account($link);
check(!isset($link['api']) && count($client->printers($link)) === 2, 'Unexpected route in claim');

$tokenUrl = 'https://connector.example.test/flows/' . $link['id'] . '/token';
$job = ['printer' => Api::FIRST, 'token' => Store::uuid(), 'bytes' => base64_encode('%PDF-test')];
foreach ([[], ['route' => hash('sha256', 'other')]] as $binding) {
    $api->tokenResponse = ['token' => 'warehouse', 'ttl' => 60] + $binding;
    $before = count($api->urls);
    fails('reconnect', fn () => (new Client($api))->printers($link));
    fails('reconnect', fn () => $client->print($link, $job, 'test.pdf'));
    check(array_slice($api->urls, $before) === [$tokenUrl, $tokenUrl], 'Unverified token reached the API');
}
$api->tokenResponse = null;

foreach (['CPPS_API_URL', 'CPPS_ACCOUNT_URL'] as $name) {
    foreach (['', 'http://host.test', 'https://user@host.test', 'https://host.test:0',
              'https://host.test:65536', 'https://host.test/path', 'https://host.test?x', 'https://host.test#x',
              'https://host.test\\other', "https://host.test\n"] as $bad) {
        putenv("$name=$bad");
        fails('checkSettings', fn () => $client->connect($return));
    }
    putenv($name);
}
$calls = count($api->urls);
$unbound = $link;
unset($unbound['route'], $unbound['service']);
fails('reconnect', fn () => $client->printers($unbound));
$client->disconnect($unbound);
putenv('CPPS_CONNECTOR_API=' . Api::INTERNAL_URL);
fails('missingService', fn () => new Endpoints());
putenv('CPPS_CONNECTOR_API=https://new-connector.example.test');
fails('reconnect', fn () => $client->claim($flow));
$client->disconnect($link);
putenv('CPPS_CONNECTOR_API');
putenv('CPPS_ACCOUNT_URL=https://account.example.test:8443/');
fails('reconnect', fn () => $client->printers($link));
putenv('CPPS_ACCOUNT_URL');
putenv('CPPS_API_URL=https://PRINT.example.test:443/');
fails('reconnect', fn () => $client->claim($flow));
check(count($api->urls) === $calls, 'Credential sent after route change');

putenv('CPPS_ACCOUNT_URL=https://account.example.test:8443/');
$api->apiOrigin = 'https://print.example.test';
$api->accountOrigin = 'https://account.example.test:8443';
Store::set(1, 'connection', ['link' => $link, 'printer' => Api::FIRST]);
Store::set(1, 'auto_status', (int) Configuration::get('PS_OS_SHIPPING'));
$settings = new Settings($module, $client, 1, 1);
$settings->connect(1);
check($settings->claim(1) === 'connected', 'Could not reconnect after an origin change');
$connection = Store::get(1, 'connection');
check(!isset($connection['printer']) && Store::get(1, 'auto_status') === 0, 'Reused previous printer or automation');
$custom = $connection['link'];
check($custom['account'] === $link['account'] && Client::account($custom) !== $identity, 'Account shared across origins');
$jobs = new PrintJobs($client);
$printing = new OrderPrinting($module, $client, $jobs, 1);
$order = demoOrder('CPLONG');
$document = 'packing';
$original = Store::job(1, "$order->id-$document");
check($original && $original['receipt'] === '' && $original['bytes'] !== '', 'Expected a pending job');
fails('otherAccount', fn () => $printing->preview($order, $document, ['link' => $custom]));
check(Store::job(1, "$order->id-$document") === $original, 'Original job changed across origins');
$client->printers($custom);
check(str_starts_with(end($api->urls), 'https://print.example.test/api/v1/printers'), 'Reused cache across origins');

Api::configureDemo();
putenv('CPPS_API_URL');
putenv('CPPS_ACCOUNT_URL');
