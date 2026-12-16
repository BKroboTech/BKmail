<?php
$keys = [
    'compose' => ['c'], 'reply' => ['r'], 'reply_all' => ['a'], 'forward' => ['f'], 'delete' => ['e', 'Del'],
    'next' => ['j'], 'prev' => ['k'], 'search' => ['/'], 'help' => ['?'],
];
?>
<dialog class="shortcuts" data-shortcuts aria-labelledby="shortcuts-title">
  <h2 class="panel__title" id="shortcuts-title"><?= e(t('keys.title')) ?></h2>
  <dl class="shortcuts__list">
    <?php foreach ($keys as $name => $list): ?>
      <div class="shortcuts__row">
        <dt><?php foreach ($list as $key): ?><kbd><?= e($key) ?></kbd><?php endforeach; ?></dt>
        <dd><?= e(t('keys.' . $name)) ?></dd>
      </div>
    <?php endforeach; ?>
  </dl>
  <label class="shortcuts__toggle"><input type="checkbox" data-shortcuts-enabled checked> <?= e(t('keys.enabled')) ?></label>
  <form method="dialog"><button class="btn btn--outline" type="submit"><?= e(t('common.close')) ?></button></form>
</dialog>
