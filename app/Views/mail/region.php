<?php
/** @var \App\Models\Folder $folder */
/** @var string $tab */
/** @var string $filter */
/** @var string $checked */
/** @var array{unread: int, total: int, uidnext: int} $status */
/** @var array<int, array{id: int, name: string, color: int}> $labels */
/** @var \App\Models\MessagePage $page */
/** @var string $listUrl */
/** @var bool $selecting */
$latest = null;
foreach ($page->messages as $candidate) {
    if (!$candidate->seen) {
        $latest = $candidate;
        break;
    }
}
$statusUrl = '/mail/status?' . http_build_query(['folder' => $folder->path]);
?>
<div class="mail-list" data-mail-list data-status-url="<?= e($statusUrl) ?>" data-uidnext="<?= e($status['uidnext']) ?>" data-unread="<?= e($status['unread']) ?>" data-folder="<?= e($folder->path) ?>">
<?php if ($tab === 'inbox' && $status['unread'] > 0): ?>
  <section class="accent-card" aria-labelledby="unread-title">
    <div class="accent-card__top">
      <h2 class="accent-card__eyebrow" id="unread-title"><?= e(t('inbox.unread_eyebrow')) ?></h2>
      <span class="chip chip--nav" data-checked><?= e(t('inbox.last_check', ['time' => $checked])) ?></span>
    </div>
    <p class="accent-card__line"><span class="accent-card__count"><?= e($status['unread']) ?></span> <span class="accent-card__unit"><?= e(t('inbox.unread_unit', ['count' => $status['unread']])) ?></span></p>
    <?php if ($latest !== null): ?>
      <p class="accent-card__latest"><?= e(t('inbox.latest', ['from' => $latest->sender(), 'subject' => $latest->subject !== '' ? $latest->subject : t('mail.no_subject')])) ?></p>
    <?php endif; ?>
    <div class="accent-card__actions">
      <?php if ($filter === 'unread'): ?>
        <a class="btn btn--navy" href="/"><?= e(t('inbox.show_all')) ?></a>
      <?php else: ?>
        <a class="btn btn--navy" href="/?filter=unread"><?= e(t('inbox.show_unread')) ?></a>
      <?php endif; ?>
      <form method="post" action="/mail/action">
        <?= csrf_field() ?>
        <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
        <input type="hidden" name="back" value="<?= e($listUrl) ?>">
        <button type="submit" name="action" value="read_all" class="btn btn--outline-ink"><?= e(t('inbox.mark_all_read')) ?></button>
      </form>
    </div>
  </section>
<?php endif; ?>

<?php if ($tab !== 'starred'): ?>
  <nav class="filter-chips" aria-label="<?= e(t('mail.filter.label')) ?>">
    <?php foreach (['all', 'unread', 'flagged', 'attachment'] as $option): ?>
      <a class="chip<?= $filter === $option ? ' chip--active' : ' chip--soft' ?>" href="<?= e(\App\Controllers\MailboxController::listUrl($tab, $folder, $option)) ?>"<?= $filter === $option ? ' aria-current="true"' : '' ?>><?= e(t('mail.filter.' . $option)) ?></a>
    <?php endforeach; ?>
    <?php foreach ($labels as $label): ?>
      <a class="chip<?= $filter === 'label:' . $label['id'] ? ' chip--active' : ' chip--soft' ?>" href="<?= e(\App\Controllers\MailboxController::listUrl($tab, $folder, 'label:' . $label['id'])) ?>"<?= $filter === 'label:' . $label['id'] ? ' aria-current="true"' : '' ?>><span class="label-dot label-dot--<?= e($label['color']) ?>" aria-hidden="true"></span><?= e($label['name']) ?></a>
    <?php endforeach; ?>
  </nav>
<?php endif; ?>
<div class="mail-toolbar">
  <span class="mail-toolbar__info"><?= e(t('mail.total', ['count' => $page->total])) ?></span>
  <?php if ($page->total > 0 && in_array($folder->role, ['trash', 'junk'], true) && $tab !== 'starred'): ?>
    <form method="post" action="/mail/action" class="mail-toolbar__empty" data-confirm-form="<?= e(t('mail.confirm_empty.' . $folder->role, ['count' => $page->total])) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
      <input type="hidden" name="back" value="<?= e($listUrl) ?>">
      <input type="hidden" name="confirm" value="1">
      <button type="submit" name="action" value="empty" class="chip chip--danger"><?= icon('trash', 16) ?><span><?= e(t('mail.action.empty.' . $folder->role)) ?></span></button>
    </form>
  <?php endif; ?>
  <?php if ($page->total > 0): ?>
    <a class="mail-toolbar__select" href="<?= e(\App\Controllers\MailboxController::withQuery($listUrl, ['select' => 1])) ?>" data-select-toggle><?= e(t('mail.bulk.select')) ?></a>
  <?php endif; ?>
</div>

<?php if ($page->messages === []): ?>
  <section class="list-card">
    <div class="empty">
      <span class="empty__icon"><?= icon($filter === 'flagged' ? 'star' : 'inbox', 28) ?></span>
      <p class="empty__title"><?= e(t('mail.empty.' . $filter)) ?></p>
    </div>
  </section>
<?php else: ?>
  <div class="mail-groups" data-groups>
    <?php require __DIR__ . '/rows.php'; ?>
  </div>
<?php endif; ?>
</div>
