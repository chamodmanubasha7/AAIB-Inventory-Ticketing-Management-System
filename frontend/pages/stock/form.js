import { field, html } from '/assets/js/ui.js';

export default function stockFormPage({ categories, item, suppliers }) {
  return {
    title: item ? `Edit ${item.name}` : 'Add stock item',
    back: ['/stock', 'Stock'],
    content: html`<form data-api="${item ? `PUT /stock/items/${item.id}` : 'POST /stock/items'}" class="panel"><div class="panel-body row g-3">
    ${field('text', 'name', 'Item name', item?.name ?? null, { required: true })}${field('select', 'category_id', 'Category', item?.category_id ?? null, { required: true, options: categories })}
    ${field('text', 'unit', 'Unit', item?.unit ?? 'pcs', { required: true, placeholder: 'pcs, box, ream' })}${field('select', 'supplier_id', 'Preferred supplier', item?.supplier_id ?? null, { options: suppliers, empty: 'None' })}
        ${field('textarea', 'description', 'Description', item?.description ?? null, { col: 'col-12' })}${item ? field('checkbox', 'is_active', 'Active', item.is_active) : ''}</div>
    <div class="panel-foot"><button class="btn btn-primary">Save item</button><a class="btn btn-outline-secondary" href="/${item ? `stock/items/${item.id}` : 'stock'}">Cancel</a></div></form>`,
  };
}
