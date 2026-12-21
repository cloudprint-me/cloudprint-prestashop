<?php
declare(strict_types=1);

// Read-only smoke test of the installed archive. No print jobs or account calls.
use PrestaShopCloudPrint\Documents;
use PrestaShopCloudPrint\Languages;

require __DIR__ . '/bootstrap.php';

function pdfText(string $bytes): string
{
    check(str_starts_with($bytes, '%PDF-'), 'Invalid PDF');
    $process = proc_open(['pdftotext', '-layout', '-', '-'], [['pipe', 'r'], ['pipe', 'w']], $pipes);
    fwrite($pipes[0], $bytes);
    fclose($pipes[0]);
    $text = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    check(proc_close($process) === 0 && trim($text) !== '', 'Cannot extract text from PDF');

    return $text;
}

$order = demoOrder('CPDOCS');
$docs = Documents::list($order, Languages::labels('en'));
$original = (int) $order->current_state;
foreach (['invoice' => 2, 'delivery' => 2, 'deliveries' => 1, 'shipment' => 2, 'return' => 2, 'credit' => 2] as $kind => $count) {
    $found = array_values(array_filter(array_keys($docs), fn ($key) => str_starts_with($key, $kind . '-')));
    check(count($found) === $count, $kind . ' count');
    foreach ($found as $i => $key) {
        $text = pdfText(Documents::render($order, $key, $module));
        if ($kind === 'deliveries') {
            check(str_contains($text, 'Ruled') && str_contains($text, 'Plain'), 'Combined delivery slips');
        } else {
            check(str_contains($text, $i === 0 ? 'Ruled' : 'Plain'), $key . ' missing its line');
            check(!str_contains($text, $i === 0 ? 'Plain' : 'Ruled'), $key . ' includes another line');
        }
    }
}
$keys = array_keys(Languages::labels('en'));
foreach (array_keys(Languages::NAMES) as $code) {
    check(array_keys(Languages::labels($code)) === $keys, $code . ' translation keys');
}
foreach (['en', 'ru', 'pl', 'ar', 'ja'] as $code) {
    $pdf = Documents::render($order, 'packing', $module, [
        'language' => $code, 'fields' => Documents::OPTIONS, 'features' => [1],
    ]);
    $text = pdfText($pdf);
    if ($code === 'ru') {
        foreach (['Блокнот', 'NOTE-PLAIN', 'NOTE-RULED', 'CP customer note', 'CP-SHELF-28'] as $expected) {
            check(str_contains($text, $expected), 'Packing slip missing ' . $expected);
        }
    }
    check(!str_contains($text, 'CP private note'), 'Employee note disclosed');
}
$fresh = demoOrder('CPNEW');
check(count($fresh->getInvoicesCollection()) === 0, 'CPNEW must have no invoice');
Documents::render($fresh, 'packing', $module);
check(count($fresh->getInvoicesCollection()) === 0, 'Preview created an invoice');
$long = pdfText(Documents::render(demoOrder('CPLONG'), 'packing', $module, ['language' => 'en']));
check(substr_count($long, "\f") > 1 && substr_count($long, 'NOTE-') === 80, 'Long order truncated');
check((int) (new Order($order->id))->current_state === $original, 'Preview changed order status');
echo "Verified installed module, twelve order documents, languages and packing PDF generation.\n";
