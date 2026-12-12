<?php
/** @var array{name: string, lang: string, timezone: string} $app */
/** @var list<string> $locales */
/** @var list<string> $timezones */
/** @var int $step */
?>
<form method="post" action="/setup/4" class="form">
  <?= csrf_field() ?>
  <label class="field">
    <span class="field__label"><?= e(t('setup.app.name')) ?></span>
    <input class="input" name="name" value="<?= e($app['name']) ?>" required maxlength="40">
  </label>
  <label class="field">
    <span class="field__label"><?= e(t('setup.app.lang')) ?></span>
    <select class="select" name="lang">
      <?php foreach ($locales as $code): ?>
        <option value="<?= e($code) ?>"<?= $code === $app['lang'] ? ' selected' : '' ?>><?= e(t('lang.' . $code)) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label class="field">
    <span class="field__label"><?= e(t('setup.app.timezone')) ?></span>
    <select class="select" name="timezone">
      <?php foreach ($timezones as $tz): ?>
        <option value="<?= e($tz) ?>"<?= $tz === $app['timezone'] ? ' selected' : '' ?>><?= e($tz) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <?php require __DIR__ . '/_nav.php'; ?>
</form>
