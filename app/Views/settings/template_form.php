<?php
/** @var string $title */
/** @var string|null $saved */
/** @var int $id */
/** @var string $name */
/** @var string $body */
/** @var string|null $error */
use App\Services\TemplateStore;
?>
<?php require __DIR__ . '/_header.php'; ?>
<?php if ($error !== null): ?>
  <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<form class="rule-form" method="post" action="/settings/templates/save">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= e($id) ?>">
  <label class="field"><span><?= e(t('templates.name')) ?></span>
    <input class="input" name="name" type="text" maxlength="<?= TemplateStore::MAX_NAME ?>" value="<?= e($name) ?>" required></label>
  <label class="field"><span><?= e(t('templates.body')) ?></span>
    <textarea class="input" name="body" rows="10" maxlength="<?= TemplateStore::MAX_BODY ?>" required><?= e($body) ?></textarea></label>
  <div class="rule-form__buttons">
    <button class="btn btn--primary" type="submit"><?= e(t('rules.save')) ?></button>
    <a class="btn btn--ghost" href="/settings/templates"><?= e(t('common.cancel')) ?></a>
  </div>
</form>
