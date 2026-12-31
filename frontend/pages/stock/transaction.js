import { auth, can, facts, fmtDate, fmtDateTime, html, label, linkTo, money, statusBadge } from '/assets/js/ui.js';
import { decision } from '/pages/shared/decision.js';

export default function stockTransactionPage({ t }) {
  return {
    title: t.transaction_no,
    back: ['/stock/transactions', 'Stock history'],
    intro: html`<p>${statusBadge(t.status)}</p>`,
    content: html`<section class="panel"><div class="panel-body">${facts({ Item: linkTo(`stock/items/${t.stock_item_id}`, `${t.item_code} – ${t.item_name}`), Type: label(t.type), Quantity: `${t.quantity} ${t.unit}`, 'Quantity before': t.previous_quantity, 'Quantity after': t.updated_quantity, Branch: t.branch_name, Date: fmtDateTime(t.transaction_date), 'Recorded by': t.user_name, Reason: t.reason, Reference: t.transfer_id ? linkTo(can('transfers.view') ? `transfers/${t.transfer_id}` : null, t.transfer_no) : t.reference_no, 'Invoice number': t.invoice_no, [t.type === 'issue' ? 'Issue date' : 'Delivery date']: fmtDate(t.movement_date), 'Unit cost': money(t.unit_cost), Supplier: t.supplier_name, Delivery: t.delivery_no ? linkTo(`purchases/${t.purchase_id}`, t.delivery_no) : null, 'Issued to': t.issued_name, Department: t.department_name, 'Reviewed by': t.reviewer_name, 'Review note': t.review_note })}
    </div></section>
${t.status === 'pending' && can('stock.approve') && Number(t.created_by) !== auth.user.id ? decision({ path: `/stock/history/${t.id}`, heading: 'Review this transaction', help: 'The stock changes when you approve.' }) : ''}`,
  };
}
