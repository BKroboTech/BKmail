<?php
/** @var list<\App\Models\Folder> $folders */
/** @var array{used: int, limit: int}|null $quota */
$icons = ['inbox' => 'inbox', 'drafts' => 'edit', 'sent' => 'send', 'archive' => 'archive', 'junk' => 'alert', 'trash' => 'trash'];
?>
<ul class="sidebar__folders" role="list" data-folders>
  <?php foreach ($folders as $folder): ?>
    <?php if (!$folder->selectable) { continue; } ?>
    <?php $href = $folder->role === 'inbox' ? '/' : '/?' . http_build_query(['folder' => $folder->path]); ?>
    <li class="sidebar__item sidebar__item--d<?= e(min($folder->depth, 3)) ?>">
      <a class="sidebar__link" href="<?= e($href) ?>">
        <?= icon($icons[$folder->role ?? ''] ?? 'folder', 20) ?>
        <span class="sidebar__name"><?= e($folder->label()) ?></span>
        <?php if ($folder->unread > 0): ?>
          <span class="sidebar__count"><?= e($folder->unread) ?><span class="sr-only"> <?= e(t('mail.unread')) ?></span></span>
        <?php endif; ?>
      </a>
    </li>
    <?php if ($folder->role === 'inbox'): ?>
      <li class="sidebar__item"><a class="sidebar__link" href="/starred"><?= icon('star', 20) ?><span class="sidebar__name"><?= e(t('nav.starred')) ?></span></a></li>
    <?php endif; ?>
  <?php endforeach; ?>
  <li class="sidebar__item"><a class="sidebar__link" href="/calendar"><?= icon('calendar', 20) ?><span class="sidebar__name"><?= e(t('nav.calendar')) ?></span></a></li>
</ul>
<?php if ($quota !== null): ?>
  <span hidden data-quota><?= e(t('desk.quota', ['used' => format_bytes($quota['used'] * 1024), 'limit' => format_bytes($quota['limit'] * 1024)])) ?></span>
<?php endif; ?>
