<?php
/** @var string $email */
/** @var string $version */
?>
<section class="card card--center">
  <h1 class="h1"><?= e(t('home.title')) ?></h1>
  <p class="muted"><?= e(t('home.body', ['email' => $email])) ?></p>
  <form method="post" action="/logout" class="form">
    <?= csrf_field() ?>
    <button class="btn btn--ghost" type="submit"><?= e(t('home.logout')) ?></button>
  </form>
  <p class="small muted"><?= e(t('home.version', ['version' => $version])) ?></p>
</section>
