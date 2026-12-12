<?php
/** @var array{host: string, port: string, name: string, user: string, prefix: string} $db */
/** @var bool $hasPassword */
/** @var int $step */
?>
<form method="post" action="/setup/2" class="form" autocomplete="off">
  <?= csrf_field() ?>
  <div class="form__row form__row--2">
    <label class="field">
      <span class="field__label"><?= e(t('setup.db.host')) ?></span>
      <input class="input" name="host" value="<?= e($db['host']) ?>" required maxlength="253">
    </label>
    <label class="field field--small">
      <span class="field__label"><?= e(t('setup.db.port')) ?></span>
      <input class="input" name="port" value="<?= e($db['port']) ?>" inputmode="numeric" pattern="[0-9]{1,5}" required>
    </label>
  </div>
  <label class="field">
    <span class="field__label"><?= e(t('setup.db.name')) ?></span>
    <input class="input" name="name" value="<?= e($db['name']) ?>" required maxlength="64">
  </label>
  <label class="field">
    <span class="field__label"><?= e(t('setup.db.user')) ?></span>
    <input class="input" name="user" value="<?= e($db['user']) ?>" required maxlength="80">
  </label>
  <label class="field">
    <span class="field__label"><?= e(t('setup.db.password')) ?></span>
    <input class="input" type="password" name="password" autocomplete="new-password">
    <?php if ($hasPassword): ?>
      <input type="hidden" name="keep_password" value="1">
      <span class="field__help"><?= e(t('setup.keep_password')) ?></span>
    <?php endif; ?>
  </label>
  <label class="field">
    <span class="field__label"><?= e(t('setup.db.prefix')) ?></span>
    <input class="input" name="prefix" value="<?= e($db['prefix']) ?>" required maxlength="16" pattern="[a-z][a-z0-9_]{0,15}">
    <span class="field__help"><?= e(t('setup.db.prefix_help')) ?></span>
  </label>
  <p class="hint"><?= e(t('setup.db.help')) ?></p>
  <?php $submitLabel = t('setup.db.submit'); require __DIR__ . '/_nav.php'; ?>
</form>
