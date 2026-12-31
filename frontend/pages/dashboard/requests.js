import { each, emptyState, fmtDate, html, num, size, statusBadge } from '/assets/js/ui.js';

export function dashboardRequests({ heading, rows }) {
  return html`<section class="panel"><header class="panel-head"><h2>${heading}</h2><a href="/requests">Show all</a></header>
${!size(rows) ? emptyState('No requests', '', 'hand-index-thumb') : html`<div class="table-responsive"><table class="table"><tbody>
${each(rows, (r) => html`<tr><td><a class="strong" href="/requests/${r.id}">${r.stock_item_id ? `${num(r.quantity)} × ` : ''}${r.asset_name ?? `Any ${r.category_name}`}</a><span class="sub">${r.request_no}, ${r.user_name}</span></td><td class="nowrap">From ${fmtDate(r.needed_from)}</td><td>${statusBadge(r.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>`;
}
