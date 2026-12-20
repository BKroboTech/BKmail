<?php
/** @var list<array{id: int, token: string, subject: string, recipients: string, send_at: int, status: string, error: ?string, left: int, when: string}> $items */
/** @var string|null $notice */
?>
<header class="app-header">
  <a class="icon-btn icon-btn--flat" href="/" aria-label="<?= e(t('settings.back')) ?>"><?= icon('back', 22) ?></a>
  <div class="app-header__text">
    <h1 class="app-header__title app-header__title--sub"><?= e(t('outbox.title')) ?></h1>
  </div>
</header>
<?php if ($notice !== null): ?>
  <p class="toast" role="status" data-toast><?= e(t('outbox.notice.' . $notice)) ?></p>
<?php endif; ?>
<?php if ($items === []): ?>
  <p class="empty-note"><?= e(t('outbox.empty')) ?></p>
<?php else: ?>
  <p class="panel__text"><?= e(t('outbox.about')) ?></p>
  <ul class="list-card outbox-list" role="list">
    <?php foreach ($items as $item): ?>
      <li class="outbox-item">
        <div class="outbox-item__text">
          <b><?= e($item['subject'] !== '' ? $item['subject'] : t('mail.no_subject')) ?></b>
          <span><?= e(t('outbox.to', ['list' => $item['recipients']])) ?></span>
          <span class="outbox-item__state">
            <?php if ($item['status'] === 'failed'): ?><?= e(t('outbox.failed', ['reason' => t('compose.error.send_' . (in_array($item['error'], ['connect', 'auth', 'recipient'], true) ? $item['error'] : 'other'))])) ?>
            <?php else: ?><?= e(t('outbox.at', ['time' => $item['when']])) ?><?php endif; ?>
          </span>
        </div>
        <div class="outbox-item__actions">
          <form method="post" action="/outbox/recall"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($item['token']) ?>"><button class="btn btn--outline" type="submit"><?= e(t('outbox.recall')) ?></button></form>
          <form method="post" action="/outbox/send"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($item['token']) ?>"><button class="btn btn--primary" type="submit"><?= e(t($item['status'] === 'failed' ? 'outbox.retry' : 'outbox.send_now')) ?></button></form>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
