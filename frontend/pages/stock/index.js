import { auth, can, date, each, emptyState, filterBar, html, icon, num, pagerBar, size, sortTh, statCard, statusBadge } from '/assets/js/ui.js';

export default function stockIndexPage({ branches, cards, categories, f, pager, rows, total }) {
  return {
    title: 'Stock',
    actions: html`<a class="btn btn-outline-secondary" href="/stock/transactions">${icon('clock-history')} Transactions</a>
${can('stock.manage') ? html`<a class="btn btn-outline-secondary" href="/stock/in">${icon('box-arrow-in-down')} Stock in</a><a class="btn btn-outline-secondary" href="/stock/out">${icon('box-arrow-up')} Stock out</a><a class="btn btn-outline-secondary" href="/stock/adjust">${icon('sliders')} Adjust</a><a class="btn btn-primary" href="/stock/items/create">${icon('plus-lg')} Add item</a>` : ''}`,
    content: html`<div class="stats">${statCard('Active items', cards.items, 'box-seam', 'stock')}${statCard('Units in stock', cards.units, 'boxes')}${statCard('Low stock', cards.low, 'graph-down-arrow', 'stock/low', cards.low ? 'bad' : 'good')}${statCard('Received this month', cards.received, 'box-arrow-in-down', `stock/transactions?type=receive&from=${date('Y-m-01')}`)}
    ${statCard('Issued this month', cards.issued, 'box-arrow-up', `stock/transactions?type=issue&from=${date('Y-m-01')}`)}
    ${statCard('Awaiting approval', cards.waiting, 'hourglass-split', 'stock/transactions?status=pending', cards.waiting ? 'warn' : '')}
    </div>
<section class="panel">${filterBar(f, { category_id: ['All categories', categories], ...(auth.branchScope === null ? { branch_id: ['All branches', branches] } : {}), level: ['Any level', { available: 'In stock', low: 'Low stock', out: 'Out of stock' }], active: ['Active', { '0': 'Inactive' }] }, false, 'Item name or ID')}
    ${!size(rows) ? emptyState('No stock items found', 'Change the filters or add an item.', 'box-seam') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Item', 'name')}${sortTh('Item ID', 'code')}${sortTh('Category', 'category')}${sortTh('In stock', 'quantity', 'num')}<th scope="col" class="num">Minimum</th><th scope="col">Level</th></tr>
    </thead>
    <tbody>
${each(rows, (i) => html`<tr><td><a class="strong" href="/stock/items/${i.id}">${i.name}</a></td><td>${i.item_code}</td><td>${i.category_name}</td><td class="num"><b>${num(i.quantity)}</b> ${i.unit}</td><td class="num">${num(i.min_quantity)}</td><td>${i.low_count ? statusBadge('low_stock') : i.quantity ? html`<span class="status status-good">Sufficient</span>` : html`<span class="status status-mute">Not stocked</span>`}
    </td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
