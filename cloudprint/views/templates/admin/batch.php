<?php
declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}
?>
<section>
    <?php $form('batch_send'); $send = false; ?>
        <?php foreach ($p['batch'] as $id => $row): ?>
            <p>
                <strong>#<?= (int) $id ?></strong>
                <?php if (isset($row['error'])): ?>
                    <?= $e($row['error']) ?>
                <?php elseif ($row['receipt']): ?>
                    <?= $label('accepted') ?> <?= $e($row['receipt']) ?>
                <?php else: ?>
                    <?php if ($row['pending']): ?><?= $label('retryOriginal') ?><?php endif ?>
                    <?php $send = true; $hidden('orders[]', $id); $hidden("preview[$id]", $row['token']); ?>
                    <a href="<?= $e($row['file']) ?>" target="_blank" rel="noopener"><?= $label('directPdf') ?></a>
                <?php endif ?>
            </p>
        <?php endforeach ?>
        <?php if ($send): ?>
            <?php foreach ($p['batchPrinters'] as $shop => $device): ?>
                <label><?= $e($device['name']) ?>
                    <?php $select("printer[$shop]", $printerOptions($device['list']), $device['selected'], $l['orderPrinter']) ?>
                </label>
            <?php endforeach ?>
            <?php $submit('batch', true) ?>
        <?php endif ?>
    </form>
</section>
