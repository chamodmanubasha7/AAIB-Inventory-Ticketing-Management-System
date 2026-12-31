import { field, html } from '/assets/js/ui.js';

export default function maintenanceSettingsPage({ categories, s }) {
  return {
    title: 'Maintenance settings',
    content: html`<form data-api="PUT /maintenance/settings" class="panel"><div class="panel-body row g-3">
    ${field('number', 'maintenance_reminder_days', 'Create jobs and remind (days before)', s.maintenance_reminder_days, { required: true, min: 1, max: 90, col: 'col-md-4' })}
    ${field('number', 'maintenance_job_limit', 'Fully booked from (open jobs)', s.maintenance_job_limit, { required: true, min: 1, max: 100, col: 'col-md-4', hint: 'Only a hint when you assign technicians.' })}
    ${field('text', 'currency', 'Currency', s.currency, { required: true, maxlength: 3, col: 'col-md-4', hint: 'Three letters, shown with all amounts. Amounts are not converted.' })}
        ${field('select', 'maintenance_follow_up', 'When an inspection fails', s.maintenance_follow_up, { required: true, empty: false, options: { manual: 'People decide about the follow-up', request: 'Create a maintenance request', ticket: 'Create a ticket' } })}
    <div class="col-md-6" data-show-when="maintenance_follow_up=ticket"><div class="row">${field('select', 'maintenance_follow_up_category', 'Category of the ticket', s.maintenance_follow_up_category, { required: true, options: categories, col: 'col-12' })}
    </div></div>
    <div class="col-12 d-flex flex-wrap gap-3"><a href="/maintenance/checklists">Manage checklist templates</a></div></div>
    <div class="panel-foot"><button class="btn btn-primary">Save settings</button></div></form>`,
  };
}
