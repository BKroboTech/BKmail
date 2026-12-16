<?php
/** @var string $content */
/** @var string $tab */
?>
<!doctype html>
<html lang="<?= e(\App\Core\App::i18n()->locale()) ?>"<?= theme_attr() ?>>
<head>
<?php require __DIR__ . '/../partials/head.php'; ?>
</head>
<body class="page page--app<?= empty($reader) ? '' : ' page--reader' ?>">
<a class="skip-link" href="#main"><?= e(t('common.skip')) ?></a>
<main id="main" class="shell">
<?= $content ?>
</main>
<?php if (empty($reader)): ?>
<?php require __DIR__ . '/../partials/tabbar.php'; ?>
<?php endif; ?>
<script type="module" src="<?= e(asset('js/mailbox.js')) ?>"></script>
<script type="module" src="<?= e(asset('js/reader.js')) ?>"></script>
<script type="module" src="<?= e(asset('js/compose.js')) ?>"></script>
</body>
</html>
