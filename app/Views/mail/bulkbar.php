<?php
/**
 * Selection bar of every message list (SPEC §8.2, §9A). Used by the folder lists
 * ($mode = 'list', one folder) and by search results ($mode = 'search', items from
 * several folders).
 *
 * @var string $mode
 * @var \App\Models\Folder $folder
 * @var string $listUrl
 * @var list<\App\Models\Folder> $folders
 * @var string $filter
 * @var \App\Models\MessagePage|null $page
 * @var array<int, array{id: int, name: string, color: int}>|null $labels
 */
$search = $mode === 'search';
$total = !$search && isset($page) ? $page->total : 0;
$trashed = in_array('trash', array_map(static fn ($f) => $f->role, $folders), true);
$purge = !$search && ($folder->role === 'trash' || !$trashed);
?>
<form id="bulk" class="bulkbar" method="post" action="/mail/action" data-bulk aria-label="<?= e(t('mail.bulk.label')) ?>" data-msg-undo="<?= e(t('mail.undo')) ?>" data-msg-delete="<?= e(t('mail.done.delete', ['count' => '{count}'])) ?>" data-msg-move="<?= e(t('mail.done.move', ['count' => '{count}'])) ?>" data-msg-archive="<?= e(t('mail.done.archive', ['count' => '{count}'])) ?>" data-msg-spam="<?= e(t('mail.done.spam', ['count' => '{count}'])) ?>" data-msg-notspam="<?= e(t('mail.done.notspam', ['count' => '{count}'])) ?>">
  <?= csrf_field() ?>
  <?php if (!$search): ?><input type="hidden" name="folder" value="<?= e($folder->path) ?>"><?php endif; ?>
  <input type="hidden" name="back" value="<?= e($listUrl) ?>">
  <input type="hidden" name="filter" value="<?= e($filter) ?>">
  <input type="hidden" name="scope" value="" data-scope-field>
  <div class="bulkbar__head">
    <label class="bulkbar__all"><input type="checkbox" data-select-all><span><?= e(t('mail.bulk.select_all')) ?></span></label>
    <span class="bulkbar__count" data-bulk-count aria-live="polite" data-template="<?= e(t('mail.bulk.selected', ['count' => '{count}'])) ?>" data-template-all="<?= e(t('mail.bulk.selected_all', ['count' => '{count}'])) ?>"><?= e(t('mail.bulk.hint')) ?></span>
    <a class="bulkbar__close" href="<?= e($listUrl) ?>" data-bulk-cancel><?= e(t('common.cancel')) ?></a>
  </div>
  <?php if ($total > 0): ?>
    <p class="bulkbar__scope" data-scope-banner hidden data-total="<?= e($total) ?>">
      <span><?= e(t('mail.bulk.scope_hint')) ?></span>
      <button type="button" data-scope-all><?= e(t('mail.bulk.scope_all', ['count' => $total])) ?></button>
    </p>
  <?php endif; ?>
  <div class="bulkbar__actions">
    <button type="submit" name="action" value="read"><?= icon('mail-open', 20) ?><span><?= e(t('mail.action.read')) ?></span></button>
    <button type="submit" name="action" value="unread"><?= icon('mail', 20) ?><span><?= e(t('mail.action.unread')) ?></span></button>
    <button type="submit" name="action" value="star"><?= icon('star', 20) ?><span><?= e(t('mail.action.star')) ?></span></button>
    <?php if ($search || $folder->role !== 'archive'): ?>
      <button type="submit" name="action" value="archive" data-undoable><?= icon('folder', 20) ?><span><?= e(t('mail.action.archive')) ?></span></button>
    <?php endif; ?>
    <?php if (!$search && $folder->role === 'junk'): ?>
      <button type="submit" name="action" value="notspam" data-undoable><?= icon('inbox', 20) ?><span><?= e(t('mail.action.notspam')) ?></span></button>
    <?php else: ?>
      <button type="submit" name="action" value="spam" data-undoable><?= icon('alert', 20) ?><span><?= e(t('mail.action.spam')) ?></span></button>
    <?php endif; ?>
    <button type="submit" name="action" value="delete" class="bulkbar__danger" data-undoable<?= $purge ? ' data-confirm="' . e(t('mail.confirm_purge')) . '"' : ($search ? ' data-confirm="' . e(t('mail.confirm_delete_search')) . '"' : '') ?>><?= icon('trash', 20) ?><span><?= e(t('mail.action.delete')) ?></span></button>
    <?php if ($purge || $search): ?><input type="hidden" name="confirm" value="0" data-confirm-field><?php endif; ?>
  </div>
  <?php if (!empty($labels)): ?>
    <div class="bulkbar__move">
      <label class="sr-only" for="label-target"><?= e(t('labels.choose')) ?></label>
      <select id="label-target" name="label" class="input">
        <?php foreach ($labels as $label): ?><option value="<?= e($label['id']) ?>"><?= e($label['name']) ?></option><?php endforeach; ?>
      </select>
      <button type="submit" name="action" value="label" class="btn btn--ghost"><?= e(t('labels.add')) ?></button>
      <button type="submit" name="action" value="unlabel" class="btn btn--ghost"><?= e(t('labels.remove')) ?></button>
    </div>
  <?php endif; ?>
  <div class="bulkbar__move">
    <label class="sr-only" for="move-target"><?= e(t('mail.action.move_to')) ?></label>
    <select id="move-target" name="target" class="input">
      <option value=""><?= e(t('mail.action.move_to')) ?></option>
      <?php foreach ($folders as $option): ?>
        <?php if ($option->selectable && ($search || $option->path !== $folder->path)): ?>
          <option value="<?= e($option->path) ?>"><?= e(str_repeat('  ', $option->depth) . $option->label()) ?></option>
        <?php endif; ?>
      <?php endforeach; ?>
    </select>
    <button type="submit" name="action" value="move" class="btn btn--ghost" data-undoable><?= e(t('mail.action.move')) ?></button>
  </div>
</form>
