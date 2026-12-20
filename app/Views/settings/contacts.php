<?php
/** @var string $title */
/** @var string|null $saved */
/** @var list<array{id: int, name: string, address: string, note: string}> $contacts */
/** @var string|null $notice */
?>
<?php require __DIR__ . '/_header.php'; ?>
<?php if ($notice !== null): ?>
  <p class="toast" role="status" data-toast><?= e(t('contacts.notice.' . $notice)) ?></p>
<?php endif; ?>
<p class="panel__text"><?= e(t('contacts.about')) ?></p>
<?php if ($contacts === []): ?>
  <p class="empty-note"><?= e(t('contacts.empty')) ?></p>
<?php else: ?>
  <ul class="list-card rule-list" role="list">
    <?php foreach ($contacts as $contact): ?>
      <li class="rule-item">
        <div class="rule-item__text">
          <b><?= e($contact['name']) ?></b>
          <span><?= e($contact['address']) ?><?= $contact['note'] !== '' ? ' · ' . e($contact['note']) : '' ?></span>
        </div>
        <div class="rule-item__actions"><a class="btn btn--ghost" href="/settings/contacts/edit?id=<?= e($contact['id']) ?>"><?= e(t('rules.edit')) ?></a></div>
        <form method="post" action="/settings/contacts/delete" data-confirm-form="<?= e(t('contacts.confirm_delete', ['name' => $contact['name']])) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= e($contact['id']) ?>">
          <button class="btn btn--ghost btn--danger" type="submit"><?= e(t('rules.delete')) ?></button>
        </form>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
<a class="btn btn--primary rule-new" href="/settings/contacts/edit"><?= e(t('contacts.new')) ?></a>
