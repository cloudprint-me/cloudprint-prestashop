<?php
declare(strict_types=1);

use PrestaShopCloudPrint\Client;
use PrestaShopCloudPrint\OrderPrinting;
use PrestaShopCloudPrint\PrintJobs;
use PrestaShopCloudPrint\Settings;
use PrestaShopCloudPrint\Store;

$api = new Api();
$client = new Client($api);
$settings = new Settings($module, $client, 1, 1);
$connection = Api::connection();
Store::set(1, 'connection', $connection);
foreach (['connected', 'cancelled', 'failed'] as $status) {
    $settings->connect(1, 'by');
    $newFlow = Store::get(1, 'flow_1');
    $newFlow['id'] = str_repeat('e', 48);
    $api->claim['status'] = $status;
    $api->onClaim = fn () => Store::set(1, 'flow_1', $newFlow);
    fails('stale', fn () => $settings->claim(1));
    check(Store::get(1, 'flow_1') === $newFlow, 'An older claim erased the new authorization');
    check(Store::get(1, 'connection') === $connection, 'An old flow replaced the account');
}
Store::set(1, 'flow_1', null);
$jobs = new PrintJobs($client);
$printing = new OrderPrinting($module, $client, $jobs, 1);
$order = demoOrder('CPLONG');
$id = (int) $order->id;
$preview = $printing->preview($order, 'packing', $connection);
$api->onPrinters = fn () => Store::set(1, 'connection', Api::connection(true));
fails('stale', fn () => $jobs->sendPreview($order, 1, 'packing', $preview['token'], Api::FIRST));
check(!Store::job(1, "$id-packing") && !$api->requests, 'An account change left an orphan job');
$api->onPrinters = null;

Store::set(1, 'connection', $connection);
$state = (int) Configuration::get('PS_OS_SHIPPING');
Store::set(1, 'auto_status', $state);
// The status may change while a manual submit is still looking up the printer.
$api->onPrinters = function () use ($api, $jobs, $order, $state): void {
    $api->onPrinters = null;
    $api->fault = 'lost';
    fails('network', fn () => $jobs->automatic($order, $state));
    $api->fault = '';
};
$manual = new PrintJobs(new Client($api));
fails('previewExpired', fn () => $manual->sendPreview($order, 1, 'packing', $preview['token'], Api::FIRST));
$pending = Store::job(1, "$id-packing");
check((int) $pending['auto_state'] === $state && count($api->jobs) === 1, 'Status change during printer lookup duplicated a packing slip');
Store::set(1, 'auto_status', 0);
Store::set(1, 'layout', ['language' => 'ru']);
check(($printing->automaticJob($order, $connection['link'])['state'] ?? 0) === $state, 'Pending automatic job hidden');
check(!$printing->automaticJob($order, Api::connection(true)['link']), 'Automatic job disclosed across accounts');
$api->fault = '';
$batch = $printing->batch([$id], $labels);
$row = $batch['batch'][$id];
check($row['pending'] && !$batch['batchPrinters'], 'Batch did not recover automatic job');
$pdf = Store::readPreview(1, 1, $id, 'packing', $row['token']);
check($pdf['bytes'] === Store::pdf($pending['bytes']), 'Automatic retry preview changed PDF');
$sent = $printing->batch([$id], $labels, ['preview' => [$id => $row['token']]]);
$receipt = $api->jobs[$pending['token']][0];
check(($sent['batch'][$id]['receipt'] ?? null) === $receipt && count($api->jobs) === 1, 'Batch duplicated automatic print');
check($printing->batch([$id], $labels) === $sent, 'Confirmed automatic print queued in next batch');
$copy = $printing->preview($order, 'packing', $connection);
check($copy['receipt'] === $receipt, 'Manual copy must be explicit');
$api->fault = 'lost';
fails('network', fn () => $jobs->sendPreview($order, 1, 'packing', $copy['token'], Api::SECOND, $receipt));
check(count($api->jobs) === 2, 'Explicit copy of an automatic job');
$html = screen(['order_id' => (string) $id]);
check(str_contains($html, 'value="send"') && str_contains($html, Api::SECOND), 'Offline printer list blocked retry');
Store::set(1, 'connection', Api::connection(true));
$html = screen(['order_id' => (string) $id]);
check(str_contains($html, 'cpps-document') && str_contains($html, $labels['otherAccount']), 'Account change blocked navigation');
check(!str_contains($html, '<iframe') && !str_contains($html, $receipt), 'Foreign order job disclosed');

$html = screen(['shop_id' => '1']);
check(preg_match('/name="connection_version" value="([^"]+)"/', $html, $matches) === 1, 'Missing settings version');
Store::set(1, 'connection', $connection);
foreach (['disconnect', 'connect', 'auto', 'test', 'printer'] as $op) {
    $html = screen(['shop_id' => '1'], [
        'cp_csrf' => $module->formToken(), 'cp_op' => $op, 'connection_version' => $matches[1],
    ]);
    check(str_contains($html, $labels['stale']), 'Stale settings applied to new account: ' . $op);
}

$manualJob = Store::job(1, "$id-packing");
check((int) $manualJob['auto_state'] === 0 && $manualJob['receipt'] === '', 'Copy is not a pending manual job');
Store::set(1, 'auto_status', $state + 1);
$module->hookActionOrderStatusPostUpdate([
    'id_order' => $id,
    'newOrderStatus' => new OrderState($state + 1),
    'oldOrderStatus' => new OrderState($state),
]);
check(Store::job(1, "$id-packing") === $manualJob, 'New status duplicated an unresolved manual copy');
