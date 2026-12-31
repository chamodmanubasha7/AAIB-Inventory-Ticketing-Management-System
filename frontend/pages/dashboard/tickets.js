import { each, emptyState, fmtDate, html, size, statusBadge } from '/assets/js/ui.js';

export function dashboardTickets({ heading, more, rows }) {
  return html`<section class="panel"><header class="panel-head"><h2>${heading}</h2><a href="/${more}">Show all</a></header>
${!size(rows) ? emptyState('No tickets', '', 'ticket-detailed') : html`<div class="table-responsive"><table class="table"><tbody>
${each(rows, (t) => html`<tr><td><a class="strong" href="/tickets/${t.id}">${t.subject}</a><span class="sub">${t.ticket_no}, ${fmtDate(t.created_at)}</span></td><td>${statusBadge(t.priority)}</td><td>${statusBadge(t.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>`;
}
