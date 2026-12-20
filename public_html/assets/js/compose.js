// Compose screen (SPEC §8.4): rich text editor, Cc/Bcc toggle, attachments with
// drag and drop and a progress bar, address suggestions, draft autosave and the
// 5-second "Undo".
// Without JavaScript the form posts a plain text body and files directly.

const form = document.querySelector('[data-compose]');
const UNDO_SECONDS = 5;
const AUTOSAVE_MS = 30000;

if (form) {
  const editor = form.querySelector('[data-editor]');
  const textarea = form.querySelector('[data-body-text]');
  const htmlField = form.querySelector('[data-body-html]');
  const tools = form.querySelector('[data-tools]');
  const picker = form.querySelector('[data-files]');
  const fileList = form.querySelector('[data-file-list]');
  const errors = form.querySelector('[data-errors]');
  const limit = Number(form.dataset.limit) || 0;
  let files = [];
  let pending = null;
  // Attachments already stored in the draft: the server takes them from there.
  let kept = [...form.querySelectorAll('[data-kept] input')].map((input) => ({ part: input.value, name: input.dataset.name, size: Number(input.dataset.size) }));
  form.querySelector('[data-kept]')?.remove();

  // ---------- Editor ----------
  editor.innerHTML = htmlField.value.trim() !== '' ? htmlField.value : textToHtml(textarea.value);
  textarea.hidden = true;
  textarea.disabled = true;
  editor.hidden = false;
  tools.hidden = false;
  if (textarea.autofocus) placeCaretAtStart(editor);

  for (const button of tools.querySelectorAll('[data-command]')) {
    button.addEventListener('mousedown', (event) => event.preventDefault()); // keep the selection
    button.addEventListener('click', () => {
      editor.focus();
      const command = button.dataset.command;
      if (command === 'createLink') {
        const url = window.prompt(form.dataset.msgLink, 'https://');
        if (url && /^(https?:\/\/|mailto:)/i.test(url.trim())) document.execCommand('createLink', false, url.trim());
      } else if (command === 'blockquote') {
        document.execCommand('formatBlock', false, 'blockquote');
      } else {
        document.execCommand(command, false);
      }
    });
  }

  // ---------- Scheduled sending (SPEC §9E) ----------
  form.querySelector('[data-schedule]')?.removeAttribute('hidden');

  // ---------- Reply templates (SPEC §9D) ----------
  const templatePick = tools.querySelector('[data-template-pick]');
  templatePick?.addEventListener('change', () => {
    const body = templatePick.value;
    templatePick.selectedIndex = 0;
    if (body === '') return;
    editor.focus();
    const html = body.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\r?\n/g, '<br>');
    document.execCommand('insertHTML', false, html);
  });

  // ---------- Cc / Bcc ----------
  const copies = form.querySelector('[data-copies]');
  const copiesToggle = form.querySelector('[data-copies-toggle]');
  if ([...copies.querySelectorAll('input')].every((input) => input.value === '')) {
    copies.hidden = true;
    copiesToggle.hidden = false;
  }
  copiesToggle.addEventListener('click', () => {
    copies.hidden = false;
    copiesToggle.hidden = true;
    copiesToggle.setAttribute('aria-expanded', 'true');
    copies.querySelector('input').focus();
  });

  // ---------- Drafts ----------
  const draftKey = form.querySelector('[data-draft-key]');
  const draftUid = form.querySelector('[data-draft-uid]');
  const draftStatus = form.querySelector('[data-draft-status]');
  const discardButton = form.querySelector('[data-draft-discard]');
  const draftsOn = form.dataset.drafts === '1';
  let dirty = false;
  let saving = null;
  let closed = false; // sent or discarded: nothing is saved any more
  if (draftsOn && !draftKey.value) {
    draftKey.value = [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('');
  }
  form.querySelector('[data-draft-save]')?.remove();
  form.addEventListener('input', () => { dirty = true; });
  form.addEventListener('change', () => { dirty = true; });

  function draftData(withFiles) {
    htmlField.value = editor.innerHTML;
    const data = new FormData(form);
    data.delete('files[]');
    for (const file of kept) data.append('keep[]', file.part);
    for (const file of withFiles) data.append('files[]', file, file.name);
    return data;
  }

  function isEmpty() {
    return editor.textContent.trim() === '' && !files.length && !kept.length
      && ['to', 'cc', 'bcc', 'subject'].every((name) => form.elements[name].value.trim() === '');
  }

  function saveDraft(leaving = false) {
    if (!draftsOn || closed || pending || saving || !dirty || (isEmpty() && draftUid.value === '0')) return;
    if (leaving) {
      // The page may be gone before an answer comes: fields only, no uploads.
      if (navigator.sendBeacon('/compose/draft', draftData([]))) dirty = false;
      return;
    }
    let sending = limit > 0 && totalSize() > limit ? [] : [...files];
    dirty = false;
    saving = fetch('/compose/draft', { method: 'POST', headers: { Accept: 'application/json' }, body: draftData(sending) })
      .then(async (response) => {
        const body = await response.json().catch(() => null);
        if (!response.ok || !body?.ok) throw new Error(body?.message || form.dataset.msgDraftError);
        const removed = sending.filter((file) => !files.includes(file));
        files = files.filter((file) => !sending.includes(file));
        kept = body.attachments;
        if (removed.length) {
          // Removed while the upload was running: leave them out of the next version.
          kept = kept.filter((k) => !removed.some((file) => file.name === k.name && file.size === k.size));
          dirty = true;
        }
        draftUid.value = '0';
        draftStatus.textContent = body.message;
        if (discardButton) discardButton.hidden = false;
        renderFiles();
      })
      .catch((error) => {
        dirty = true;
        draftStatus.textContent = error instanceof TypeError ? form.dataset.msgDraftError : error.message;
      })
      .finally(() => { saving = null; });
  }

  setInterval(saveDraft, AUTOSAVE_MS);
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') saveDraft();
  });
  window.addEventListener('pagehide', () => saveDraft(true));

  async function discard() {
    if (!window.confirm(form.dataset.msgDiscard)) return;
    closed = true;
    await saving;
    const response = await fetch('/compose/discard', { method: 'POST', headers: { Accept: 'application/json' }, body: draftData([]) }).catch(() => null);
    if (response?.ok) {
      window.location.assign('/');
      return;
    }
    closed = false;
    showErrors([form.dataset.msgDraftError]);
  }

  // ---------- Attachments ----------
  for (const element of form.querySelectorAll('[data-no-js-files]')) element.remove();
  picker.disabled = false;
  picker.addEventListener('change', () => {
    addFiles(picker.files);
    picker.value = '';
  });
  const drop = form.querySelector('[data-drop]');
  drop.addEventListener('dragover', (event) => {
    if ([...event.dataTransfer.types].includes('Files')) {
      event.preventDefault();
      drop.classList.add('is-dropping');
    }
  });
  drop.addEventListener('dragleave', () => drop.classList.remove('is-dropping'));
  drop.addEventListener('drop', (event) => {
    if (!event.dataTransfer.files.length) return;
    event.preventDefault();
    drop.classList.remove('is-dropping');
    addFiles(event.dataTransfer.files);
  });

  function addFiles(list) {
    files = [...files, ...list];
    dirty = true;
    renderFiles();
  }

  function renderFiles() {
    fileList.replaceChildren(...[...kept, ...files].map((file) => {
      const item = document.createElement('li');
      item.className = 'compose-file';
      const name = document.createElement('span');
      name.textContent = `${file.name} · ${formatSize(file.size)}`;
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'compose-file__remove';
      remove.setAttribute('aria-label', form.dataset.msgRemove.replace('{name}', file.name));
      remove.textContent = '×';
      remove.addEventListener('click', () => {
        files = files.filter((f) => f !== file);
        kept = kept.filter((f) => f !== file);
        dirty = true;
        renderFiles();
      });
      item.append(name, remove);
      return item;
    }));
    const tooLarge = limit > 0 && totalSize() > limit;
    showErrors(tooLarge ? [form.dataset.msgTooLarge] : []);
  }

  renderFiles();

  function totalSize() {
    return files.reduce((sum, file) => sum + file.size, 0);
  }

  // ---------- Address suggestions ----------
  let contacts = null;
  const loadContacts = async () => {
    if (contacts) return contacts;
    contacts = [];
    try {
      const response = await fetch('/compose/contacts', { headers: { Accept: 'application/json' } });
      if (response.ok) contacts = (await response.json()).contacts ?? [];
    } catch { /* suggestions are optional */ }
    return contacts;
  };
  for (const input of form.querySelectorAll('[data-address]')) suggest(input);

  function suggest(input) {
    const list = document.createElement('ul');
    list.className = 'suggest';
    list.id = `${input.id}-suggest`;
    list.setAttribute('role', 'listbox');
    list.hidden = true;
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', list.id);
    input.closest('.compose-field').append(list);
    let active = -1;

    const close = () => { list.hidden = true; active = -1; input.removeAttribute('aria-activedescendant'); };
    const choose = (contact) => {
      const parts = input.value.split(',');
      parts.pop();
      const label = contact.name ? `${contact.name.replace(/[",<>]/g, '')} <${contact.email}>` : contact.email;
      input.value = [...parts.map((p) => p.trim()).filter(Boolean), label].join(', ') + ', ';
      close();
      input.focus();
    };
    input.addEventListener('focus', loadContacts, { once: true });
    input.addEventListener('input', async () => {
      const term = input.value.split(',').pop().trim().toLocaleLowerCase();
      const all = await loadContacts();
      const matches = term.length < 1 ? [] : all.filter((c) =>
        c.email.includes(term) || (c.name || '').toLocaleLowerCase().includes(term)).slice(0, 6);
      list.replaceChildren(...matches.map((contact, i) => {
        const option = document.createElement('li');
        option.id = `${list.id}-${i}`;
        option.setAttribute('role', 'option');
        option.className = 'suggest__item';
        option.textContent = contact.name ? `${contact.name} <${contact.email}>` : contact.email;
        option.addEventListener('mousedown', (event) => { event.preventDefault(); choose(contact); });
        option.contact = contact;
        return option;
      }));
      active = -1;
      list.hidden = matches.length === 0;
    });
    input.addEventListener('keydown', (event) => {
      if (list.hidden) return;
      const options = [...list.children];
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        active = (active + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
        options.forEach((o, i) => o.setAttribute('aria-selected', String(i === active)));
        input.setAttribute('aria-activedescendant', options[active].id);
      } else if (event.key === 'Enter' && active >= 0) {
        event.preventDefault();
        choose(options[active].contact);
      } else if (event.key === 'Escape') {
        close();
      }
    });
    input.addEventListener('blur', () => setTimeout(close, 100));
  }

  // ---------- Send with undo ----------
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    if (pending) return;
    if (event.submitter?.matches('[data-draft-discard]')) {
      discard();
      return;
    }
    if (limit > 0 && totalSize() > limit) {
      showErrors([form.dataset.msgTooLarge]);
      return;
    }
    htmlField.value = editor.innerHTML;
    const scheduleField = form.querySelector('[data-schedule-field]');
    const scheduleInput = form.querySelector('[data-schedule-input]');
    if (scheduleField) scheduleField.value = '';
    if (scheduleInput?.value) {
      const at = Math.floor(new Date(scheduleInput.value).getTime() / 1000);
      if (!Number.isFinite(at) || at < Date.now() / 1000 + 60) {
        showErrors([form.dataset.msgSchedule]);
        return;
      }
      scheduleField.value = String(at);
    }
    // 5 s: the countdown here. 0: send at once. Longer or scheduled: the server keeps the mail in the outbox.
    if (!scheduleField?.value && Number(form.dataset.undo ?? '5') === 5) startCountdown();
    else {
      pending = {};
      form.querySelector('[data-send]').disabled = true;
      upload();
    }
  });

  function startCountdown() {
    const toast = document.createElement('p');
    toast.className = 'toast toast--fixed';
    toast.setAttribute('role', 'status');
    const label = document.createElement('span');
    const undo = document.createElement('button');
    undo.type = 'button';
    undo.textContent = form.dataset.msgUndo;
    toast.append(label, undo);
    document.body.append(toast);
    let left = UNDO_SECONDS;
    const tick = () => { label.textContent = form.dataset.msgSending.replace('{seconds}', String(left)); };
    tick();
    const timer = setInterval(() => {
      left -= 1;
      if (left > 0) {
        tick();
        return;
      }
      clearInterval(timer);
      toast.remove();
      upload();
    }, 1000);
    pending = { timer, toast };
    form.querySelector('[data-send]').disabled = true;
    undo.addEventListener('click', () => {
      clearInterval(timer);
      toast.remove();
      pending = null;
      form.querySelector('[data-send]').disabled = false;
      editor.focus();
    });
  }

  async function upload() {
    closed = true;
    await saving; // a running autosave changes which attachments are stored
    const data = draftData(files);
    const progress = form.querySelector('[data-progress]');
    const bar = form.querySelector('[data-progress-bar]');
    form.querySelector('[data-progress-label]').textContent = form.dataset.msgUploading;
    progress.hidden = false;

    const request = new XMLHttpRequest();
    request.open('POST', form.action);
    request.setRequestHeader('Accept', 'application/json');
    request.upload.addEventListener('progress', (event) => {
      if (event.lengthComputable) bar.value = Math.round((event.loaded / event.total) * 100);
    });
    request.addEventListener('load', () => {
      let body = null;
      try { body = JSON.parse(request.responseText); } catch { /* not JSON */ }
      if (body?.ok) {
        window.location.assign(body.redirect || '/');
        return;
      }
      if (request.status === 401) {
        window.location.assign('/login');
        return;
      }
      fail(body?.errors ?? [form.dataset.msgError]);
    });
    request.addEventListener('error', () => fail([form.dataset.msgError]));
    request.send(data);

    function fail(messages) {
      progress.hidden = true;
      bar.value = 0;
      pending = null;
      closed = false;
      form.querySelector('[data-send]').disabled = false;
      showErrors(messages);
    }
  }

  function showErrors(messages) {
    errors.replaceChildren(...messages.map((message) => {
      const p = document.createElement('p');
      p.textContent = message;
      return p;
    }));
    errors.hidden = messages.length === 0;
    if (messages.length) errors.scrollIntoView({ block: 'nearest' });
  }
}

function textToHtml(text) {
  const div = document.createElement('div');
  div.textContent = text;
  return div.innerHTML.replace(/\n/g, '<br>');
}

function placeCaretAtStart(element) {
  element.focus();
  const range = document.createRange();
  range.setStart(element, 0);
  range.collapse(true);
  const selection = window.getSelection();
  selection.removeAllRanges();
  selection.addRange(range);
}

function formatSize(bytes) {
  if (bytes < 1024) return `${bytes} B`;
  const units = ['KB', 'MB', 'GB'];
  let value = bytes / 1024;
  let unit = 0;
  while (value >= 1024 && unit < units.length - 1) { value /= 1024; unit += 1; }
  const number = value >= 10 ? Math.round(value) : value.toFixed(1);
  return `${String(number).replace('.', ['tr', 'de'].includes(document.documentElement.lang) ? ',' : '.')} ${units[unit]}`;
}
