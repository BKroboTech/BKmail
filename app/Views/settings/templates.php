<?php
/** @var string $title */
/** @var string|null $saved */
/** @var list<array{id: int, name: string, body: string}> $templates */
/** @var string|null $notice */
?>
<?php require __DIR__ . '/_header.php'; ?>
<?php if ($notice !== null): ?>
  <p class="toast" role="status" data-toast><?= e(t('templates.notice.' . $notice)) ?></p>
<?php endif; ?>
<p class="panel__text"><?= e(t('templates.about')) ?></p>
<?php if ($templates === []): ?>
  <p class="empty-note"><?= e(t('templates.empty')) ?></p>
<?php else: ?>
  <ul class="list-card rule-list" role="list">
    <?php foreach ($templates as $template): ?>
      <li class="rule-item">
        <div class="rule-item__text">
          <b><?= e($template['name']) ?></b>
          <span><?= e(mb_strimwidth($template['body'], 0, 120, '…')) ?></span>
        </div>
        <div class="rule-item__actions">
          <a class="btn btn--ghost" href="/settings/templates/edit?id=<?= e($template['id']) ?>"><?= e(t('rules.edit')) ?></a>
        </div>
        <form method="post" action="/settings/templates/delete" data-confirm-form="<?= e(t('templates.confirm_delete', ['name' => $template['name']])) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= e($template['id']) ?>">
          <button class="btn btn--ghost btn--danger" type="submit"><?= e(t('rules.delete')) ?></button>
        </form>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
<a class="btn btn--primary rule-new" href="/settings/templates/edit"><?= e(t('templates.new')) ?></a>
