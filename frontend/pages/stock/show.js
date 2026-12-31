import { can, each, emptyState, facts, html, icon, num, size, statusBadge } from '/assets/js/ui.js';
import { stockTransactions } from '/pages/stock/transaction-table.js';

export default function stockShowPage({ item, levels, transactions }) {
  return {
    title: item.name,
    back: ['/stock', 'Stock'],
    actions: can('stock.manage') ? html`${item.is_active ? html`<a class="btn btn-outline-secondary" href="/stock/in?item=${item.id}">Stock in</a><a class="btn btn-outline-secondary" href="/stock/out?item=${item.id}">Stock out</a><a class="btn btn-outline-secondary" href="/stock/adjust?item=${item.id}">Adjust</a>` : ''}
    <a class="btn btn-primary" href="/stock/items/edit/${item.id}">${icon('pencil')} Edit</a>` : '',
    content: html`<section class="panel"><div class="panel-body">${facts({ 'Item ID': item.item_code, Category: item.category_name, Unit: item.unit, 'Preferred supplier': item.supplier_name, State: statusBadge(item.is_active ? 'active' : 'inactive'), Description: item.description })}
    </div></section>
<section class="panel"><header class="panel-head"><h2>Stock by branch</h2></header>${!size(levels) ? emptyState('Not stocked yet', 'Receive stock to create the first level.', 'box-seam') : html`<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Branch</th><th scope="col" class="num">In stock</th><th scope="col">Level</th><th scope="col">Minimum</th></tr>
    </thead>
    <tbody>
${each(levels, (l) => html`<tr><td>${l.branch_name}</td><td class="num"><b>${num(l.quantity)}</b> ${item.unit}</td><td>${Number(l.quantity) <= Number(l.min_quantity) ? statusBadge('low_stock') : html`<span class="status status-good">Sufficient</span>`}
    </td><td>${can('stock.manage') ? html`<form data-api="PUT /stock/items/${item.id}/minimum" class="d-flex gap-2"><input type="hidden" name="branch_id" value="${l.branch_id}"><input type="number" min="0" name="min_quantity" value="${l.min_quantity}" class="form-control form-control-sm" style="width:90px" aria-label="Minimum at ${l.branch_name}" required><button class="btn btn-outline-secondary btn-sm">Save</button></form>` : l.min_quantity}
    </td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>
<section class="panel"><header class="panel-head"><h2>Latest transactions</h2><a href="/stock/transactions?item_id=${item.id}">Show all</a></header>${stockTransactions({ rows: transactions, sortable: false })}</section>`,
  };
}
