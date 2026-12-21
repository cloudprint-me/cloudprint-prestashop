<?php
declare(strict_types=1);

use PrestaShopCloudPrint\Documents;

$invoiceOrder = demoOrder('CPDOCS');
$invoiceKey = 'invoice-' . $invoiceOrder->getInvoicesCollection()->getFirst()->id;
$directory = _PS_ALL_THEMES_DIR_ . $c->shop->theme->getName() . '/pdf';
$model = 'cloudprint-test-' . bin2hex(random_bytes(6));
$template = $directory . '/' . $model . '.tpl';
$madeDirectory = !is_dir($directory);
if ($madeDirectory) {
    mkdir($directory);
}
$originalModel = Configuration::get('PS_INVOICE_MODEL');
$originalLocale = $c->currentLocale;
$localeRepository = $kernel->getContainer()->get(Tools::SERVICE_LOCALE_REPOSITORY);
$adminLocale = $localeRepository->getLocale('fr-FR');
$expected = $localeRepository->getLocale('en-US')->formatPrice(1234.56, 'USD');
try {
    file_put_contents($template, '<p>CP-THEME {displayPrice currency=$order->id_currency price=1234.56}</p>');
    Configuration::set('PS_INVOICE_MODEL', $model);
    $c->currentLocale = $adminLocale;
    $text = pdfText(Documents::render($invoiceOrder, $invoiceKey, $module));
    check(str_contains($text, 'CP-THEME'), 'Invoice ignores the shop theme');
    check(str_contains($text, $expected), 'Invoice amounts use the employee locale');
    check($c->currentLocale === $adminLocale, 'Invoice leaked its locale');
} finally {
    $c->currentLocale = $originalLocale;
    Configuration::set('PS_INVOICE_MODEL', $originalModel);
    unlink($template);
    if ($madeDirectory) {
        rmdir($directory);
    }
}
