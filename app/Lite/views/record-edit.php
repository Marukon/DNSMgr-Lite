<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<?php
$field = static function (string $name, mixed $default = '') use ($data): mixed {
    return isset($data[$name]) && is_scalar($data[$name]) ? $data[$name] : $default;
};
$action = href('/record/edit', ['id' => $id] + ($editing ? ['rid' => $rid] : []));
$kind = $field('type', $old['Type'] ?? 'A');
$defaultLine = app\lib\DnsHelper::$line_name[$zone['type']]['DEF'] ?? (array_key_first($lines) ?? 'default');
$line = (string) $field('line', $old['Line'] ?? $defaultLine);
?>
<a class="breadcrumb" href="<?= e(href('/records', ['id' => $id])) ?>">← <?= e($zone['name']) ?> 的解析记录</a>
<div class="page-head"><div><p class="eyebrow"><?= e($provider['name']) ?></p><h1><?= e($title) ?></h1><p>保存后会立即提交给 DNS 厂商。</p></div></div>
<div class="split">
<form class="panel form" method="post" action="<?= e($action) ?>" aria-labelledby="record-title">
    <?= csrfField() ?><h2 id="record-title">记录详情</h2>
    <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
    <div class="two">
        <label>主机记录<input name="name" required spellcheck="false" maxlength="253" value="<?= e($field('name', $old['Name'] ?? '')) ?>" placeholder="@、www 或 *"></label>
        <label>类型<input name="type" required maxlength="16" list="record-types" autocapitalize="characters" spellcheck="false" value="<?= e($kind) ?>">
            <datalist id="record-types">
            <?php foreach (['A','AAAA','CNAME','MX','TXT','NS','SRV','CAA','HTTPS','SVCB','PTR','ALIAS'] as $option): ?>
                <?php if ($option !== 'ALIAS' || app\lib\DnsHelper::supportsRecordType($zone['type'], $option)): ?><option value="<?= e($option) ?>"><?php endif ?>
            <?php endforeach ?>
            </datalist>
        </label>
    </div>
    <div class="field"><label for="record-value">记录值</label><textarea id="record-value" name="value" rows="3" required spellcheck="false"><?= e($field('value', app\Lite\Dns::valueText($old['Value'] ?? ''))) ?></textarea></div>
    <div class="two">
        <div class="field"><label for="record-line">线路</label><?php if ($lines): ?><select id="record-line" name="line">
            <?php if (!array_key_exists($line, $lines)): ?><option value="<?= e($line) ?>"><?= e($line ?: '默认') ?></option><?php endif ?>
            <?php foreach ($lines as $key => $item): ?><option value="<?= e($key) ?>" <?= (string) $key === $line ? 'selected' : '' ?>><?= e($item['name']) ?></option><?php endforeach ?>
        </select><?php else: ?><input id="record-line" name="line" value="<?= e($line) ?>"><?php endif ?></div>
        <label>TTL（秒）<input name="ttl" type="number" required min="<?= max(1, $minTTL) ?>" value="<?= e($field('ttl', $old['TTL'] ?? max(600, $minTTL))) ?>"></label>
    </div>
    <div class="two">
        <label>MX 优先级 <small>仅 MX 使用</small><input name="mx" type="number" min="0" max="65535" value="<?= e($field('mx', $old['MX'] ?? 1)) ?>"></label>
        <?php if ($provider['weight']): ?><label>权重<input name="weight" type="number" min="0" max="2147483647" value="<?= e($field('weight', $old['Weight'] ?? 0)) ?>"></label><?php endif ?>
    </div>
    <?php if ($zone['type'] === 'qingcloud'): ?><label>解析模式<select name="mode"><?php foreach ([1 => '普通', 2 => '轮询', 3 => '权重'] as $mode => $caption): ?>
        <option value="<?= e($mode) ?>" <?= (string) $field('mode', $old['Mode'] ?? 1) === (string) $mode ? 'selected' : '' ?>><?= e($caption) ?></option>
    <?php endforeach ?></select></label><?php endif ?>
    <?php if ($provider['remark'] === 2): ?><label>备注<input name="remark" value="<?= e($field('remark', $old['Remark'] ?? '')) ?>"></label><?php endif ?>
    <div class="actions"><button>保存记录</button><a class="button secondary" href="<?= e(href('/records', ['id' => $id])) ?>">取消</a></div>
</form>
<?php if ($editing): ?>
<div class="stack">
    <?php if ($provider['remark'] === 1): ?><form class="panel form" method="post" action="<?= e($action) ?>" aria-label="解析记录备注">
        <?= csrfField() ?><label>备注<input name="remark" value="<?= e($field('remark', $old['Remark'] ?? '')) ?>"></label>
        <button class="secondary" name="intent" value="remark">保存备注</button>
    </form><?php endif ?>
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
</div>
<?php endif ?>
</div>
