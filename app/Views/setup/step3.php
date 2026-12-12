<?php
/** @var array{imap_host: string, imap_port: string, imap_encryption: string, smtp_host: string, smtp_port: string, smtp_encryption: string, self_signed: bool, allowed_domains: string, test_email: string} $mail */
/** @var list<string> $encryptions */
/** @var int $step */
?>
<form method="post" action="/setup/3" class="form" autocomplete="off">
  <?= csrf_field() ?>
  <?php foreach (['imap', 'smtp'] as $kind): ?>
    <fieldset class="fieldset">
      <legend class="h3"><?= e(t('setup.mail.' . $kind)) ?></legend>
      <label class="field">
        <span class="field__label"><?= e(t('setup.mail.host')) ?></span>
        <input class="input" name="<?= e($kind) ?>_host" value="<?= e($mail[$kind . '_host']) ?>" placeholder="<?= e(t('setup.mail.host_placeholder')) ?>" required maxlength="253" autocapitalize="off" spellcheck="false">
      </label>
      <div class="form__row form__row--2 form__row--narrow-first">
        <label class="field field--small">
          <span class="field__label"><?= e(t('setup.mail.port')) ?></span>
          <input class="input" name="<?= e($kind) ?>_port" value="<?= e($mail[$kind . '_port']) ?>" inputmode="numeric" pattern="[0-9]{1,5}" required>
        </label>
        <label class="field">
          <span class="field__label"><?= e(t('setup.mail.encryption')) ?></span>
          <select class="select" name="<?= e($kind) ?>_encryption">
            <?php foreach ($encryptions as $enc): ?>
              <option value="<?= e($enc) ?>"<?= $enc === $mail[$kind . '_encryption'] ? ' selected' : '' ?>><?= e(t('setup.mail.encryption.' . $enc)) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
    </fieldset>
  <?php endforeach; ?>
  <p class="hint"><?= e(t('setup.mail.ports_help')) ?></p>

  <label class="check">
    <input type="checkbox" name="self_signed" value="1"<?= $mail['self_signed'] ? ' checked' : '' ?>>
    <span><?= e(t('setup.mail.self_signed')) ?></span>
  </label>
  <p class="alert alert--warn"><?= e(t('setup.mail.self_signed_help')) ?></p>

  <label class="field">
    <span class="field__label"><?= e(t('setup.mail.allowed_domains')) ?></span>
    <input class="input" name="allowed_domains" value="<?= e($mail['allowed_domains']) ?>" placeholder="<?= e(t('setup.mail.domains_placeholder')) ?>" required autocapitalize="off" spellcheck="false">
    <span class="field__help"><?= e(t('setup.mail.allowed_domains_help')) ?></span>
  </label>

  <fieldset class="fieldset">
    <legend class="h3"><?= e(t('setup.mail.test')) ?></legend>
    <p class="hint"><?= e(t('setup.mail.test_help')) ?></p>
    <label class="field">
      <span class="field__label"><?= e(t('setup.mail.test_email')) ?></span>
      <input class="input" type="email" name="test_email" value="<?= e($mail['test_email']) ?>" placeholder="<?= e(t('setup.mail.email_placeholder')) ?>" required autocomplete="off">
    </label>
    <label class="field">
      <span class="field__label"><?= e(t('setup.mail.test_password')) ?></span>
      <input class="input" type="password" name="test_password" required autocomplete="off">
    </label>
  </fieldset>
  <?php $submitLabel = t('setup.mail.submit'); require __DIR__ . '/_nav.php'; ?>
</form>
