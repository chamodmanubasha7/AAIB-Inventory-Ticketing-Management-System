import { auth, cfg, field, html, labels, setting } from '/assets/js/ui.js';

export default function assetsFormPage({ a, branches, categories, departments, locations, suppliers }) {
  return {
    title: a ? `Edit ${a.asset_code}` : 'Add asset',
    back: ['/assets', 'Assets'],
    intro: html`<p>${a ? 'Use a transfer to move the asset to another branch, and “Update status” on its page to change condition or status.' : 'The asset ID is generated when you save.'}
    </p>`,
    content: html`<form data-api="${a ? `PUT /assets/${a.id}` : 'POST /assets'}" enctype="multipart/form-data" class="panel"><div class="panel-body row g-3">
    <h2 class="form-section">Identification</h2>
    ${field('text', 'name', 'Asset name', a?.name ?? null, { required: true })}${field('select', 'category_id', 'Category', a?.category_id ?? null, { required: true, options: categories })}
    ${field('text', 'serial_number', 'Serial number', a?.serial_number ?? null, { col: 'col-md-4' })}${field('text', 'model', 'Model', a?.model ?? null, { col: 'col-md-4' })}${field('text', 'manufacturer', 'Manufacturer', a?.manufacturer ?? null, { col: 'col-md-4' })}
    ${field('textarea', 'description', 'Description', a?.description ?? null, { col: 'col-12' })}
    <h2 class="form-section">Place and condition</h2>
    ${!a ? html`${field('select', 'branch_id', 'Branch', auth.user.branch_id, { required: true, options: branches, col: 'col-md-3' })}
    ${field('select', 'asset_condition', 'Condition', 'good', { required: true, options: labels(cfg.assetConditions), col: 'col-md-3' })}` : ''}
        ${field('select', 'department_id', 'Department', a?.department_id ?? null, { options: departments, empty: 'None', col: 'col-md-3' })}
    ${field('select', 'location_id', 'Location', a?.location_id ?? null, { options: locations, empty: 'Not set', col: 'col-md-3' })}
        <h2 class="form-section">Purchase and warranty</h2>
    ${field('date', 'purchase_date', 'Purchase date', a?.purchase_date ?? null, { col: 'col-md-4' })}${field('number', 'purchase_cost', `Purchase cost (${setting('currency')})`, a?.purchase_cost ?? null, { step: '0.01', min: 0, col: 'col-md-4' })}
    ${field('text', 'invoice_no', 'Invoice number', a?.invoice_no ?? null, { col: 'col-md-4' })}${field('select', 'supplier_id', 'Supplier', a?.supplier_id ?? null, { options: suppliers, empty: 'Not set', col: 'col-md-4' })}
        ${field('date', 'warranty_start', 'Warranty start', a?.warranty_start ?? null, { col: 'col-md-4' })}${field('date', 'warranty_expiry', 'Warranty expiry', a?.warranty_expiry ?? null, { col: 'col-md-4' })}
    <h2 class="form-section">Pictures and documents</h2>
    ${field('file', 'files[]', 'Add files', null, { multiple: true, col: 'col-12', accept: '.jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt', hint: 'Pictures up to 5 MB; PDF, Word, Excel or text up to 10 MB.' })}
    </div>
    <div class="panel-foot"><button class="btn btn-primary">Save asset</button><a class="btn btn-outline-secondary" href="/${a ? `assets/${a.id}` : 'assets'}">Cancel</a></div></form>`,
  };
}
