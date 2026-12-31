import { auth, can, cfg, dash, each, facts, field, fmtDate, fmtDateTime, html, icon, label, linkTo, size, statusBadge, today } from '/assets/js/ui.js';

export default function allocationsShowPage({ a, returns }) {
  const waiting = returns.filter((r) => cfg.returnOpen.includes(r.status));
  const mayReturn = a.status === 'active' && !size(waiting) && (Number(a.user_id) === auth.user.id || can('allocations.manage'));
  return {
    title: a.allocation_no,
    back: ['/allocations', 'Allocations'],
    intro: html`<p>${statusBadge(a.status)}</p>`,
    actions: a.status === 'active' && can('tickets.create') ? html`<a class="btn btn-outline-secondary" href="/tickets/create?asset=${a.asset_id}">${icon('ticket-detailed')} Report problem</a>` : '',
    content: html`<section class="panel"><div class="panel-body">${facts({ [a.stock_item_id ? 'Item' : 'Asset']: linkTo(a.stock_item_id ? can('stock.view') ? `stock/items/${a.stock_item_id}` : null : can('assets.view') ? `assets/${a.asset_id}` : null, `${a.asset_code} – ${a.asset_name}`), Quantity: `${a.quantity}${a.unit ? ` ${a.unit}` : ''}`, 'Received by': `${a.user_name} (${a.employee_no})`, 'For department': a?.for_department ?? 'Personal use', Branch: a.branch_name, Issued: fmtDateTime(a.issued_at), 'Issued by': a.issuer_name, ...(a.stock_item_id ? { 'Stock transaction': linkTo(can('stock.view') ? `stock/transactions/${a.stock_transaction_id}` : null, a.transaction_no) } : { 'Condition when issued': label(a.condition_out), 'Expected return': a.expected_return ? fmtDate(a.expected_return) : 'Permanent use', Returned: fmtDateTime(a.returned_at) }), Request: linkTo(a.request_id ? `requests/${a.request_id}` : null, a.request_no), 'Handover notes': a.notes })}
    </div></section>
${mayReturn ? html`<form data-api="POST /returns" class="panel"><input type="hidden" name="allocation_id" value="${a.id}"><header class="panel-head"><h2>Return this equipment</h2></header>
    <div class="panel-body row g-3">${field('date', 'return_date', 'Return date', today(), { required: true, min: a.issued_at.slice(0, 10), max: today(), col: 'col-md-4' })}
    ${field('textarea', 'reason', 'Reason', null, { required: true, col: 'col-12', rows: 2, hint: 'An inventory officer inspects the equipment before the return is complete.' })}
    <div class="col-12"><button class="btn btn-primary">Submit return</button></div></div></form>` : ''}
    ${size(returns) ? html`<section class="panel"><header class="panel-head"><h2>Returns</h2></header>
    <div class="table-responsive"><table class="table"><thead><tr><th scope="col">Return</th><th scope="col">Requested</th><th scope="col">Status</th><th scope="col">Condition</th><th scope="col">Notes</th></tr>
    </thead>
    <tbody>${each(returns, (r) => html`<tr><td><a class="strong" href="/returns/${r.id}">${r.return_no}</a></td><td>${fmtDateTime(r.created_at)}</td><td>${statusBadge(r.status)}</td><td>${r.condition_in ? label(r.condition_in) : '–'}</td><td>${dash(r.inspection_notes)}</td></tr>`)}
    </tbody>
    </table>
    </div></section>` : ''}`,
  };
}
