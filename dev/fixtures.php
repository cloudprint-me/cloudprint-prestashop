<?php
// Run only in this project's local demo shop after installing the CloudPrint ZIP.
require __DIR__ . '/bootstrap.php';

function fixtureOrder(string $reference, int $lines): Order {
    $db = Db::getInstance();
    $existing = $db->getValue('SELECT id_order FROM '._DB_PREFIX_."orders WHERE reference='".pSQL($reference)."'");
    if ($existing) {
        $order = new Order($existing);
    } else {
        $order = new Order(3);
        $order->id = null;
        $order->reference = $reference;
        if (!$order->add()) throw new RuntimeException($db->getMsgError());
    }
    $columns = array_column($db->executeS('SHOW COLUMNS FROM '._DB_PREFIX_.'order_detail'), 'Field');
    $columns = array_values(array_diff($columns, ['id_order_detail']));
    $columnSql = implode(',', array_map(fn($name) => chr(96).$name.chr(96), $columns));
    for ($i = count($order->getProductsDetail()); $i < $lines; $i++) {
        $override = ['id_order'=>(int)$order->id, 'product_quantity'=>$i === 0 ? 2 : 1,
            'product_name'=>$i%2 ? "'Блокнот · Plain'" : "'Блокнот · Ruled'",
            'product_reference'=>$i%2 ? "'NOTE-PLAIN'" : "'NOTE-RULED'"];
        $values = implode(',', array_map(fn($name) => $override[$name] ?? chr(96).$name.chr(96), $columns));
        if (!$db->execute('INSERT INTO '._DB_PREFIX_."order_detail ($columnSql) SELECT $values FROM "._DB_PREFIX_.'order_detail WHERE id_order_detail='.(5+$i%2))) throw new RuntimeException($db->getMsgError());
    }
    return $order;
}
$order = fixtureOrder('CPDOCS', 2);
$long = fixtureOrder('CPLONG', 80);
$fresh = fixtureOrder('CPNEW', 2);
$details = $order->getProductsDetail();
if (!$order->getInvoicesCollection()->count()) $order->setInvoice();
$first = $order->getInvoicesCollection()->getFirst();
if (!$first->number) $order->setLastInvoiceNumber($first->id, $order->id_shop);
if (!$first->delivery_number) $order->setDelivery();
if ($order->getInvoicesCollection()->count() === 1) {
    $second = clone $first;
    $second->id = null;
    $second->number = 0;
    $second->delivery_number = 0;
    if (!$second->add()) throw new RuntimeException($db->getMsgError());
    $order->setLastInvoiceNumber($second->id, $order->id_shop);
    foreach ([$first, $second] as $i => $invoice) {
        $db->update('order_detail', ['id_order_invoice' => $invoice->id], 'id_order_detail='.(int)$details[$i]['id_order_detail']);
    }
}
if (!$db->getValue('SELECT id_shipment FROM '._DB_PREFIX_.'shipment WHERE id_order='.(int)$order->id)) {
    foreach ($details as $line) {
        $now = date('Y-m-d H:i:s');
        $db->insert('shipment', ['id_order'=>$order->id,'id_carrier'=>$order->id_carrier,'id_delivery_address'=>$order->id_address_delivery,'packed_at'=>$now,'date_add'=>$now,'date_upd'=>$now]);
        $db->insert('shipment_product', ['id_shipment'=>$db->Insert_ID(),'id_order_detail'=>$line['id_order_detail'],'quantity'=>1]);
    }
}
foreach ($details as $line) {
    $id = (int)$line['id_order_detail'];
    if (!$db->getValue('SELECT id_order_return FROM '._DB_PREFIX_.'order_return_detail WHERE id_order_detail='.$id)) {
        $return = new OrderReturn();
        $return->id_customer = $order->id_customer;
        $return->id_order = $order->id;
        $return->state = 2;
        $return->question = 'Demo';
        $return->add();
        $return->addReturnDetail([$id], [1]);
    }
    if (!$db->getValue('SELECT id_order_slip FROM '._DB_PREFIX_.'order_slip_detail WHERE id_order_detail='.$id)) {
        if (!OrderSlip::create($order, [['id_order_detail'=>$id,'quantity'=>1,'unit_price'=>1]])) throw new RuntimeException($db->getMsgError());
    }
}
$order->setDelivery();
$full = fixtureOrder('CPFULL', 2);
if (!$full->getOrderSlipsCollection()->count()) {
    $items = [];
    foreach ($full->getProductsDetail() as $line) $items[] = ['id_order_detail'=>(int)$line['id_order_detail'], 'quantity'=>(int)$line['product_quantity'], 'unit_price'=>(float)$line['unit_price_tax_excl']];
    if (!OrderSlip::create($full, $items)) throw new RuntimeException($db->getMsgError());
}
$db->update('stock_available', ['location'=>'CP-SHELF-28'], "id_shop=1 AND id_product=16 AND id_product_attribute=28 AND location=''");
foreach ([0 => 'CP customer note', 1 => 'CP private note'] as $private => $text) {
    if (!$db->getValue('SELECT id_message FROM '._DB_PREFIX_.'message WHERE id_order='.(int)$order->id." AND message='".pSQL($text)."'")) {
        $message = new Message();
        $message->id_order = $order->id;
        $message->id_cart = $order->id_cart;
        $message->id_customer = $order->id_customer;
        $message->private = $private;
        $message->message = $text;
        if (!$message->add()) throw new RuntimeException($db->getMsgError());
    }
}
echo json_encode(['documents'=>(int)$order->id,'fresh'=>(int)$fresh->id,'long'=>(int)$long->id,'full'=>(int)$full->id]).PHP_EOL;
