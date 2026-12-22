<?php
/** @var array<string, mixed> $event */
/** @var array<string, mixed> $values */
/** @var string|null $error */
?>
<header class="app-header">
  <a class="icon-btn icon-btn--flat" href="/calendar/event?id=<?= e((int) $event['id']) ?>" aria-label="<?= e(t('calendar.back')) ?>"><?= icon('back', 22) ?></a>
  <div class="app-header__text"><h1 class="app-header__title app-header__title--sub"><?= e(t('calendar.delete')) ?></h1></div>
</header>
<?php if ($error !== null): ?><p class="alert alert--error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="panel cal-form" method="post" action="/calendar/delete">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= e((int) $event['id']) ?>">
  <input type="hidden" name="etag" value="<?= e($event['etag']) ?>">
  <p class="panel__text"><?= e(t('calendar.confirm_delete', ['title' => $values['title'] !== '' ? $values['title'] : t('calendar.untitled'), 'date' => $values['date']])) ?></p>
  <button class="btn btn--danger btn--block" type="submit"><?= e(t('calendar.delete')) ?></button>
  <a class="btn btn--ghost btn--block" href="/calendar/event?id=<?= e((int) $event['id']) ?>"><?= e(t('calendar.cancel')) ?></a>
</form>
