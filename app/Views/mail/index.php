<?php
/** @var \App\Models\Folder $folder */
/** @var string $tab */
/** @var string $filter */
/** @var string $today */
/** @var int $inboxUnread */
/** @var string $listUrl */
/** @var bool $selecting */
/** @var array{key: string, count: int}|null $notice */
/** @var list<\App\Models\Folder> $folders */
$heading = $tab === 'starred' ? t('nav.starred') : $folder->label();
?>
<header class="app-header">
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
  <p class="toast" role="status" data-toast><?= e(t('mail.done.' . $notice['key'], ['count' => $notice['count']])) ?></p>
<?php endif; ?>

<div class="mail-region" data-mail-region data-msg-error="<?= e(t('mail.error.action')) ?>" data-msg-new="<?= e(t('mail.new_mail')) ?>" data-msg-show="<?= e(t('mail.show_new')) ?>" data-msg-checked="<?= e(t('inbox.last_check', ['time' => '{time}'])) ?>">
<?php require __DIR__ . '/region.php'; ?>
</div>

<form id="bulk" class="bulkbar" method="post" action="/mail/action" data-bulk aria-label="<?= e(t('mail.bulk.label')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
  <input type="hidden" name="back" value="<?= e($listUrl) ?>">
  <div class="bulkbar__head">
    <span class="bulkbar__count" data-bulk-count aria-live="polite" data-template="<?= e(t('mail.bulk.selected', ['count' => '{count}'])) ?>"><?= e(t('mail.bulk.hint')) ?></span>
    <a class="bulkbar__close" href="<?= e($listUrl) ?>" data-bulk-cancel><?= e(t('common.cancel')) ?></a>
  </div>
  <div class="bulkbar__actions">
    <button type="submit" name="action" value="read"><?= icon('mail-open', 20) ?><span><?= e(t('mail.action.read')) ?></span></button>
    <button type="submit" name="action" value="unread"><?= icon('mail', 20) ?><span><?= e(t('mail.action.unread')) ?></span></button>
    <button type="submit" name="action" value="star"><?= icon('star', 20) ?><span><?= e(t('mail.action.star')) ?></span></button>
    <?php if ($folder->role === 'junk'): ?>
      <button type="submit" name="action" value="notspam"><?= icon('inbox', 20) ?><span><?= e(t('mail.action.notspam')) ?></span></button>
    <?php else: ?>
      <button type="submit" name="action" value="spam"><?= icon('alert', 20) ?><span><?= e(t('mail.action.spam')) ?></span></button>
    <?php endif; ?>
    <?php $purge = $folder->role === 'trash' || !in_array('trash', array_map(static fn ($f) => $f->role, $folders), true); ?>
    <button type="submit" name="action" value="delete" class="bulkbar__danger"<?= $purge ? ' data-confirm="' . e(t('mail.confirm_purge')) . '"' : '' ?>><?= icon('trash', 20) ?><span><?= e(t('mail.action.delete')) ?></span></button>
    <?php if ($purge): ?><input type="hidden" name="confirm" value="0" data-confirm-field><?php endif; ?>
  </div>
  <div class="bulkbar__move">
    <label class="sr-only" for="move-target"><?= e(t('mail.action.move_to')) ?></label>
    <select id="move-target" name="target" class="input">
      <option value=""><?= e(t('mail.action.move_to')) ?></option>
      <?php foreach ($folders as $option): ?>
        <?php if ($option->selectable && $option->path !== $folder->path): ?>
          <option value="<?= e($option->path) ?>"><?= e(str_repeat('  ', $option->depth) . $option->label()) ?></option>
        <?php endif; ?>
      <?php endforeach; ?>
    </select>
    <button type="submit" name="action" value="move" class="btn btn--ghost"><?= e(t('mail.action.move')) ?></button>
  </div>
</form>
<?php if ($selecting): ?><span hidden data-start-selecting></span><?php endif; ?>
