<?php
/** @var string|null $notice */
/** @var string $version */
?>
<section class="card card--center">
  <?php if (!empty($notice)): ?>
    <p class="alert alert--ok" role="status"><?= e($notice) ?></p>
  <?php endif; ?>
  <h1 class="h1"><?= e(t('home.title')) ?></h1>
  <p class="muted"><?= e(t('home.body')) ?></p>
  <p class="small muted"><?= e(t('home.version', ['version' => $version])) ?></p>
</section>
