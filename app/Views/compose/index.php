<?php
/** @var string $mode new | reply | reply_all | forward */
/** @var \App\Models\Folder|null $folder */
/** @var \App\Models\Message|null $original */
/** @var string $from */
/** @var list<array{id: int, name: string, body: string}> $templates */
/** @var array{to: string, cc: string, bcc: string, subject: string, body_text: string, body_html: string, quote: bool, forward_parts: list<string>, draft_key: string, draft_uid: int, kept: list<array{part: string, name: string, size: int}>} $form */
/** @var bool $draftsAvailable */
/** @var array{key: string, count: int}|null $notice */
/** @var string $quoteText */
/** @var list<string> $errors */
/** @var int $limit */
/** @var string $closeUrl */
$showCopies = $form['cc'] !== '' || $form['bcc'] !== ''; // without JavaScript Cc and Bcc are always shown
?>
<form class="compose" method="post" action="/compose/send" enctype="multipart/form-data" data-compose
      data-limit="<?= $limit ?>"
      data-undo="<?= e((new \App\Models\UserPrefs(\App\Core\App::db()))->undoDelay($from)) ?>"
      data-msg-sending="<?= e(t('compose.sending', ['seconds' => '{seconds}'])) ?>"
      data-msg-undo="<?= e(t('compose.undo')) ?>"
      data-msg-schedule="<?= e(t('compose.error.schedule')) ?>"
      data-msg-uploading="<?= e(t('compose.uploading')) ?>"
      data-msg-too-large="<?= e(t('compose.error.upload_too_large', ['size' => format_bytes($limit)])) ?>"
      data-msg-error="<?= e(t('compose.error.send_other')) ?>"
      data-msg-link="<?= e(t('compose.link_prompt')) ?>"
      data-msg-remove="<?= e(t('compose.remove_file', ['name' => '{name}'])) ?>"
      data-drafts="<?= $draftsAvailable ? '1' : '0' ?>"
      data-msg-discard="<?= e(t('compose.draft.confirm_discard')) ?>"
      data-msg-draft-error="<?= e(t('compose.draft.error')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="draft_key" value="<?= e($form['draft_key']) ?>" data-draft-key>
  <input type="hidden" name="draft_uid" value="<?= $form['draft_uid'] ?>" data-draft-uid>
  <input type="hidden" name="mode" value="<?= e($mode) ?>">
  <?php if ($original !== null && $folder !== null): ?>
    <input type="hidden" name="folder" value="<?= e($folder->path) ?>">
    <input type="hidden" name="uid" value="<?= $original->uid ?>">
  <?php endif; ?>

  <header class="compose-bar">
    <a class="icon-btn" href="<?= e($closeUrl) ?>" aria-label="<?= e(t('compose.close')) ?>"><?= icon('close', 22, 2.2) ?></a>
    <h1 class="compose-bar__title"><?= e(t('compose.title.' . $mode)) ?></h1>
    <button class="btn btn--primary compose-bar__send" type="submit" data-send><?= e(t('compose.send')) ?><?= icon('send', 18, 2.4) ?></button>
  </header>

  <div class="alert alert--error" role="alert" data-errors<?= $errors === [] ? ' hidden' : '' ?>>
    <?php foreach ($errors as $error): ?><p><?= e($error) ?></p><?php endforeach; ?>
  </div>

  <?php if ($notice !== null): ?>
    <p class="toast" role="status"><?= e(t('mail.done.' . $notice['key'])) ?></p>
  <?php endif; ?>

  <section class="compose-fields">
    <div class="compose-field">
      <span class="compose-field__label"><?= e(t('reader.from')) ?></span>
      <span class="compose-field__value"><?= e($from) ?></span>
    </div>
    <div class="compose-field">
      <label class="compose-field__label" for="to"><?= e(t('reader.to')) ?></label>
      <input class="compose-field__input" id="to" name="to" type="text" inputmode="email" autocomplete="off" spellcheck="false" value="<?= e($form['to']) ?>" data-address<?= $mode === 'new' || $mode === 'forward' ? ' autofocus' : '' ?>>
      <button class="compose-field__toggle" type="button" data-copies-toggle aria-expanded="<?= $showCopies ? 'true' : 'false' ?>" aria-controls="copies" hidden><?= e(t('compose.copies')) ?></button>
    </div>
    <div id="copies" class="compose-copies" data-copies>
      <div class="compose-field">
        <label class="compose-field__label" for="cc"><?= e(t('reader.cc')) ?></label>
        <input class="compose-field__input" id="cc" name="cc" type="text" inputmode="email" autocomplete="off" spellcheck="false" value="<?= e($form['cc']) ?>" data-address>
      </div>
      <div class="compose-field">
        <label class="compose-field__label" for="bcc"><?= e(t('compose.bcc')) ?></label>
        <input class="compose-field__input" id="bcc" name="bcc" type="text" inputmode="email" autocomplete="off" spellcheck="false" value="<?= e($form['bcc']) ?>" data-address>
      </div>
    </div>
    <div class="compose-field">
      <label class="compose-field__label" for="subject"><?= e(t('compose.subject')) ?></label>
      <input class="compose-field__input compose-field__input--subject" id="subject" name="subject" type="text" maxlength="400" value="<?= e($form['subject']) ?>">
    </div>
  </section>

  <div class="compose-tools" role="toolbar" aria-label="<?= e(t('compose.tools')) ?>" data-tools hidden>
    <button type="button" class="compose-tool compose-tool--bold" data-command="bold" aria-label="<?= e(t('compose.bold')) ?>" title="<?= e(t('compose.bold')) ?>">B</button>
    <button type="button" class="compose-tool compose-tool--italic" data-command="italic" aria-label="<?= e(t('compose.italic')) ?>" title="<?= e(t('compose.italic')) ?>">I</button>
    <button type="button" class="compose-tool compose-tool--underline" data-command="underline" aria-label="<?= e(t('compose.underline')) ?>" title="<?= e(t('compose.underline')) ?>">U</button>
    <button type="button" class="compose-tool" data-command="insertUnorderedList" aria-label="<?= e(t('compose.list')) ?>" title="<?= e(t('compose.list')) ?>"><?= icon('list', 20) ?></button>
    <button type="button" class="compose-tool" data-command="createLink" aria-label="<?= e(t('compose.link')) ?>" title="<?= e(t('compose.link')) ?>"><?= icon('link', 20) ?></button>
    <button type="button" class="compose-tool" data-command="blockquote" aria-label="<?= e(t('compose.quote_block')) ?>" title="<?= e(t('compose.quote_block')) ?>"><?= icon('quote', 20) ?></button>
    <?php if ($templates !== []): ?>
      <label class="sr-only" for="template-pick"><?= e(t('templates.insert')) ?></label>
      <select id="template-pick" class="compose-template" data-template-pick>
        <option value=""><?= e(t('templates.insert')) ?></option>
        <?php foreach ($templates as $template): ?>
          <option value="<?= e($template['body']) ?>"><?= e($template['name']) ?></option>
        <?php endforeach; ?>
      </select>
    <?php endif; ?>
    <label class="compose-tool" title="<?= e(t('compose.attach')) ?>">
      <?= icon('clip', 20) ?><span class="sr-only"><?= e(t('compose.attach')) ?></span>
      <input class="sr-only" type="file" multiple data-files disabled>
    </label>
  </div>

  <details class="compose-schedule" data-schedule hidden>
    <summary><?= e(t('compose.schedule')) ?></summary>
    <label class="sr-only" for="schedule-at"><?= e(t('compose.schedule')) ?></label>
    <input id="schedule-at" class="input" type="datetime-local" data-schedule-input>
    <input type="hidden" name="send_at" value="" data-schedule-field>
    <p class="hint"><?= e(t('compose.schedule_hint')) ?></p>
  </details>

  <section class="compose-body" data-drop>
    <label class="sr-only" for="body-text"><?= e(t('compose.body')) ?></label>
    <textarea id="body-text" class="compose-body__text" name="body_text" rows="12"<?= $mode !== 'new' && $mode !== 'forward' ? ' autofocus' : '' ?> data-body-text><?= e($form['body_text']) ?></textarea>
    <input type="hidden" name="body_html" value="<?= e($form['body_html']) ?>" data-body-html>
    <div class="compose-body__editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="<?= e(t('compose.body')) ?>" data-editor hidden></div>

    <?php if ($form['kept'] !== []): ?>
      <fieldset class="compose-forward" data-kept>
        <legend><?= e(t('compose.draft.files')) ?></legend>
        <?php foreach ($form['kept'] as $file): ?>
          <label class="check">
            <input type="checkbox" name="keep[]" value="<?= e($file['part']) ?>" checked data-name="<?= e($file['name']) ?>" data-size="<?= $file['size'] ?>">
            <span><?= e($file['name']) ?> · <?= e(format_bytes($file['size'])) ?></span>
          </label>
        <?php endforeach; ?>
      </fieldset>
    <?php endif; ?>
    <ul class="compose-files" data-file-list aria-live="polite"></ul>
    <p class="hint compose-files__limit" data-no-js-files><?= e(t('compose.limit', ['size' => format_bytes($limit)])) ?></p>
    <p class="hint compose-files__fallback" data-no-js-files>
      <label for="files-plain"><?= e(t('compose.attach')) ?></label>
      <input id="files-plain" type="file" name="files[]" multiple>
    </p>

    <?php if ($original !== null && $mode === 'forward' && $original->attachments !== []): ?>
      <fieldset class="compose-forward">
        <legend><?= e(t('compose.forward_files')) ?></legend>
        <?php foreach ($original->attachments as $file): ?>
          <label class="check">
            <input type="checkbox" name="forward_parts[]" value="<?= e($file->part) ?>"<?= in_array($file->part, $form['forward_parts'], true) ? ' checked' : '' ?>>
            <span><?= e($file->name) ?> · <?= e(format_bytes($file->size)) ?></span>
          </label>
        <?php endforeach; ?>
      </fieldset>
    <?php endif; ?>

    <?php if ($quoteText !== ''): ?>
      <div class="compose-quote">
        <label class="check">
          <input type="checkbox" name="quote" value="1"<?= $form['quote'] ? ' checked' : '' ?>>
          <span><?= e(t($mode === 'forward' ? 'compose.include_forward' : 'compose.include_quote')) ?></span>
        </label>
        <details>
          <summary><?= e(t('compose.show_quote')) ?></summary>
          <pre class="compose-quote__text"><?= e($quoteText) ?></pre>
        </details>
      </div>
    <?php endif; ?>
  </section>

  <div class="compose-draft">
    <span class="compose-draft__status" role="status" data-draft-status><?= $draftsAvailable ? '' : e(t('compose.draft.no_folder')) ?></span>
    <?php if ($draftsAvailable): ?>
      <button class="btn btn--ghost" type="submit" formaction="/compose/draft" formnovalidate data-draft-save><?= e(t('compose.draft.save')) ?></button>
      <button class="btn btn--ghost compose-draft__discard" type="submit" formaction="/compose/discard" formnovalidate data-draft-discard<?= $form['draft_key'] === '' && $form['draft_uid'] === 0 ? ' hidden' : '' ?>><?= e(t('compose.draft.discard')) ?></button>
    <?php endif; ?>
  </div>

  <div class="compose-progress" data-progress hidden>
    <span class="compose-progress__label" data-progress-label></span>
    <progress max="100" value="0" data-progress-bar></progress>
  </div>
</form>
