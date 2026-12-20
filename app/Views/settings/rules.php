<?php
/** @var string $title */
/** @var string|null $saved */
/** @var list<\App\Models\Rule> $rules */
/** @var array<string, string> $folders */
/** @var string|null $notice */
$describe = static function (\App\Models\Rule $rule) use ($folders): string {
    $parts = [];
    foreach ($rule->conditions as $c) {
        $parts[] = $c['field'] === 'attachment'
            ? t('rules.field.attachment')
            : t('rules.field.' . $c['field']) . ' ' . t('rules.op.' . $c['op']) . ' "' . $c['value'] . '"';
    }
    $acts = [];
    foreach ($rule->actions as $a) {
        $acts[] = $a['type'] === 'move' ? t('rules.act.move_to', ['folder' => $folders[$a['target'] ?? ''] ?? '?']) : t('rules.act.' . $a['type']);
    }

    return implode($rule->match === 'any' ? ' ' . t('rules.or') . ' ' : ' ' . t('rules.and') . ' ', $parts) . ' → ' . implode(', ', $acts);
};
?>
<?php require __DIR__ . '/_header.php'; ?>
<?php if ($notice !== null): ?>
  <?php [$key, $count] = array_pad(explode(':', $notice, 2), 2, '0'); ?>
  <p class="toast" role="status" data-toast><?= e(t('rules.notice.' . $key, ['count' => (int) $count])) ?></p>
<?php endif; ?>
<p class="panel__text"><?= e(t('rules.about')) ?></p>
<?php if ($rules === []): ?>
  <p class="empty-note"><?= e(t('rules.empty')) ?></p>
<?php else: ?>
  <ul class="list-card rule-list" role="list">
    <?php foreach ($rules as $i => $rule): ?>
      <li class="rule-item<?= $rule->enabled ? '' : ' is-off' ?>">
        <div class="rule-item__text">
          <b><?= e($rule->name) ?></b>
          <span><?= e($describe($rule)) ?></span>
          <?php if ($rule->stop): ?><small><?= e(t('rules.stop_note')) ?></small><?php endif; ?>
        </div>
        <form class="rule-item__actions" method="post" action="/settings/rules/change">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= e($rule->id) ?>">
          <button class="btn btn--ghost" type="submit" name="do" value="toggle"><?= e(t($rule->enabled ? 'rules.turn_off' : 'rules.turn_on')) ?></button>
          <button class="btn btn--ghost" type="submit" name="do" value="apply"><?= e(t('rules.apply_now')) ?></button>
          <?php if ($i > 0): ?><button class="btn btn--ghost" type="submit" name="do" value="up" aria-label="<?= e(t('rules.up')) ?>">↑</button><?php endif; ?>
          <?php if ($i < count($rules) - 1): ?><button class="btn btn--ghost" type="submit" name="do" value="down" aria-label="<?= e(t('rules.down')) ?>">↓</button><?php endif; ?>
          <a class="btn btn--ghost" href="/settings/rules/edit?id=<?= e($rule->id) ?>"><?= e(t('rules.edit')) ?></a>
        </form>
        <form method="post" action="/settings/rules/change" data-confirm-form="<?= e(t('rules.confirm_delete', ['name' => $rule->name])) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= e($rule->id) ?>">
          <button class="btn btn--ghost btn--danger" type="submit" name="do" value="delete"><?= e(t('rules.delete')) ?></button>
        </form>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
<a class="btn btn--primary rule-new" href="/settings/rules/edit"><?= e(t('rules.new')) ?></a>
