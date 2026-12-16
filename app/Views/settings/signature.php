<?php
/** @var string $signature */
require __DIR__ . '/_header.php';
?>
<section class="panel">
  <form method="post" action="/settings/signature" class="stack">
    <?= csrf_field() ?>
    <label class="sr-only" for="signature-text"><?= e(t('settings.signature')) ?></label>
    <textarea id="signature-text" name="signature" class="input textarea" rows="6" maxlength="2000" aria-describedby="signature-help"><?= e($signature) ?></textarea>
    <div class="panel__row">
      <span class="field__help" id="signature-help"><?= e(t('settings.signature_hint')) ?></span>
      <button type="submit" class="btn btn--primary"><?= e(t('common.save')) ?></button>
    </div>
  </form>
</section>
