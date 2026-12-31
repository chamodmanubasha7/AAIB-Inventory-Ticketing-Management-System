import { auth, can, dash, each, emptyState, filterBar, html, icon, num, pagerBar, size } from '/assets/js/ui.js';

export default function stockLowPage({ branches, categories, f, pager, rows, total }) {
  return {
    title: 'Low stock items',
    back: ['/stock', 'Stock'],
    intro: html`<p>Items at or below the minimum of a branch, the largest shortage first.</p>`,
    actions: can('stock.manage') ? html`<a class="btn btn-primary" href="/purchases/create">${icon('receipt')} New purchase</a>` : '',
    content: html`<section class="panel">${filterBar(f, { category_id: ['All categories', categories], ...(auth.branchScope === null ? { branch_id: ['All branches', branches] } : {}) }, false, 'Item name or ID')}
    ${!size(rows) ? emptyState('No low stock', 'All items are above their minimum.', 'check2-circle') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr><th scope="col">Item</th><th scope="col">Category</th><th scope="col">Branch</th><th scope="col" class="num">In stock</th><th scope="col" class="num">Minimum</th><th scope="col" class="num">Shortage</th><th scope="col">Preferred supplier</th>${can('stock.manage') ? html`<th scope="col"><span class="visually-hidden">Actions</span></th>` : ''}</tr>
    </thead>
    <tbody>
${each(rows, (l) => html`<tr><td><a class="strong" href="/stock/items/${l.id}">${l.name}</a><span class="sub">${l.item_code}</span></td><td>${l.category_name}</td><td>${l.branch_name}</td><td class="num"><b>${num(l.quantity)}</b> ${l.unit}</td><td class="num">${num(l.min_quantity)}</td><td class="num">${num(l.shortage)}</td><td>${dash(l.supplier_name)}</td>${can('stock.manage') ? html`<td class="actions"><a class="btn btn-outline-secondary btn-sm" href="/stock/in?item=${l.id}&branch=${l.branch_id}">Stock in</a></td>` : ''}
    </tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
