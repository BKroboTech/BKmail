<?php
/**
 * Shared phone top bar of Inbox, Starred and Folders (SPEC 9H): icon and title, language
 * picker, theme buttons and the second row with the date or address and the actions.
 *
 * @var string $topTitle   plain text
 * @var string $topSub     already escaped HTML
 * @var string $topAction  already escaped HTML placed before the Settings button
 */

use App\Core\App;
use App\Core\I18n;

$topPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$topQuery = array_filter($_GET, static fn ($value, $key): bool => is_string($value) && $key !== 'lang', ARRAY_FILTER_USE_BOTH);
$topBack = $topPath . ($topQuery === [] ? '' : '?' . http_build_query($topQuery));
$topLocale = App::i18n()->locale();
$topTheme = App::theme();
?>
<header class="topbar--tabs">
  <div class="topbar__row">
    <img class="topbar__icon" src="<?= e(asset('icons/icon-192.png')) ?>" width="44" height="44" alt="">
    <div class="topbar__tools">
      <form class="lang-pick" method="get" action="<?= e($topPath) ?>">
        <?php foreach ($topQuery as $key => $value): ?>
          <input type="hidden" name="<?= e((string) $key) ?>" value="<?= e($value) ?>">
        <?php endforeach; ?>
        <select class="lang-pick__select" name="lang" aria-label="<?= e(t('settings.language')) ?>" title="<?= e(t('settings.language')) ?>" data-autosubmit>
          <?php foreach (I18n::LOCALES as $code): ?>
            <option value="<?= e($code) ?>" lang="<?= e($code) ?>"<?= $code === $topLocale ? ' selected' : '' ?>><?= e(strtoupper($code)) ?></option>
          <?php endforeach; ?>
        </select>
        <noscript><button class="chip chip--soft" type="submit"><?= e(t('common.save')) ?></button></noscript>
      </form>
      <form class="theme-switch" method="post" action="/theme" role="group" aria-label="<?= e(t('settings.theme')) ?>" data-theme-switch>
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($topBack) ?>">
        <?php foreach (['auto' => 'monitor', 'light' => 'sun', 'dark' => 'moon'] as $theme => $themeIcon): ?>
          <button class="theme-switch__btn" type="submit" name="theme" value="<?= e($theme) ?>" aria-pressed="<?= $theme === $topTheme ? 'true' : 'false' ?>" aria-label="<?= e(t('theme.' . $theme)) ?>" title="<?= e(t('theme.' . $theme)) ?>"><?= icon($themeIcon, 18) ?></button>
        <?php endforeach; ?>
      </form>
    </div>
    <h1 class="topbar__title"><?= e($topTitle) ?></h1>
  </div>
  <div class="topbar__row topbar__row--sub">
    <p class="topbar__sub"><?= $topSub ?></p>
    <?= $topAction ?>
    <a class="topbar__settings" href="/settings"><?= icon('settings', 18) ?><span><?= e(t('nav.settings')) ?></span></a>
  </div>
</header>
