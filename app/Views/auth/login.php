<?php
/** @var string $email */
/** @var bool $remember */
/** @var string|null $error */
/** @var string|null $notice */
/** @var int $retry */
/** @var string $domain */
?>
<div class="auth__hero">
  <?php require __DIR__ . '/../partials/logo.php'; ?>
  <h1 class="auth__title"><?= e(t('login.title')) ?></h1>
  <p class="auth__subtitle"><?= e($domain !== '' ? t('login.subtitle', ['domain' => $domain]) : t('login.subtitle_plain')) ?></p>
</div>

<form method="post" action="/login" class="auth-card" data-login-form>
  <?= csrf_field() ?>
  <?php if (!empty($notice)): ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
  <?php endif; ?>
  <?php if (!empty($error)): ?>
    <p class="alert alert--error" role="alert"<?= $retry > 0 ? ' data-lock' : '' ?>>
      <?php if ($retry > 0): ?>
        <?= e(t('login.error.locked_before')) ?> <span data-countdown="<?= e($retry) ?>"><?= e(\App\Controllers\AuthController::duration($retry)) ?></span><?= e(t('login.error.locked_after')) ?>
      <?php else: ?>
        <?= e($error) ?>
      <?php endif; ?>
    </p>
  <?php endif; ?>

  <label for="email" class="auth-card__label"><?= e(t('login.email')) ?></label>
  <input id="email" name="email" type="email" class="input input--lg" value="<?= e($email) ?>"
         autocomplete="username" autocapitalize="none" spellcheck="false" inputmode="email" maxlength="191" required<?= $email === '' ? ' autofocus' : '' ?>>

  <label for="password" class="auth-card__label auth-card__label--gap"><?= e(t('login.password')) ?></label>
  <div class="password">
    <input id="password" name="password" type="password" class="input input--lg password__input"
           autocomplete="current-password" maxlength="1024" required<?= $email !== '' ? ' autofocus' : '' ?>>
    <button type="button" class="password__toggle" aria-controls="password" aria-pressed="false" hidden
            aria-label="<?= e(t('login.show_password')) ?>"
            data-password-toggle data-label-show="<?= e(t('login.show_password')) ?>" data-label-hide="<?= e(t('login.hide_password')) ?>">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle></svg>
    </button>
  </div>

  <label class="auth-card__remember">
    <input type="checkbox" name="remember" value="1"<?= $remember ? ' checked' : '' ?>>
    <?= e(t('login.remember')) ?>
  </label>
  <p class="auth-card__hint"><?= e(t('login.remember_hint')) ?></p>

  <button class="btn btn--primary btn--block btn--lg" type="submit" data-login-submit data-busy="<?= e(t('login.busy')) ?>"<?= $retry > 0 ? ' disabled' : '' ?>>
    <span data-label><?= e(t('login.submit')) ?></span>
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"></path></svg>
  </button>
</form>

<p class="auth__note">
  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"></rect><path d="M8 11V7a4 4 0 0 1 8 0v4"></path></svg>
  <span><?= e(t('login.note')) ?></span>
</p>
