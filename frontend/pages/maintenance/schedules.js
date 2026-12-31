import { can, cfg, dash, each, emptyState, filterBar, fmtDate, html, icon, label, labels, pagerBar, postButton, setting, size, sortTh, statusBadge, today } from '/assets/js/ui.js';

export default function maintenanceSchedulesPage({ branches, f, pager, rows, technicians, total }) {
  const names = cfg.recurrences;
  return {
    title: 'Maintenance schedules',
    intro: html`<p>Recurring work. Jobs are created ${setting('maintenance_reminder_days')} days before they are due.</p>`,
    actions: html`<a class="btn btn-outline-secondary" href="/maintenance/calendar">${icon('calendar3')} Calendar</a>${can('maintenance.manage') ? html`${postButton('POST /maintenance/schedules/generate', 'Create due jobs now', 'btn-outline-secondary', '', 'arrow-repeat')}
    <a class="btn btn-primary" href="/maintenance/schedules/create">${icon('plus-lg')} Add schedule</a>` : ''}`,
    content: html`<section class="panel">${filterBar(f, { status: ['All statuses', labels(cfg.scheduleStatuses)], type: ['All types', { preventive: 'Preventive', inspection: 'Inspection' }], technician_id: ['All technicians', technicians], ...(size(branches) ? { branch_id: ['All branches', branches] } : {}) }, false, 'Number, title, asset, technician')}
    ${!size(rows) ? emptyState('No schedules found', 'Add one to plan preventive maintenance.', 'calendar-week') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Schedule', 'title')}${sortTh('Asset', 'asset')}<th scope="col">Repeats</th>${sortTh('Next date', 'due')}<th scope="col">Technician</th><th scope="col">Status</th></tr>
    </thead>
    <tbody>
${each(rows, (s) => html`<tr><td><a class="strong" href="/maintenance/schedules/${s.id}">${s.title}</a><span class="sub">${s.schedule_no}, ${label(s.maintenance_type).toLowerCase()}</span></td><td>${s.asset_name}<span class="sub">${s.asset_code}, ${s.branch_name}</span></td><td>${s.recurrence === 'custom' ? `Every ${s.interval_days} days` : names[s.recurrence]}</td><td class="nowrap">${fmtDate(s.next_due_date)}${s.status === 'active' && s.next_due_date && s.next_due_date < today() ? html` ${statusBadge('overdue')}` : ''}
    </td><td>${dash(s.technician_name)}</td><td>${statusBadge(s.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
