<?php
/** @var int $step */
/** @var string|null $submitLabel */
/** @var bool|null $disabled */
?>
<div class="actions">
  <?php if ($step > 1): ?>
    <a class="btn btn--ghost" href="/setup/<?= e($step - 1) ?>"><?= e(t('setup.back')) ?></a>
  <?php else: ?>
    <span></span>
  <?php endif; ?>
  <button class="btn btn--primary" type="submit"<?= !empty($disabled) ? ' disabled' : '' ?>><?= e($submitLabel ?? t('setup.next')) ?></button>
</div>
