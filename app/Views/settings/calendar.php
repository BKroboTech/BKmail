<?php
/** @var string $title */
/** @var string|null $saved */
/** @var array{client_id: string, connected: bool, needs_reconnect: bool, expires_at: int, last_sync: int}|null $account */
/** @var array<int, array<string, mixed>> $calendars */
/** @var string $redirectUri */
/** @var string|null $notice */
/** @var string|null $error */
use App\Core\DateFormat;

require __DIR__ . '/_header.php';
?>
<?php if ($notice !== null): ?><p class="toast" role="status" data-toast><?= e(t('calendar.account.' . $notice)) ?></p><?php endif; ?>
<?php if ($error !== null): ?><p class="alert alert--error" role="alert"><?= e($error) ?></p><?php endif; ?>

<?php if ($account !== null && $account['connected']): ?>
  <?php if ($account['needs_reconnect']): ?>
    <p class="alert alert--error" role="alert"><?= e(t('calendar.reconnect')) ?></p>
    <a class="btn btn--primary btn--block" href="/settings/calendar/connect"><?= e(t('calendar.account.reconnect')) ?></a>
  <?php else: ?>
    <p class="alert alert--ok"><?= e(t('calendar.account.is_connected')) ?><?php if ($account['last_sync'] > 0): ?> <?= e(t('calendar.account.last_sync', ['time' => DateFormat::long($account['last_sync']) . ' ' . DateFormat::clock($account['last_sync'])])) ?><?php endif; ?></p>
    <form method="post" action="/settings/calendar/calendars" class="panel cal-form">
      <?= csrf_field() ?>
      <h2 class="panel__title"><?= e(t('calendar.account.shown')) ?></h2>
      <?php foreach ($calendars as $id => $calendar): ?>
        <label class="check"><input type="checkbox" name="calendars[]" value="<?= e($id) ?>"<?= $calendar['selected'] ? ' checked' : '' ?>><span><i class="cal-dot cal-dot--<?= e($calendar['color']) ?>"></i> <?= e($calendar['name']) ?><?php if (!$calendar['writable']): ?> · <?= e(t('calendar.account.read_only')) ?><?php endif; ?></span></label>
      <?php endforeach; ?>
      <button class="btn btn--primary btn--block" type="submit"><?= e(t('common.save')) ?></button>
    </form>
    <form method="post" action="/settings/calendar/sync">
      <?= csrf_field() ?>
      <button class="btn btn--outline btn--block" type="submit"><?= e(t('calendar.account.sync_now')) ?></button>
    </form>
  <?php endif; ?>
  <form method="post" action="/settings/calendar/disconnect" data-confirm-form="<?= e(t('calendar.account.confirm_disconnect')) ?>">
    <?= csrf_field() ?>
    <button class="btn btn--danger btn--block" type="submit"><?= e(t('calendar.account.disconnect')) ?></button>
  </form>
  <p class="panel__hint"><?= e(t('calendar.account.disconnect_hint')) ?></p>
<?php else: ?>
  <p class="panel__text"><?= e(t('calendar.account.about')) ?></p>
  <ol class="cal-steps">
    <?php for ($i = 1; $i <= 5; $i++): ?><li><?= e(t('calendar.account.step' . $i)) ?></li><?php endfor; ?>
  </ol>
  <p class="panel__text"><?= e(t('calendar.account.redirect')) ?><br><code class="cal-uri"><?= e($redirectUri) ?></code></p>
  <form method="post" action="/settings/calendar/client" class="panel cal-form">
    <?= csrf_field() ?>
    <label class="field"><span class="field__label"><?= e(t('calendar.account.client_id')) ?></span>
      <input class="input" name="client_id" type="text" maxlength="250" required autocomplete="off" spellcheck="false" value="<?= e($account['client_id'] ?? '') ?>"></label>
    <label class="field"><span class="field__label"><?= e(t('calendar.account.client_secret')) ?></span>
      <input class="input" name="client_secret" type="password" maxlength="250" autocomplete="off"<?= $account === null ? ' required' : '' ?>>
      <?php if ($account !== null): ?><span class="field__help"><?= e(t('calendar.account.secret_saved')) ?></span><?php endif; ?></label>
    <button class="btn btn--primary btn--block" type="submit"><?= e(t('common.save')) ?></button>
  </form>
  <?php if ($account !== null): ?>
    <a class="btn btn--primary btn--block" href="/settings/calendar/connect"><?= e(t('calendar.account.connect')) ?></a>
  <?php endif; ?>
<?php endif; ?>
