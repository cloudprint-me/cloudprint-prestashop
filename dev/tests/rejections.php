<?php
declare(strict_types=1);

use PrestaShopCloudPrint\Client;
use PrestaShopCloudPrint\Documents;
use PrestaShopCloudPrint\OrderPrinting;
use PrestaShopCloudPrint\PrintJobs;
use PrestaShopCloudPrint\Store;

$api = new Api();
$client = new Client($api);
$jobs = new PrintJobs($client);
$printing = new OrderPrinting($module, $client, $jobs, 1);
$connection = Api::connection();
Store::set(1, 'connection', $connection);
$order = demoOrder('CPDOCS');
$id = (int) $order->id;
$docs = array_keys(Documents::list($order, $labels));
$doc = $docs[2];
$preview = $printing->preview($order, $doc, $connection);
$send = fn () => $jobs->sendPreview($order, 1, $doc, $preview['token'], Api::FIRST);
foreach (['422', '400', '413', '415'] as $fault) {
    $api->fault = $fault;
    fails('checkPaper', $send);
    check(!Store::job(1, "$id-$doc"), "HTTP $fault locked the rejected document");
}
$api->fault = '';
$fixed = $printing->preview($order, $doc, $connection);
$receipt = $jobs->sendPreview($order, 1, $doc, $fixed['token'], Api::SECOND);
$confirmed = Store::job(1, "$id-$doc");
$copy = $printing->preview($order, $doc, $connection);
$api->fault = '422';
fails('checkPaper', fn () => $jobs->sendPreview($order, 1, $doc, $copy['token'], Api::FIRST, $receipt));
check(Store::job(1, "$id-$doc") === $confirmed, 'Rejected reprint erased previous receipt');
check(count($api->jobs) === 1, 'Unexpected accepted print');

foreach (['token422' => 'checkPaper', '409' => 'checkJob', 'lost' => 'network', 'wrong' => 'jobReceipt'] as $fault => $error) {
    $doc = array_pop($docs);
    $preview = $printing->preview($order, $doc, $connection);
    $send = fn () => $jobs->sendPreview($order, 1, $doc, $preview['token'], Api::FIRST);
    $api->fault = (string) $fault;
    fails($error, $send);
    $pending = Store::job(1, "$id-$doc");
    $api->fault = '422';
    fails('checkPaper', $send);
    $saved = Store::job(1, "$id-$doc");
    check($pending && $pending['token'] === ($saved['token'] ?? '') && $pending['bytes'] === $saved['bytes'], 'Retry discarded an uncertain job');
    $api->fault = '';
    check($send() === $api->jobs[$pending['token']][0], 'Uncertain retry changed key');
}

$doc = array_pop($docs);
$preview = $printing->preview($order, $doc, $connection);
$send = fn () => $jobs->sendPreview($order, 1, $doc, $preview['token'], Api::FIRST);
$api->onPrint = function () use ($api, $send): void {
    $api->onPrint = null;
    $api->fault = 'lost';
    fails('network', $send);
    $api->fault = '422';
};
fails('checkPaper', $send);
check(Store::job(1, "$id-$doc")['token'] === $preview['token'], 'Concurrent response discarded accepted job');
