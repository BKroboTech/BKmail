<?php
/** @var string $title */
/** @var string|null $saved */
/** @var int $id */
/** @var string $name */
/** @var string $match */
/** @var list<array{field: string, op: string, value: string}> $rows */
/** @var bool $stop */
/** @var array<string, mixed> $chosen */
/** @var list<\App\Models\Folder> $targets */
/** @var string|null $error */
use App\Models\Rule;
?>
<?php require __DIR__ . '/_header.php'; ?>
<?php if ($error !== null): ?>
  <p class="form-error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<form class="rule-form" method="post" action="/settings/rules/save">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= e($id) ?>">
  <label class="field"><span><?= e(t('rules.name')) ?></span>
    <input class="input" name="name" type="text" maxlength="<?= Rule::MAX_NAME ?>" value="<?= e($name) ?>" required></label>

  <fieldset class="panel rule-form__box">
    <legend class="panel__title"><?= e(t('rules.if')) ?></legend>
    <div class="segmented" role="group">
      <label><input type="radio" name="match" value="all"<?= $match === 'all' ? ' checked' : '' ?>><span><?= e(t('rules.match_all')) ?></span></label>
      <label><input type="radio" name="match" value="any"<?= $match === 'any' ? ' checked' : '' ?>><span><?= e(t('rules.match_any')) ?></span></label>
    </div>
    <?php foreach ($rows as $i => $row): ?>
      <div class="rule-cond">
        <label class="sr-only" for="cf<?= $i ?>"><?= e(t('rules.field')) ?></label>
        <select id="cf<?= $i ?>" class="input" name="cond_field[]">
          <?php foreach (Rule::FIELDS as $field): ?><option value="<?= e($field) ?>"<?= $row['field'] === $field ? ' selected' : '' ?>><?= e(t('rules.field.' . $field)) ?></option><?php endforeach; ?>
        </select>
        <label class="sr-only" for="co<?= $i ?>"><?= e(t('rules.operator')) ?></label>
        <select id="co<?= $i ?>" class="input" name="cond_op[]">
          <?php foreach (array_diff(Rule::OPS, ['exists']) as $op): ?><option value="<?= e($op) ?>"<?= $row['op'] === $op ? ' selected' : '' ?>><?= e(t('rules.op.' . $op)) ?></option><?php endforeach; ?>
          <option value="exists"<?= $row['op'] === 'exists' ? ' selected' : '' ?>><?= e(t('rules.op.exists')) ?></option>
        </select>
        <label class="sr-only" for="cv<?= $i ?>"><?= e(t('rules.value')) ?></label>
        <input id="cv<?= $i ?>" class="input" name="cond_value[]" type="text" maxlength="<?= Rule::MAX_VALUE ?>" value="<?= e($row['value']) ?>" placeholder="<?= e(t('rules.value')) ?>">
      </div>
    <?php endforeach; ?>
    <p class="panel__hint"><?= e(t('rules.cond_hint')) ?></p>
  </fieldset>

  <fieldset class="panel rule-form__box">
    <legend class="panel__title"><?= e(t('rules.then')) ?></legend>
    <label class="check"><input type="checkbox" name="act_move" value="1"<?= $chosen['move'] !== null ? ' checked' : '' ?>><span><?= e(t('rules.act.move')) ?></span></label>
    <label class="sr-only" for="move-to"><?= e(t('rules.act.move')) ?></label>
    <select id="move-to" class="input" name="move_to">
      <?php foreach ($targets as $folder): ?>
        <option value="<?= e($folder->path) ?>"<?= $chosen['move'] === $folder->path ? ' selected' : '' ?>><?= e(str_repeat('  ', $folder->depth) . $folder->label()) ?></option>
      <?php endforeach; ?>
    </select>
    <label class="check"><input type="checkbox" name="act_read" value="1"<?= $chosen['read'] ? ' checked' : '' ?>><span><?= e(t('rules.act.read')) ?></span></label>
    <label class="check"><input type="checkbox" name="act_star" value="1"<?= $chosen['star'] ? ' checked' : '' ?>><span><?= e(t('rules.act.star')) ?></span></label>
    <label class="check"><input type="checkbox" name="act_delete" value="1"<?= $chosen['delete'] ? ' checked' : '' ?>><span><?= e(t('rules.act.delete')) ?></span></label>
    <label class="check"><input type="checkbox" name="stop" value="1"<?= $stop ? ' checked' : '' ?>><span><?= e(t('rules.stop')) ?></span></label>
  </fieldset>

  <div class="rule-form__buttons">
    <button class="btn btn--primary" type="submit"><?= e(t('rules.save')) ?></button>
    <a class="btn btn--ghost" href="/settings/rules"><?= e(t('common.cancel')) ?></a>
  </div>
</form>
