<?php
use App\Controllers\MessageController;

/** @var \App\Models\Folder $folder */
/** @var \App\Models\Message $message */
/** @var string $url */
/** @var string $listUrl */
/** @var string $view html | text */
/** @var bool $images */
/** @var bool $alwaysImages */
/** @var bool $remote */
/** @var string $bodyUrl */
/** @var string $textHtml */
/** @var string $when */
/** @var string $whenLong */
/** @var list<\App\Models\Folder> $folders */
/** @var \App\Models\Folder|null $trash */
/** @var \App\Models\Folder|null $junk */
/** @var array{key: string, count: int}|null $notice */
/** @var list<array{folder: \App\Models\Folder, summary: \App\Models\MessageSummary}> $thread */
/** @var array{title: string, start: int, end: int|null, allDay: bool, location: string, organizer: string}|null $event */
/** @var bool $zip */
/** @var array<int, array<string, mixed>> $calendars writable calendars for an invitation */
/** @var array<int, array{id: int, name: string, color: int}> $labels */
/** @var list<int> $snoozeDelays */
$from = $message->from;
$senderName = $from['name'] !== '' ? $from['name'] : ($from['email'] !== '' ? $from['email'] : t('mail.unknown_sender'));
$summary = new \App\Models\MessageSummary($message->uid, $from['name'], $from['email'], '', '', $message->date);
$purge = $trash === null || $trash->path === $folder->path;
$inJunk = $junk !== null && $junk->path === $folder->path;
$people = static fn (array $list): string => implode(', ', array_map(
    static fn (array $a): string => $a['name'] !== '' ? $a['name'] . ' <' . $a['email'] . '>' : $a['email'],
    $list
));
$action = static function (string $name, string $back, string $label, string $iconName, string $class = 'menu__item', array $extra = []) use ($folder, $message): string {
    $html = '<form method="post" action="/mail/action">' . csrf_field()
        . '<input type="hidden" name="folder" value="' . e($folder->path) . '">'
        . '<input type="hidden" name="uids[]" value="' . $message->uid . '">'
        . '<input type="hidden" name="back" value="' . e($back) . '">';
    if (isset($extra['confirm'])) {
        // Filled in by reader.js after the person confirms (SPEC §8.2: purging asks first).
        $html .= '<input type="hidden" name="confirm" value="" data-confirm-field>';
    }

    return $html . '<button class="' . e($class) . '" type="submit" name="action" value="' . e($name) . '"'
        . ($class !== 'menu__item' ? ' aria-label="' . e($label) . '" title="' . e($label) . '"' : '')
        . (isset($extra['confirm']) ? ' data-confirm="' . e(t('reader.confirm_purge')) . '"' : '') . '>'
        . icon($iconName, 22) . ($class === 'menu__item' ? '<span>' . e($label) . '</span>' : '') . '</button></form>';
};
?>
<header class="reader-bar">
  <a class="icon-btn" href="<?= e($listUrl) ?>" aria-label="<?= e(t('reader.back', ['folder' => $folder->label()])) ?>"><?= icon('back', 22) ?></a>
  <span class="reader-bar__folder"><?= e($folder->label()) ?></span>
  <?= $action($message->flagged ? 'unstar' : 'star', $url, t($message->flagged ? 'reader.unstar' : 'reader.star'), 'star', 'icon-btn icon-btn--flat reader-bar__star' . ($message->flagged ? ' is-on' : '')) ?>
  <?= $action('delete', $listUrl, t($purge ? 'reader.purge' : 'mail.action.delete'), 'trash', 'icon-btn icon-btn--flat reader-bar__delete', $purge ? ['confirm' => '1'] : []) ?>
  <details class="menu">
    <summary class="icon-btn icon-btn--flat" aria-label="<?= e(t('reader.more')) ?>" title="<?= e(t('reader.more')) ?>"><?= icon('more', 22) ?></summary>
    <div class="menu__panel">
      <?= $action('unread', $listUrl, t('reader.mark_unread'), 'mail') ?>
      <?= $folder->role !== 'archive' ? $action('archive', $listUrl, t('mail.action.archive'), 'folder') : '' ?>
      <?php if ($junk !== null && $message->from['email'] !== '' && !$inJunk): ?>
        <form method="post" action="/mail/block" data-confirm-form="<?= e(t('reader.confirm_block', ['email' => $message->from['email']])) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
          <input type="hidden" name="uid" value="<?= e($message->uid) ?>">
          <button class="menu__item" type="submit"><?= icon('alert', 22) ?><span><?= e(t('reader.block')) ?></span></button>
        </form>
      <?php endif; ?>
      <?= $inJunk ? $action('notspam', $listUrl, t('mail.action.notspam'), 'inbox') : ($junk !== null ? $action('spam', $listUrl, t('mail.action.spam'), 'alert') : '') ?>
      <form class="menu__move" method="post" action="/mail/action">
        <?= csrf_field() ?>
        <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
        <input type="hidden" name="uids[]" value="<?= $message->uid ?>">
        <input type="hidden" name="back" value="<?= e($listUrl) ?>">
        <label class="sr-only" for="reader-move-target"><?= e(t('mail.action.move_to')) ?></label>
        <select id="reader-move-target" name="target" class="input">
          <option value=""><?= e(t('mail.action.move_to')) ?></option>
          <?php foreach ($folders as $target): ?>
            <?php if ($target->selectable && $target->path !== $folder->path): ?>
              <option value="<?= e($target->path) ?>"><?= e(str_repeat('  ', $target->depth) . $target->label()) ?></option>
            <?php endif; ?>
          <?php endforeach; ?>
        </select>
        <button class="btn btn--outline-ink" type="submit" name="action" value="move"><?= e(t('mail.action.move')) ?></button>
      </form>
      <a class="menu__item" href="<?= e('/message/source?' . http_build_query(['folder' => $folder->path, 'uid' => $message->uid])) ?>" target="_blank" rel="noopener"><?= icon('code', 22) ?><span><?= e(t('reader.source')) ?></span></a>
      <form class="menu__move" method="post" action="/mail/snooze">
        <?= csrf_field() ?>
        <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
        <input type="hidden" name="uid" value="<?= $message->uid ?>">
        <label class="sr-only" for="snooze-delay"><?= e(t('snooze.label')) ?></label>
        <select id="snooze-delay" name="delay" class="input">
          <?php foreach ($snoozeDelays as $delay): ?><option value="<?= e($delay) ?>"><?= e(t('snooze.' . $delay)) ?></option><?php endforeach; ?>
        </select>
        <button class="btn btn--outline-ink" type="submit"><?= e(t('snooze.action')) ?></button>
      </form>
      <?php if ($labels !== []): ?>
        <form class="menu__move" method="post" action="/mail/action">
          <?= csrf_field() ?>
          <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
          <input type="hidden" name="uids[]" value="<?= $message->uid ?>">
          <input type="hidden" name="back" value="<?= e($url) ?>">
          <label class="sr-only" for="reader-label"><?= e(t('labels.choose')) ?></label>
          <select id="reader-label" name="label" class="input">
            <?php foreach ($labels as $label): ?><option value="<?= e($label['id']) ?>"><?= e($label['name']) ?></option><?php endforeach; ?>
          </select>
          <button class="btn btn--outline-ink" type="submit" name="action" value="label"><?= e(t('labels.add')) ?></button>
          <button class="btn btn--outline-ink" type="submit" name="action" value="unlabel"><?= e(t('labels.remove')) ?></button>
        </form>
      <?php endif; ?>
      <?php if ($from['email'] !== ''): ?>
        <a class="menu__item" href="<?= e('/search?' . http_build_query(['from' => $from['email'], 'scope' => 'all', 'folder' => $folder->path])) ?>"><?= icon('search', 22) ?><span><?= e(t('reader.search_sender')) ?></span></a>
      <?php endif; ?>
      <a class="menu__item" href="<?= e('/message/source?' . http_build_query(['folder' => $folder->path, 'uid' => $message->uid, 'download' => 1])) ?>" download="message.eml"><?= icon('download', 22) ?><span><?= e(t('reader.download_eml')) ?></span></a>
      <button class="menu__item" type="button" data-print hidden><?= icon('print', 22) ?><span><?= e(t('reader.print')) ?></span></button>
    </div>
  </details>
