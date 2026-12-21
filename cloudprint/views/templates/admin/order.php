<?php
declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

$choices = $printerOptions($p['printers']);
if (!empty($p['pending'])) {
    $choices = [$p['printer'] => $choices[$p['printer']] ?? $p['printer']];
}
?>
<section>
    <a href="<?= $e($p['orderUrl']) ?>">← <?= $label('backOrder') ?></a>
    <h2><?= $e(str_replace('{number}', (string) $p['order'], $l['orderNumber'])) ?></h2>
    <div class="cp-actions">
        <label><?= $label('docs') ?>
            <select id="cpps-document">
                <?php foreach ($p['docs'] as $key => $name): ?>
                    <option value="<?= $e($url(['order_id' => $p['order'], 'document' => $key])) ?>"
                        <?= $key === $p['document'] ? 'selected' : '' ?>><?= $e($name) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <?php if ($p['settingsUrl']): ?>
            <a href="<?= $e($p['settingsUrl']) ?>#cpps-layout"><?= $label('languageSettings') ?></a>
        <?php endif ?>
    </div>
    <script>document.getElementById('cpps-document').onchange=e=>location.assign(e.target.value)</script>
    <?php if (!isset($p['file'])): ?>
        </section>
        <?php return; ?>
    <?php endif ?>
    <?php if ($p['pending'] && $p['automatic'] && $p['edit']): ?>
        <p><?= $label('pendingPrinter') ?> <?= $e($choices[$p['printer']]) ?></p>
    <?php elseif ($p['edit'] && $choices): ?>
        <?php if ($p['pending']): ?><p><?= $label('retryOriginal') ?></p><?php endif ?>
        <?php $form('send'); $hidden('preview', $p['token']); $hidden('repeat', $p['receipt']); ?>
            <div class="cp-actions">
                <label><?= $label('orderPrinter') ?>
                    <?php $select('printer', $choices, $p['printer'], $l['orderPrinter']) ?>
                </label>
                <?php $submit($p['receipt'] ? 'reprint' : 'printDoc', true) ?>
            </div>
        </form>
    <?php elseif (!$p['connected']): ?>
        <p><?= $label('connectPrinter') ?></p>
    <?php elseif ($p['edit'] && !isset($p['error'])): ?>
        <p><?= $label('noPrinters') ?></p>
    <?php endif ?>
    <?php if ($p['receipt']): ?>
        <p><?= $label('accepted') ?> <?= $e($p['receipt']) ?></p>
    <?php endif ?>
    <?php if ($p['autoJob'] && !($p['automatic'] && $p['receipt'])): ?>
        <p><?= $label('autoPrint') ?> · <?= $e($p['autoJob']['receipt'] ?: $l['retryOriginal']) ?></p>
        <?php if (!$p['autoJob']['receipt'] && $p['edit']): ?>
            <?php $form('auto_retry'); $hidden('state', $p['autoJob']['state']); $submit('printDoc') ?>
            </form>
        <?php endif ?>
    <?php endif ?>
    <a href="<?= $e($p['file']) ?>" target="_blank" rel="noopener"><?= $label('directPdf') ?></a>
    <iframe title="<?= $e($p['docs'][$p['document']]) ?>" src="<?= $e($p['file']) ?>"></iframe>
</section>
