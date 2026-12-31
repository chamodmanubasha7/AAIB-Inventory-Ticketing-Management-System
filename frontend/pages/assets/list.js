import { each, emptyState, fmtDate, html, money, size, statusBadge } from '/assets/js/ui.js';

export function assetList({ more, rows }) {
  return html`<section class="panel"><header class="panel-head"><h2>Assets</h2><a href="/${more}">Show all</a></header>
${!size(rows) ? emptyState('No active assets', '', 'pc-display') : html`<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Asset</th><th scope="col">Asset ID</th><th scope="col">Branch</th><th scope="col">Purchased</th><th scope="col" class="num">Cost</th><th scope="col">Status</th></tr>
    </thead>
    <tbody>
${each(rows, (a) => html`<tr><td><a class="strong" href="/assets/${a.id}">${a.name}</a></td><td class="nowrap">${a.asset_code}</td><td>${a.branch_name}</td><td>${fmtDate(a.purchase_date)}</td><td class="num">${money(a.purchase_cost)}</td><td>${statusBadge(a.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>`;
}
