import { auth, can, each, facts, field, fmtDateTime, html, linkTo, postButton, statusBadge } from '/assets/js/ui.js';
import { decision } from '/pages/shared/decision.js';

export default function transfersShowPage({ t }) {
  const what = t.stock_item_id ? `${t.quantity} ${t.unit} of ${t.asset_name}` : t.asset_code;
  const source = auth.inScope(t.from_branch_id);
  const steps = [['Requested', t.created_at, t.requester_name, t.reason], ['Reviewed by the sending branch', t.reviewed_at, t.reviewer_name, null], [t.status === 'rejected' ? 'Rejected' : 'Approved', t.approved_at, t.approver_name, t.decision_note], ['Dispatched', t.dispatched_at, t.dispatcher_name, t.dispatch_note], ['Received', t.received_at, t.receiver_name, t.receipt_note]];
  return {
    title: t.transfer_no,
    back: ['/transfers', 'Branch transfers'],
    intro: html`<p>${statusBadge(t.status)}</p>`,
    actions: html`${t.status === 'requested' && source && can('transfers.manage', 'transfers.approve', 'transfers.branch') ? postButton(`POST /transfers/${t.id}/review`, 'Confirm review', 'btn-primary', `Confirm that ${what} can be sent from ${t.from_name}?`) : ''}
    ${['requested', 'under_review', 'approved'].includes(t.status) && can('transfers.manage') && Number(t.requested_by) === auth.user.id ? postButton(`POST /transfers/${t.id}/cancel`, 'Cancel transfer', 'btn-outline-danger', 'Cancel this transfer?') : ''}`,
    content: html`<div class="split"><div>
<section class="panel"><div class="panel-body">${facts({ [t.stock_item_id ? 'Item' : 'Asset']: linkTo(t.stock_item_id ? can('stock.view') ? `stock/items/${t.stock_item_id}` : null : can('assets.view') ? `assets/${t.asset_id}` : null, `${t.asset_code} – ${t.asset_name}`), Quantity: `${t.quantity}${t.unit ? ` ${t.unit}` : ''}`, From: t.from_name, To: t.to_name, 'Receiving department': t.department_name, Reason: t.reason })}
    </div></section>
${t.status === 'under_review' && can('transfers.approve') && source ? decision({ path: `/transfers/${t.id}`, heading: 'Decide on this transfer', help: 'After approval the sending branch can dispatch it.' }) : ''}
    ${t.status === 'approved' && can('transfers.manage') && source ? html`<form data-api="POST /transfers/${t.id}/dispatch" class="panel" data-confirm="Record that ${what} left ${t.from_name}?"><header class="panel-head"><h2>Dispatch</h2></header>
    <div class="panel-body row g-3">${field('text', 'note', 'Vehicle, courier or waybill', null, { col: 'col-12', maxlength: 500, hint: t.stock_item_id ? 'The quantity leaves the stock of the sending branch now.' : null })}
    <div class="col-12"><button class="btn btn-primary">Record dispatch</button></div></div></form>` : ''}
    ${t.status === 'dispatched' && can('transfers.manage', 'transfers.branch') && auth.inScope(t.to_branch_id) ? html`<form data-api="POST /transfers/${t.id}/receive" class="panel" data-confirm="Confirm that ${what} arrived at ${t.to_name}?"><header class="panel-head"><h2>Receive</h2></header>
    <div class="panel-body row g-3">${field('text', 'note', 'Condition on arrival, remarks', null, { col: 'col-12', maxlength: 500 })}<div class="col-12"><button class="btn btn-primary">Confirm arrival</button></div></div></form>` : ''}
    </div><section class="panel"><header class="panel-head"><h2>Progress</h2></header>
    <div class="panel-body"><ul class="timeline">${each(steps, ([name, when, who, note]) => { if (!when) return ''; return html`<li><p><b>${name}</b></p>${note ? html`<p>${note}</p>` : ''}<small>${who ?? '–'}, ${fmtDateTime(when)}</small></li>`; })}
    ${t.status === 'cancelled' ? html`<li><p><b>Cancelled</b></p><small>${t.requester_name}, ${fmtDateTime(t.updated_at)}</small></li>` : ''}
    </ul></div></section>
    </div>`,
  };
}
