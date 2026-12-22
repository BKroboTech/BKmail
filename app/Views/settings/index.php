<?php
/** @var string $email */
/** @var string $theme */
/** @var int $pageSize */
/** @var int $timeout */
/** @var string $signature */
/** @var int $senders */
/** @var int $devices */
/** @var string|null $lastUsed */
/** @var string $version */
/** @var string|null $saved */
/** @var int $undoDelay */
/** @var int $rules */
/** @var int $templates */
/** @var int $labelCount */
/** @var int $contactCount */
/** @var bool $autoReply */
use App\Models\UserPrefs;

$locale = \App\Core\App::i18n()->locale();
$row = static function (string $href, string $label, string $value): string {
    return '<a class="settings-row" href="' . e($href) . '"><span class="settings-row__label">' . e($label) . '</span>'
        . '<span class="settings-row__value">' . e($value) . '</span>'
        . '<span class="settings-row__chevron">' . icon('chevron', 18, 2.2) . '</span></a>';
};
$sessions = '';
if ($devices > 0) {
    $sessions = t('settings.devices_count', ['count' => $devices]) . ($lastUsed !== null ? ' · ' . t('settings.last_used_short', ['time' => $lastUsed]) : '');
}
?>
<header class="app-header app-header--plain">
  <div class="app-header__text">
    <h1 class="app-header__title"><?= e(t('settings.title')) ?></h1>
    <p class="app-header__sub"><?= e($email) ?></p>
  </div>
</header>

<?php if ($saved !== null): ?>
  <p class="toast" role="status" data-toast><?= e(t('settings.saved')) ?></p>
<?php endif; ?>

<section class="panel" aria-labelledby="appearance">
  <h2 class="panel__title" id="appearance"><?= e(t('settings.appearance')) ?></h2>
  <div class="panel__row">
    <span class="panel__label" id="theme-label"><?= e(t('settings.theme')) ?></span>
    <form method="post" action="/theme" class="segmented" role="group" aria-labelledby="theme-label">
      <?= csrf_field() ?>
      <input type="hidden" name="back" value="/settings">
      <?php foreach (UserPrefs::THEMES as $option): ?>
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

<section class="panel" aria-labelledby="mailbox">
  <h2 class="panel__title" id="mailbox"><?= e(t('settings.mailbox')) ?></h2>
  <div class="panel__row">
    <span class="panel__label" id="page-size-label"><?= e(t('settings.page_size')) ?></span>
    <form method="post" action="/settings/mailbox" class="segmented" role="group" aria-labelledby="page-size-label">
      <?= csrf_field() ?>
      <?php foreach (UserPrefs::PAGE_SIZES as $option): ?>
        <button type="submit" name="page_size" value="<?= $option ?>" aria-pressed="<?= $option === $pageSize ? 'true' : 'false' ?>"><?= $option ?></button>
      <?php endforeach; ?>
    </form>
  </div>
  <div class="panel__row">
    <span class="panel__label" id="timeout-label"><?= e(t('settings.timeout')) ?></span>
    <form method="post" action="/settings/mailbox" class="segmented" role="group" aria-labelledby="timeout-label">
      <?= csrf_field() ?>
      <?php foreach (UserPrefs::TIMEOUTS as $option): ?>
        <button type="submit" name="timeout" value="<?= $option ?>" aria-pressed="<?= $option === $timeout ? 'true' : 'false' ?>"><?= e(t('settings.minutes', ['count' => $option])) ?></button>
      <?php endforeach; ?>
    </form>
  </div>
  <div class="panel__row">
    <span class="panel__label" id="undo-label"><?= e(t('settings.undo')) ?></span>
    <form method="post" action="/settings/mailbox" class="segmented" role="group" aria-labelledby="undo-label">
      <?= csrf_field() ?>
      <?php foreach (UserPrefs::UNDO_DELAYS as $option): ?>
        <button type="submit" name="undo_delay" value="<?= $option ?>" aria-pressed="<?= $option === $undoDelay ? 'true' : 'false' ?>"><?= e(t('settings.undo.' . $option)) ?></button>
      <?php endforeach; ?>
    </form>
  </div>
  <p class="panel__hint"><?= e(t('settings.undo_hint')) ?></p>
</section>

<section class="panel panel--list">
  <?= $row('/settings/notifications', t('notify.title'), '') ?>
  <?= $row('/settings/rules', t('rules.title'), $rules > 0 ? (string) $rules : '') ?>
  <?= $row('/settings/templates', t('templates.title'), $templates > 0 ? (string) $templates : '') ?>
  <?= $row('/settings/labels', t('labels.title'), $labelCount > 0 ? (string) $labelCount : '') ?>
  <?= $row('/settings/contacts', t('contacts.title'), $contactCount > 0 ? (string) $contactCount : '') ?>
  <?= $row('/settings/calendar', t('calendar.accounts'), '') ?>
  <?= $row('/settings/autoreply', t('autoreply.title'), $autoReply ? t('settings.on') : '') ?>
  <?= $row('/settings/signature', t('settings.signature'), $signature) ?>
  <?= $row('/settings/images', t('settings.images'), $senders > 0 ? (string) $senders : '') ?>
  <?= $row('/settings/security', t('settings.security'), $sessions) ?>
  <?= $row('/settings/about', t('settings.about'), 'v' . $version) ?>
  <?php foreach (\App\Core\App::auth()->accounts() as $i => $account): ?>
    <?php if ($i === 0) { continue; } ?>
    <form method="post" action="/account/switch">
      <?= csrf_field() ?>
      <input type="hidden" name="email" value="<?= e($account) ?>">
      <button type="submit" class="panel__link"><?= icon('inbox', 20) ?><?= e(t('accounts.switch', ['email' => $account])) ?></button>
    </form>
  <?php endforeach; ?>
  <?= $row('/account/add', t('accounts.add'), '') ?>
  <button type="button" class="btn btn--outline shortcuts-open" data-shortcuts-open hidden><?= e(t('keys.title')) ?></button>
  <form method="post" action="/logout">
    <?= csrf_field() ?>
    <button type="submit" class="panel__link panel__link--danger"><?= icon('logout', 20) ?><?= e(t('settings.logout')) ?></button>
  </form>
</section>
