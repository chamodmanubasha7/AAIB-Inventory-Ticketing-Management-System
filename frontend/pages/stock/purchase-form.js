import { auth, each, field, html, icon, setting, today } from '/assets/js/ui.js';

export default function stockPurchaseFormPage({ branches, items, suppliers }) {
  return {
    title: 'Record purchase',
    back: ['/purchases', 'Purchases and deliveries'],
    content: html`<form data-api="POST /purchases" class="panel"><div class="panel-body row g-3">
    ${field('select', 'supplier_id', 'Supplier', null, { required: true, options: suppliers, col: 'col-md-4' })}${field('select', 'branch_id', 'Receiving branch', auth.user.branch_id, { required: true, options: branches, col: 'col-md-4' })}
    ${field('date', 'order_date', 'Order date', today(), { required: true, col: 'col-md-4' })}
    ${field('text', 'reference_no', 'Purchase order or invoice no.', null, { col: 'col-md-4' })}${field('text', 'notes', 'Notes', null, { col: 'col-md-8' })}</div>
    <div class="table-responsive"><table class="table"><thead><tr><th scope="col">Item</th><th scope="col" style="width:140px">Quantity</th><th scope="col" style="width:170px">Unit cost (${setting('currency')})</th><th scope="col"><span class="visually-hidden">Remove</span></th></tr>
    </thead>
    <tbody id="purchaseLines">
    <tr><td><select class="form-select" name="item[]" aria-label="Item"><option value="">Choose…</option>${each(items, (i) => html`<option value="${i.id}">${i.name}</option>`)}
    </select></td><td><input class="form-control" type="number" min="1" name="qty[]" aria-label="Quantity"></td><td><input class="form-control" type="number" min="0" step="0.01" name="cost[]" aria-label="Unit cost"></td><td class="actions"><button type="button" class="btn btn-outline-secondary btn-sm" data-remove>Remove</button></td></tr></tbody>
    </table>
    </div>
    <div class="panel-foot"><button type="button" class="btn btn-outline-secondary me-auto" id="addLine">${icon('plus-lg')} Add line</button><a class="btn btn-outline-secondary" href="/purchases">Cancel</a><button class="btn btn-primary">Save purchase</button></div></form>`,
  };
}
