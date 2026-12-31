import { field, html } from '/assets/js/ui.js';

export default function settingsIndexPage({ s }) {
  return {
    title: 'Settings',
    content: html`<form data-api="PUT /settings" enctype="multipart/form-data" class="panel"><div class="panel-body row g-3">
    <h2 class="form-section">Organisation</h2>
    ${field('text', 'org_name', 'Organisation name', s.org_name, { required: true, col: 'col-md-8' })}${field('text', 'org_short_name', 'Short name', s.org_short_name, { required: true, col: 'col-md-4', hint: 'Also the start of new asset IDs.' })}
        ${field('text', 'system_name', 'System name', s.system_name, { required: true, col: 'col-md-8' })}${field('file', 'logo', 'Logo', null, { col: 'col-md-4', accept: '.jpg,.jpeg,.png,.webp', hint: s.logo_file ? 'A logo is set. Choose a file to replace it.' : 'Square picture works best.' })}
        ${field('text', 'org_address', 'Address', s.org_address, { col: 'col-md-6' })}${field('text', 'org_phone', 'Phone', s.org_phone, { col: 'col-md-3' })}${field('email', 'org_email', 'E-mail', s.org_email, { col: 'col-md-3' })}
    <div class="col-12 d-flex flex-wrap gap-3"><a href="/branches">Manage branches</a><a href="/locations">Manage locations</a><a href="/departments">Manage departments</a><a href="/ticket-categories">Manage ticket categories</a><a href="/ticket-policies">Ticket targets and workflow</a></div>
    <h2 class="form-section">Stock</h2>
    ${field('select', 'stock_approval', 'Transactions that need approval', s.stock_approval, { required: true, empty: false, col: 'col-md-4', options: { none: 'None', adjustments: 'Adjustments', all: 'All manual transactions' }, hint: 'People who may approve stock post directly.' })}
    ${field('number', 'stock_default_minimum', 'Default minimum stock', s.stock_default_minimum, { required: true, min: 0, col: 'col-md-4', hint: 'Used when an item is first stocked at a branch.' })}
    ${field('checkbox', 'stock_alerts_enabled', 'Send low-stock warnings', s.stock_alerts_enabled === '1', { col: 'col-md-4 align-self-center' })}
        <h2 class="form-section">Notifications and general</h2>
    ${field('number', 'maintenance_reminder_days', 'Remind before maintenance (days)', s.maintenance_reminder_days, { required: true, min: 1, max: 90, col: 'col-md-4' })}
    ${field('number', 'warranty_reminder_days', 'Remind before a warranty ends (days)', s.warranty_reminder_days, { required: true, min: 1, max: 365, col: 'col-md-4' })}
    ${field('number', 'items_per_page', 'Rows per page', s.items_per_page, { required: true, min: 5, max: 100, col: 'col-md-4' })}
    <div class="col-12"><a href="/notification-settings">E-mail, templates and automatic jobs</a></div></div>
    <div class="panel-foot"><button class="btn btn-primary">Save settings</button></div></form>`,
  };
}
