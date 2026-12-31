import { cfg, dash, each, emptyState, fmtDateTime, html, label, num, size, sortTh, statusBadge } from '/assets/js/ui.js';

export function stockTransactions({ rows, sortable }) {
  return !size(rows) ? emptyState('No transactions found', '', 'clock-history') : (() => { const th = (t, k, c = '') => sortable ? sortTh(t, k, c) : html`<th scope="col" class="${c}">${t}</th>`; return html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${th('Transaction', 'no')}${th('Item', 'item')}<th scope="col">Type</th>${th('Quantity', 'quantity', 'num')}<th scope="col" class="num">Before</th><th scope="col" class="num">After</th><th scope="col">Branch</th><th scope="col">Status</th>${th('Date', 'date')}</tr>
    </thead>
    <tbody>
${each(rows, (t) => html`<tr><td><a class="strong" href="/stock/transactions/${t.id}">${t.transaction_no}</a><span class="sub">${t.user_name}</span></td><td>${t.item_name}</td><td>${label(t.type)}</td><td class="num"><b>${cfg.inboundStock.includes(t.type) ? '+' : '−'}${num(t.quantity)}</b></td><td class="num">${dash(t.previous_quantity)}</td><td class="num">${dash(t.updated_quantity)}</td><td>${t.branch_name}</td><td>${statusBadge(t.status)}</td><td class="nowrap">${fmtDateTime(t.transaction_date)}</td></tr>`)}
    </tbody>
    </table>
    </div>`; })();
}
