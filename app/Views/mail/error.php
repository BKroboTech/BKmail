<?php
/** @var string $kind connect | auth | folder | operation | missing */
$missing = $kind === 'missing';
?>
<header class="app-header app-header--plain">
  <div class="app-header__text">
    <h1 class="app-header__title"><?= e(t($missing ? 'mail.missing.title' : 'mail.error.title')) ?></h1>
  </div>
</header>
<section class="list-card">
  <div class="empty">
    <span class="empty__icon empty__icon--warn"><?= icon('alert', 28) ?></span>
    <p class="empty__title"><?= e(t($missing ? 'mail.missing.text' : 'mail.error.' . ($kind === 'connect' ? 'connect' : 'other'))) ?></p>
    <p class="empty__body"><?= e(t($missing ? 'mail.missing.body' : 'mail.error.body')) ?></p>
    <a class="btn btn--primary" href="/"><?= e(t($missing ? 'mail.missing.back' : 'mail.error.retry')) ?></a>
  </div>
</section>
