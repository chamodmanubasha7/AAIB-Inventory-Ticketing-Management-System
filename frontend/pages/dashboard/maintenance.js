import { each, emptyState, fmtDate, html, label, size, statusBadge } from '/assets/js/ui.js';

export function dashboardMaintenance({ heading, rows }) {
  return html`<section class="panel"><header class="panel-head"><h2>${heading}</h2><a href="/maintenance">Show all</a></header>
${!size(rows) ? emptyState('No open maintenance', '', 'tools') : html`<div class="table-responsive"><table class="table"><tbody>
${each(rows, (m) => html`<tr><td><a class="strong" href="/maintenance/${m.id}">${m.asset_name}</a><span class="sub">${m.maintenance_no}, ${label(m.maintenance_type)}</span></td><td class="nowrap">${m.scheduled_date ? fmtDate(m.scheduled_date) : 'Not planned'}</td><td>${statusBadge(m.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>`;
}
