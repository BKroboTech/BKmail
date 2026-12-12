<?php
/** @var list<\App\Models\Folder> $folders */
/** @var string $email */
$icons = ['inbox' => 'inbox', 'drafts' => 'edit', 'sent' => 'send', 'archive' => 'archive', 'junk' => 'alert', 'trash' => 'trash'];
?>
<header class="app-header app-header--plain">
  <div class="app-header__text">
    <h1 class="app-header__title"><?= e(t('nav.folders')) ?></h1>
    <p class="app-header__sub"><?= e($email) ?></p>
  </div>
</header>
<nav class="list-card folder-list" aria-label="<?= e(t('nav.folders')) ?>">
  <ul class="mail-rows" role="list">
    <?php foreach ($folders as $folder): ?>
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
      </li>
    <?php endforeach; ?>
  </ul>
</nav>
