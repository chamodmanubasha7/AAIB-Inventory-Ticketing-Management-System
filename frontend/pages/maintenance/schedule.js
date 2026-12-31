import { can, cfg, date, each, emptyState, facts, field, fmtDate, html, icon, label, linkTo, setting, size, statusBadge } from '/assets/js/ui.js';
import { maintenanceRows } from '/pages/maintenance/rows.js';
import { maintenanceTimeline } from '/pages/maintenance/timeline.js';

export default function maintenanceSchedulePage({ dates, history, jobs, s }) {
  const id = s.id;
  const live = ['active', 'paused'].includes(s.status);
  const t = s.start_time ? `${s.start_time.slice(0, 5)}${s.end_time ? ` to ${s.end_time.slice(0, 5)}` : ''}` : null;
  return {
    title: s.title,
    back: ['/maintenance/schedules', 'Maintenance schedules'],
    intro: html`<p>${s.schedule_no} ${statusBadge(s.status)}</p>`,
    actions: live && can('maintenance.manage') ? html`<a class="btn btn-outline-secondary" href="/maintenance/schedules/edit/${id}">${icon('pencil')} Edit or reschedule</a>` : '',
    content: html`<div class="split"><div>
    <section class="panel"><header class="panel-head"><h2>Schedule</h2></header>
    <div class="panel-body">${s.description ? html`<p class="prose">${s.description}</p><hr>` : ''}${facts({ Asset: linkTo(can('assets.view') ? `assets/${s.asset_id}` : null, `${s.asset_code} – ${s.asset_name}`), Branch: s.branch_name, Type: label(s.maintenance_type), Priority: statusBadge(s.priority), Repeats: s.recurrence === 'custom' ? `Every ${s.interval_days} days` : cfg.recurrences[s.recurrence], 'First date': fmtDate(s.start_date), 'Last date': s.end_date ? fmtDate(s.end_date) : 'No end', 'Next date': fmtDate(s.next_due_date), Time: t, Technician: s?.technician_name ?? 'Assigned per job', Checklist: s.template_name, 'Created by': s.creator_name })}
    ${s.instructions ? html`<hr><h3 class="fs-6">Instructions</h3><p class="prose">${s.instructions}</p>` : ''}</div></section>
    <section class="panel"><header class="panel-head"><h2>Jobs of this schedule</h2></header>${size(jobs) ? maintenanceRows({ rows: jobs }) : emptyState('No job yet', `The first one is created ${setting('maintenance_reminder_days')} days before the next date.`, 'tools')}
    </section>
</div><div>
    ${live && can('maintenance.manage') ? html`<form data-api="POST /maintenance/schedules/${id}/status" class="panel"><header class="panel-head"><h2>Change status</h2></header>
    <div class="panel-body row g-3">${field('text', 'note', 'Reason', null, { col: 'col-12', maxlength: 500, hint: 'Required to cancel. An open job stays open.' })}
    <div class="col-12 d-flex flex-wrap gap-2">${s.status === 'active' ? html`<button class="btn btn-outline-secondary" name="status" value="paused">Pause</button>` : html`<button class="btn btn-primary" name="status" value="active">Resume</button>`}
    <button class="btn btn-outline-danger" name="status" value="cancelled" data-confirm="Cancel this schedule for good?">Cancel schedule</button></div></div></form>` : ''}
        ${size(dates) ? html`<section class="panel"><header class="panel-head"><h2>Coming dates</h2></header>
    <div class="panel-body"><ul class="timeline">${each(dates, (d) => html`<li><p>${date('l', d)}, ${fmtDate(d)}</p></li>`)}
    </ul></div></section>` : ''}
        <section class="panel"><header class="panel-head"><h2>History</h2></header>
    <div class="panel-body">${maintenanceTimeline({ history })}</div></section>
</div></div>`,
  };
}
