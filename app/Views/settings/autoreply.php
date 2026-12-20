<?php
/** @var string $title */
/** @var string|null $saved */
/** @var bool $enabled */
/** @var string $starts_on */
/** @var string $ends_on */
/** @var string $subject */
/** @var string $body */
/** @var string|null $error */
/** @var string|null $notice */
/** @var bool $background */
/** @var int $maxSubject */
/** @var int $maxBody */
?>
<?php require __DIR__ . '/_header.php'; ?>
<?php if ($notice !== null): ?>
  <p class="toast" role="status" data-toast><?= e(t('autoreply.notice.' . $notice)) ?></p>
<?php endif; ?>
<?php if ($error !== null): ?>
  <p class="alert alert--error" role="alert"><?= e($error) ?></p>
<?php endif; ?>
<p class="panel__text"><?= e(t('autoreply.about')) ?></p>
<?php if (!$background): ?>
  <p class="alert alert--warn"><?= e(t('autoreply.needs_background')) ?> <a href="/settings/notifications"><?= e(t('notify.title')) ?></a></p>
<?php endif; ?>
<form class="rule-form" method="post" action="/settings/autoreply">
  <?= csrf_field() ?>
  <label class="check"><input type="checkbox" name="enabled" value="1"<?= $enabled ? ' checked' : '' ?>><span><?= e(t('autoreply.enable')) ?></span></label>
  <label class="field"><span><?= e(t('autoreply.starts')) ?></span>
    <input class="input" name="starts_on" type="date" value="<?= e($starts_on) ?>"></label>
  <label class="field"><span><?= e(t('autoreply.ends')) ?></span>
    <input class="input" name="ends_on" type="date" value="<?= e($ends_on) ?>"></label>
  <label class="field"><span><?= e(t('autoreply.subject')) ?></span>
    <input class="input" name="subject" type="text" maxlength="<?= $maxSubject ?>" value="<?= e($subject) ?>" placeholder="<?= e(t('autoreply.subject_hint')) ?>"></label>
  <label class="field"><span><?= e(t('autoreply.body')) ?></span>
    <textarea class="input" name="body" rows="8" maxlength="<?= $maxBody ?>"><?= e($body) ?></textarea></label>
  <p class="panel__hint"><?= e(t('autoreply.rules_hint')) ?></p>
  <div class="rule-form__buttons">
    <button class="btn btn--primary" type="submit"><?= e(t('rules.save')) ?></button>
  </div>
</form>
