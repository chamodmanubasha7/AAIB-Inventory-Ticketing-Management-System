import { auth, field, html, size, today } from '/assets/js/ui.js';

export default function allocationsFormPage({ asset, assets, branches, departments, items, users }) {
  return {
    title: 'Issue equipment',
    back: ['/allocations', 'Asset allocations'],
    intro: html`<p>For an approved request, open the request and issue the equipment there.</p>`,
    content: html`<form data-api="POST /allocations" class="panel"><div class="panel-body row g-3">
    ${size(items) ? html`${field('select', 'kind', 'Type', 'asset', { required: true, empty: false, options: { asset: 'Tracked asset, returned later', stock: 'Consumable stock item' }, col: 'col-12 col-md-6' })}
        <div class="col-12" data-show-when="kind=stock"><div class="row g-3">${field('select', 'stock_item_id', 'Item', null, { required: true, options: items })}${field('number', 'quantity', 'Quantity', null, { required: true, min: 1, step: 1, col: 'col-md-3' })}${field('select', 'branch_id', 'From stock of', auth.user.branch_id, { required: true, options: branches, col: 'col-md-3' })}
    </div></div>` : ''}
        <div class="col-12"${size(items) ? html` data-show-when="kind=asset"` : ''}><div class="row g-3">${field('select', 'asset_id', 'Asset', asset || null, { required: true, options: assets })}${field('date', 'expected_return', 'Expected return', null, { min: today(), hint: 'Leave empty for permanent use.' })}
    </div></div>
    ${field('select', 'user_id', 'Receiving employee', null, { required: true, options: users, hint: 'Must belong to the branch that keeps the equipment.' })}
    ${field('select', 'department_id', 'For department', null, { options: departments, empty: 'Personal use', hint: 'When a department uses it, the employee signs for the department.' })}
        ${field('textarea', 'notes', 'Handover notes', null, { col: 'col-12', rows: 2 })}</div><div class="panel-foot"><button class="btn btn-primary">Issue equipment</button><a class="btn btn-outline-secondary" href="/allocations">Cancel</a></div></form>`,
  };
}
