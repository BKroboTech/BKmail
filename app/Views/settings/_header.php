<?php
/** @var string $title */
/** @var string|null $saved */
?>
<header class="app-header">
  <a class="icon-btn icon-btn--flat" href="/settings" aria-label="<?= e(t('settings.back')) ?>"><?= icon('back', 22) ?></a>
  <div class="app-header__text">
    <h1 class="app-header__title app-header__title--sub"><?= e($title) ?></h1>
  </div>
</header>
<?php if ($saved !== null): ?>
  <p class="toast" role="status" data-toast><?= e(t(match ($saved) { 'device' => 'settings.device_removed', 'device_renamed' => 'settings.device_renamed', default => 'settings.saved' })) ?></p>
<?php endif; ?>
