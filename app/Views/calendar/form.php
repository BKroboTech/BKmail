<?php
/** @var string $title */
/** @var int $id */
/** @var array<string, mixed> $values */
/** @var string $etag */
/** @var string|null $error */
/** @var array<string, mixed>|null $theirs */
/** @var array<int, array<string, mixed>> $calendars */
/** @var bool $readOnly */
/** @var bool $repeats */
$back = '/calendar?' . http_build_query(['month' => substr($values['date'], 0, 7), 'day' => $values['date']]);
$off = $readOnly ? ' disabled' : '';
$when = static fn (array $v): string => $v['date'] . ($v['all_day'] ? ' · ' . t('reader.event_allday') : ' ' . $v['start'] . ' – ' . ($v['end_date'] !== $v['date'] ? $v['end_date'] . ' ' : '') . $v['end']);
?>
<header class="app-header">
  <a class="icon-btn icon-btn--flat" href="<?= e($back) ?>" aria-label="<?= e(t('calendar.back')) ?>"><?= icon('back', 22) ?></a>
  <div class="app-header__text"><h1 class="app-header__title app-header__title--sub"><?= e($title) ?></h1></div>
</header>
<?php if ($error !== null): ?><p class="alert alert--error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($repeats): ?><p class="alert alert--warn"><?= e(t('calendar.repeats')) ?></p><?php endif; ?>
<?php if ($theirs !== null): ?>
  <div class="alert alert--warn" role="alert">
    <p><?= e(t('calendar.conflict')) ?></p>
    <p><b><?= e($theirs['title']) ?></b><br><?= e($when($theirs)) ?><?php if ($theirs['location'] !== ''): ?><br><?= e($theirs['location']) ?><?php endif; ?><?php if ($theirs['description'] !== ''): ?><br><?= e(mb_substr($theirs['description'], 0, 300)) ?><?php endif; ?></p>
    <a class="btn btn--ghost" href="<?= e($back) ?>"><?= e(t('calendar.keep_google')) ?></a>
  </div>
<?php endif; ?>

<form class="panel cal-form" method="post" action="/calendar/save">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= e($id) ?>">
  <input type="hidden" name="etag" value="<?= e($etag) ?>">
  <label class="field"><span class="field__label"><?= e(t('calendar.field.title')) ?></span>
    <input class="input" name="title" type="text" maxlength="500" required value="<?= e($values['title']) ?>"<?= $off ?>></label>
  <label class="check"><input type="checkbox" name="all_day" value="1"<?= $values['all_day'] ? ' checked' : '' ?><?= $off ?>><span><?= e(t('reader.event_allday')) ?></span></label>
  <div class="cal-form__pair">
    <label class="field"><span class="field__label"><?= e(t('calendar.field.date')) ?></span>
      <input class="input" name="date" type="date" required value="<?= e($values['date']) ?>"<?= $off ?>></label>
    <label class="field cal-form__time"><span class="field__label"><?= e(t('calendar.field.start')) ?></span>
      <input class="input" name="start" type="time" value="<?= e($values['start']) ?>"<?= $off ?>></label>
    <label class="field"><span class="field__label"><?= e(t('calendar.field.end_date')) ?></span>
      <input class="input" name="end_date" type="date" value="<?= e($values['end_date']) ?>"<?= $off ?>></label>
    <label class="field cal-form__time"><span class="field__label"><?= e(t('calendar.field.end')) ?></span>
      <input class="input" name="end" type="time" value="<?= e($values['end']) ?>"<?= $off ?>></label>
  </div>
  <label class="field"><span class="field__label"><?= e(t('calendar.field.location')) ?></span>
    <input class="input" name="location" type="text" maxlength="500" value="<?= e($values['location']) ?>"<?= $off ?>></label>
  <label class="field"><span class="field__label"><?= e(t('calendar.field.note')) ?></span>
    <textarea class="input" name="description" rows="4"<?= $off ?>><?= "\n" . e($values['description']) ?></textarea></label>
  <label class="field"><span class="field__label"><?= e(t('calendar.field.calendar')) ?></span>
    <select class="input" name="calendar"<?= $off ?>>
      <?php foreach ($calendars as $calendarId => $calendar): ?>
        <option value="<?= e($calendarId) ?>"<?= $calendarId === $values['calendar'] ? ' selected' : '' ?>><?= e($calendar['name']) ?></option>
      <?php endforeach; ?>
    </select></label>
  <?php if (!$readOnly): ?>
    <button class="btn btn--primary btn--block" type="submit"><?= e(t($theirs !== null ? 'calendar.keep_mine' : 'common.save')) ?></button>
  <?php endif; ?>
</form>
<?php if ($id > 0 && !$readOnly): ?>
  <a class="btn btn--danger btn--block" href="/calendar/delete?id=<?= e($id) ?>"><?= e(t('calendar.delete')) ?></a>
<?php endif; ?>
