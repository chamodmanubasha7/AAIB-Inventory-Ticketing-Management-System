/*
 * Forms. Every form with data-api="METHOD /address" is sent through api.js:
 *
 *   confirmation (data-confirm) -> loading state -> request -> message, or the errors next to the fields
 *
 * data-quiet: a small action such as "mark as read"; only the list and the counter follow.
 */
import { api } from './api.js';
import { loadUser, toLogin } from './auth.js';
import { clearErrors, showErrors } from './form-errors.js';
import { goFilter, refreshList } from './lists.js';
import { flash, go, reload } from './router.js';

const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
/** After changes here the menu, names or permissions on the screen may be out of date. */
const AFFECTS_USER = /^\/(settings|profile|roles|users|notification-settings|ticket-policies|maintenance\/settings|auth\/change-password)/;
let shellChanged = () => {};
let notesChanged = () => {};

/** Form fields as an object, with names such as "lines[3][note]" and "roles[]" as nested values */
export function valuesOf(data) {
  const out = {};
  for (const [name, value] of data) {
    if (value instanceof File) continue;
    const keys = [name.split('[')[0], ...[...name.matchAll(/\[([^\]]*)\]/g)].map((m) => m[1])];
    let box = out;
    keys.forEach((key, i) => {
      const k = key === '' ? Object.keys(box).length : key;
      box = box[k] = i === keys.length - 1 ? value : box[k] ?? {};
    });
  }
  return out;
}

export async function sendForm(form, submitter) {
  if (form.dataset.busy) return;
  const [method, path] = (submitter?.dataset.api ?? form.dataset.api).split(' ');
  const data = new FormData(form, submitter);
  for (const [name, value] of [...data]) if (value instanceof File && !value.size) data.delete(name);
  const withFiles = [...data.values()].some((v) => v instanceof File);
  const buttons = $$('button', form);
  form.dataset.busy = '1';
  buttons.forEach((b) => { b.disabled = true; });
  const quiet = form.hasAttribute('data-quiet');
  if (!quiet) submitter?.insertAdjacentHTML('afterbegin', '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>');
  clearErrors(form);
  try {
    const { data: result, message } = await api[method.toLowerCase()](path, withFiles ? data : valuesOf(data));
    if (path === '/auth/logout') { location.assign('/login'); return; }
    if (AFFECTS_USER.test(path)) { await loadUser(); shellChanged(); }
    if (quiet) { if (!await refreshList()) await reload(); } else if (result?.redirect) await go(result.redirect, { message, level: result.level }); else await reload({ message, level: result?.level });
    notesChanged();
  } catch (e) {
    if (e.status === 401) { toLogin(); return; }
    if (e.status === undefined) { console.error(e); e.message = 'Something went wrong. Please try again.'; }
    if (form.classList.contains('d-inline')) { flash(e.message, 'error'); scrollTo(0, 0); } else showErrors(form, e); // a single button has no room for a message
  } finally {
    delete form.dataset.busy;
    buttons.forEach((b) => { b.disabled = false; });
    if (submitter) $('.spinner-border', submitter)?.remove();
  }
}

/** Fields that depend on a choice: data-show-when="field=value|value" */
export function prepareForms(root) {
  $$('[data-show-when]', root).forEach((box) => {
    const [name, values] = box.dataset.showWhen.split('=');
    const form = box.closest('form');
    const sync = () => {
      const source = $(`[name="${name}"]:checked`, form) || $(`select[name="${name}"]`, form);
      const on = values.split('|').includes(source ? source.value : '');
      box.hidden = !on;
      $$('input,select,textarea', box).forEach((i) => { i.disabled = !on; });
    };
    form.addEventListener('change', sync);
    sync();
  });
}

export function startForms(options) {
  shellChanged = options.onUser;
  notesChanged = options.onNotes;
  const dialog = $('#confirmDialog');
  let waiting = null;
  document.addEventListener('submit', (e) => {
    e.preventDefault();
    const form = e.target;
    if (!form.dataset.api) { goFilter(form); return; }
    const message = e.submitter?.dataset.confirm || form.dataset.confirm;
    if (!message) { sendForm(form, e.submitter); return; }
    waiting = [form, e.submitter];
    $('.modal-body', dialog).textContent = message;
    bootstrap.Modal.getOrCreateInstance(dialog).show();
  });
  $('#confirmYes').addEventListener('click', () => {
    bootstrap.Modal.getInstance(dialog).hide();
    if (waiting) sendForm(...waiting);
    waiting = null;
  });

  document.addEventListener('change', (e) => { if (e.target.matches('[data-autosubmit]')) e.target.form.requestSubmit(); });
  document.addEventListener('click', (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    if (b.hasAttribute('data-print')) print();
    if (b.hasAttribute('data-check-all')) {
      const boxes = $$('input[type=checkbox]', b.closest('fieldset'));
      const all = boxes.every((c) => c.checked);
      boxes.forEach((c) => { c.checked = !all; });
    }
    // Lines of a purchase
    const lines = $('#purchaseLines');
    if (b.id === 'addLine') {
      const row = lines.rows[0].cloneNode(true);
      $$('input,select', row).forEach((i) => { i.value = ''; });
      lines.append(row);
      $('select', row).focus();
    }
    if (b.hasAttribute('data-remove') && lines.rows.length > 1) b.closest('tr').remove();
  });
}
