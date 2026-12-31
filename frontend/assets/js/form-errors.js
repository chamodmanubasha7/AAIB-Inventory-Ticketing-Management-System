/* Messages of the backend about refused forms */
import { html, render } from './ui.js';

const $ = (s, el) => el.querySelector(s);
const $$ = (s, el) => [...el.querySelectorAll(s)];

export function clearErrors(form) {
  $('.form-problem', form)?.remove();
  $$('.is-invalid', form).forEach((i) => { i.classList.remove('is-invalid'); i.removeAttribute('aria-invalid'); });
  $$('.invalid-feedback', form).forEach((m) => m.remove());
}

/** Shows what the backend refused: next to the field, or above the form when there is no such field. */
export function showErrors(form, error) {
  clearErrors(form);
  const rest = [];
  for (const [key, message] of Object.entries(error.errors ?? {})) {
    const name = key.split('.').map((k, i) => (i ? `[${k}]` : k)).join('');
    const input = $$('input:not([type=hidden]),select,textarea', form).find((i) => i.name === name || i.name === `${name}[]`);
    if (!input) { rest.push(message); continue; }
    input.classList.add('is-invalid');
    input.setAttribute('aria-invalid', 'true');
    input.setAttribute('aria-describedby', `${input.id}_err`);
    (input.closest('.form-check') ?? input).insertAdjacentHTML('afterend', render(html`<div class="invalid-feedback d-block" id="${input.id}_err">${message}</div>`));
  }
  const text = [error.message, ...rest].join(' ');
  form.insertAdjacentHTML('afterbegin', render(html`<div class="form-problem"><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><span>${text}</span></div></div>`));
  const first = $('.is-invalid', form);
  if (first) first.focus(); else $('.form-problem', form).scrollIntoView({ block: 'center' });
}
