<?php
/** @var string $title */
/** @var string|null $saved */
/** @var string|null $error */
/** @var string $email */
/** @var string $domain */
?>
<?php require __DIR__ . '/_header.php'; ?>
<?php if ($error !== null): ?>
  <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<p class="panel__text"><?= e(t('accounts.about')) ?></p>
<form class="rule-form" method="post" action="/account/add">
  <?= csrf_field() ?>
  <label class="field"><span><?= e(t('login.email')) ?></span>
    <input class="input" name="email" type="email" value="<?= e($email) ?>" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="191" required<?= $email === '' ? ' autofocus' : '' ?>
           placeholder="<?= e($domain !== '' ? 'ad@' . $domain : '') ?>"></label>
  <label class="field"><span><?= e(t('login.password')) ?></span>
    <input class="input" name="password" type="password" autocomplete="new-password" maxlength="1024" required<?= $email !== '' ? ' autofocus' : '' ?>></label>
  <p class="panel__hint"><?= e(t('accounts.session_only')) ?></p>
  <button class="btn btn--primary" type="submit"><?= e(t('accounts.add')) ?></button>
</form>
