import { cfg, entries, field, html, icon } from '/assets/js/ui.js';

export default function notificationsPreferencesPage({ address, off, ready }) {
  return {
    title: 'E-mail preferences',
    back: ['/notifications', 'Notifications'],
    intro: html`<p>Everything appears in the application. Choose what you also want to receive at ${address}.</p>`,
    content: html`${!ready ? html`<div class="alert alert-info">${icon('info-circle')} <div>This system does not send e-mail at the moment. Your choice is kept for later.</div></div>` : ''}
    <form data-api="PUT /notifications/preferences" class="panel"><div class="panel-body row g-3">
${entries(({ inventory: 'Requests, equipment, returns, transfers, stock and warranties', tickets: 'New tickets, assignments, comments and due dates', maintenance: 'Requests, jobs, reminders and reports', account: 'Your role and account status', system: 'Announcements' })).map(([c, hint]) => field('checkbox', `email_${c}`, cfg.notificationCategories[c][0], !off.includes(c), { hint }))}
    </div>
<div class="panel-foot"><button class="btn btn-primary">Save</button></div></form>`,
  };
}
