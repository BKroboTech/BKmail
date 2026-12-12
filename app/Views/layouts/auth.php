<?php
/** @var string $content */
$locale = \App\Core\App::i18n()->locale();
?>
<!doctype html>
<html lang="<?= e($locale) ?>"<?= theme_attr() ?>>
<head>
<?php require __DIR__ . '/../partials/head.php'; ?>
<script type="module" src="<?= e(asset('js/login.js')) ?>"></script>
</head>
<body class="page">
<main class="auth">
  <div class="auth__top">
    <nav class="pill-switch" aria-label="<?= e(t('common.language')) ?>">
      <?php foreach (\App\Core\I18n::LOCALES as $code): ?>
        <a href="/login?lang=<?= e($code) ?>" lang="<?= e($code) ?>" title="<?= e(t('lang.' . $code)) ?>"<?= $code === $locale ? ' aria-current="true"' : '' ?>><?= e(strtoupper($code)) ?></a>
      <?php endforeach; ?>
    </nav>
    <?php $back = '/login'; require __DIR__ . '/../partials/theme_toggle.php'; ?>
  </div>
  <?= $content ?>
  <p class="auth__footer"><?= e(t('app.name')) ?> · <?= e(t('app.byline')) ?></p>
</main>
</body>
</html>
