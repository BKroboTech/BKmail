<?php
$account = (string) \App\Core\App::auth()->user(\App\Core\App::request());
?>
<aside class="sidebar" data-sidebar>
  <div class="sidebar__brand">
    <?php $logoSize = 48; require __DIR__ . '/logo.php'; ?>
    <span class="sidebar__brand-text">
      <span class="sidebar__title"><?= e(t('app.name')) ?></span>
      <span class="sidebar__email"><?= e($account) ?></span>
    </span>
  </div>
  <a class="btn sidebar__compose" href="/compose"><?= icon('plus', 20, 2.6) ?><?= e(t('nav.compose')) ?></a>
  <nav class="sidebar__nav" aria-label="<?= e(t('desk.folders')) ?>" data-sidebar-nav>
    <ul class="sidebar__folders" role="list" data-folders>
      <li class="sidebar__item"><a class="sidebar__link" href="/"><?= icon('inbox', 20) ?><span class="sidebar__name"><?= e(t('nav.inbox')) ?></span></a></li>
      <li class="sidebar__item"><a class="sidebar__link" href="/starred"><?= icon('star', 20) ?><span class="sidebar__name"><?= e(t('nav.starred')) ?></span></a></li>
      <li class="sidebar__item"><a class="sidebar__link" href="/folders"><?= icon('folder', 20) ?><span class="sidebar__name"><?= e(t('nav.folders')) ?></span></a></li>
      <li class="sidebar__item"><a class="sidebar__link" href="/calendar"><?= icon('calendar', 20) ?><span class="sidebar__name"><?= e(t('nav.calendar')) ?></span></a></li>
    </ul>
  </nav>
  <div class="sidebar__account">
    <span class="avatar avatar--nav" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($account, 0, 2))) ?></span>
    <span class="sidebar__account-text">
      <span class="sidebar__account-name"><?= e(explode('@', $account)[0]) ?></span>
      <span class="sidebar__quota" data-quota-slot></span>
    </span>
    <a class="icon-btn icon-btn--flat" href="/settings" aria-label="<?= e(t('nav.settings')) ?>" title="<?= e(t('nav.settings')) ?>"><?= icon('settings', 20) ?></a>
  </div>
</aside>
<div class="resizer" role="separator" aria-orientation="vertical" data-resize="side" aria-label="<?= e(t('desk.resize_side')) ?>" hidden></div>
