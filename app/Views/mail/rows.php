<?php
/** @var list<array{key: string, unread: int, messages: list<\App\Models\MessageSummary>}> $groups */
/** @var \App\Models\Folder $folder */
/** @var \App\Models\MessagePage $page */
/** @var int $now */
/** @var string $listUrl */
/** @var bool $selecting */
/** @var array<int, array{id: int, name: string, color: int}> $labels */
use App\Controllers\MailboxController;
use App\Core\DateFormat;
$threads = \App\Services\Thread::counts($page->messages);
?>
<?php foreach ($groups as $group): ?>
<section class="list-card mail-group" data-group="<?= e($group['key']) ?>" aria-label="<?= e(t('mail.group.' . $group['key'])) ?>">
  <div class="list-card__head">
    <h2 class="list-card__title"><?= e(t('mail.group.' . $group['key'])) ?></h2>
    <span class="list-card__meta" data-group-count><?= e(t('mail.group_unread', ['unread' => $group['unread'], 'total' => count($group['messages'])])) ?></span>
  </div>
  <ul class="mail-rows" role="list">
    <?php foreach ($group['messages'] as $m): ?>
      <?php
      $subject = $m->subject !== '' ? $m->subject : t('mail.no_subject');
      $href = '/message?' . http_build_query(['folder' => $folder->path, 'uid' => $m->uid]);
      ?>
      <li class="mail-item<?= $m->seen ? '' : ' is-unread' ?><?= $m->flagged ? ' is-flagged' : '' ?>" data-uid="<?= e($m->uid) ?>" data-swipe>
        <label class="mail-item__check<?= $selecting ? ' is-visible' : '' ?>">
          <input type="checkbox" name="uids[]" value="<?= e($m->uid) ?>" form="bulk" data-select>
          <span class="sr-only"><?= e(t('mail.bulk.select_one', ['subject' => $subject])) ?></span>
        </label>
        <a class="mail-row" href="<?= e($href) ?>">
          <span class="avatar<?= $m->warmAvatar() ? ' avatar--warm' : '' ?>" aria-hidden="true"><?= e($m->initials()) ?></span>
          <span class="mail-row__body">
            <span class="mail-row__top">
              <span class="mail-row__from"><?= e($m->sender() !== '' ? $m->sender() : t('mail.unknown_sender')) ?></span>
              <time class="mail-row__time" datetime="<?= e(gmdate('c', $m->date)) ?>"><?= e(DateFormat::listTime($m->date, $now)) ?></time>
            </span>
            <span class="mail-row__subject"><?= e($subject) ?><?php $n = $threads[\App\Services\Thread::normalize($m->subject)] ?? 0; if ($n > 1): ?> <span class="thread-badge" title="<?= e(t('mail.thread_badge', ['count' => $n])) ?>"><?= e($n) ?></span><?php endif; ?></span>
            <?php if ($m->labels !== [] && !empty($labels)): ?>
              <span class="mail-row__labels"><?php foreach ($m->labels as $id): ?><?php if (isset($labels[$id])): ?><span class="label-tag label-tag--<?= e($labels[$id]['color']) ?>"><?= e($labels[$id]['name']) ?></span><?php endif; ?><?php endforeach; ?></span>
            <?php endif; ?>
            <?php if ($m->preview !== ''): ?><span class="mail-row__preview"><?= e($m->preview) ?></span><?php endif; ?>
          </span>
          <span class="mail-row__meta">
            <?php if ($m->flagged): ?><span class="mail-row__star" title="<?= e(t('mail.starred')) ?>"><?= icon('star', 16) ?><span class="sr-only"><?= e(t('mail.starred')) ?></span></span><?php endif; ?>
            <?php if ($m->attachment): ?><span class="mail-row__clip" title="<?= e(t('mail.attachment')) ?>"><?= icon('clip', 16) ?><span class="sr-only"><?= e(t('mail.attachment')) ?></span></span><?php endif; ?>
            <span class="mail-row__dot"><?php if (!$m->seen): ?><span class="sr-only"><?= e(t('mail.unread')) ?></span><?php endif; ?></span>
          </span>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>
<?php if ($page->hasMore()): ?>
  <a class="more-link" href="<?= e(MailboxController::withQuery($listUrl, ['page' => $page->page + 1] + ($selecting ? ['select' => 1] : []))) ?>" data-more><?= e(t('mail.more')) ?></a>
<?php endif; ?>
