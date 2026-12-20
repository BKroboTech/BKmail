<?php
/** @var string $title */
/** @var string|null $saved */
/** @var int $id */
/** @var string $name */
/** @var string $address */
/** @var string $note */
/** @var string|null $error */
use App\Services\ContactStore;
?>
<?php require __DIR__ . '/_header.php'; ?>
<?php if ($error !== null): ?>
  <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<form class="rule-form" method="post" action="/settings/contacts/save">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= e($id) ?>">
  <label class="field"><span><?= e(t('contacts.name')) ?></span>
    <input class="input" name="name" type="text" maxlength="<?= ContactStore::MAX_NAME ?>" value="<?= e($name) ?>"></label>
  <label class="field"><span><?= e(t('contacts.address')) ?></span>
    <input class="input" name="address" type="email" maxlength="190" value="<?= e($address) ?>" required></label>
  <label class="field"><span><?= e(t('contacts.note')) ?></span>
    <input class="input" name="note" type="text" maxlength="<?= ContactStore::MAX_NOTE ?>" value="<?= e($note) ?>"></label>
  <div class="rule-form__buttons">
    <button class="btn btn--primary" type="submit"><?= e(t('rules.save')) ?></button>
    <a class="btn btn--ghost" href="/settings/contacts"><?= e(t('common.cancel')) ?></a>
  </div>
</form>
