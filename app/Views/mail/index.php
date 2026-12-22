<?php
/** @var \App\Models\Folder $folder */
/** @var string $tab */
/** @var string $filter */
/** @var string $today */
/** @var int $inboxUnread */
/** @var string $listUrl */
/** @var bool $selecting */
/** @var array{key: string, count: int, name: string}|null $notice */
/** @var list<\App\Models\Folder> $folders */
/** @var int $outbox */
$heading = $tab === 'starred' ? t('nav.starred') : $folder->label();
?>
<?php
if ($tab !== 'folders') {
    $topTitle = $heading;
    $topSub = e($today) . ($inboxUnread > 0 && $tab === 'inbox' ? ' · <b class="app-header__new">' . e(t('inbox.new_count', ['count' => $inboxUnread])) . '</b>' : '');
    $topAction = '<a class="topbar__refresh" href="' . e($listUrl) . '" aria-label="' . e(t('inbox.refresh')) . '" title="' . e(t('inbox.refresh')) . '" data-refresh>' . icon('refresh', 18) . '</a>';
    require __DIR__ . '/../partials/topbar.php';
}
?>
<header class="app-header<?= $tab === 'folders' ? '' : ' app-header--wide' ?>">
  <?php if ($folder->role === 'inbox' && $tab === 'inbox'): ?>
    <?php $logoSize = 56; require __DIR__ . '/../partials/logo.php'; ?>
  <?php elseif ($tab === 'folders'): ?>
    <a class="icon-btn icon-btn--flat" href="/folders" aria-label="<?= e(t('mail.back_to_folders')) ?>"><?= icon('back', 22) ?></a>
  <?php endif; ?>
  <div class="app-header__text">
    <h1 class="app-header__title"><?= e($heading) ?></h1>
    <p class="app-header__sub"><?= e($today) ?><?php if ($inboxUnread > 0 && $tab === 'inbox'): ?> · <b class="app-header__new"><?= e(t('inbox.new_count', ['count' => $inboxUnread])) ?></b><?php endif; ?></p>
  </div>
  <a class="icon-btn" href="<?= e($listUrl) ?>" aria-label="<?= e(t('inbox.refresh')) ?>" title="<?= e(t('inbox.refresh')) ?>" data-refresh><?= icon('refresh', 22) ?></a>
  <a class="icon-btn app-header__settings" href="/settings" aria-label="<?= e(t('nav.settings')) ?>" title="<?= e(t('nav.settings')) ?>"><?= icon('settings', 22) ?></a>
</header>

<form class="search-form search-form--inline" method="get" action="/search" role="search">
  <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
  <div class="search-field">
    <?= icon('search', 20) ?>
    <label class="sr-only" for="search-q"><?= e(t('search.placeholder')) ?></label>
    <input id="search-q" name="q" type="search" maxlength="200" placeholder="<?= e(t('search.placeholder')) ?>">
  </div>
</form>

<?php if ($notice !== null): ?>
  <p class="toast" role="status" data-toast><?= e(t('mail.done.' . $notice['key'], ['count' => $notice['count'], 'name' => $notice['name']])) ?></p>
<?php endif; ?>

<?php if ($outbox > 0): ?>
  <a class="outbox-card" href="/outbox"><?= icon('send', 20) ?><span><?= e(t('outbox.waiting', ['count' => $outbox])) ?></span><span class="outbox-card__go"><?= e(t('outbox.open')) ?></span></a>
<?php endif; ?>

<div class="mail-region" data-mail-region data-msg-error="<?= e(t('mail.error.action')) ?>" data-msg-new="<?= e(t('mail.new_mail')) ?>" data-msg-show="<?= e(t('mail.show_new')) ?>" data-msg-checked="<?= e(t('inbox.last_check', ['time' => '{time}'])) ?>">
<?php require __DIR__ . '/region.php'; ?>
</div>

<?php $mode = 'list'; require __DIR__ . '/bulkbar.php'; ?>
<?php if ($selecting): ?><span hidden data-start-selecting></span><?php endif; ?>
