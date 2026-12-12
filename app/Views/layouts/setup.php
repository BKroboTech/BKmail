<?php
/** @var string $content */
/** @var int $step */
/** @var int $steps */
/** @var string|null $error */
/** @var string|null $notice */
$locale = \App\Core\App::i18n()->locale();
?>
<!doctype html>
<html lang="<?= e($locale) ?>"<?= theme_attr() ?>>
<head>
<?php require __DIR__ . '/../partials/head.php'; ?>
</head>
<body class="page">
<main class="container container--wide">
  <div class="topline">
    <?php require __DIR__ . '/../partials/brand.php'; ?>
    <nav class="lang-switch" aria-label="<?= e(t('common.language')) ?>">
      <?php foreach (\App\Core\I18n::LOCALES as $code): ?>
        <a href="/setup/<?= e($step) ?>?lang=<?= e($code) ?>" lang="<?= e($code) ?>"<?= $code === $locale ? ' aria-current="true"' : '' ?>><?= e(strtoupper($code)) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>

  <ol class="steps" aria-label="<?= e(t('setup.progress', ['step' => $step, 'steps' => $steps])) ?>">
    <?php for ($i = 1; $i <= $steps; $i++): ?>
      <li class="steps__item<?= $i < $step ? ' is-done' : ($i === $step ? ' is-current' : '') ?>"></li>
    <?php endfor; ?>
  </ol>

  <section class="card">
    <p class="eyebrow"><?= e(t('setup.heading')) ?> · <?= e(t('setup.progress', ['step' => $step, 'steps' => $steps])) ?></p>
    <h1 class="h1"><?= e(t('setup.step' . $step . '.title')) ?></h1>
    <p class="muted"><?= e(t('setup.step' . $step . '.intro')) ?></p>

    <?php if (!empty($notice)): ?>
      <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
      <p class="alert alert--error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>

    <?= $content ?>
  </section>

  <footer class="footer">
    <p class="small muted"><?= e(t('app.name')) ?> v<?= e(\App\Core\Version::current()) ?></p>
  </footer>
</main>
</body>
</html>
