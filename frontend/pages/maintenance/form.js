import { can, cfg, date, field, html, labels, today } from '/assets/js/ui.js';

export default function maintenanceFormPage({ asset, assets, date, technicians, templates, ticket }) {
  const plan = can('maintenance.manage');
  return {
    title: 'New maintenance',
    back: ['/maintenance', 'Maintenance'],
    intro: ticket ? html`<p>For ticket ${ticket.ticket_no}: ${ticket.subject}</p>` : '',
    content: html`<form data-api="POST /maintenance" class="panel"><div class="panel-body row g-3">
    ${ticket ? html`<input type="hidden" name="ticket_id" value="${ticket.id}"><input type="hidden" name="asset_id" value="${ticket.asset_id}"><div class="col-md-6"><span class="form-label d-block">Asset</span>${ticket.asset_code} – ${ticket.asset_name}</div>` : field('select', 'asset_id', 'Asset', asset || null, { required: true, options: assets })}
        ${field('select', 'maintenance_type', 'Type', 'corrective', { required: true, options: labels(cfg.maintenanceTypes), empty: false, col: 'col-md-3' })}
    ${field('select', 'priority', 'Priority', ticket?.priority ?? 'medium', { required: true, options: labels(cfg.ticketPriorities), empty: false, col: 'col-md-3', hint: 'Emergencies are announced to all administrators.' })}
        ${field('textarea', 'problem_description', 'Problem or task', ticket?.description ?? null, { required: true, col: 'col-12', rows: 4, maxlength: 5000 })}
        <h2 class="form-section">Plan</h2>
    ${plan ? field('select', 'technician_id', 'Technician', ticket?.technician_id ?? null, { options: technicians, empty: 'Assign later' }) : ''}
    ${field('date', 'scheduled_date', 'Scheduled date', date, { min: today(), col: 'col-md-6', hint: 'Without a date the job waits to be planned.' })}
        ${field('time', 'start_time', 'Start time', null, { col: 'col-md-3' })}${field('time', 'end_time', 'End time', null, { col: 'col-md-3' })}${field('date', 'expected_completion', 'Expected completion', null, { min: today(), col: 'col-md-6' })}
    ${plan ? field('textarea', 'instructions', 'Instructions for the technician', null, { col: 'col-12', rows: 2, maxlength: 1000 }) : ''}
        <h2 class="form-section">Checklist</h2>
    ${field('select', 'template_id', 'Checklist template', null, { options: templates, empty: 'None' })}${field('textarea', 'checklist', 'Own questions', null, { rows: 3, hint: 'One per line. Every checklist must be finished before the report can be sent.' })}
        ${field('checkbox', 'distinct', 'This is a different problem than the job that is already open for this asset', false)}
    </div>
    <div class="panel-foot"><button class="btn btn-primary">Create maintenance</button><a class="btn btn-outline-secondary" href="/${ticket ? `tickets/${ticket.id}` : 'maintenance'}">Cancel</a></div></form>`,
  };
}
