<?php
/** @var string $back path to return to */
$current = \App\Core\App::theme();
$next = $current === 'dark' ? 'light' : 'dark';
?>
<form method="post" action="/theme" class="theme-toggle" data-theme-toggle>
  <?= csrf_field() ?>
  <input type="hidden" name="back" value="<?= e($back) ?>">
  <button type="submit" name="theme" value="<?= e($next) ?>" class="icon-btn" aria-label="<?= e(t('theme.toggle')) ?>" title="<?= e(t('theme.toggle')) ?>"><?= icon('sun', 22) ?></button>
</form>
