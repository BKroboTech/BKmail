// Compose screen (SPEC §8.4): rich text editor, Cc/Bcc toggle, attachments with
// drag and drop and a progress bar, address suggestions and the 5-second "Undo".
// Without JavaScript the form posts a plain text body and files directly.

const form = document.querySelector('[data-compose]');
const UNDO_SECONDS = 5;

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
    renderFiles();
  }

  function renderFiles() {
    fileList.replaceChildren(...files.map((file, index) => {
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
        files.splice(index, 1);
        renderFiles();
      });
      item.append(name, remove);
      return item;
    }));
    const tooLarge = limit > 0 && totalSize() > limit;
    showErrors(tooLarge ? [form.dataset.msgTooLarge] : []);
  }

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
    if (limit > 0 && totalSize() > limit) {
      showErrors([form.dataset.msgTooLarge]);
      return;
    }
    htmlField.value = editor.innerHTML;
    startCountdown();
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

  function upload() {
    const data = new FormData(form);
    data.delete('files[]');
    for (const file of files) data.append('files[]', file, file.name);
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
  return `${String(number).replace('.', document.documentElement.lang === 'tr' ? ',' : '.')} ${units[unit]}`;
}
