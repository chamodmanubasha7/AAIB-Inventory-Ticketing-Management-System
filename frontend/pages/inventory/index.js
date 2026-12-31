import { can, cfg, chart, dashboardTabs, each, emptyState, filterBar, fmtDate, html, icon, num, size, statCard, statusBadge } from '/assets/js/ui.js';

export default function inventoryIndexPage({ allocations, assets, charts, f, low, lowChart, movements, pendingRequests, stock, transactions, warranties }) {
  return {
    title: 'Inventory dashboard',
    intro: html`<p>Figures cover ${f.scope_name}. The period applies to movements and allocations.</p>`,
    actions: html`${can('assets.manage') ? html`<a class="btn btn-outline-secondary" href="/assets/create">${icon('plus-lg')} Add asset</a>` : ''}
    ${can('stock.manage') ? html`<a class="btn btn-primary" href="/stock/in">${icon('box-arrow-in-down')} Stock in</a>` : ''}`,
    content: html`${dashboardTabs()}<div class="panel">${filterBar(f, { branch_id: ['All branches', f.branches] }, true, '', false)}</div>
${assets != null ? html`<h2 class="stats-title">Assets</h2><div class="stats">
    ${statCard('Registered', assets.registered, 'pc-display', can('reports.inventory') ? 'reports/total-inventory' : 'assets')}
    ${statCard('Available', assets.available, 'check2-circle', 'assets?status=available', 'good')}${statCard('Allocated', assets.allocated, 'person-badge', 'assets?status=allocated')}
    ${statCard('Under maintenance', assets.under_maintenance, 'tools', 'assets?status=under_maintenance', 'warn')}${statCard('Damaged', assets.damaged, 'exclamation-triangle', 'assets?status=damaged', 'bad')}${statCard('Disposed', assets.disposed, 'archive', 'assets?status=disposed')}</div>` : ''}
    ${stock != null || pendingRequests != null ? html`<h2 class="stats-title">Stock and requests</h2><div class="stats">
    ${stock != null ? html`${statCard('Stock items', stock.items, 'box-seam', 'stock')}${statCard('Low-stock items', stock.low, 'graph-down-arrow', 'stock/low', stock.low ? 'bad' : 'good')}` : ''}
        ${pendingRequests != null ? statCard('Pending requests', pendingRequests, 'hand-index-thumb', 'requests?status=open', 'warn') : ''}
    </div>` : ''}

${charts != null ? html`<div class="grid-2">${charts.map(chart)}</div>` : ''}
<h2 class="stats-title">Activity</h2>
<div class="grid-2">
    ${chart(movements)}${chart(lowChart)}
    ${transactions != null ? html`<section class="panel"><header class="panel-head"><h2>Recent stock transactions</h2><a href="/stock/transactions">Show all</a></header>
        ${!size(transactions) ? emptyState('No transactions in this period', '', 'clock-history') : html`<div class="table-responsive"><table class="table"><tbody>
        ${each(transactions, (t) => html`<tr><td><a class="strong" href="/stock/transactions/${t.id}">${t.item_name}</a><span class="sub">${t.transaction_no}, ${t.branch_name}, ${fmtDate(t.transaction_date)}</span></td><td>${statusBadge(t.status === 'approved' ? t.type : t.status)}</td><td class="num">${cfg.inboundStock.includes(t.type) ? '+' : '−'}${num(t.quantity)}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>` : ''}
        ${allocations != null ? html`<section class="panel"><header class="panel-head"><h2>Recent allocations</h2><a href="/allocations">Show all</a></header>
        ${!size(allocations) ? emptyState('No allocations in this period', '', 'person-check') : html`<div class="table-responsive"><table class="table"><tbody>
        ${each(allocations, (a) => html`<tr><td><a class="strong" href="/allocations/${a.id}">${a.asset_name}</a><span class="sub">${a.asset_code}</span></td><td>${a.user_name}<span class="sub">${fmtDate(a.issued_at)}</span></td><td class="num">${statusBadge(a.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>` : ''}
        ${warranties != null ? html`<section class="panel"><header class="panel-head"><h2>Warranties ending within 90 days</h2><a href="/assets?warranty=90">Show all</a></header>
        ${!size(warranties) ? emptyState('No warranty ends soon', '', 'shield-check') : html`<div class="table-responsive"><table class="table"><tbody>
        ${each(warranties, (a) => html`<tr><td><a class="strong" href="/assets/${a.id}">${a.name}</a><span class="sub">${a.asset_code}, ${a.branch_name}</span></td><td class="num">${fmtDate(a.warranty_expiry)}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>` : ''}
        ${low != null ? html`<section class="panel"><header class="panel-head"><h2>Low stock</h2><a href="/stock/low">Show all</a></header>
        ${!size(low) ? emptyState('All stock is above its minimum', '', 'check2-circle') : html`<div class="table-responsive"><table class="table"><tbody>
        ${each(low, (l) => html`<tr><td><a class="strong" href="/stock/items/${l.stock_item_id}">${l.name}</a><span class="sub">${l.branch_name}</span></td><td class="num"><b>${l.quantity}</b> of min. ${l.min_quantity} ${l.unit}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>` : ''}
    </div>`,
  };
}
