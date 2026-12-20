<?php
/** @var string $title */
/** @var string|null $saved */
/** @var string|null $notice */
/** @var string $email */
/** @var string $publicKey */
/** @var array{enabled: bool, last_uidnext: ?int, fails: int, last_check: ?string}|null $account */
/** @var list<array{id: int, name: string, when: string}> $devices */
/** @var bool $privacy */
/** @var string $cronCommand */
/** @var string $tickUrl */
/** @var string|null $lastCheck */
$on = $account !== null && $account['enabled'];
$switchedOff = $account !== null && !$account['enabled'];
?>
<?php require __DIR__ . '/_header.php'; ?>
<?php if ($notice !== null): ?>
  <p class="toast" role="status" data-toast><?= e(t('notify.notice.' . $notice)) ?></p>
<?php endif; ?>

<section class="panel" aria-labelledby="bg-title">
  <h2 class="panel__title" id="bg-title"><?= e(t('notify.background.title')) ?></h2>
  <p class="panel__text"><?= e(t('notify.background.about')) ?></p>
  <p class="panel__text panel__text--state" role="status">
    <?= e(t($on ? 'notify.background.on' : ($switchedOff ? 'notify.background.failed' : 'notify.background.off'))) ?>
    <?php if ($on && $lastCheck !== null): ?> · <?= e(t('notify.background.last', ['time' => $lastCheck])) ?><?php endif; ?>
  </p>
  <form method="post" action="/settings/notifications/background">
    <?= csrf_field() ?>
    <?php if ($on): ?>
      <button type="submit" class="btn btn--outline"><?= e(t('notify.background.disable')) ?></button>
    <?php else: ?>
      <input type="hidden" name="enable" value="1">
      <button type="submit" class="btn btn--primary"><?= e(t('notify.background.enable')) ?></button>
    <?php endif; ?>
  </form>
</section>

<section class="panel" aria-labelledby="dev-title" data-push data-key="<?= e($publicKey) ?>"
         data-msg-unsupported="<?= e(t('notify.device.unsupported')) ?>"
         data-msg-denied="<?= e(t('notify.device.denied')) ?>"
         data-msg-error="<?= e(t('notify.device.error')) ?>"
         data-msg-done="<?= e(t('notify.device.done')) ?>">
  <h2 class="panel__title" id="dev-title"><?= e(t('notify.device.title')) ?></h2>
  <p class="panel__text"><?= e(t('notify.device.about')) ?></p>
  <p class="panel__text panel__text--state" role="status" data-push-state hidden></p>
  <form method="post" action="/push/subscribe" data-push-form>
    <?= csrf_field() ?>
    <input type="hidden" name="subscription" value="" data-push-field>
    <button type="submit" class="btn btn--primary" data-push-enable><?= e(t('notify.device.enable')) ?></button>
  </form>
  <?php if ($devices !== []): ?>
    <ul class="device-list" role="list">
      <?php foreach ($devices as $device): ?>
        <li class="device-list__item">
          <span class="device-list__name"><?= e($device['name']) ?><small><?= e(t('notify.device.since', ['date' => $device['when']])) ?></small></span>
          <form method="post" action="/push/remove">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= e($device['id']) ?>">
            <button type="submit" class="btn btn--ghost btn--danger"><?= e(t('notify.device.remove')) ?></button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
    <form method="post" action="/push/test">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn--outline"><?= e(t('notify.test')) ?></button>
    </form>
  <?php endif; ?>
</section>

<section class="panel" aria-labelledby="priv-title">
  <h2 class="panel__title" id="priv-title"><?= e(t('notify.privacy.title')) ?></h2>
  <form method="post" action="/settings/notifications/privacy" class="segmented" role="group" aria-labelledby="priv-title">
    <?= csrf_field() ?>
    <button type="submit" name="hide" value="0" aria-pressed="<?= $privacy ? 'false' : 'true' ?>"><?= e(t('notify.privacy.show')) ?></button>
    <button type="submit" name="hide" value="1" aria-pressed="<?= $privacy ? 'true' : 'false' ?>"><?= e(t('notify.privacy.hide')) ?></button>
  </form>
</section>

<section class="panel" aria-labelledby="cron-title">
  <h2 class="panel__title" id="cron-title"><?= e(t('notify.cron.title')) ?></h2>
  <p class="panel__text"><?= e(t('notify.cron.about')) ?></p>
  <p class="panel__text"><b><?= e(t('notify.cron.command')) ?></b></p>
  <pre class="code-block"><code><?= e('*/15 * * * * ' . $cronCommand) ?></code></pre>
  <p class="panel__text"><b><?= e(t('notify.cron.ping')) ?></b></p>
  <pre class="code-block"><code><?= e($tickUrl) ?></code></pre>
  <p class="panel__text"><?= e(t('notify.cron.limits')) ?></p>
</section>
<script type="module" src="<?= e(asset('js/push.js')) ?>"></script>
