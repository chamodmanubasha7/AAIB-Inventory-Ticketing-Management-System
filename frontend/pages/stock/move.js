import { auth, field, html, icon, setting, today } from '/assets/js/ui.js';

export default function stockMovePage({ branch, branches, departments, item, items, mode, needsApproval, suppliers, users }) {
  return {
    title: { in: 'Stock in', out: 'Stock out', adjust: 'Adjust stock' }[mode],
    back: ['/stock', 'Stock'],
    intro: html`<p>${{ in: 'Receive items without a purchase record. Use Purchases & Deliveries for ordered goods.', out: 'Issue consumables to an employee or department.', adjust: 'Correct the quantity after a stock count, damage or loss.' }[mode]}
    </p>`,
    content: html`${needsApproval ? html`<div class="alert alert-info">${icon('info-circle')}<span>This transaction needs approval. The stock changes after an administrator approves it.</span></div>` : ''}
    <form data-api="POST /stock/${mode === 'adjust' ? 'adjustment' : mode}" class="panel"><div class="panel-body row g-3">
    ${field('select', 'stock_item_id', 'Item', item || null, { required: true, options: items })}${field('select', 'branch_id', 'Branch', branch || auth.user.branch_id, { required: true, options: branches })}
    ${mode === 'adjust' ? field('select', 'direction', 'Direction', null, { required: true, options: { adjust_in: 'Increase', adjust_out: 'Decrease' } }) : ''}
        ${field('number', 'quantity', 'Quantity', null, { required: true, min: 1, step: 1 })}
    ${mode === 'in' ? html`${field('number', 'unit_cost', `Unit cost (${setting('currency')})`, null, { min: 0, step: '0.01' })}${field('select', 'supplier_id', 'Supplier', null, { options: suppliers, empty: 'Not set' })}${field('text', 'invoice_no', 'Invoice number')}${field('date', 'movement_date', 'Delivery date', today(), { required: true, max: today() })}` : ''}
        ${mode === 'out' ? html`${field('select', 'issued_to', 'Receiving employee', null, { required: true, options: users })}${field('select', 'department_id', 'Department', null, { options: departments, empty: 'Not set' })}${field('date', 'movement_date', 'Issue date', today(), { required: true, max: today() })}` : ''}
        ${field('text', 'reference_no', { in: 'Purchase reference', out: 'Requisition number', adjust: 'Count sheet number' }[mode])}
    ${field('textarea', 'reason', 'Reason', null, { required: true, col: 'col-12', rows: 2 })}</div>
    <div class="panel-foot"><button class="btn btn-primary">${needsApproval ? 'Submit for approval' : 'Save transaction'}</button><a class="btn btn-outline-secondary" href="/stock">Cancel</a></div></form>`,
  };
}
