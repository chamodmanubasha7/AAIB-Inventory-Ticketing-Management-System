import { auth, cfg, filterBar, html, labels, pagerBar, size } from '/assets/js/ui.js';
import { stockTransactions } from '/pages/stock/transaction-table.js';

export default function stockTransactionsPage({ branches, f, items, pager, rows, total }) {
  return {
    title: 'Stock history',
    back: ['/stock', 'Stock'],
    content: html`<section class="panel">${filterBar(f, { item_id: ['All items', items], type: ['All types', labels(cfg.stockTypes)], status: ['All statuses', labels(cfg.stockStatuses)], ...(auth.branchScope === null ? { branch_id: ['All branches', branches] } : {}) }, true, 'Number, item, reference')}
    ${stockTransactions({ rows, sortable: true })}${size(rows) ? pagerBar(pager, total) : ''}</section>`,
  };
}
