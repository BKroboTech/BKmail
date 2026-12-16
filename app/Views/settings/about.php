<?php
/** @var string $version */
require __DIR__ . '/_header.php';
?>
<section class="panel about">
  <?php $logoSize = 72; require __DIR__ . '/../partials/logo.php'; ?>
  <h2 class="panel__title"><?= e(t('app.name')) ?></h2>
  <p class="about__line"><?= e(t('settings.about_version', ['version' => $version])) ?></p>
  <p class="about__line"><?= e(t('settings.about_text')) ?></p>
  <p class="about__line about__line--muted"><?= e(t('settings.about_author')) ?></p>
</section>
