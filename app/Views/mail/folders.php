<?php
/** @var list<\App\Models\Folder> $folders */
/** @var string $email */
/** @var bool $edit */
/** @var array{key: string, count: int, name: string}|null $notice */
use App\Services\FolderPaths;

$icons = ['inbox' => 'inbox', 'drafts' => 'edit', 'sent' => 'send', 'archive' => 'archive', 'junk' => 'alert', 'trash' => 'trash'];
?>
<?php
$topTitle = t('nav.folders');
$topSub = e($email);
$topAction = '<a class="chip chip--soft" href="' . ($edit ? '/folders' : '/folders?edit=1') . '">' . e(t($edit ? 'folders.done' : 'folders.edit')) . '</a>';
require __DIR__ . '/../partials/topbar.php';
?>
<header class="app-header app-header--plain app-header--wide">
  <div class="app-header__text">
    <h1 class="app-header__title"><?= e(t('nav.folders')) ?></h1>
    <p class="app-header__sub"><?= e($email) ?></p>
  </div>
  <a class="chip chip--soft" href="<?= $edit ? '/folders' : '/folders?edit=1' ?>"><?= e(t($edit ? 'folders.done' : 'folders.edit')) ?></a>
  <a class="icon-btn app-header__settings" href="/settings" aria-label="<?= e(t('nav.settings')) ?>" title="<?= e(t('nav.settings')) ?>"><?= icon('settings', 22) ?></a>
</header>
<?php if ($notice !== null): ?>
  <p class="toast" role="status" data-toast><?= e(t('mail.done.' . $notice['key'], ['name' => $notice['name'], 'count' => $notice['count']])) ?></p>
<?php endif; ?>

<?php if ($edit): ?>
<section class="list-card folder-new" aria-labelledby="folder-new-title">
  <div class="list-card__head"><h2 class="list-card__title" id="folder-new-title"><?= e(t('folders.new')) ?></h2></div>
  <form class="folder-form" method="post" action="/folders/create">
    <?= csrf_field() ?>
    <label class="sr-only" for="folder-new-name"><?= e(t('folders.name')) ?></label>
    <input id="folder-new-name" class="input" name="name" type="text" maxlength="<?= FolderPaths::MAX_NAME ?>" required placeholder="<?= e(t('folders.name')) ?>">
    <label class="sr-only" for="folder-new-parent"><?= e(t('folders.parent')) ?></label>
    <select id="folder-new-parent" class="input" name="parent">
      <option value=""><?= e(t('folders.top_level')) ?></option>
      <?php foreach ($folders as $option): ?>
        <?php if ($option->selectable && $option->role === null && strtoupper($option->path) !== 'INBOX'): ?>
          <option value="<?= e($option->path) ?>"><?= e(str_repeat('  ', $option->depth) . $option->name) ?></option>
        <?php endif; ?>
      <?php endforeach; ?>
    </select>
    <button class="btn btn--primary" type="submit"><?= e(t('folders.create')) ?></button>
  </form>
  <p class="folder-hint"><?= e(t('folders.rules', ['max' => FolderPaths::MAX_NAME])) ?></p>
</section>
<?php endif; ?>

<nav class="list-card folder-list" aria-label="<?= e(t('nav.folders')) ?>">
  <ul class="mail-rows" role="list">
    <?php foreach ($folders as $folder): ?>
      <?php $own = $folder->role === null && strtoupper($folder->path) !== 'INBOX' && $folder->selectable; ?>
      <li class="folder-row folder-row--d<?= e($folder->depth) ?>">
        <?php $inner = '<span class="folder-row__icon">' . icon($icons[$folder->role ?? ''] ?? 'folder', 20) . '</span><span class="folder-row__name">' . e($folder->label()) . '</span>'; ?>
        <?php if ($folder->selectable): ?>
          <a class="folder-row__link" href="/?<?= e(http_build_query(['folder' => $folder->path])) ?>">
            <?= $inner ?>
            <?php if ($folder->unread > 0): ?>
              <span class="chip chip--count"><?= e($folder->unread) ?><span class="sr-only"> <?= e(t('mail.unread')) ?></span></span>
            <?php else: ?>
              <span class="folder-row__total"><?= e($folder->total) ?></span>
            <?php endif; ?>
          </a>
        <?php else: ?>
          <span class="folder-row__link folder-row__link--plain"><?= $inner ?></span>
        <?php endif; ?>
        <?php if ($edit && $own): ?>
          <div class="folder-row__edit">
            <form class="folder-form" method="post" action="/folders/rename">
              <?= csrf_field() ?>
              <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
              <label class="sr-only" for="rename-<?= e(md5($folder->path)) ?>"><?= e(t('folders.rename_to')) ?></label>
              <input id="rename-<?= e(md5($folder->path)) ?>" class="input" name="name" type="text" maxlength="<?= FolderPaths::MAX_NAME ?>" value="<?= e($folder->name) ?>" required>
              <button class="btn btn--ghost" type="submit"><?= e(t('folders.rename')) ?></button>
            </form>
            <form method="post" action="/folders/delete" data-confirm-form="<?= e(t('folders.confirm_delete', ['name' => $folder->name, 'count' => $folder->total])) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
              <input type="hidden" name="confirm" value="1">
              <button class="btn btn--ghost btn--danger" type="submit"><?= icon('trash', 18) ?><span><?= e(t('folders.delete')) ?></span></button>
            </form>
          </div>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</nav>
