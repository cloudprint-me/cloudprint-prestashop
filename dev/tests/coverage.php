<?php
declare(strict_types=1);

\pcov\stop();
$data = \pcov\collect();
$root = realpath(_PS_MODULE_DIR_ . 'cloudprint');
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
$report = new SimpleXMLElement('<coverage/>');
$report->addAttribute('version', 'PCOV');
$report->addAttribute('timestamp', (string) time());
$report->addAttribute('branch-rate', '0');
$report->addChild('sources')->addChild('source', '.');
$package = $report->addChild('packages')->addChild('package');
$package->addAttribute('name', 'cloudprint');
$classes = $package->addChild('classes');
$covered = $total = 0;
foreach ($files as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $path = $file->getRealPath();
    $relative = 'cloudprint' . substr($path, strlen($root));
    // Fail on unloaded files rather than silently dropping them from the denominator.
    check(isset($data[$path]), 'Missing PCOV data for ' . $relative);
    $class = $classes->addChild('class');
    $class->addAttribute('name', $relative);
    $class->addAttribute('filename', $relative);
    $class->addChild('methods');
    $lines = $class->addChild('lines');
    $hits = $count = 0;
    foreach ($data[$path] as $number => $flag) {
        if ($flag === -2) {
            continue;
        }
        ++$count;
        $hits += (int) ($flag > 0);
        $line = $lines->addChild('line');
        $line->addAttribute('number', (string) $number);
        $line->addAttribute('hits', (string) (int) ($flag > 0));
    }
    $class->addAttribute('line-rate', (string) ($hits / max(1, $count)));
    printf("%3d/%3d %s\n", $hits, $count, $relative);
    $covered += $hits;
    $total += $count;
}
$rate = $covered / $total;
$package->addAttribute('line-rate', (string) $rate);
$report->addAttribute('line-rate', (string) $rate);
$report->addAttribute('lines-valid', (string) $total);
$report->addAttribute('lines-covered', (string) $covered);
check($report->asXML(getenv('COVERAGE_FILE') ?: '/tmp/coverage.xml'), 'Cannot write coverage report');
printf("Line coverage: %.2f%% (%d/%d)\n", $rate * 100, $covered, $total);
check($rate >= 0.85, 'Module line coverage below 85%');
