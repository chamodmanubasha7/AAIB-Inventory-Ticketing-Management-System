import { field, html } from '/assets/js/ui.js';

export default function profilePasswordPage({ forced }) {
  return {
    title: 'Change password',
    back: ['/profile', 'My profile'],
    intro: forced ? html`<p>You signed in with a temporary password. Choose your own to continue.</p>` : '',
    content: html`<form data-api="POST /auth/change-password" class="panel" style="max-width:520px"><div class="panel-body row g-3">
    ${field('password', 'current', 'Current password', null, { required: true, col: 'col-12', autocomplete: 'current-password' })}
        ${field('password', 'password', 'New password', null, { required: true, col: 'col-12', autocomplete: 'new-password', hint: 'At least 10 characters with upper-case and lower-case letters and a number.' })}
        ${field('password', 'password_confirm', 'Repeat new password', null, { required: true, col: 'col-12', autocomplete: 'new-password' })}
    </div>
    <div class="panel-foot"><button class="btn btn-primary">Change password</button></div></form>`,
  };
}
