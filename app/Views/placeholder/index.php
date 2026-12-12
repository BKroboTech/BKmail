<?php
/** @var string $tab */
/** @var string $version */
?>
<header class="app-header app-header--plain">
  <div class="app-header__text">
    <h1 class="app-header__title"><?= e(t('nav.' . $tab)) ?></h1>
  </div>
</header>
<section class="list-card">
  <div class="empty">
    <span class="empty__icon"><?= icon('clock', 28) ?></span>
    <p class="empty__title"><?= e(t('placeholder.title')) ?></p>
    <p class="empty__body"><?= e(t('placeholder.body', ['version' => $version])) ?></p>
  </div>
</section>
