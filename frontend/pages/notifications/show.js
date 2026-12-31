import { api } from '/assets/js/api.js';
import { showCount } from '/assets/js/notifications.js';
import { cfg, fmtDateTime, html, postButton } from '/assets/js/ui.js';

/** Opening a notification marks it as read. When it belongs to a record, that record is shown. */
export default async function notificationsShowPage({ n }) {
  if (!n.read_at) showCount((await api.patch(`/notifications/${n.id}/read`)).data.unread);
  if (n.link) return { redirect: `/${n.link}` };
  return {
    title: n.title,
    back: ['/notifications', 'Notifications'],
    actions: n.archived_at ? postButton(`PATCH /notifications/${n.id}/restore`, 'Restore', 'btn-outline-secondary') : postButton(`PATCH /notifications/${n.id}/archive`, 'Archive', 'btn-outline-secondary', '', 'archive'),
    content: html`<section class="panel"><div class="panel-body"><p class="prose">${n.message}</p></div><div class="panel-foot text-secondary">${cfg.notificationCategories[n.category][0]}, ${fmtDateTime(n.created_at)}</div></section>`,
  };
}