</header>

<?php if ($notice !== null): ?>
  <p class="toast" role="status" data-toast><?= e(t('mail.done.' . $notice['key'], ['count' => $notice['count']])) ?></p>
<?php endif; ?>

<h1 class="reader-subject"><?= e($message->subject !== '' ? $message->subject : t('mail.no_subject')) ?></h1>

<section class="sender-card" aria-label="<?= e(t('reader.headers')) ?>">
  <span class="avatar<?= $summary->warmAvatar() ? ' avatar--warm' : '' ?>" aria-hidden="true"><?= e($summary->initials()) ?></span>
  <div class="sender-card__text">
    <div class="sender-card__line">
      <span class="sender-card__name"><?= e($senderName) ?></span>
      <time class="sender-card__time" datetime="<?= e(date(DATE_ATOM, $message->date)) ?>" title="<?= e($whenLong) ?>"><?= e($when) ?></time>
    </div>
    <?php if ($from['email'] !== '' && $from['name'] !== ''): ?>
      <div class="sender-card__email"><?= e($from['email']) ?></div>
    <?php endif; ?>
    <dl class="sender-card__meta">
      <?php if ($message->to !== []): ?><div><dt><?= e(t('reader.to')) ?></dt><dd><?= e($people($message->to)) ?></dd></div><?php endif; ?>
      <?php if ($message->cc !== []): ?><div><dt><?= e(t('reader.cc')) ?></dt><dd><?= e($people($message->cc)) ?></dd></div><?php endif; ?>
      <div><dt><?= e(t('reader.date')) ?></dt><dd><?= e($whenLong) ?></dd></div>
    </dl>
  </div>
