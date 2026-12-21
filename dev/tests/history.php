<?php
declare(strict_types=1);

use PrestaShopCloudPrint\Store;

$order = demoOrder('CPNEW');
$state = (int) Configuration::get('PS_OS_PAYMENT');
$purpose = "$order->id-packing";
check(!Store::job(1, $purpose), 'Use a fresh CPNEW order');
Store::set(1, 'auto_status', $state);
Store::set(1, 'connection', Api::connection());
$params = ['id_order' => $order->id, 'newOrderStatus' => new OrderState($state), 'oldOrderStatus' => new OrderState(1)];
$db->insert('order_history', [
    'id_order' => $order->id, 'id_order_state' => $state, 'id_employee' => 1, 'date_add' => date('Y-m-d H:i:s'),
]);
$module->hookActionOrderStatusPostUpdate($params);
check(!Store::job(1, $purpose), 'Re-entering a historical status must not create a new job');

$state = (int) Configuration::get('PS_OS_SHIPPING');
Store::set(1, 'auto_status', $state);
$params['newOrderStatus'] = new OrderState($state);
$module->hookActionOrderStatusPostUpdate($params);
$created = Store::job(1, $purpose);
check((int) $created['auto_state'] === $state && $created['receipt'] === '' && str_starts_with(Store::pdf($created['bytes']), '%PDF-'), 'First transition must reserve before HTTP');
$module->hookActionOrderStatusPostUpdate($params);
check(Store::job(1, $purpose) === $created, 'Duplicate hook changed pending job');
Store::set(1, 'auto_status', 0);
$module->hookActionOrderStatusPostUpdate(['id_order' => $order->id, 'newOrderStatus' => new OrderState(1)]);
check(Store::job(1, $purpose) === $created, 'Disabled automation');
