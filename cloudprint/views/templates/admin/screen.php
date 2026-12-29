<?php
declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

$label = static fn (string $key): string => $e($l[$key]);
$hidden = static function (string $name, string|int $value) use ($e): void {
    echo '<input type="hidden" name="' . $e($name) . '" value="' . $e((string) $value) . '">';
};
$form = static function (string $op) use ($url, $p, $e, $hidden, $csrf): void {
    echo '<form method="post"' . ($op === 'printer' ? ' id="cpps-printer"' : '') . ' action="' . $e($url($p['query'] ?? [])) . '">';
    $hidden('cp_csrf', $csrf);
    $hidden('cp_op', $op);
    if (isset($p['connectionVersion'])) {
        $hidden('connection_version', $p['connectionVersion']);
    }
};
$select = static function (string $name, array $options, mixed $current, string $title) use ($e): void {
    echo '<select name="' . $e($name) . '" aria-label="' . $e($title) . '">';
    foreach ($options as $key => $value) {
        $selected = (string) $key === (string) $current ? ' selected' : '';
        echo '<option value="' . $e((string) $key) . '"' . $selected . '>' . $e((string) $value) . '</option>';
    }
    echo '</select>';
};
$printerOptions = static function (array $items) use ($l): array {
    $out = [];
    foreach ($items as $id => $device) {
        $out[$id] = $device['name'] . ' · ' . ($l[$device['status']] ?? $l['unknown']);
    }

    return $out;
};
$submit = static function (string $key, bool $primary = false) use ($label): void {
    echo '<button type="submit"' . ($primary ? ' class="primary"' : '') . '>' . $label($key) . '</button>';
};
?>
<link rel="stylesheet" href="<?= $e($assets) ?>admin.css">
<main class="cp" lang="<?= $e($ui) ?>" dir="<?= $ui === 'ar' ? 'rtl' : 'ltr' ?>">
<div class="mast"><strong><img alt="" src="<?= $e($assets) ?>logo.svg"> CloudPrint</strong>
<?php if (getenv('CPPS_MODE') === 'demo'): ?><span class="badge-demo"><?= $label('demo') ?></span><?php endif ?></div>
<article><header class="hero"><div><small>PrestaShop</small><h1><?= $label(isset($p['batch']) ? 'batch' : 'orderPrinting') ?></h1></div>
<div class="art"><img alt="" src="<?= $e($assets) ?>connection-printer.svg"><img alt="" src="<?= $e($assets) ?>logo.svg"></div></header>
<?php if (!empty($p['notice'])): ?><div class="notice" role="status"><?= $e($p['notice']) ?></div><?php endif ?>
<?php if (!empty($p['error'])): ?><div class="notice error" role="alert"><?= $e($p['error']) ?><?php if (!empty($p['recover'])): ?> <a href="<?= $e($p['recover']) ?>"><?= $label('backOrder') ?></a><?php endif ?></div><?php endif ?>
<?php if (isset($p['flow'])): ?>
<section><form id="cpps-authorize" method="post" action="<?= $e($p['authorize']) ?>" data-return="<?= $e($url($p['query'])) ?>">
<?php $hidden('id', $p['flow']); $hidden('profile_locale', $ui); $submit('continue', true) ?></form>
<script>
    const flow = document.getElementById('cpps-authorize');
    <?php if (!PrestaShopCloudPrint\Endpoints::direct()): ?>
    sessionStorage.setItem('cpps-return', flow.dataset.return);
    <?php endif ?>
    flow.submit();
</script></section>
<?php elseif (isset($p['layout'])): ?>
    <?php require __DIR__ . '/settings.php' ?>
<?php elseif (isset($p['order'])): ?>
    <?php require __DIR__ . '/order.php' ?>
<?php elseif (isset($p['batch'])): ?>
    <?php require __DIR__ . '/batch.php' ?>
<?php endif ?>
</article></main>
