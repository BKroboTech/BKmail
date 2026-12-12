<?php
/** @var list<array{key: string, status: string, detail: string}> $checks */
/** @var bool $canContinue */
/** @var int $step */
?>
<ul class="checklist">
  <?php foreach ($checks as $check): ?>
    <li class="checklist__item is-<?= e($check['status']) ?>">
      <span class="checklist__status" aria-hidden="true"></span>
      <span>
        <span class="checklist__label"><?= e(t('setup.env.' . $check['key'], ['name' => $check['detail']])) ?></span>
        <span class="checklist__detail">
          <?= e($check['detail']) ?>
          <?php if ($check['status'] !== 'ok'): ?> — <?= e(t('setup.env.' . $check['key'] . '.' . $check['status'])) ?><?php endif; ?>
        </span>
      </span>
    </li>
  <?php endforeach; ?>
</ul>

<?php if (!$canContinue): ?>
  <p class="alert alert--error" role="alert"><?= e(t('setup.env.blocked')) ?></p>
<?php endif; ?>

<form method="post" action="/setup/1" class="form">
  <?= csrf_field() ?>
  <?php $disabled = !$canContinue; require __DIR__ . '/_nav.php'; ?>
</form>