</section>

<?php if ($remote && !$images): ?>
  <div class="notice-bar" role="note">
    <?= icon('image-off', 18) ?>
    <span class="notice-bar__text"><?= e(t('reader.images_blocked')) ?></span>
    <a class="notice-bar__btn" href="<?= e(MessageController::url($folder, $message->uid, ['images' => 1] + ($view === 'text' ? ['view' => 'text'] : []))) ?>"><?= e(t('reader.images_show')) ?></a>
    <?php if ($from['email'] !== ''): ?>
      <form method="post" action="/message/images">
        <?= csrf_field() ?>
        <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
        <input type="hidden" name="uid" value="<?= $message->uid ?>">
        <input type="hidden" name="sender" value="<?= e($from['email']) ?>">
        <button class="notice-bar__btn" type="submit"><?= e(t('reader.images_always')) ?></button>
      </form>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($message->hasBothBodies()): ?>
  <nav class="segmented reader-switch" aria-label="<?= e(t('reader.format')) ?>">
    <a class="segmented__item" href="<?= e(MessageController::url($folder, $message->uid, $images ? ['images' => 1] : [])) ?>"<?= $view === 'html' ? ' aria-current="true"' : '' ?>><?= e(t('reader.format_html')) ?></a>
    <a class="segmented__item" href="<?= e(MessageController::url($folder, $message->uid, ['view' => 'text'] + ($images ? ['images' => 1] : []))) ?>"<?= $view === 'text' ? ' aria-current="true"' : '' ?>><?= e(t('reader.format_text')) ?></a>
  </nav>
<?php endif; ?>

<?php if ($event !== null): ?>
  <section class="event-card" aria-label="<?= e(t('reader.event')) ?>">
    <h2 class="event-card__title"><?= icon('clock', 20) ?> <?= e($event['title'] !== '' ? $event['title'] : t('reader.event')) ?></h2>
    <p class="event-card__line"><?= e(\App\Core\DateFormat::long($event['start'])) ?><?php if (!$event['allDay']): ?> <?= e(\App\Core\DateFormat::clock($event['start'])) ?><?php if ($event['end'] !== null): ?> – <?= e(\App\Core\DateFormat::clock($event['end'])) ?><?php endif; ?><?php else: ?> · <?= e(t('reader.event_allday')) ?><?php endif; ?></p>
    <?php if ($event['location'] !== ''): ?><p class="event-card__line"><?= e(t('reader.event_where', ['place' => $event['location']])) ?></p><?php endif; ?>
    <?php if ($event['organizer'] !== ''): ?><p class="event-card__line"><?= e(t('reader.event_who', ['name' => $event['organizer']])) ?></p><?php endif; ?>
    <?php if ($calendars !== []): ?>
      <form class="event-card__add" method="post" action="/calendar/invite">
        <?= csrf_field() ?>
        <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
        <input type="hidden" name="uid" value="<?= e($message->uid) ?>">
        <?php if (count($calendars) > 1): ?>
          <select class="input" name="calendar" aria-label="<?= e(t('calendar.field.calendar')) ?>">
            <?php foreach ($calendars as $calendarId => $calendar): ?><option value="<?= e($calendarId) ?>"><?= e($calendar['name']) ?></option><?php endforeach; ?>
          </select>
        <?php else: ?>
          <input type="hidden" name="calendar" value="<?= e(array_key_first($calendars)) ?>">
        <?php endif; ?>
        <button class="btn btn--primary" type="submit"><?= e(t('calendar.add_invite')) ?></button>
      </form>
    <?php endif; ?>
  </section>
