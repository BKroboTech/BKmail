<?php
/** @var array{client_id: string, connected: bool, needs_reconnect: bool, expires_at: int, last_sync: int}|null $account */
/** @var string|null $problem */
/** @var string|null $notice */
/** @var string $month */
/** @var string $day */
/** @var string $today */
/** @var string $todayLong */
/** @var DateTimeImmutable $from */
/** @var DateTimeImmutable $to */
/** @var array<string, list<array<string, mixed>>> $days */
/** @var bool $canAdd */
use App\Core\DateFormat;

$first = new DateTimeImmutable($month . '-01');
$monthName = t('date.month.' . $first->format('n')) . ' ' . $first->format('Y');
$link = static fn (string $m, string $d = ''): string => '/calendar?' . http_build_query(['month' => $m] + ($d === '' ? [] : ['day' => $d]));
$selected = new DateTimeImmutable($day);
$dayName = t('date.long', ['weekday' => t('date.weekday.' . $selected->format('w')), 'day' => $selected->format('j'), 'month' => t('date.month.' . $selected->format('n'))]);
$refresh = $link($month, $day) . '&refresh=1';

$topTitle = t('calendar.title');
$topSub = e($todayLong);
$topAction = '<a class="topbar__refresh" href="' . e($refresh) . '" aria-label="' . e(t('inbox.refresh')) . '" title="' . e(t('inbox.refresh')) . '">' . icon('refresh', 18) . '</a>';
require __DIR__ . '/../partials/topbar.php';
?>
<header class="app-header app-header--wide">
  <div class="app-header__text">
    <h1 class="app-header__title"><?= e(t('calendar.title')) ?></h1>
    <p class="app-header__sub"><?= e($todayLong) ?></p>
  </div>
  <a class="icon-btn" href="<?= e($refresh) ?>" aria-label="<?= e(t('inbox.refresh')) ?>" title="<?= e(t('inbox.refresh')) ?>"><?= icon('refresh', 22) ?></a>
  <a class="icon-btn app-header__settings" href="/settings" aria-label="<?= e(t('nav.settings')) ?>" title="<?= e(t('nav.settings')) ?>"><?= icon('settings', 22) ?></a>
</header>

<?php if ($notice !== null): ?>
  <p class="toast" role="status" data-toast><?= e(t('calendar.done.' . $notice)) ?></p>
<?php endif; ?>
<?php if ($account === null || !$account['connected']): ?>
  <p class="alert alert--warn"><?= e(t('calendar.not_connected')) ?> <a href="/settings/calendar"><?= e(t('calendar.accounts')) ?></a></p>
<?php elseif ($account['needs_reconnect']): ?>
  <p class="alert alert--error" role="alert"><?= e(t('calendar.reconnect')) ?> <a href="/settings/calendar"><?= e(t('calendar.account.reconnect')) ?></a></p>
<?php elseif ($problem !== null): ?>
  <p class="alert alert--warn" role="status"><?= e(t('calendar.stale')) ?></p>
<?php endif; ?>

<section class="cal" aria-label="<?= e($monthName) ?>">
  <div class="cal__head">
    <a class="icon-btn icon-btn--flat" href="<?= e($link($first->modify('-1 month')->format('Y-m'))) ?>" aria-label="<?= e(t('calendar.prev')) ?>"><?= icon('back', 22) ?></a>
    <h2 class="cal__month"><?= e($monthName) ?></h2>
    <a class="chip chip--soft" href="<?= e($link(substr($today, 0, 7), $today)) ?>"><?= e(t('calendar.today')) ?></a>
    <a class="icon-btn icon-btn--flat" href="<?= e($link($first->modify('+1 month')->format('Y-m'))) ?>" aria-label="<?= e(t('calendar.next')) ?>"><?= icon('chevron', 22) ?></a>
  </div>
  <div class="cal__grid">
    <?php for ($i = 1; $i <= 7; $i++): ?>
      <span class="cal__dow" aria-hidden="true"><?= e(t('calendar.dow.' . $i)) ?></span>
    <?php endfor; ?>
    <?php for ($d = $from; $d <= $to; $d = $d->modify('+1 day')): ?>
      <?php
      $key = $d->format('Y-m-d');
      $events = $days[$key] ?? [];
      $class = 'cal__day' . ($d->format('Y-m') === $month ? '' : ' cal__day--out') . ($key === $today ? ' cal__day--today' : '');
      $label = $d->format('j') . ' ' . t('date.month.' . $d->format('n')) . ($events !== [] ? ', ' . t('calendar.count', ['count' => count($events)]) : '');
      ?>
      <a class="<?= e($class) ?>" href="<?= e($link($d->format('Y-m'), $key)) ?>" aria-label="<?= e($label) ?>"<?= $key === $day ? ' aria-current="date"' : '' ?>>
        <span class="cal__num"><?= e($d->format('j')) ?></span>
        <span class="cal__dots"><?php foreach (array_slice(array_unique(array_column($events, 'color')), 0, 3) as $color): ?><i class="cal-dot cal-dot--<?= e((int) $color) ?>"></i><?php endforeach; ?></span>
      </a>
    <?php endfor; ?>
  </div>
</section>

<section class="list-card" aria-labelledby="day-title">
  <div class="list-card__head"><h2 class="list-card__title" id="day-title"><?= e($dayName) ?></h2></div>
  <?php if (($days[$day] ?? []) === []): ?>
    <p class="empty-note cal__none"><?= e(t('calendar.empty_day')) ?></p>
  <?php else: ?>
    <ul class="cal-events" role="list">
      <?php foreach ($days[$day] as $event): ?>
        <li>
          <a class="cal-event" href="/calendar/event?id=<?= e((int) $event['id']) ?>">
            <i class="cal-dot cal-dot--<?= e((int) $event['color']) ?>"></i>
            <span class="cal-event__time"><?= e((int) $event['all_day'] === 1 ? t('reader.event_allday') : DateFormat::clock((int) $event['start_ts'])) ?></span>
            <span class="cal-event__text">
              <span class="cal-event__title"><?= e($event['title'] !== '' ? $event['title'] : t('calendar.untitled')) ?></span>
              <span class="cal-event__meta"><?= e($event['location'] !== '' ? $event['location'] : $event['calendar']) ?></span>
            </span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
<?php if ($canAdd): ?>
  <a class="btn btn--primary btn--block" href="/calendar/event?day=<?= e($day) ?>"><?= e(t('calendar.new')) ?></a>
<?php endif; ?>
