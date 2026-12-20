<?php
/** @var \App\Models\Folder $folder */
/** @var \App\Models\SearchQuery $query */
/** @var bool $all */
/** @var list<array{folder: \App\Models\Folder, page: \App\Models\MessagePage}> $results */
/** @var int $total */
/** @var int $now */
/** @var bool $selecting */
/** @var list<\App\Models\Folder> $folders */
/** @var string $closeUrl */
use App\Controllers\SearchController;
use App\Core\DateFormat;
use App\Models\SearchQuery;
?>
<header class="app-header">
  <a class="icon-btn icon-btn--flat" href="<?= e($closeUrl) ?>" aria-label="<?= e(t('search.close')) ?>"><?= icon('back', 22) ?></a>
  <div class="app-header__text">
    <h1 class="app-header__title"><?= e(t('search.title')) ?></h1>
  </div>
</header>

<form class="search-form" method="get" action="/search" role="search">
  <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
  <div class="search-field">
    <?= icon('search', 20) ?>
    <label class="sr-only" for="search-q"><?= e(t('search.placeholder')) ?></label>
    <input id="search-q" name="q" type="search" maxlength="<?= SearchQuery::MAX_LENGTH ?>" placeholder="<?= e(t('search.placeholder')) ?>" value="<?= e($query->text) ?>"<?= $query->isEmpty() ? ' autofocus' : '' ?>>
  </div>
  <details class="search-filters"<?= $query->hasFilters() ? ' open' : '' ?>>
    <summary><?= e(t('search.filters')) ?></summary>
    <div class="search-filters__grid">
      <label class="search-filters__wide"><span><?= e(t('search.from')) ?></span>
        <input class="input" name="from" type="text" maxlength="<?= SearchQuery::MAX_LENGTH ?>" value="<?= e($query->from) ?>"></label>
      <label class="search-filters__wide"><span><?= e(t('search.subject')) ?></span>
        <input class="input" name="subject" type="text" maxlength="<?= SearchQuery::MAX_LENGTH ?>" value="<?= e($query->subject) ?>"></label>
      <label class="search-filters__wide"><span><?= e(t('search.body')) ?></span>
        <input class="input" name="body" type="text" maxlength="<?= SearchQuery::MAX_LENGTH ?>" value="<?= e($query->body) ?>"></label>
      <label><span><?= e(t('search.since')) ?></span>
        <input class="input" name="since" type="date" value="<?= e($query->since?->format('Y-m-d') ?? '') ?>"></label>
      <label><span><?= e(t('search.until')) ?></span>
        <input class="input" name="until" type="date" value="<?= e($query->until?->format('Y-m-d') ?? '') ?>"></label>
      <label class="check search-filters__wide">
        <input type="checkbox" name="attachment" value="1"<?= $query->attachment ? ' checked' : '' ?>>
        <span><?= e(t('search.attachment')) ?></span></label>
      <fieldset class="search-filters__wide search-filters__scope">
        <legend><?= e(t('search.scope')) ?></legend>
        <label class="check"><input type="radio" name="scope" value="folder"<?= $all ? '' : ' checked' ?>><span><?= e(t('search.scope.folder', ['folder' => $folder->label()])) ?></span></label>
        <label class="check"><input type="radio" name="scope" value="all"<?= $all ? ' checked' : '' ?>><span><?= e(t('search.scope.all')) ?></span></label>
      </fieldset>
    </div>
  </details>
  <button class="btn btn--primary" type="submit"><?= e(t('search.submit')) ?></button>
</form>

<?php if (!$query->isEmpty()): ?>
  <p class="mail-toolbar__info search-summary" role="status"><?= e(t($total > 0 ? 'search.total' : 'search.empty', ['count' => $total])) ?></p>
  <div data-mail-region data-msg-error="<?= e(t('mail.error.action')) ?>">
  <?php if ($total > 0): ?>
    <div class="mail-toolbar"><a class="mail-toolbar__select" href="<?= e(SearchController::url($folder, $query, ['select' => 1] + ($all ? ['scope' => 'all'] : []))) ?>" data-select-toggle><?= e(t('mail.bulk.select')) ?></a></div>
  <?php endif; ?>
  <?php foreach ($results as $result): ?>
    <?php $in = $result['folder']; $page = $result['page']; ?>
    <section class="list-card mail-group" aria-label="<?= e($in->label()) ?>">
      <div class="list-card__head">
        <h2 class="list-card__title"><?= e($in->label()) ?></h2>
        <span class="list-card__meta"><?= e(t('mail.total', ['count' => $page->total])) ?></span>
      </div>
      <ul class="mail-rows" role="list">
        <?php foreach ($page->messages as $m): ?>
          <li class="mail-item<?= $m->seen ? '' : ' is-unread' ?><?= $m->flagged ? ' is-flagged' : '' ?>">
            <label class="mail-item__check<?= $selecting ? ' is-visible' : '' ?>">
              <input type="checkbox" name="items[]" value="<?= e($in->path . '|' . $m->uid) ?>" form="bulk" data-select>
              <span class="sr-only"><?= e(t('mail.bulk.select_one', ['subject' => $m->subject !== '' ? $m->subject : t('mail.no_subject')])) ?></span>
            </label>
            <a class="mail-row" href="<?= e('/message?' . http_build_query(['folder' => $in->path, 'uid' => $m->uid])) ?>">
              <span class="avatar<?= $m->warmAvatar() ? ' avatar--warm' : '' ?>" aria-hidden="true"><?= e($m->initials()) ?></span>
              <span class="mail-row__body">
                <span class="mail-row__top">
                  <span class="mail-row__from"><?= e($m->sender() !== '' ? $m->sender() : t('mail.unknown_sender')) ?></span>
                  <time class="mail-row__time" datetime="<?= e(gmdate('c', $m->date)) ?>"><?= e(DateFormat::listTime($m->date, $now)) ?></time>
                </span>
                <span class="mail-row__subject"><?= e($m->subject !== '' ? $m->subject : t('mail.no_subject')) ?></span>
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
      <?php if ($all && $page->total > count($page->messages)): ?>
        <a class="more-link" href="<?= e(SearchController::url($in, $query)) ?>"><?= e(t('search.see_all', ['count' => $page->total])) ?></a>
      <?php endif; ?>
    </section>
    <?php if (!$all && ($page->page > 1 || $page->hasMore())): ?>
      <nav class="search-pages" aria-label="<?= e(t('search.pages')) ?>">
        <?php if ($page->page > 1): ?><a class="more-link" href="<?= e(SearchController::url($in, $query, ['page' => $page->page - 1])) ?>"><?= e(t('search.newer')) ?></a><?php endif; ?>
        <?php if ($page->hasMore()): ?><a class="more-link" href="<?= e(SearchController::url($in, $query, ['page' => $page->page + 1])) ?>"><?= e(t('search.older')) ?></a><?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endforeach; ?>
  </div>
  <?php $mode = 'search'; $filter = 'all'; $listUrl = SearchController::url($folder, $query, $all ? ['scope' => 'all'] : []); require __DIR__ . '/bulkbar.php'; ?>
  <?php if ($selecting): ?><span hidden data-start-selecting></span><?php endif; ?>
<?php endif; ?>
