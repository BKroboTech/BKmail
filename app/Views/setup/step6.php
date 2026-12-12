<?php
/** @var int $step */
?>
<ul class="bullets">
  <li><?= e(t('setup.lock.point1')) ?></li>
  <li><?= e(t('setup.lock.point2')) ?></li>
  <li><?= e(t('setup.lock.point3')) ?></li>
</ul>
<form method="post" action="/setup/6" class="form">
  <?= csrf_field() ?>
  <?php $submitLabel = t('setup.lock.submit'); require __DIR__ . '/_nav.php'; ?>
</form>
