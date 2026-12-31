import { auth, can, facts, field, fmtDate, fmtDateTime, html, icon, label, linkTo, postButton, size, statusBadge } from '/assets/js/ui.js';
import { fileList } from '/pages/shared/files.js';
import { maintenanceTimeline } from '/pages/maintenance/timeline.js';
import { decision } from '/pages/shared/decision.js';

export default function maintenanceRequestPage({ allow, files, history, r }) {
  const id = r.id;
  return {
    title: r.request_no,
    back: ['/maintenance/requests', 'Maintenance requests'],
    intro: html`<p>${statusBadge(r.status)} ${statusBadge(r.priority)} ${label(r.maintenance_type)} maintenance of ${r.asset_name}</p>`,
    actions: html`${allow.edit ? html`<a class="btn btn-outline-secondary" href="/maintenance/requests/edit/${id}">${icon('pencil')} Edit</a>` : ''}
    ${allow.cancel ? postButton(`POST /maintenance/requests/${id}/cancel`, 'Cancel request', 'btn-outline-danger', 'Cancel this request?') : ''}`,
    content: html`<div class="split"><div>
    <section class="panel"><header class="panel-head"><h2>Problem</h2></header>
    <div class="panel-body"><p class="prose">${r.problem_description}</p></div></section>
    ${r.maintenance_id ? (() => { const job = r?.technician_name ?? null; const may = can('maintenance.view', 'maintenance.manage') && auth.inScope(r.branch_id); return html`<section class="panel"><header class="panel-head"><h2>Progress</h2>${statusBadge(r.maintenance_status)}</header>
    <div class="panel-body">${facts({ Maintenance: linkTo(may ? `maintenance/${r.maintenance_id}` : null, r.maintenance_no), Technician: job, Scheduled: fmtDate(r.scheduled_date), Started: fmtDateTime(r.started_at), Completed: fmtDateTime(r.completed_at) })}
    </div></section>`; })() : ''}
        ${size(files) ? html`<section class="panel"><header class="panel-head"><h2>Pictures and documents</h2></header>
    <div class="panel-body">${fileList({ files, area: 'maintenance' })}</div></section>` : ''}
        <section class="panel"><header class="panel-head"><h2>History and comments</h2></header>
    <div class="panel-body">${maintenanceTimeline({ history })}</div>
        ${allow.comment ? html`<form data-api="POST /maintenance/requests/${id}/comments" enctype="multipart/form-data" class="panel-body border-top row g-3">${field('textarea', 'comment', 'Add a comment', null, { col: 'col-12', rows: 2, maxlength: 1000 })}${field('file', 'files[]', 'Pictures or documents', null, { multiple: true, col: 'col-12', accept: '.jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt' })}
    <div class="col-12"><button class="btn btn-outline-secondary">Add comment</button></div></form>` : ''}
    </section>
</div><div>
    ${allow.review ? html`${decision({ path: `/maintenance/requests/${id}`, heading: 'Decide about the request', help: 'Approving opens a maintenance job.' })}
    ${r.status === 'submitted' ? html`<div class="mb-3">${postButton(`POST /maintenance/requests/${id}/start-review`, 'Mark as under review', 'btn-outline-secondary w-100')}
    </div>` : ''}` : ''}
        <section class="panel"><header class="panel-head"><h2>Details</h2></header>
    <div class="panel-body">${facts({ Equipment: linkTo(can('assets.view') ? `assets/${r.asset_id}` : null, `${r.asset_code} – ${r.asset_name}`), 'Asset status': statusBadge(r.asset_status), Branch: r.branch_name, Department: r.department_name, Requester: `${r.requester_name} (${r.requester_no})`, Reported: fmtDateTime(r.created_at), 'Requested for': fmtDate(r.requested_date), Ticket: linkTo(r.ticket_id ? `tickets/${r.ticket_id}` : null, r.ticket_no), Inspection: linkTo(r.inspection_id && can('maintenance.view') ? `maintenance/inspections/${r.inspection_id}` : null, r.inspection_no), 'Reviewed by': r.reviewer_name, 'Review note': r.review_note })}
    </div></section>
</div></div>`,
  };
}
