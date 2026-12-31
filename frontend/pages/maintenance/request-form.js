import { can, cfg, field, html, labels, today } from '/assets/js/ui.js';

export default function maintenanceRequestFormPage({ asset, assets, r, ticket }) {
  return {
    title: r ? `Edit ${r.request_no}` : 'New maintenance request',
    back: ['/maintenance/requests', 'Maintenance requests'],
    intro: ticket ? html`<p>For ticket ${ticket.ticket_no}: ${ticket.subject}</p>` : '',
    content: html`<form data-api="${r ? `PUT /maintenance/requests/${r.id}` : 'POST /maintenance/requests'}" enctype="multipart/form-data" class="panel"><div class="panel-body row g-3">
    ${r || ticket ? (() => { const x = r ?? ticket; return html`${ticket ? html`<input type="hidden" name="ticket_id" value="${ticket.id}"><input type="hidden" name="asset_id" value="${ticket.asset_id}">` : ''}
    <div class="col-12"><span class="form-label d-block">Equipment</span>${x.asset_code} – ${x.asset_name}</div>`; })() : field('select', 'asset_id', 'Equipment', asset || null, { required: true, options: assets, col: 'col-12', hint: can('assets.view') ? 'Assets of the branches you may see.' : 'Equipment that was issued to you. For anything else create a ticket.' })}
        ${field('select', 'maintenance_type', 'Type', r?.maintenance_type ?? 'corrective', { required: true, empty: false, options: { corrective: 'Repair of a fault', preventive: 'Servicing', inspection: 'Inspection', emergency: 'Emergency' }, col: 'col-md-4' })}
    ${field('select', 'priority', 'Priority', r?.priority ?? (ticket?.priority ?? 'medium'), { required: true, empty: false, options: labels(cfg.ticketPriorities), col: 'col-md-4' })}
    ${field('date', 'requested_date', 'Requested date', r?.requested_date ?? null, { min: today(), col: 'col-md-4', hint: 'Optional. When it should be done.' })}
        ${field('textarea', 'problem_description', 'Problem', r?.problem_description ?? (ticket?.description ?? null), { required: true, col: 'col-12', rows: 5, maxlength: 5000 })}
        ${!r ? field('file', 'files[]', 'Pictures or documents', null, { multiple: true, col: 'col-12', accept: '.jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt', hint: 'Optional. Pictures up to 5 MB; documents up to 10 MB.' }) : ''}
        ${field('checkbox', 'distinct', 'This is a different problem than the request that is already open for this equipment', false)}
    </div>
    <div class="panel-foot"><button class="btn btn-primary">${r ? 'Save request' : 'Submit request'}</button><a class="btn btn-outline-secondary" href="/${r ? `maintenance/requests/${r.id}` : 'maintenance/requests'}">Cancel</a></div></form>`,
  };
}
