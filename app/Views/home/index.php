<?php
/** @var string $email */
/** @var string $today */
?>
<header class="app-header">
  <?php $logoSize = 56; require __DIR__ . '/../partials/logo.php'; ?>
  <div class="app-header__text">
    <h1 class="app-header__title"><?= e(t('inbox.title')) ?></h1>
    <p class="app-header__sub"><?= e($today) ?></p>
  </div>
  <a class="icon-btn" href="/" aria-label="<?= e(t('inbox.refresh')) ?>" title="<?= e(t('inbox.refresh')) ?>"><?= icon('refresh', 22) ?></a>
</header>

<section class="list-card">
  <div class="list-card__head">
    <h2 class="list-card__title"><?= e(t('inbox.today')) ?></h2>
  </div>
  <div class="empty">
    <span class="empty__icon"><?= icon('inbox', 28) ?></span>
    <p class="empty__title"><?= e(t('inbox.coming_title')) ?></p>
    <p class="empty__body"><?= e(t('inbox.coming_body', ['email' => $email])) ?></p>
  </div>
</section>
