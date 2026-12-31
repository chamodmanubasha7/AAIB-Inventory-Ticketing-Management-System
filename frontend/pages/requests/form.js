import { field, html, today } from '/assets/js/ui.js';

export default function requestsFormPage({ asset, assets, categories, item, items }) {
  return {
    title: 'Request equipment',
    back: ['/requests', 'Equipment requests'],
    intro: html`<p>Nothing is reserved or taken from stock until the request is approved and issued.</p>`,
    content: html`<form data-api="POST /equipment-requests" class="panel"><div class="panel-body row g-3">
    ${field('select', 'kind', 'What do you need?', item ? 'stock' : 'asset', { required: true, empty: false, options: { asset: 'Equipment that is returned later', stock: 'Consumable items' } })}
        <div class="col-12" data-show-when="kind=asset"><div class="row g-3">${field('select', 'asset_id', 'Available equipment', asset || null, { options: assets, empty: 'Any item of a category', hint: 'Equipment that is available in your branch.' })}
    ${field('select', 'category_id', 'Category', null, { options: categories, hint: 'Only needed when you did not choose a specific item.' })}
    ${field('date', 'expected_return', 'Expected return', null, { min: today(), hint: 'Leave empty for permanent use.' })}
    </div></div>
    <div class="col-12" data-show-when="kind=stock"><div class="row g-3">${field('select', 'stock_item_id', 'Item', item || null, { required: true, options: items, hint: 'Items in stock in your branch.' })}
    ${field('number', 'quantity', 'Quantity', null, { required: true, min: 1, step: 1 })}</div></div>
    ${field('date', 'needed_from', 'Needed from', today(), { required: true, min: today() })}
    ${field('textarea', 'purpose', 'Reason', null, { required: true, col: 'col-12' })}</div><div class="panel-foot"><button class="btn btn-primary">Submit request</button><a class="btn btn-outline-secondary" href="/requests">Cancel</a></div></form>`,
  };
}
