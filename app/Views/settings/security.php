<?php
/** @var list<array{id: int, name: string, when: string, current: bool}> $devices */
/** @var list<array{event: string, ok: bool, device: string, ip: string, when: string}> $events */
require __DIR__ . '/_header.php';
?>
<section class="panel" aria-labelledby="devices">
  <h2 class="panel__title" id="devices"><?= e(t('settings.devices')) ?></h2>
  <?php if ($devices === []): ?>
    <p class="hint hint--flush"><?= e(t('settings.devices_empty')) ?></p>
  <?php else: ?>
    <ul class="settings-list" role="list">
      <?php foreach ($devices as $device): ?>
        <li class="settings-item">
          <span class="settings-item__text">
            <span class="settings-item__name"><?= e($device['name']) ?><?php if ($device['current']): ?> <span class="chip chip--soft"><?= e(t('settings.this_device')) ?></span><?php endif; ?></span>
            <?php if ($device['when'] !== ''): ?><span class="settings-item__meta"><?= e(t('settings.last_used', ['time' => $device['when']])) ?></span><?php endif; ?>
          </span>
          <form method="post" action="/settings/devices">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $device['id'] ?>">
            <button type="submit" class="btn btn--outline" aria-label="<?= e(t('settings.remove_named', ['name' => $device['name']])) ?>"><?= e(t('settings.remove')) ?></button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <details class="settings-confirm">
    <summary><?= icon('logout', 20) ?><?= e(t('settings.close_all')) ?></summary>
    <p class="hint hint--flush"><?= e(t('settings.close_all_help')) ?></p>
    <form method="post" action="/settings/sessions">
      <?= csrf_field() ?>
      <input type="hidden" name="confirm" value="1">
      <button type="submit" class="btn btn--danger"><?= e(t('settings.close_all_confirm')) ?></button>
    </form>
  </details>
</section>

<section class="panel" aria-labelledby="sign-ins">
  <h2 class="panel__title" id="sign-ins"><?= e(t('settings.sign_ins')) ?></h2>
  <?php if ($events === []): ?>
    <p class="hint hint--flush"><?= e(t('settings.sign_ins_empty')) ?></p>
  <?php else: ?>
    <ul class="settings-list" role="list">
      <?php foreach ($events as $event): ?>
        <li class="settings-item">
          <span class="settings-item__text">
            <span class="settings-item__name<?= $event['ok'] ? '' : ' settings-item__name--bad' ?>"><?= e(t('settings.event.' . $event['event'])) ?></span>
            <span class="settings-item__meta"><?= e($event['when']) ?> · <?= e($event['device']) ?> · <?= e($event['ip']) ?></span>
          </span>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
