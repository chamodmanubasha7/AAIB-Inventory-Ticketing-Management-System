import { cfg, each, emptyState, fmtDateTime, html, icon, size } from '/assets/js/ui.js';

export function notificationItems({ rows }) {
  return html`${!size(rows) ? emptyState('No notifications', '', 'bell') : ''}${each(rows, (n) => html`<a class="note${n.read_at ? '' : ' unread'}" href="/notifications/${n.id}"><b>${n.title}${n.read_at ? '' : html`<span class="visually-hidden"> (unread)</span>`}</b><span>${n.message}</span><time datetime="${n.created_at}">${icon(cfg.notificationCategories[n.category][1])} ${cfg.notificationCategories[n.category][0]}, ${fmtDateTime(n.created_at)}</time></a>`)}`;
}
