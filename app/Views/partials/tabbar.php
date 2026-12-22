<?php
/** @var string $tab inbox | folders | compose | starred | calendar | settings (no item selected) */
$items = [
    'inbox' => ['/', 'inbox'],
    'folders' => ['/folders', 'folder'],
    'compose' => ['/compose', 'plus'],
    'starred' => ['/starred', 'star'],
    'calendar' => ['/calendar', 'calendar'],
];
?>
<nav class="tabbar" aria-label="<?= e(t('nav.label')) ?>">
  <?php foreach ($items as $key => [$href, $iconName]): ?>
    <?php if ($key === 'compose'): ?>
      <a class="tabbar__fab" href="<?= e($href) ?>" aria-label="<?= e(t('nav.compose')) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= icon('plus', 30, 2.6) ?></a>
    <?php else: ?>
      <a class="tabbar__item" href="<?= e($href) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= icon($iconName) ?><span><?= e(t('nav.' . $key)) ?></span></a>
    <?php endif; ?>
  <?php endforeach; ?>
</nav>
