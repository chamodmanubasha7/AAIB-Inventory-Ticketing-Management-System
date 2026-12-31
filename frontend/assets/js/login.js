/* Sign in, ask for a password link, choose a new password. login.html serves all three addresses. */
import { api } from './api.js';
import { clearErrors, showErrors } from './form-errors.js';
import { emptyState, field, html, render } from './ui.js';

const $ = (s) => document.querySelector(s);
const NOTE = 'login-note'; // one message for the next page, e.g. "Your password was changed."
const token = location.pathname.match(/^\/reset-password\/(\w+)$/)?.[1];
const next = () => {
  const to = new URLSearchParams(location.search).get('next') ?? '';
  return /^\/(?![/\\])/.test(to) ? to : '/dashboard'; // only addresses of this system
};
const wide = { required: true, col: 'col-12' };
const button = (text) => html`<div class="col-12"><button class="btn btn-primary w-100">${text}</button></div>`;

const forms = {
  login: (app) => ({
    title: 'Sign in', send: '/auth/login', done: () => location.replace(next()),
    content: html`${field('email', 'email', 'E-mail', null, { ...wide, autocomplete: 'username' })}${field('password', 'password', 'Password', null, { ...wide, autocomplete: 'current-password' })}
      <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="remember" value="1" id="remember"><label class="form-check-label" for="remember">Remember me on this computer for ${app.rememberDays} days</label></div></div>
      ${button('Sign in')}<div class="col-12 text-center"><a href="/forgot-password">Forgot your password?</a></div>`,
  }),
  forgot: () => ({
    title: 'Reset your password', send: '/auth/forgot-password', intro: 'Enter your work e-mail. If it belongs to an active account, you will receive a link to choose a new password.',
    content: html`${field('email', 'email', 'E-mail', null, { ...wide, autocomplete: 'username' })}${button('Send reset link')}<div class="col-12 text-center"><a href="/login">Back to sign in</a></div>`,
  }),
  reset: () => ({
    title: 'Choose a new password', send: '/auth/reset-password',
    content: html`<input type="hidden" name="token" value="${token}">${field('password', 'password', 'New password', null, { ...wide, autocomplete: 'new-password', hint: 'At least 10 characters with upper-case and lower-case letters and a number.' })}${field('password', 'password_confirm', 'Repeat password', null, { ...wide, autocomplete: 'new-password' })}${button('Change password')}`,
  }),
};

function note(message, tone = 'success', symbol = 'check-circle') {
  $('#messages').innerHTML = render(html`<div class="alert alert-${tone}" role="${tone === 'danger' ? 'alert' : 'status'}"><i class="bi bi-${symbol}" aria-hidden="true"></i><span>${message}</span></div>`);
}
function later(message, address) { // sessionStorage holds only this sentence, never anything about the sign-in
  sessionStorage.setItem(NOTE, message);
  location.replace(address);
}

function show(app, page) {
  document.title = `${page.title} – ${app.settings.org_short_name}`;
  $('h1').textContent = page.title;
  $('#intro').textContent = page.intro ?? '';
  const form = $('#form');
  form.innerHTML = render(page.content);
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const send = form.querySelector('button');
    if (send.disabled) return;
    send.disabled = true;
    clearErrors(form);
    try {
      const { data, message } = await api.post(page.send, Object.fromEntries(new FormData(form)));
      if (page.done) page.done(); else later(message, data.redirect);
    } catch (x) {
      showErrors(form, x);
      send.disabled = false;
    }
  });
  form.querySelector('input:not([type=hidden])')?.focus();
}

try {
  const { data: app } = await api.get('/app');
  document.querySelectorAll('[data-text]').forEach((el) => { el.textContent = app.settings[el.dataset.text] ?? ''; });
  if (app.settings.logo_file) {
    $('#brandLogo').src = `/api/files/logo?v=${app.settings.logo_file}`;
    $('#brandLogo').hidden = false;
    $('#brandMark').hidden = true;
  }
  if (app.signedIn && !token) location.replace(next());
  else {
    const message = sessionStorage.getItem(NOTE);
    sessionStorage.removeItem(NOTE);
    if (message) note(message);
    if (token) await api.get(`/auth/reset-password/${token}`);
    show(app, forms[token ? 'reset' : location.pathname.startsWith('/forgot-password') ? 'forgot' : 'login'](app));
  }
} catch (e) {
  if (e.status === 410) { show({ settings: {} , rememberDays: 0 }, forms.forgot()); note(e.message, 'danger', 'exclamation-circle'); } else $('#form').innerHTML = render(emptyState('The system cannot be reached', e.message, 'wifi-off'));
}
