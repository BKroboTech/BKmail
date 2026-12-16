<?php
/** @var list<string> $senders */
require __DIR__ . '/_header.php';
?>
<p class="hint hint--flush"><?= e(t('settings.images_help')) ?></p>
<?php if ($senders === []): ?>
  <section class="list-card">
    <div class="empty">
      <span class="empty__icon"><?= icon('image-off', 28) ?></span>
      <p class="empty__title"><?= e(t('settings.images_empty')) ?></p>
    </div>
  </section>
<?php else: ?>
  <section class="panel panel--list">
    <ul class="settings-list" role="list">
      <?php foreach ($senders as $sender): ?>
        <li class="settings-item">
          <span class="settings-item__text"><span class="settings-item__name"><?= e($sender) ?></span></span>
          <form method="post" action="/settings/images">
            <?= csrf_field() ?>
            <input type="hidden" name="sender" value="<?= e($sender) ?>">
            <button type="submit" class="btn btn--outline" aria-label="<?= e(t('settings.remove_named', ['name' => $sender])) ?>"><?= e(t('settings.remove')) ?></button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>
