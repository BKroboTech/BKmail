<?php
/** @var string $content */
?>
<!doctype html>
<html lang="<?= e(\App\Core\App::i18n()->locale()) ?>"<?= theme_attr() ?>>
<head>
<?php require __DIR__ . '/../partials/head.php'; ?>
</head>
<body class="page">
<main class="container container--narrow">
<?php require __DIR__ . '/../partials/brand.php'; ?>
<?= $content ?>
</main>
</body>
</html>
