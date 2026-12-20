<?php
/** @var string $title */
/** @var string|null $saved */
/** @var list<array{id: int, name: string, color: int}> $labels */
/** @var string|null $notice */
?>
<?php require __DIR__ . '/_header.php'; ?>
<?php if ($notice !== null): ?>
  <p class="toast" role="status" data-toast><?= e(t('labels.notice.' . $notice)) ?></p>
<?php endif; ?>
<p class="panel__text"><?= e(t('labels.about')) ?></p>
<?php if ($labels === []): ?>
  <p class="empty-note"><?= e(t('labels.empty')) ?></p>
<?php else: ?>
  <ul class="list-card rule-list" role="list">
    <?php foreach ($labels as $label): ?>
      <li class="rule-item">
        <div class="rule-item__text"><b><span class="label-tag label-tag--<?= e($label['color']) ?>"><?= e($label['name']) ?></span></b></div>
        <div class="rule-item__actions"><a class="btn btn--ghost" href="/settings/labels/edit?id=<?= e($label['id']) ?>"><?= e(t('rules.edit')) ?></a></div>
        <form method="post" action="/settings/labels/delete" data-confirm-form="<?= e(t('labels.confirm_delete', ['name' => $label['name']])) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= e($label['id']) ?>">
          <button class="btn btn--ghost btn--danger" type="submit"><?= e(t('rules.delete')) ?></button>
        </form>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
<a class="btn btn--primary rule-new" href="/settings/labels/edit"><?= e(t('labels.new')) ?></a>
