<?php
/** @var list<array{id: int, name: string, browser: string, custom: string, when: string, added: string, until: string, current: bool}> $devices */
/** @var list<array{event: string, ok: bool, device: string, ip: string, when: string}> $events */
require __DIR__ . '/_header.php';
?>
<section class="panel" aria-labelledby="devices">
  <h2 class="panel__title" id="devices"><?= e(t('settings.devices')) ?></h2>
  <p class="hint hint--flush"><?= e(t('settings.devices_about')) ?></p>
  <?php if ($devices === []): ?>
    <p class="hint hint--flush"><?= e(t('settings.devices_empty')) ?></p>
  <?php else: ?>
    <ul class="settings-list" role="list">
      <?php foreach ($devices as $device): ?>
        <li class="settings-item settings-item--device">
          <span class="settings-item__text">
            <span class="settings-item__name"><?= e($device['name']) ?><?php if ($device['current']): ?> <span class="chip chip--soft"><?= e(t('settings.this_device')) ?></span><?php endif; ?></span>
            <?php if ($device['custom'] !== ''): ?><span class="settings-item__meta"><?= e($device['browser']) ?></span><?php endif; ?>
            <?php if ($device['added'] !== ''): ?><span class="settings-item__meta"><?= e(t('settings.device_added', ['time' => $device['added']])) ?></span><?php endif; ?>
            <?php if ($device['when'] !== ''): ?><span class="settings-item__meta"><?= e(t('settings.last_used', ['time' => $device['when']])) ?></span><?php endif; ?>
            <?php if ($device['until'] !== ''): ?><span class="settings-item__meta"><?= e(t('settings.device_until', ['time' => $device['until']])) ?></span><?php endif; ?>
            <details class="settings-rename">
              <summary><?= e(t('settings.rename')) ?></summary>
              <form method="post" action="/settings/devices/rename" class="settings-rename__form">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $device['id'] ?>">
                <input class="input" name="name" type="text" maxlength="60" value="<?= e($device['custom']) ?>" placeholder="<?= e(t('settings.rename_placeholder')) ?>" aria-label="<?= e(t('settings.rename')) ?>">
                <button type="submit" class="btn btn--outline"><?= e(t('common.save')) ?></button>
              </form>
            </details>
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
