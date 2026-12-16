<?php
/** @var string $content */
/** @var string $tab */
$classes = 'page page--app' . (empty($reader) ? '' : ' page--reader') . (empty($pane) ? '' : ' page--panes');
?>
<!doctype html>
<html lang="<?= e(\App\Core\App::i18n()->locale()) ?>"<?= theme_attr() ?>>
<head>
<?php require __DIR__ . '/../partials/head.php'; ?>
</head>
<body class="<?= e($classes) ?>">
<a class="skip-link" href="#main"><?= e(t('common.skip')) ?></a>
<?php require __DIR__ . '/../partials/sidebar.php'; ?>
<main id="main" class="shell">
<?= $content ?>
</main>
<?php if (!empty($pane)): ?>
<div class="resizer" role="separator" aria-orientation="vertical" data-resize="list" aria-label="<?= e(t('desk.resize_list')) ?>" hidden></div>
<section class="reading-pane" data-reading-pane data-msg-loading="<?= e(t('desk.pane_loading')) ?>">
  <div class="empty">
    <span class="empty__icon"><?= icon('mail-open', 28) ?></span>
    <p class="empty__title"><?= e(t('desk.pane_empty')) ?></p>
  </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../partials/shortcuts.php'; ?>
<?php if (empty($reader)): ?>
<?php require __DIR__ . '/../partials/tabbar.php'; ?>
<?php endif; ?>
<script type="module" src="<?= e(asset('js/mailbox.js')) ?>"></script>
<script type="module" src="<?= e(asset('js/reader.js')) ?>"></script>
<script type="module" src="<?= e(asset('js/compose.js')) ?>"></script>
<script type="module" src="<?= e(asset('js/desktop.js')) ?>"></script>
<script type="module" src="<?= e(asset('js/keys.js')) ?>"></script>
</body>
</html>
