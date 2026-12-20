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
    <span class="password">
      <input id="account-password" class="input password__input" name="password" type="password" autocomplete="new-password" maxlength="1024" required<?= $email !== '' ? ' autofocus' : '' ?>>
      <button type="button" class="password__toggle" aria-controls="account-password" aria-pressed="false" hidden
              aria-label="<?= e(t('login.show_password')) ?>"
              data-password-toggle data-label-show="<?= e(t('login.show_password')) ?>" data-label-hide="<?= e(t('login.hide_password')) ?>">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle></svg>
      </button>
    </span></label>
  <p class="panel__hint"><?= e(t('accounts.session_only')) ?></p>
  <button class="btn btn--primary" type="submit"><?= e(t('accounts.add')) ?></button>
</form>
<script type="module" src="<?= e(asset('js/password-toggle.js')) ?>"></script>
