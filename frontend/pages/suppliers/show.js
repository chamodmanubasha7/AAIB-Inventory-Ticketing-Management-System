import { can, dash, each, emptyState, facts, fmtDate, html, icon, money, size, statusBadge } from '/assets/js/ui.js';
import { assetCounts } from '/pages/assets/counts.js';
import { assetList } from '/pages/assets/list.js';
import { stockTransactions } from '/pages/stock/transaction-table.js';

export default function suppliersShowPage({ assets, counts, purchases, receipts, s }) {
  return {
    ...(can('suppliers.manage') ? { back: ['/suppliers', 'Suppliers'], actions: html`<a class="btn btn-primary" href="/suppliers/edit/${s.id}">${icon('pencil')} Edit</a>` } : {}),
    title: s.name,
    intro: html`<p>${statusBadge(s.is_active ? 'active' : 'inactive')}</p>`,
    content: html`<section class="panel"><div class="panel-body">${facts({ 'Supplier ID': s.id, 'Contact person': s.contact_person, Phone: s.phone, 'E-mail': s.email, 'Business registration no.': s.registration_no, Address: s.address, Description: s.description })}
    </div></section>
${can('assets.view') ? html`${assetCounts({ counts, query: `supplier_id=${s.id}` })}${assetList({ rows: assets, more: `assets?supplier_id=${s.id}` })}` : ''}
    ${can('stock.view') ? html`<section class="panel"><header class="panel-head"><h2>Purchases</h2><a href="/purchases?supplier_id=${s.id}">Show all</a></header>
${!size(purchases) ? emptyState('No purchases recorded', '', 'receipt') : html`<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Purchase</th><th scope="col">Order date</th><th scope="col">Branch</th><th scope="col">Reference</th><th scope="col" class="num">Value</th><th scope="col">Status</th></tr>
    </thead>
    <tbody>
${each(purchases, (p) => html`<tr><td><a class="strong" href="/purchases/${p.id}">${p.purchase_no}</a></td><td>${fmtDate(p.order_date)}</td><td>${p.branch_name}</td><td>${dash(p.reference_no)}</td><td class="num">${money(p.total)}</td><td>${statusBadge(p.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>
<section class="panel"><header class="panel-head"><h2>Latest stock received</h2></header>${stockTransactions({ rows: receipts, sortable: false })}</section>` : ''}`,
  };
}
