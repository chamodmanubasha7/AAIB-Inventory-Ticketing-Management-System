import { cfg, field, html, labels } from '/assets/js/ui.js';

export default function maintenanceScheduleFormPage({ asset, assets, s, technicians, templates }) {
  const t = (k) => s && s[k] ? s[k].slice(0, 5) : null;
  return {
    title: s ? 'Edit schedule' : 'Add schedule',
    back: ['/maintenance/schedules', 'Maintenance schedules'],
    content: html`<form data-api="${s ? `PUT /maintenance/schedules/${s.id}` : 'POST /maintenance/schedules'}" class="panel"><div class="panel-body row g-3">
    ${field('text', 'title', 'Title', s?.title ?? null, { required: true, maxlength: 150, placeholder: 'e.g. Quarterly generator service' })}
    ${field('select', 'asset_id', 'Asset', s?.asset_id ?? (asset || null), { required: true, options: assets })}
    ${field('select', 'maintenance_type', 'Type', s?.maintenance_type ?? 'preventive', { required: true, options: { preventive: 'Preventive maintenance', inspection: 'Routine inspection' }, empty: false })}
    ${field('select', 'priority', 'Priority', s?.priority ?? 'medium', { required: true, options: labels(cfg.ticketPriorities), empty: false })}
        ${field('textarea', 'description', 'Description', s?.description ?? null, { col: 'col-12', rows: 2, maxlength: 5000 })}
        <h2 class="form-section">Dates</h2>
    ${field('select', 'recurrence', 'Repeats', s?.recurrence ?? 'monthly', { required: true, options: cfg.recurrences, empty: false, col: 'col-md-4' })}
    <div class="col-md-8" data-show-when="recurrence=custom"><div class="row g-3">${field('number', 'interval_days', 'Number of days between two dates', s?.interval_days ?? null, { required: true, min: 1, max: 3650, col: 'col-md-6' })}
    </div></div><div class="w-100 m-0"></div>
    ${field('date', 'start_date', 'First date', s?.start_date ?? null, { required: true, col: 'col-md-3', hint: 'All later dates are counted from it.' })}
    ${field('date', 'end_date', 'Last date', s?.end_date ?? null, { col: 'col-md-3', hint: 'Empty: no end.' })}${field('time', 'start_time', 'Start time', t('start_time'), { col: 'col-md-3' })}${field('time', 'end_time', 'End time', t('end_time'), { col: 'col-md-3' })}
    <h2 class="form-section">Work</h2>
    ${field('select', 'technician_id', 'Technician or inspector', s?.technician_id ?? null, { options: technicians, empty: 'Assign per job' })}
    ${field('select', 'template_id', 'Checklist', s?.template_id ?? null, { options: templates, empty: 'None', hint: 'Copied to every new job.' })}
    ${field('textarea', 'instructions', 'Instructions for the technician', s?.instructions ?? null, { col: 'col-12', rows: 2, maxlength: 1000 })}
    </div>
    <div class="panel-foot"><button class="btn btn-primary">Save schedule</button><a class="btn btn-outline-secondary" href="/maintenance/schedules${s ? `/${s.id}` : ''}">Cancel</a></div></form>`,
  };
}