<?php endif; ?>

<article class="reader-body">
  <?php if ($view === 'html'): ?>
    <iframe class="mail-frame" src="<?= e($bodyUrl) ?>" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" title="<?= e(t('reader.body')) ?>" data-mail-frame></iframe>
  <?php elseif (trim($message->text ?? '') !== ''): ?>
    <div class="mail-text"><?= $textHtml ?></div>
  <?php else: ?>
    <p class="mail-text mail-text--empty"><?= e(t('reader.empty')) ?></p>
  <?php endif; ?>

  <?php if ($message->attachments !== []): ?>
    <h2 class="sr-only"><?= e(t('reader.attachments')) ?></h2>
    <ul class="attachments">
      <?php foreach ($message->attachments as $file): ?>
        <?php $fileUrl = '/message/attachment?' . http_build_query(['folder' => $folder->path, 'uid' => $message->uid, 'part' => $file->part]); ?>
        <li class="attachment">
          <span class="attachment__badge" aria-hidden="true"><?= e($file->badge()) ?></span>
          <span class="attachment__text">
            <?php if ($file->previewable()): ?>
              <a class="attachment__name" href="<?= e($fileUrl . '&view=1') ?>" target="_blank" rel="noopener"><?= e($file->name) ?></a>
            <?php else: ?>
              <span class="attachment__name"><?= e($file->name) ?></span>
            <?php endif; ?>
            <span class="attachment__size"><?= e(format_bytes($file->size)) ?></span>
          </span>
          <a class="attachment__download" href="<?= e($fileUrl) ?>" download aria-label="<?= e(t('reader.download', ['name' => $file->name])) ?>"><?= icon('download', 20) ?></a>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($zip): ?>
      <a class="btn btn--outline attachments__zip" href="<?= e('/message/attachments?' . http_build_query(['folder' => $folder->path, 'uid' => $message->uid])) ?>"><?= icon('download', 18) ?> <?= e(t('reader.download_all')) ?></a>
    <?php endif; ?>
  <?php endif; ?>
</article>

<?php if ($thread !== []): ?>
  <section class="thread" aria-label="<?= e(t('reader.thread')) ?>">
    <h2 class="thread__title"><?= e(t('reader.thread_count', ['count' => count($thread) + 1])) ?></h2>
    <ul class="thread__list" role="list">
      <?php foreach ($thread as $item): ?>
        <li class="thread__item">
          <a href="<?= e(MessageController::url($item['folder'], $item['summary']->uid)) ?>">
            <b><?= e($item['summary']->sender() !== '' ? $item['summary']->sender() : t('mail.unknown_sender')) ?></b>
            <span><?= e($item['folder']->label()) ?> · <?= e(\App\Core\DateFormat::long($item['summary']->date)) ?></span>
            <?php if ($item['summary']->preview !== ''): ?><em><?= e($item['summary']->preview) ?></em><?php endif; ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

<nav class="reader-actions" aria-label="<?= e(t('reader.reply_actions')) ?>">
  <?php $ref = ['folder' => $folder->path, 'uid' => $message->uid]; ?>
  <a class="btn btn--primary reader-actions__main" data-key="r" href="<?= e('/compose?' . http_build_query(['reply' => 1] + $ref)) ?>"><?= icon('reply', 20) ?><?= e(t('reader.reply')) ?></a>
  <a class="btn btn--outline" data-key="a" href="<?= e('/compose?' . http_build_query(['reply_all' => 1] + $ref)) ?>"><?= e(t('reader.reply_all')) ?></a>
  <a class="btn btn--outline" data-key="f" href="<?= e('/compose?' . http_build_query(['forward' => 1] + $ref)) ?>"><?= e(t('reader.forward')) ?></a>
</nav>
