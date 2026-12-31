import { can, dash, each, emptyState, facts, field, fmtDate, html, linkTo, money, postButton, size, statusBadge, today } from '/assets/js/ui.js';

export default function stockPurchasePage({ deliveries, lines, p }) {
  const open = ['ordered', 'partially_received'].includes(p.status) && can('stock.manage');
  return {
    title: p.purchase_no,
    back: ['/purchases', 'Purchases and deliveries'],
    intro: html`<p>${statusBadge(p.status)}</p>`,
    actions: open && p.status === 'ordered' ? postButton(`POST /purchases/${p.id}/cancel`, 'Cancel purchase', 'btn-outline-danger', 'Cancel this purchase?') : '',
    content: html`<section class="panel"><div class="panel-body">${facts({ Supplier: linkTo(can('suppliers.manage', 'assets.view') ? `suppliers/${p.supplier_id}` : null, p.supplier_name), 'Receiving branch': p.branch_name, 'Order date': fmtDate(p.order_date), Reference: p.reference_no, Value: money(p.total), 'Recorded by': p.user_name, Notes: p.notes })}
    </div></section>
<form data-api="POST /purchases/${p.id}/deliveries" class="panel"><header class="panel-head"><h2>Items</h2></header>
    <div class="table-responsive"><table class="table"><thead><tr><th scope="col">Item</th><th scope="col" class="num">Unit cost</th><th scope="col" class="num">Ordered</th><th scope="col" class="num">Received</th>${open ? html`<th scope="col" class="num">Received now</th>` : ''}</tr>
    </thead>
    <tbody>
${each(lines, (l) => { const left = l.quantity - l.received_quantity; return html`<tr><td><b>${l.name}</b><span class="sub">${l.item_code}</span></td><td class="num">${money(l.unit_cost)}</td><td class="num">${l.quantity} ${l.unit}</td><td class="num">${l.received_quantity}</td>${open ? html`<td class="num"><input class="form-control form-control-sm ms-auto" style="width:100px" type="number" min="0" max="${left}" name="received[${l.id}]" value="${left}" aria-label="Received now: ${l.name}"${left ? '' : ' readonly'}></td>` : ''}
    </tr>`; })}
    </tbody>
    </table>
    </div>
${open ? html`<div class="panel-body row g-3 border-top">${field('date', 'delivered_on', 'Delivery date', today(), { required: true, col: 'col-md-3' })}${field('text', 'delivery_note_no', 'Delivery note no.', null, { col: 'col-md-3' })}${field('text', 'invoice_no', 'Invoice number', null, { col: 'col-md-3' })}${field('text', 'notes', 'Notes', null, { col: 'col-md-3' })}</div><div class="panel-foot"><button class="btn btn-primary">Record delivery</button></div>` : ''}
    </form>
<section class="panel"><header class="panel-head"><h2>Deliveries</h2></header>${!size(deliveries) ? emptyState('No deliveries yet', '', 'truck') : html`<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Delivery</th><th scope="col">Date</th><th scope="col">Delivery note</th><th scope="col">Invoice</th><th scope="col" class="num">Units</th><th scope="col">Received by</th><th scope="col">Notes</th></tr>
    </thead>
    <tbody>
${each(deliveries, (d) => html`<tr><td><b>${d.delivery_no}</b></td><td>${fmtDate(d.delivered_on)}</td><td>${dash(d.delivery_note_no)}</td><td>${dash(d.invoice_no)}</td><td class="num">${d.units}</td><td>${d.full_name}</td><td>${dash(d.notes)}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>`,
  };
}
