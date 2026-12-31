import { auth, field, html } from '/assets/js/ui.js';

export default function transfersFormPage({ asset, assets, branches, departments, item, items }) {
  return {
    title: 'New transfer',
    back: ['/transfers', 'Branch transfers'],
    intro: html`<p>Allocated assets and assets under maintenance cannot be transferred.</p>`,
    content: html`<form data-api="POST /transfers" class="panel"><div class="panel-body row g-3">
    ${field('select', 'kind', 'What is transferred?', item ? 'stock' : 'asset', { required: true, empty: false, options: { asset: 'A tracked asset', stock: 'A quantity of a stock item' } })}
        <div class="col-12" data-show-when="kind=asset"><div class="row g-3">${field('select', 'asset_id', 'Asset', asset || null, { required: true, options: assets, col: 'col-12', hint: 'It is sent by the branch that keeps it.' })}
    </div></div>
    <div class="col-12" data-show-when="kind=stock"><div class="row g-3">${field('select', 'stock_item_id', 'Item', item || null, { required: true, options: items })}${field('number', 'quantity', 'Quantity', null, { required: true, min: 1, step: 1, col: 'col-md-3' })}${field('select', 'from_branch_id', 'Sending branch', auth.user.branch_id, { required: true, options: branches, col: 'col-md-3' })}
    </div></div>
    ${field('select', 'to_branch_id', 'Receiving branch', null, { required: true, options: branches })}${field('select', 'to_department_id', 'Receiving department', null, { options: departments, empty: 'None' })}${field('textarea', 'reason', 'Reason', null, { required: true, col: 'col-12', rows: 2 })}</div><div class="panel-foot"><button class="btn btn-primary">Request transfer</button><a class="btn btn-outline-secondary" href="/transfers">Cancel</a></div></form>`,
  };
}
