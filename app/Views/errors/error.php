<?php
/** @var string $title */
/** @var string $message */
/** @var int $status */
?>
<section class="card card--center">
  <p class="eyebrow"><?= e($status) ?></p>
  <h1 class="h1"><?= e($title) ?></h1>
  <p class="muted"><?= e($message) ?></p>
  <p><a class="btn btn--primary" href="/"><?= e(t('error.home')) ?></a></p>
</section>
