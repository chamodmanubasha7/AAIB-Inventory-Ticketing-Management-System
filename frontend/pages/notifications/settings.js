import { cfg, each, emptyState, entries, field, fmtDate, fmtDateTime, html, icon, nameOf, num, postButton, size, statCard, statusBadge, viewTabs } from '/assets/js/ui.js';

export default function notificationsSettingsPage({ changed, counts, last, late, problem, rows, s, seen, view }) {
  return {
    title: 'Notification settings',
    actions: view === '' ? postButton('POST /notification-settings/test', 'Send test e-mail', 'btn-outline-secondary', '', 'send') : view === 'log' && counts.failed ? postButton('POST /notification-settings/retry', 'Try failed e-mails again', 'btn-outline-secondary', '', 'arrow-repeat') : view === 'jobs' ? postButton('POST /notification-settings/run', 'Run all jobs now', 'btn-outline-secondary', '', 'play') : '',
    content: html`${viewTabs(view, { '': 'General', templates: 'E-mail templates', log: 'E-mail delivery', jobs: 'Automatic jobs' })}
    ${view === '' ? html`${problem ? html`<div class="alert alert-warning">${icon('envelope-exclamation')} <div><strong>E-mail is not configured.</strong> ${problem} Notifications inside the application work without it.</div></div>` : ''}
    ${late ? html`<div class="alert alert-warning">${icon('clock-history')} <div><strong>The automatic jobs are not running.</strong> ${seen ? `Last run: ${fmtDateTime(seen)}.` : 'They have never run.'} Restart the app container, or see the installation guide.</div></div>` : ''}
    <form data-api="PUT /notification-settings" class="panel"><div class="panel-body row g-3">
    <h2 class="form-section">E-mail</h2>
    ${field('checkbox', 'email_enabled', 'Also send notifications by e-mail', s.email_enabled === '1', { hint: problem ? 'Takes effect as soon as the mail server is configured.' : 'The mail server is configured. Each employee can choose the categories.' })}
        <h2 class="form-section">Automatic jobs</h2>
    ${each(cfg.jobs, ([name, key]) => field('select', key, name, s[key], { required: true, empty: false, options: cfg.jobIntervals, col: 'col-md-4' }))}
        <div class="col-12 d-flex flex-wrap gap-3"><span class="text-secondary">How early to remind:</span><a href="/ticket-policies">Tickets</a><a href="/maintenance/settings">Maintenance</a><a href="/settings">Warranties and stock</a></div>
    <h2 class="form-section">Retention</h2>
    ${field('number', 'notification_retention_days', 'Keep read and archived notifications (days)', s.notification_retention_days, { required: true, min: 30, max: 3650, col: 'col-md-4', hint: 'Audit logs are kept without a time limit.' })}
        ${field('number', 'backup_keep_days', 'Keep automatic backups (days)', s.backup_keep_days, { required: true, min: 1, max: 365, col: 'col-md-4', hint: 'The three newest stay in any case. Backups you make yourself are never removed.' })}
    </div>
    <div class="panel-foot"><button class="btn btn-primary">Save settings</button></div></form>` : view === 'templates' ? html`<section class="panel"><div class="table-responsive"><table class="table table-hover"><thead><tr><th scope="col">Used for</th><th scope="col">Text</th><th></th></tr>
    </thead>
    <tbody>
${entries(cfg.emailTemplates).map(([slug, [name]]) => { const c = changed?.[slug] ?? null; return html`<tr><td><a class="strong" href="/notification-settings/templates/${slug}">${name}</a></td><td>${c ? `Changed on ${fmtDate(c.updated_at)}${c.full_name ? ` by ${c.full_name}` : ''}` : 'Original'}</td><td class="actions"><a href="/notification-settings/templates/${slug}">Edit</a></td></tr>`; })}
    </tbody>
    </table>
    </div></section>` : view === 'log' ? html`<div class="stats">${statCard('Waiting', counts.queued, 'hourglass-split', null, 'warn')}${statCard('Sent', counts.sent, 'check2-circle', null, 'good')}${statCard('Failed', counts.failed, 'x-octagon', null, counts.failed ? 'bad' : '')}</div>
<section class="panel"><header class="panel-head"><h2>Latest 100 attempts</h2></header>
${!size(rows) ? emptyState('No e-mail was sent yet', problem ?? '', 'envelope') : html`<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Time</th><th scope="col">Recipient</th><th scope="col">Subject</th><th scope="col">Result</th></tr>
    </thead>
    <tbody>
${each(rows, (r) => html`<tr><td class="nowrap">${fmtDateTime(r.created_at)}</td><td>${r.full_name ?? '–'}<span class="sub">${r.recipient}</span></td><td>${r.subject}<span class="sub">${cfg.emailTemplates?.[r.template]?.[0] ?? r.template}</span></td><td>${statusBadge(r.status)}${r.error ? html`<span class="sub">${r.error}</span>` : ''}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>` : html`${late ? html`<div class="alert alert-warning">${icon('clock-history')} <div><strong>The automatic jobs are not running.</strong> ${seen ? `Last run: ${fmtDateTime(seen)}.` : 'They have never run.'}</div></div>` : ''}
    <section class="panel"><header class="panel-head"><h2>Jobs</h2></header>
    <div class="table-responsive"><table class="table"><thead><tr><th scope="col">Job</th><th scope="col">Runs</th><th scope="col">Last run</th><th scope="col">Result</th></tr>
    </thead>
    <tbody>
${entries(cfg.jobs).map(([job, [name, key]]) => { const l = last?.[job] ?? null; return html`<tr><td><b>${name}</b></td><td>${nameOf(cfg.jobIntervals, s[key]) ?? `Every ${s[key]} minutes`}</td><td class="nowrap">${l ? fmtDateTime(l.finished_at) : 'Never'}</td><td>${l ? html`${statusBadge(l.status)}${l.message ? html`<span class="sub">${l.message}</span>` : ''}` : '–'}
    </td></tr>`; })}
    </tbody>
    </table>
    </div></section>
<section class="panel"><header class="panel-head"><h2>History</h2></header>${!size(rows) ? emptyState('Nothing has run yet', '', 'clock-history') : html`<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Job</th><th scope="col">Time</th><th scope="col">Started by</th><th scope="col" class="num">Done</th><th scope="col">Result</th></tr>
    </thead>
    <tbody>
${each(rows, (r) => html`<tr><td>${cfg.jobs?.[r.job]?.[0] ?? r.job}</td><td class="nowrap">${fmtDateTime(r.started_at)}${r.runs > 1 ? html`<span class="sub">to ${fmtDateTime(r.finished_at)}, ${num(r.runs)} runs</span>` : ''}
    </td><td>${r.source === 'manual' ? 'A person' : 'The scheduler'}</td><td class="num">${num(r.items)}</td><td>${statusBadge(r.status)}${r.message ? html`<span class="sub">${r.message}</span>` : ''}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>`}`,
  };
}
