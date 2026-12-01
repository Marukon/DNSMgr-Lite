<?php use function app\Lite\{e, href}; ?>
<?php
$edit = href('/record/edit', ['id' => $id, 'rid' => $row['RecordId']]);
$value = app\Lite\Dns::valueText($row['Value']);
$enabled = (string) ($row['Status'] ?? '1') === '1';
$toggle = $enabled ? '暂停' : '启用';
$meta = json_encode([
    'rid' => (string) $row['RecordId'],
    'name' => (string) $row['Name'],
    'type' => (string) $row['Type'],
    'value' => $value,
    'line' => (string) ($row['Line'] ?? ''),
    'ttl' => (string) ($row['TTL'] ?? ''),
    'mx' => (string) ($row['MX'] ?? '1'),
    'weight' => (string) ($row['Weight'] ?? '0'),
    'mode' => (string) ($row['Mode'] ?? '1'),
    'remark' => (string) ($row['Remark'] ?? ''),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<tr class="record-row" role="row" data-record="<?= e($meta) ?>">
    <td class="record-check-cell" role="cell">
        <label class="record-check"><input type="checkbox" name="records[]" value="<?= e($row['RecordId']) ?>" aria-label="<?= e('勾选 ' . $row['Name'] . ' ' . $row['Type']) ?>"></label>
    </td>
    <th scope="row" role="rowheader" class="record-host">
        <div class="record-host-inner">
            <a class="mono" title="<?= e($row['Name']) ?>" data-record-dialog="编辑解析记录" aria-haspopup="dialog" href="<?= e($edit) ?>"><?= e($row['Name']) ?></a>
            <button type="button" class="record-copy" data-host-copy aria-label="复制主机记录" title="复制主机记录" hidden>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg>
            </button>
        </div>
        <?php if (!empty($row['Remark'])): ?><small title="<?= e($row['Remark']) ?>"><?= e($row['Remark']) ?></small><?php endif ?>
    </th>
    <td class="record-type" role="cell"><span class="record-mobile-sr sr">类型：</span><span class="tag"><?= e($row['Type']) ?></span></td>
    <td class="record-meta" role="cell">
        <span class="record-mobile-sr">线路：</span><?= e(($row['LineName'] ?? $row['Line'] ?? '') ?: '默认') ?>
    </td>
    <td class="record-data" role="cell">
        <span class="record-mobile-sr sr">记录值：</span>
        <div class="record-data-inner">
            <span class="mono record-value" title="<?= e($value) ?>"><?= e($value) ?></span>
            <button type="button" class="record-copy" data-record-copy aria-label="复制记录值" title="复制记录值" hidden>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg>
            </button>
        </div>
    </td>
    <td class="record-ttl" role="cell"><span class="record-mobile-sr">TTL：</span><?= e($row['TTL'] ?? '—') ?></td>
    <?php if ($provider['status']): ?>
    <td class="record-state" role="cell"><span class="record-status <?= $enabled ? 'live' : '' ?>"><?= $enabled ? '启用' : '暂停' ?></span></td>
    <?php endif ?>
    <td class="record-action-cell" role="cell">
        <div class="record-actions">
            <a class="record-action record-edit" data-record-dialog="编辑解析记录" aria-haspopup="dialog" href="<?= e($edit) ?>">修改</a>
            <?php if ($provider['status']): ?>
                <a class="record-action <?= $enabled ? 'record-pause' : 'record-enable' ?>" data-record-dialog="<?= e($toggle) ?>解析记录" data-record-task aria-haspopup="dialog" href="<?= e($edit . '&task=' . ($enabled ? 'pause' : 'open')) ?>"><?= e($toggle) ?></a>
            <?php endif ?>
            <a class="record-action record-delete" data-record-dialog="删除解析记录" data-record-task aria-haspopup="dialog" href="<?= e($edit . '&task=delete') ?>">删除</a>
            <?php if ($provider['remark']): ?>
                <a class="record-action record-note" data-record-dialog="编辑解析记录" data-record-focus="remark" aria-haspopup="dialog" href="<?= e($edit . '#record-remark') ?>">备注</a>
            <?php endif ?>
        </div>
    </td>
</tr>
