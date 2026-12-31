import { auth, can, cfg, dash, each, emptyState, filterBar, fmtDate, html, icon, labels, money, pagerBar, size, sortTh, statusBadge } from '/assets/js/ui.js';

export default function stockPurchasesPage({ branches, f, pager, rows, suppliers, total }) {
  return {
    title: 'Purchases and deliveries',
    actions: can('stock.manage') ? html`<a class="btn btn-primary" href="/purchases/create">${icon('plus-lg')} Record purchase</a>` : '',
    content: html`<section class="panel">${filterBar(f, { status: ['All statuses', labels(cfg.purchaseStatuses)], supplier_id: ['All suppliers', suppliers], ...(auth.branchScope === null ? { branch_id: ['All branches', branches] } : {}) }, true, 'Number, reference, supplier')}
    ${!size(rows) ? emptyState('No purchases found', '', 'receipt') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Purchase', 'no')}${sortTh('Supplier', 'supplier')}<th scope="col">Branch</th>${sortTh('Ordered', 'date')}<th scope="col">Reference</th><th scope="col" class="num">Value</th><th scope="col">Status</th></tr>
    </thead>
    <tbody>
${each(rows, (p) => html`<tr><td><a class="strong" href="/purchases/${p.id}">${p.purchase_no}</a></td><td>${p.supplier_name}</td><td>${p.branch_name}</td><td>${fmtDate(p.order_date)}</td><td>${dash(p.reference_no)}</td><td class="num">${money(p.total)}</td><td>${statusBadge(p.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
