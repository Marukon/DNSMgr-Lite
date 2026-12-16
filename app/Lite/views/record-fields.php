<?php use function app\Lite\{csrfField, e, href}; ?>
<?php
$field = static function (string $name, mixed $default = '') use ($data): mixed {
    return isset($data[$name]) && is_scalar($data[$name]) ? $data[$name] : $default;
};
$action = href('/record/edit', ['id' => $id] + ($editing ? ['rid' => $rid] : []) + ($dialog ? ['dialog' => 1] : []));
$options = app\Lite\Dns::editorTypes($zone['type'], $old['Type'] ?? null);
$kind = $field('type', $old['Type'] ?? 'CNAME');
$defaultLine = app\lib\DnsHelper::$line_name[$zone['type']]['DEF'] ?? (array_key_first($lines) ?? 'default');
$line = (string) $field('line', $old['Line'] ?? $defaultLine);
?>
<div class="<?= $dialog ? 'record-dialog-forms' : ($editing ? 'split' : 'measure') ?>">
<form class="panel form" method="post" action="<?= e($action) ?>" aria-labelledby="record-title" autocomplete="off">
    <?= csrfField() ?><h2 id="record-title" <?= $dialog ? 'class="sr"' : '' ?>>记录详情</h2>
    <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
    <div class="two">
        <div class="field"><label for="record-host">主机记录</label><input id="record-host" name="name" required autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" maxlength="253" value="<?= e($field('name', $old['Name'] ?? '')) ?>" placeholder="@、www 或 *"></div>
        <div class="field"><label for="record-type">类型</label><select id="record-type" name="type" required autocomplete="off">
            <?php foreach ($options as $option): ?>
                <option value="<?= e($option) ?>" <?= $kind === $option ? 'selected' : '' ?>><?= e($option) ?></option>
            <?php endforeach ?>
        </select></div>
    </div>
    <div class="field">
        <div class="field-head"><label for="record-value">记录值</label><small id="record-value-hint" data-record-value-hint></small></div>
        <textarea id="record-value" name="value" rows="2" required autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" aria-describedby="record-value-hint"><?= e($field('value', app\Lite\Dns::valueText($old['Value'] ?? ''))) ?></textarea>
    </div>
    <div class="two">
        <div class="field"><label for="record-line">线路</label><?php if ($lines): ?><select id="record-line" name="line" autocomplete="off">
            <?php if (!array_key_exists($line, $lines)): ?><option value="<?= e($line) ?>"><?= e($line ?: '默认') ?></option><?php endif ?>
            <?php foreach ($lines as $key => $item): ?><option value="<?= e($key) ?>" <?= (string) $key === $line ? 'selected' : '' ?>><?= e($item['name']) ?></option><?php endforeach ?>
        </select><?php else: ?><input id="record-line" name="line" autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" value="<?= e($line) ?>"><?php endif ?></div>
        <div class="field"><label for="record-ttl">TTL（秒）</label><div class="ttl-control"><input id="record-ttl" name="ttl" type="number" required autocomplete="off" min="<?= max(1, $minTTL) ?>" value="<?= e($field('ttl', $old['TTL'] ?? max(600, $minTTL))) ?>">
            <div class="ttl-presets" data-ttl-presets data-min-ttl="<?= max(1, $minTTL) ?>">
                <?php foreach ([60 => '1分钟', 600 => '10分钟', 3600 => '1小时', 86400 => '1天'] as $sec => $label): if ($sec >= max(1, $minTTL)): ?>
                    <button type="button" class="secondary ttl-chip" data-ttl-value="<?= e($sec) ?>"><?= e($label) ?></button>
                <?php endif; endforeach ?>
            </div>
        </div></div>
    </div>
    <div class="two record-extra" data-record-extra>
        <div class="field" data-record-field="mx">
            <div class="field-head"><label for="record-mx">MX 优先级</label><small>仅 MX 使用</small></div>
            <input id="record-mx" name="mx" type="number" autocomplete="off" min="0" max="65535" value="<?= e($field('mx', $old['MX'] ?? 1)) ?>">
        </div>
        <?php if ($provider['weight']): ?><div class="field"><label for="record-weight">权重</label><input id="record-weight" name="weight" type="number" autocomplete="off" min="0" max="2147483647" value="<?= e($field('weight', $old['Weight'] ?? 0)) ?>"></div><?php endif ?>
        <?php if ($zone['type'] === 'qingcloud'): ?><div class="field"><label for="record-mode">解析模式</label><select id="record-mode" name="mode" autocomplete="off"><?php foreach ([1 => '普通', 2 => '轮询', 3 => '权重'] as $mode => $caption): ?>
            <option value="<?= e($mode) ?>" <?= (string) $field('mode', $old['Mode'] ?? 1) === (string) $mode ? 'selected' : '' ?>><?= e($caption) ?></option>
        <?php endforeach ?></select></div><?php endif ?>
        <?php if ($provider['remark'] === 2): ?><div class="field record-remark-field"><label for="record-remark">备注</label><input id="record-remark" name="remark" autocomplete="off" value="<?= e($field('remark', $old['Remark'] ?? '')) ?>"></div><?php endif ?>
    </div>
    <div class="actions record-save-actions"><button>保存记录</button>
        <?php if ($dialog): ?><button type="button" class="secondary" data-dialog-close>取消</button>
        <?php else: ?><a class="button secondary" href="<?= e(href('/records', ['id' => $id])) ?>">取消</a><?php endif ?>
    </div>
</form>
<?php if ($editing && (!$dialog || $provider['remark'] === 1)): ?>
<div class="stack">
    <?php if ($provider['remark'] === 1): ?><form class="panel form" method="post" action="<?= e($action) ?>" aria-label="解析记录备注" autocomplete="off">
        <?= csrfField() ?><label>备注<input id="record-remark" name="remark" autocomplete="off" value="<?= e($field('remark', $old['Remark'] ?? '')) ?>"></label>
        <input type="hidden" name="intent" value="remark"><button class="secondary">保存备注</button>
    </form><?php endif ?>
    <?php if (!$dialog): ?>
    <div class="panel form">
        <h2>记录操作</h2>
        <form class="actions" action="<?= e(href('/record/batch', ['id' => $id])) ?>" method="post">
            <?= csrfField() ?><input type="hidden" name="records[]" value="<?= e($rid) ?>">
            <?php if ($provider['status']): ?>
            <?php $enabled = (string) ($old['Status'] ?? 1) === '1'; ?>
            <button class="secondary" name="action" value="<?= $enabled ? 'pause' : 'open' ?>"><?= $enabled ? '暂停记录' : '启用记录' ?></button>
            <?php endif ?>
            <button class="danger" name="action" value="delete">删除记录</button>
        </form>
    </div>
    <?php endif ?>
</div>
<?php endif ?>
</div>
