import { age, can, cfg, cut, dash, date, each, facts, field, fmtDate, fmtDateTime, html, icon, inputTime, label, labels, lcfirst, linkTo, postButton, range, setting, size, statusBadge } from '/assets/js/ui.js';
import { fileList } from '/pages/shared/files.js';
import { ticketComment } from '/pages/tickets/comment.js';
import { ticketRows } from '/pages/tickets/rows.js';

export default function ticketsShowPage({ allow, assignments, attachments, busy, canAssign, comments, earlier, history, internal, maintenance, next, requests, sla, t, technicians }) {
  const accept = '.jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt';
  const waiting = cfg.ticketWaiting;
  const isOpen = cfg.ticketOpen.includes(t.status);
  const files = {}; // number of the comment (0 = the ticket itself) => files
  const threads = {}; // number of the comment answered (0 = none) => comments
  for (const x of attachments) { (files[Number(x.comment_id)] ??= []).push(x); }
  for (const c of comments) { (threads[Number(c.parent_id ?? 0)] ??= []).push(c); }
  const canComment = allow.comment;
  const target = (due, state) => due ? html`${fmtDateTime(due)} ${statusBadge(state)}` : html`<span class="text-secondary">No target set</span>`;
  const note = next.includes('resolved') ? 'Solution or reason' : 'Note or reason';
  const buttons = next.filter((x) => x !== 'pending');
  const activity = history.map((h) => ({ at: h.created_at, who: h.full_name ?? 'System', what: h.event === 'status' ? label(h.to_status) : '', text: h.note }));
  for (const c of comments) { activity.push({ at: c.created_at, who: c.full_name, what: c.is_internal ? 'Internal note' : 'Comment', text: cut(c.body, 120) }); }
  for (const x of files[0] ?? []) { activity.push({ at: x.created_at, who: x.full_name ?? 'System', what: 'File', text: x.original_name }); }
  activity.sort((a, b) => b.at.localeCompare(a.at));
  return {
    title: t.subject,
    back: ['/tickets', 'Tickets'],
    intro: html`<p>${t.ticket_no} ${statusBadge(t.status)} ${statusBadge(t.priority)} ${isOpen && t.due_at && t.due_at < date('Y-m-d H:i:s') ? statusBadge('overdue') : ''}${t.waiting_for ? ` Waiting for: ${lcfirst(waiting[t.waiting_for] ?? '')}` : ''}</p>`,
    actions: html`${allow.accept ? postButton(`POST /tickets/${t.id}/accept`, 'Accept assignment', 'btn-primary', '', 'check2') : ''}
    ${allow.edit ? html`<a class="btn btn-outline-secondary" href="/tickets/${t.id}/edit">${icon('pencil')} Edit</a>` : ''}
    ${t.asset_id && isOpen && !busy && ((allow.isAssignee && can('maintenance.work')) || (allow.isManager && can('maintenance.manage'))) ? html`<a class="btn btn-outline-secondary" href="/maintenance/create?ticket=${t.id}">${icon('tools')} Open maintenance</a>` : t.asset_id && isOpen && !busy && can('maintenance.request') ? html`<a class="btn btn-outline-secondary" href="/maintenance/requests/create?ticket=${t.id}">${icon('tools')} Request maintenance</a>` : ''}`,
    content: html`<div class="split"><div>
    <section class="panel"><header class="panel-head"><h2>Problem</h2></header>
    <div class="panel-body"><p class="prose">${t.description}</p></div></section>
    ${t.resolution ? html`<section class="panel"><header class="panel-head"><h2>${t.resolved_at ? 'Resolution' : 'Earlier resolution, before the ticket was reopened'}</h2>${t.resolved_at ? html`<span class="sub">${fmtDateTime(t.resolved_at)}</span>` : ''}</header>
    <div class="panel-body"><p class="prose">${t.resolution}</p></div></section>` : ''}

    <section class="panel"><header class="panel-head"><h2>Attachments</h2></header>
        ${!size(files[0]) ? html`<p class="panel-body text-secondary mb-0">No files on the ticket itself. Files of comments are shown with the comment.</p>` : html`<div class="panel-body">${fileList({ files: files[0], area: 'ticket' })}</div>`}
            ${canComment ? html`<form data-api="POST /tickets/${t.id}/files" enctype="multipart/form-data" class="panel-body border-top d-flex flex-wrap gap-2 align-items-center"><input type="file" name="files[]" multiple required accept="${accept}" class="form-control file-add" aria-label="Files to add"><button class="btn btn-outline-secondary">Add files</button></form>` : ''}
    </section>

    <section class="panel"><header class="panel-head"><h2>Comments</h2></header>
    <div class="panel-body">
        ${!size(comments) ? html`<p class="text-secondary mb-0">No comments yet.</p>` : ''}
    ${each((threads[0] ?? []), (c) => html`${ticketComment({ c, files: files[Number(c.id)] ?? [] })}
    ${each((threads[Number(c.id)] ?? []), (r) => ticketComment({ c: r, files: files[Number(r.id)] ?? [] }))}
                ${canComment ? html`<details class="reply-box"><summary>Reply</summary><form data-api="POST /tickets/${t.id}/comments" enctype="multipart/form-data"><input type="hidden" name="parent_id" value="${c.id}"><textarea name="body" class="form-control" rows="2" required maxlength="5000" aria-label="Reply to ${c.full_name}"></textarea>
                <div class="d-flex flex-wrap gap-3 align-items-center mt-2"><button class="btn btn-outline-secondary btn-sm">Send reply</button>${c.is_internal ? html`<span class="form-text m-0">This reply is internal, too.</span>` : internal ? html`<label class="form-check m-0"><input type="checkbox" class="form-check-input" name="is_internal" value="1"> Internal note, hidden from the requester</label>` : ''}
    </div></form>
    </details>` : ''}`)}
    </div>
        ${canComment ? html`<form data-api="POST /tickets/${t.id}/comments" enctype="multipart/form-data" class="panel-body border-top row g-3">${field('textarea', 'body', 'Add a comment', null, { required: true, col: 'col-12', maxlength: 5000 })}${field('file', 'files[]', 'Attachments', null, { multiple: true, accept })}${internal ? field('checkbox', 'is_internal', 'Internal note', false, { col: 'col-md-6 align-self-end', hint: 'Hidden from the requester.' }) : ''}
    <div class="col-12"><button class="btn btn-primary">Add comment</button></div></form>` : ''}
    </section>

    ${size(maintenance) || size(requests) ? html`<section class="panel"><header class="panel-head"><h2>Maintenance</h2></header>
    <div class="table-responsive"><table class="table"><thead><tr><th scope="col">Number</th><th scope="col">Type</th><th scope="col">Technician</th><th scope="col">Planned</th><th scope="col">Completed</th><th scope="col">Status</th></tr>
    </thead>
    <tbody>
        ${each(requests, (q) => { if (q.maintenance_id) return ''; return html`<tr><td>${linkTo(q.readable ? `maintenance/requests/${q.id}` : null, q.request_no)}</td><td>${label(q.maintenance_type)}</td><td>–</td><td>${fmtDate(q.requested_date)}</td><td>–</td><td>${statusBadge(q.status)}</td></tr>`; })}
            ${each(maintenance, (m) => html`<tr><td>${linkTo(m.readable ? `maintenance/${m.id}` : null, m.maintenance_no)}</td><td>${label(m.maintenance_type)}</td><td>${dash(m.technician_name)}</td><td class="nowrap">${fmtDate(m.scheduled_date)}</td><td class="nowrap">${fmtDate(m.completed_at)}${m.result && m.completed_at ? html`<span class="sub">${label(m.result)}</span>` : ''}</td><td>${statusBadge(m.status)}</td></tr>`)}
    </tbody>
    </table>
    </div></section>` : ''}
        ${size(earlier) ? html`<section class="panel"><header class="panel-head"><h2>Other tickets about this equipment</h2></header>${ticketRows({ rows: earlier })}</section>` : ''}
        ${size(assignments) ? html`<section class="panel"><header class="panel-head"><h2>Assignment history</h2></header>
    <div class="table-responsive"><table class="table"><thead><tr><th scope="col">No.</th><th scope="col">Technician</th><th scope="col">Assigned</th><th scope="col">Due</th><th scope="col">Accepted</th><th scope="col">Ended</th><th scope="col">Status</th></tr>
    </thead>
    <tbody>
        ${each(assignments, (x) => html`<tr><td>${x.id}</td><td><b>${x.technician_name}</b>${x.note ? html`<span class="sub">Instructions: ${x.note}</span>` : ''}</td><td class="nowrap">${fmtDateTime(x.assigned_at)}<span class="sub">by ${x.assigner_name}</span></td><td class="nowrap">${fmtDateTime(x.due_at)}</td><td class="nowrap">${fmtDateTime(x.accepted_at)}</td><td class="nowrap">${fmtDateTime(x.ended_at)}</td><td>${statusBadge(x.status)}</td></tr>`)}
    </tbody>
    </table>
    </div></section>` : ''}
        <section class="panel"><header class="panel-head"><h2>Status history</h2></header>
    <div class="table-responsive"><table class="table"><thead><tr><th scope="col">Date and time</th><th scope="col">Previous</th><th scope="col">New</th><th scope="col">Reason or note</th><th scope="col">By</th></tr>
    </thead>
    <tbody>
        ${each(history, (h) => { if (h.event !== 'status') return ''; return html`<tr><td class="nowrap">${fmtDateTime(h.created_at)}</td><td>${statusBadge(h.from_status)}</td><td>${statusBadge(h.to_status)}</td><td>${dash(h.note)}</td><td>${h.full_name ?? 'System'}</td></tr>`; })}
    </tbody>
    </table>
    </div></section>
</div><div>
    ${size(next) ? html`<section class="panel"><header class="panel-head"><h2>Next step</h2></header>
        ${size(buttons) ? html`<form data-api="POST /tickets/${t.id}/status" class="panel-body row g-3">${field('textarea', 'note', note, null, { col: 'col-12', rows: 3, hint: 'Required to resolve, reject or reopen.' })}
                <div class="col-12 d-flex flex-wrap gap-2">${each(buttons, (s) => { const confirm = { closed: 'Close this ticket? Nobody can comment on it afterwards, unless it is reopened.', rejected: 'Reject this ticket? The requester receives your reason.' }[s] ?? ''; return html`<button class="btn ${{ resolved: 'btn-primary', closed: 'btn-primary', in_progress: 'btn-primary', rejected: 'btn-outline-danger' }[s] ?? 'btn-outline-secondary'}
    " name="status" value="${s}"${confirm ? html` data-confirm="${confirm}"` : ''}>${{ under_review: 'Start review', in_progress: t.status === 'assigned' ? 'Start work' : 'Resume work', resolved: 'Mark resolved', closed: 'Close ticket', rejected: 'Reject', reopened: 'Reopen' }[s]}
    </button>`; })}
    </div></form>` : ''}
            ${next.includes('pending') ? html`<details class="panel-body border-top hold"><summary>Put on hold</summary><form data-api="POST /tickets/${t.id}/status" class="row g-3 mt-0"><input type="hidden" name="status" value="pending">${field('select', 'waiting_for', 'Waiting for', null, { required: true, options: waiting, col: 'col-12' })}${field('textarea', 'note', 'Reason or question', null, { required: true, col: 'col-12', rows: 2 })}<div class="col-12"><button class="btn btn-outline-secondary">Put on hold</button></div></form>
    </details>` : ''}
    </section>` : ''}
        ${canAssign && size(technicians) ? html`<form data-api="POST /tickets/${t.id}/assign" class="panel"><header class="panel-head"><h2>${t.technician_id ? 'Reassign' : 'Assign'} technician</h2><a href="/ticket-workload">Workload</a></header>
    <div class="panel-body row g-3">
        ${field('select', 'technician_id', 'Technician', null, { required: true, options: technicians.map((w) => [w.id, `${w.full_name} (${w.employee_no}), ${w.open} open${Number(w.id) === Number(t.technician_id) ? ', current' : ''}`]), col: 'col-12' })}
            ${field('datetime-local', 'due_at', 'Due date', inputTime(t.due_at), { col: 'col-12', hint: t.due_at ? 'Keep or change it.' : 'Optional.' })}
    ${field('textarea', 'note', 'Instructions', null, { col: 'col-12', rows: 2, maxlength: 500, hint: 'Not shown to the requester.' })}
    <div class="col-12"><button class="btn btn-outline-secondary">${t.technician_id ? 'Reassign' : 'Assign'}</button></div></div></form>` : canAssign ? html`<div class="alert alert-warning">${icon('exclamation-triangle')}<span>There is no active technician to assign.</span></div>` : ''}
        ${canAssign ? html`<form data-api="POST /tickets/${t.id}/plan" class="panel"><header class="panel-head"><h2>Priority and due date</h2></header>
    <div class="panel-body row g-3">${field('select', 'priority', 'Priority', t.priority, { required: true, empty: false, options: labels(cfg.ticketPriorities), col: 'col-12' })}
    ${field('datetime-local', 'due_at', 'Due date', inputTime(t.due_at), { col: 'col-12' })}
    ${field('text', 'reason', 'Reason', null, { required: true, col: 'col-12', maxlength: 400 })}<div class="col-12"><button class="btn btn-outline-secondary">Save</button></div></div></form>` : ''}
        ${allow.giveFeedback ? (() => { const scale = Number(setting('ticket_feedback_scale')); return html`<form data-api="POST /tickets/${t.id}/feedback" class="panel"><header class="panel-head"><h2>How was the support?</h2></header>
    <div class="panel-body row g-3"><fieldset class="col-12"><legend class="form-label fs-6">Rating (1 poor, ${scale} excellent)</legend><div class="rating">${range(1, scale).map((i) => html`<label><input class="form-check-input" type="radio" name="rating" value="${i}" required> ${i}</label>`)}</div></fieldset>${field('textarea', 'feedback', 'Comment', null, { col: 'col-12', rows: 2, maxlength: 500 })}<div class="col-12"><button class="btn btn-outline-secondary">Send feedback</button></div></div></form>`; })() : ''}

    <section class="panel"><header class="panel-head"><h2>Details</h2></header>
    <div class="panel-body">${facts({ 'Ticket ID': t.id, Category: t.category_name, Requester: `${t.requester_name} (${t.requester_no})`, Contact: t.requester_phone || t.requester_email, Branch: t.branch_name, Department: t.department_name, Technician: t.technician_name, Created: fmtDateTime(t.created_at), Updated: fmtDateTime(t.updated_at), Due: fmtDateTime(t.due_at), Closed: fmtDateTime(t.closed_at), ...(t.rating ? { Feedback: `${t.rating} of ${t.scale}${t.feedback ? `: ${t.feedback}` : ''}` } : {}) })}
    </div></section>
    <section class="panel"><header class="panel-head"><h2>Response and resolution</h2></header>
    <div class="panel-body">${facts({ 'First response target': target(t.response_due_at, sla.response), 'First response': t.first_response_at ? fmtDateTime(t.first_response_at) : 'Not yet', 'Resolution target': t.status === 'rejected' ? null : target(t.resolution_due_at, sla.resolution), [isOpen ? 'Age' : 'Time to finish']: age(t.created_at, isOpen ? null : t?.resolved_at ?? t.updated_at) })}
    </div></section>
    ${t.asset_id ? html`<section class="panel"><header class="panel-head"><h2>Equipment</h2></header>
    <div class="panel-body">${facts({ Asset: linkTo(can('assets.view') ? `assets/${t.asset_id}` : null, `${t.asset_code} – ${t.asset_name}`), Model: t.asset_model, 'Serial number': t.asset_serial, Status: statusBadge(t.asset_status), Condition: label(t.asset_condition), 'Warranty until': fmtDate(t.warranty_expiry) })}
    </div></section>` : ''}
            <section class="panel"><header class="panel-head"><h2>Activity</h2></header>
    <div class="panel-body"><ul class="timeline">${each(activity, (x) => html`<li><p>${x.what ? html`<b>${x.what}</b>${x.text ? ': ' : ''}` : ''}${x.text ?? ''}</p><small>${x.who}, ${fmtDateTime(x.at)}</small></li>`)}
    </ul></div></section>
</div></div>`,
  };
}
