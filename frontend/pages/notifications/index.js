import { cfg, each, emptyState, entries, filterBar, fmtDateTime, html, icon, pagerBar, postButton, size, viewTabs } from '/assets/js/ui.js';

export default function notificationsIndexPage({ days, f, pager, rows, total }) {
  return {
    title: 'Notifications',
    intro: html`<p>Read or archived notifications are removed after ${days} days. Unread ones stay.</p>`,
    actions: html`<a class="btn btn-outline-secondary" href="/notifications/preferences">${icon('envelope')} E-mail preferences</a>${postButton('POST /notifications/read-all', 'Mark all as read', 'btn-outline-secondary', '', 'check2-all', [], true)}`,
    content: html`${viewTabs(f.view, { '': 'Inbox', unread: 'Unread', archived: 'Archive' })}<section class="panel">${filterBar(f, { category: ['All categories', entries(cfg.notificationCategories).map(([k, c]) => [k, c[0]])] }, true, 'Title or text')}
    ${!size(rows) ? emptyState('No notifications', 'News about your requests, tickets and tasks appears here.', 'bell') : html`<ul class="note-rows">${each(rows, (n) => html`<li><a class="note${n.read_at ? '' : ' unread'}" href="/notifications/${n.id}"><b>${n.title}${n.read_at ? '' : html`<span class="visually-hidden"> (unread)</span>`}</b><span>${n.message}</span><time>${icon(cfg.notificationCategories[n.category][1])} ${cfg.notificationCategories[n.category][0]}, ${fmtDateTime(n.created_at)}</time></a><div class="note-actions">${n.read_at ? postButton(`PATCH /notifications/${n.id}/unread`, 'Mark as unread', 'btn-link btn-sm', '', '', [], true) : postButton(`PATCH /notifications/${n.id}/read`, 'Mark as read', 'btn-link btn-sm', '', '', [], true)}
    ${n.archived_at ? postButton(`PATCH /notifications/${n.id}/restore`, 'Restore', 'btn-link btn-sm', '', '', [], true) : postButton(`PATCH /notifications/${n.id}/archive`, 'Archive', 'btn-link btn-sm', '', '', [], true)}
    </div></li>`)}
    </ul>${pagerBar(pager, total)}`}
    </section>`,
  };
}
