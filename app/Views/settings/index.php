<?php
/** @var string $email */
/** @var string $theme */
/** @var string $signature */
/** @var bool $saved */
$locale = \App\Core\App::i18n()->locale();
?>
<header class="app-header app-header--plain">
  <div class="app-header__text">
    <h1 class="app-header__title"><?= e(t('settings.title')) ?></h1>
    <p class="app-header__sub"><?= e($email) ?></p>
  </div>
</header>

<section class="panel" aria-labelledby="appearance">
  <h2 class="panel__title" id="appearance"><?= e(t('settings.appearance')) ?></h2>
  <div class="panel__row">
    <span class="panel__label" id="theme-label"><?= e(t('settings.theme')) ?></span>
    <form method="post" action="/theme" class="segmented" role="group" aria-labelledby="theme-label">
      <?= csrf_field() ?>
      <input type="hidden" name="back" value="/settings">
      <?php foreach (\App\Models\UserPrefs::THEMES as $option): ?>
        <button type="submit" name="theme" value="<?= e($option) ?>" aria-pressed="<?= $option === $theme ? 'true' : 'false' ?>"><?= e(t('theme.' . $option)) ?></button>
      <?php endforeach; ?>
    </form>
  </div>
  <div class="panel__row">
    <span class="panel__label" id="lang-label"><?= e(t('settings.language')) ?></span>
    <nav class="segmented" aria-labelledby="lang-label">
      <?php foreach (\App\Core\I18n::LOCALES as $code): ?>
        <a href="/settings?lang=<?= e($code) ?>" lang="<?= e($code) ?>"<?= $code === $locale ? ' aria-current="true"' : '' ?>><?= e(t('lang.' . $code)) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
</section>

<section class="panel" aria-labelledby="signature">
  <h2 class="panel__title" id="signature"><?= e(t('settings.signature')) ?></h2>
  <form method="post" action="/settings/signature" class="stack">
    <?= csrf_field() ?>
    <label class="sr-only" for="signature-text"><?= e(t('settings.signature')) ?></label>
    <textarea id="signature-text" name="signature" class="input textarea" rows="4" maxlength="2000" placeholder="<?= e(t('settings.signature_hint')) ?>"><?= e($signature) ?></textarea>
    <div class="panel__row">
      <?php if ($saved): ?><span class="hint" role="status"><?= e(t('settings.saved')) ?></span><?php else: ?><span></span><?php endif; ?>
      <button type="submit" class="btn btn--primary"><?= e(t('common.save')) ?></button>
    </div>
  </form>
</section>

<section class="panel panel--list">
  <form method="post" action="/logout">
    <?= csrf_field() ?>
    <button type="submit" class="panel__link panel__link--danger"><?= icon('logout', 20) ?><?= e(t('settings.logout')) ?></button>
  </form>
</section>

<p class="hint hint--center"><?= e(t('settings.more_later')) ?></p>
