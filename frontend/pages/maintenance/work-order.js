import { can, dash, facts, field, fmtDate, fmtDateTime, html, icon, label, linkTo, postButton, size, statusBadge } from '/assets/js/ui.js';
import { fileList } from '/pages/shared/files.js';
import { maintenanceTimeline } from '/pages/maintenance/timeline.js';

export default function maintenanceWorkOrderPage({ allow, files, history, m, o }) {
  return {
    title: o.work_order_no,
    back: html`<a class="back" href="/maintenance/work-orders">Work orders</a><a class="back" href="/maintenance/${o.maintenance_id}">${o.maintenance_no}</a>`,
    intro: html`<p>${statusBadge(o.status)} ${statusBadge(o.priority)} ${label(o.maintenance_type)} maintenance of ${o.asset_name}</p>`,
    actions: html`<a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="/maintenance/work-orders/${o.id}/print">${icon('printer')} Print</a>${allow.approve ? postButton(`POST /maintenance/work-orders/${o.id}/approve`, 'Approve', 'btn-primary', '', 'check2') : ''}`,
    content: html`<div class="split"><div>
    <section class="panel"><header class="panel-head"><h2>Work to be done</h2></header>
    <div class="panel-body"><dl class="facts one"><div><dt>Problem</dt><dd class="prose">${o.problem_description}</dd></div><div><dt>Instructions</dt><dd class="prose">${o.instructions}</dd></div><div><dt>Required parts</dt><dd class="prose">${dash(o.required_parts)}</dd></div></dl></div>
        ${allow.edit ? html`<details class="panel-body border-top hold"><summary>Change the instructions</summary><form data-api="PUT /maintenance/work-orders/${o.id}" class="row g-3 mt-0">${field('textarea', 'instructions', 'Instructions', o.instructions, { required: true, col: 'col-12', maxlength: 5000 })}
    ${field('textarea', 'required_parts', 'Required parts', o.required_parts, { col: 'col-12', rows: 2, maxlength: 2000 })}
    <div class="col-12"><button class="btn btn-outline-secondary">Save</button></div></form>
    </details>` : ''}
    </section>
    ${size(files) ? html`<section class="panel"><header class="panel-head"><h2>Pictures and documents</h2></header>
    <div class="panel-body">${fileList({ files, area: 'maintenance' })}</div></section>` : ''}
    </div><div>
    <section class="panel"><header class="panel-head"><h2>Details</h2></header>
    <div class="panel-body">${facts({ Maintenance: linkTo(`maintenance/${o.maintenance_id}`, o.maintenance_no), Asset: linkTo(can('assets.view') ? `assets/${o.asset_id}` : null, `${o.asset_code} – ${o.asset_name}`), Location: `${o.branch_name}${o.location_name ? `, ${o.location_name}` : ''}`, Technician: o.technician_name, Scheduled: fmtDate(o.scheduled_date), 'Expected completion': fmtDate(o.expected_completion), Started: fmtDateTime(o.started_at), Completed: fmtDateTime(o.completed_at), 'Written by': o.creator_name, 'Approved by': o.approver_name ? `${o.approver_name}, ${fmtDateTime(o.approved_at)}` : 'Not yet' })}
    </div></section>
    <section class="panel"><header class="panel-head"><h2>History</h2></header>
    <div class="panel-body">${maintenanceTimeline({ history })}</div></section>
</div></div>`,
  };
}
