<?php
/** @var array<string, string> $summary */
/** @var int $step */
?>
<dl class="summary">
  <?php foreach ($summary as $labelKey => $value): ?>
    <div class="summary__row">
      <dt><?= e(t($labelKey)) ?></dt>
      <dd><?= e($value) ?></dd>
    </div>
  <?php endforeach; ?>
</dl>
<p class="hint"><?= e(t('setup.keys.help')) ?></p>
<form method="post" action="/setup/5" class="form">
  <?= csrf_field() ?>
  <?php $submitLabel = t('setup.keys.submit'); require __DIR__ . '/_nav.php'; ?>
</form>
