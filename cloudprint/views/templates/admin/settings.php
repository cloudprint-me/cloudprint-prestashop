<?php
declare(strict_types=1);

use PrestaShopCloudPrint\Documents;
use PrestaShopCloudPrint\Languages;

if (!defined('_PS_VERSION_')) {
    exit;
}

$storeLanguage = Languages::NAMES[$p['storeLanguage']] ?? $p['storeLanguage'];
$languages = ['' => $l['storeLocale'] . ' · ' . $storeLanguage] + Languages::NAMES;
$states = [0 => $l['disabled']] + array_column($p['states'], 'name', 'id_order_state');
?>
<section>
    <?php if (isset($p['return'])): ?>
        <a href="<?= $e($p['return']) ?>">← <?= $label('backOrder') ?></a>
    <?php endif ?>
    <?php if (count($p['shops']) > 1): ?>
        <nav class="cp-actions">
            <?php foreach ($p['shops'] as $sid => $name): ?>
                <a href="<?= $e($url(['shop_id' => $sid])) ?>" <?= $sid === $p['shop'] ? 'aria-current="page"' : '' ?>>
                    <?= $e($name) ?>
                </a>
            <?php endforeach ?>
        </nav>
    <?php endif ?>
    <?php $form('ui') ?>
        <div class="cp-actions">
            <label><?= $label('language') ?>
                <?php $select('ui', ['' => $l['auto']] + Languages::NAMES, $p['preference'], $l['language']) ?>
            </label>
            <?php $submit('confirm') ?>
        </div>
    </form>
</section>
<?php if ($p['region']): ?>
    <section>
        <small><?= $label('linkedAccount') ?></small>
        <h2><?= $e($p['linkName']) ?></h2>
        <p>cloudprint.<?= $e($p['region']) ?></p>
        <div class="cp-actions">
            <h2><?= $label('printers') ?></h2>
            <a href="<?= $e($url($p['query'])) ?>"><?= $label('refresh') ?></a>
        </div>
        <?php if ($p['printers']): ?>
            <?php $form('printer') ?>
                <?php foreach ($p['printers'] as $id => $device): ?>
                    <label class="device">
                        <input type="radio" name="printer" value="<?= $e($id) ?>" required <?= $id === $p['printer'] ? 'checked' : '' ?>>
                        <span><strong><?= $e($device['name']) ?></strong><small><?= $e($device['agent_name'] ?? '') ?></small></span>
                        <i><?= $label($device['status']) ?></i>
                    </label>
                <?php endforeach ?>
                <?php $submit('save', true) ?>
            </form>
        <?php elseif (!isset($p['error'])): ?>
            <p><?= $label('noPrinters') ?></p>
        <?php endif ?>
        <?php if (!empty($p['testPending']) || isset($p['printers'][$p['printer']])): ?>
            <?php if (!empty($p['testPending'])): ?><p><?= $label('pendingPrinter') ?></p><?php endif ?>
            <?php $form('test'); $hidden('request_id', $p['testKey']); $submit('test') ?>
            </form>
        <?php elseif ($p['printer'] && $p['printers']): ?>
            <p><?= $label('lost') ?></p>
        <?php endif ?>
        <p><?= $label('agentHelp') ?>
            <a href="https://cloudprint.<?= $e($p['region']) ?>/download-agent" target="_blank" rel="noopener"><?= $label('install') ?></a>
        </p>
    </section>
<?php endif ?>
<section>
    <h2><?= $label($p['region'] ? 'manage' : 'setup') ?></h2>
    <?php $form('connect') ?>
        <div class="cp-actions">
            <?php $select('region', ['by' => 'cloudprint.by', 'me' => 'cloudprint.me'], $p['region'] ?: 'by', $l['region']) ?>
            <?php $submit($p['region'] ? 'switchAccount' : 'login', !$p['region']) ?>
        </div>
    </form>
    <?php if ($p['region']): ?>
        <?php $form('disconnect'); $submit('disconnect') ?>
        </form>
    <?php endif ?>
</section>
<section id="cpps-layout">
    <h2><?= $label('slipLayout') ?></h2>
    <?php $form('layout') ?>
        <label><?= $label('printLanguage') ?>
            <?php $select('language', $languages, $p['layout']['language'] ?? '', $l['printLanguage']) ?>
        </label>
        <p><?= $label('requiredFields') ?> · <?= $label('sku') ?></p>
        <div class="cp-fields">
            <?php foreach (Documents::OPTIONS as $field): ?>
                <label class="device">
                    <input type="checkbox" name="fields[]" value="<?= $e($field) ?>"
                        <?= in_array($field, $p['layout']['fields'] ?? [], true) ? 'checked' : '' ?>>
                    <?= $label($field) ?>
                </label>
            <?php endforeach ?>
        </div>
        <?php if ($p['features']): ?>
            <details>
                <summary><?= $label('productFields') ?></summary>
                <div class="cp-fields">
                    <?php foreach ($p['features'] as $fid => $fname): ?>
                        <label class="device">
                            <input type="checkbox" name="features[]" value="<?= (int) $fid ?>"
                                <?= !isset($p['layout']['features']) || in_array((int) $fid, $p['layout']['features'], true) ? 'checked' : '' ?>>
                            <?= $e($fname) ?>
                        </label>
                    <?php endforeach ?>
                </div>
            </details>
        <?php endif ?>
        <div class="cp-actions"><?php $submit('saveLayout', true) ?></div>
        <?php if ($p['recent']): ?>
            <div class="cp-actions">
                <label><?= $label('previewOrder') ?>
                    <select aria-label="<?= $label('previewOrder') ?>" name="example">
                        <?php foreach ($p['recent'] as $row): ?>
                            <option value="<?= (int) $row['id_order'] ?>"
                                <?= (int) $row['id_order'] === (int) ($p['query']['resume'] ?? 0) ? 'selected' : '' ?>>
                                #<?= (int) $row['id_order'] ?> · <?= $e($row['reference']) ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                </label>
                <button type="submit" formtarget="_blank" name="preview_layout" value="1"><?= $label('previewDraft') ?></button>
            </div>
        <?php endif ?>
    </form>
</section>
<section>
    <?php $form('auto') ?>
        <label><?= $label('autoPrint') ?>
            <?php $select('state', $states, $p['state'] ?: 0, $l['autoPrint']) ?>
        </label>
        <?php $submit('confirm') ?>
    </form>
</section>
