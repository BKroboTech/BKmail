<?php
/** @var string $title */
/** @var string|null $saved */
/** @var int $id */
/** @var string $name */
/** @var int $color */
/** @var string|null $error */
use App\Services\LabelStore;
?>
<?php require __DIR__ . '/_header.php'; ?>
<?php if ($error !== null): ?>
  <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<form class="rule-form" method="post" action="/settings/labels/save">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= e($id) ?>">
  <label class="field"><span><?= e(t('labels.name')) ?></span>
    <input class="input" name="name" type="text" maxlength="<?= LabelStore::MAX_NAME ?>" value="<?= e($name) ?>" required></label>
  <fieldset class="panel rule-form__box">
    <legend class="panel__title"><?= e(t('labels.color')) ?></legend>
    <?php for ($c = 1; $c <= LabelStore::COLORS; $c++): ?>
      <label class="check"><input type="radio" name="color" value="<?= $c ?>"<?= $color === $c ? ' checked' : '' ?>><span class="label-tag label-tag--<?= $c ?>"><?= e(t('labels.color_n', ['n' => $c])) ?></span></label>
    <?php endfor; ?>
  </fieldset>
  <div class="rule-form__buttons">
    <button class="btn btn--primary" type="submit"><?= e(t('rules.save')) ?></button>
    <a class="btn btn--ghost" href="/settings/labels"><?= e(t('common.cancel')) ?></a>
  </div>
</form>
