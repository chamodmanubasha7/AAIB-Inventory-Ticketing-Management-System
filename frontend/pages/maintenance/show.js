import { addDays, auth, can, cfg, cut, date, each, emptyState, entries, facts, field, fmtDate, fmtDateTime, html, icon, label, labels, linkTo, money, postButton, setting, size, statusBadge, sum, today } from '/assets/js/ui.js';
import { maintenanceExpenseFields } from '/pages/maintenance/expense-fields.js';
import { fileList } from '/pages/shared/files.js';
import { maintenanceTimeline } from '/pages/maintenance/timeline.js';

export default function maintenanceShowPage({ allow, assignments, canUseParts, costs, expenses, files, history, inspections, m, next, order, parts, stock, templates, workload }) {
  const id = m.id;
  const work = allow.work;
  const late = m.is_late;
  const accept = '.jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt';
  const openChecks = size(inspections.filter((i) => !i.completed_at));
  const used = parts.filter((p) => !p.voided_at);
  const partsCost = sum(used.map((p) => p.quantity * p.unit_cost));
  const byKind = {};
  for (const e of expenses) { if (e.status !== 'void') { byKind[e.category] = (byKind[e.category] ?? 0) + Number(e.total); } }
  const prices = costs || can('stock.manage');
  const cur = ` (${setting('currency')})`;
  const time = m.start_time ? `, ${m.start_time.slice(0, 5)}${m.end_time ? ` to ${m.end_time.slice(0, 5)}` : ''}` : '';
  const canPlan = allow.plan;
  const reported = m.submitted_at || m.status === 'completed';
  const isNow = ['awaiting_approval', 'completed'].includes(m.status);
  const textFields = () => html`${field('textarea', 'diagnosis', 'Diagnosis', m.diagnosis, { col: 'col-12', rows: 2, maxlength: 5000 })}${field('textarea', 'work_performed', 'Work performed', m.work_performed, { required: true, col: 'col-12', maxlength: 5000 })}${field('textarea', 'labour_details', 'Labour details', m.labour_details, { rows: 2, maxlength: 1000, hint: 'Who worked how long.' })}${field('textarea', 'inspection_details', 'Inspection results and notes', m.inspection_details, { rows: 2, maxlength: 5000 })}${field('textarea', 'recommendations', 'Recommendations', m.recommendations, { col: 'col-12', rows: 2, maxlength: 5000 })}`;
  return {
    title: m.maintenance_no,
    back: ['/maintenance', 'Maintenance'],
    intro: html`<p>${statusBadge(m.status)} ${statusBadge(m.priority)} ${late ? statusBadge('overdue') : ''} ${label(m.maintenance_type)} maintenance of ${m.asset_name}</p>`,
    actions: html`${allow.accept ? postButton(`POST /maintenance/${id}/accept`, 'Accept assignment', 'btn-primary', '', 'check2') : ''}
    ${order ? html`<a class="btn btn-outline-secondary" href="/maintenance/work-orders/${order.id}">${icon('file-earmark-text')} Work order</a>` : ''}`,
    content: html`<div class="split"><div>
    ${m.status === 'in_progress' && m.verification_note ? html`<div class="alert alert-warning">${icon('arrow-return-left')}<span>The report was returned: ${m.verification_note}</span></div>` : ''}
        <section class="panel"><header class="panel-head"><h2>Task</h2></header>
    <div class="panel-body"><p class="prose">${m.problem_description}</p><hr>
        ${facts({ Asset: linkTo(can('assets.view') ? `assets/${m.asset_id}` : null, `${m.asset_code} – ${m.asset_name}`), 'Asset status': statusBadge(m.asset_status), Category: m.category_name, Branch: m.branch_name, Technician: m.technician_name, Scheduled: `${fmtDate(m.scheduled_date)}${time}`, 'Expected completion': fmtDate(m.expected_completion), Started: fmtDateTime(m.started_at), Completed: fmtDateTime(m.completed_at), Request: linkTo(m.request_id ? `maintenance/requests/${m.request_id}` : null, m.request_no ? `${m.request_no}, ${m.request_by}` : null), Ticket: linkTo(m.ticket_id ? `tickets/${m.ticket_id}` : null, m.ticket_no), Schedule: linkTo(m.schedule_id && can('maintenance.view', 'maintenance.manage') ? `maintenance/schedules/${m.schedule_id}` : null, m.schedule_title), 'Opened by': m.requester_name })}
    </div></section>

    ${reported && isNow ? html`<section class="panel"><header class="panel-head"><h2>Completion report</h2>${statusBadge(m.status === 'completed' ? 'approved' : 'awaiting_approval')}</header>
    <div class="panel-body">
        ${facts({ Result: label(m.result), Condition: `${m.condition_before ? `${label(m.condition_before)} → ` : ''}${label(m.condition_after)}`, 'Next maintenance': fmtDate(m.next_service_date), Sent: m.submitter_name ? `${m.submitter_name}, ${fmtDateTime(m.submitted_at)}` : null, Verified: m.verifier_name ? `${m.verifier_name}, ${fmtDateTime(m.verified_at)}` : null, 'Note of the verifier': m.status === 'completed' ? m.verification_note : null })}
    <hr>
        <dl class="facts one">${entries(({ diagnosis: 'Diagnosis', work_performed: 'Work performed', labour_details: 'Labour details', inspection_details: 'Inspection results and notes', recommendations: 'Recommendations' })).map(([k, h]) => m[k] ? html`<div><dt>${h}</dt><dd class="prose">${m[k]}</dd></div>` : '')}
    </dl></div>
        ${allow.correct ? html`<details class="panel-body border-top hold"><summary>Correct this report</summary><form data-api="POST /maintenance/${id}/correct" class="row g-3 mt-0">${textFields()}${field('text', 'reason', 'Reason for the correction', null, { required: true, col: 'col-12', maxlength: 500, hint: 'The earlier version stays in the history.' })}
    <div class="col-12"><button class="btn btn-outline-secondary">Save correction</button></div></form>
    </details>` : ''}
    </section>` : ''}

    ${size(inspections) || templates !== null ? html`<section class="panel"><header class="panel-head"><h2>Inspections and checklists</h2></header>
        ${!size(inspections) ? html`<p class="panel-body text-secondary mb-0">No checklist yet.</p>` : html`<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Inspection</th><th scope="col">Checklist</th><th scope="col">Answered</th><th scope="col">Result</th><th scope="col"><span class="visually-hidden">Action</span></th></tr>
    </thead>
    <tbody>${each(inspections, (i) => { const open = !i.completed_at && work; return html`<tr><td><a class="strong" href="/maintenance/inspections/${i.id}">${i.inspection_no}</a></td><td>${i.title}</td><td>${i.answered} of ${i.questions}</td><td>${statusBadge(i.outcome ?? 'open')}</td><td class="actions"><a class="btn btn-sm ${open ? 'btn-primary' : 'btn-outline-secondary'}" href="/maintenance/inspections/${i.id}">${open ? 'Fill in' : 'View'}</a></td></tr>`; })}
    </tbody>
    </table>
    </div>`}
            ${templates !== null ? html`<details class="panel-body border-top hold"><summary>Add a checklist</summary><form data-api="POST /maintenance/${id}/inspections" class="row g-3 mt-0">${field('select', 'template_id', 'Template', null, { options: templates, empty: 'None' })}${field('textarea', 'checklist', 'Own questions', null, { rows: 2, hint: 'One per line.' })}<div class="col-12"><button class="btn btn-outline-secondary">Add checklist</button></div></form>
    </details>` : ''}
    </section>` : ''}

    <section class="panel"><header class="panel-head"><h2>Spare parts</h2></header>${!size(parts) ? emptyState('No parts used', '', 'nut') : html`<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Part</th><th scope="col">Used</th><th scope="col" class="num">Quantity</th>${prices ? html`<th scope="col" class="num">Unit cost</th><th scope="col" class="num">Cost</th>` : ''}<th scope="col"><span class="visually-hidden">Action</span></th></tr>
    </thead>
    <tbody>
        ${each(parts, (p) => html`<tr${p.voided_at ? html` class="struck"` : ''}><td><b>${p.part_name}</b><span class="sub">${[p.item_code, p.description, p.full_name].filter(Boolean).join(', ')}</span>${p.voided_at ? html`<span class="sub">Returned: ${p.void_reason} (${p.return_no})</span>` : ''}</td><td class="nowrap">${fmtDate(p.used_on)}<span class="sub">${p.transaction_no ? p.transaction_no : 'Bought directly'}</span></td><td class="num">${p.quantity}</td>${prices ? html`<td class="num nowrap">${money(p.unit_cost)}</td><td class="num nowrap">${money(p.voided_at ? 0 : p.quantity * p.unit_cost)}</td>` : ''}
    <td class="actions">${canUseParts && !p.voided_at && p.transaction_no ? html`<details class="reply-box text-start"><summary>Return</summary><form data-api="POST /maintenance/parts/${p.id}/return" data-confirm="Put this part back into stock?"><input name="reason" class="form-control form-control-sm" required maxlength="200" placeholder="Reason" aria-label="Reason for the return"><button class="btn btn-outline-secondary btn-sm mt-2">Return to stock</button></form>
    </details>` : ''}
    </td></tr>`)}
    </tbody>
    </table>
    </div>`}
            ${canUseParts && size(stock) ? html`<form data-api="POST /maintenance/${id}/parts" class="panel-body border-top row g-3"><input type="hidden" name="request_key" value="${[...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('')}">${field('select', 'stock_item_id', `Part from the stock of ${m.branch_name}`, null, { required: true, options: stock })}
    ${field('text', 'description', 'Purpose', null, { maxlength: 255 })}${field('number', 'quantity', 'Quantity', 1, { required: true, min: 1, col: 'col-md-3' })}${field('number', 'unit_cost', `Unit cost${cur}`, null, { min: 0, step: '0.01', col: 'col-md-3', hint: 'Empty: last purchase price.' })}
    ${field('date', 'used_on', 'Used on', today(), { required: true, max: today(), col: 'col-md-3' })}<div class="col-12"><button class="btn btn-outline-secondary">Take from stock</button></div></form>` : canUseParts ? html`<p class="panel-body border-top text-secondary mb-0">There is no stock at ${m.branch_name}. Record parts bought directly as an expense.</p>` : ''}
    </section>

    ${costs ? html`<section class="panel"><header class="panel-head"><h2>Cost</h2></header>${size(expenses) ? html`<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Expense</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col" class="num">Quantity</th><th scope="col" class="num">Unit cost</th><th scope="col" class="num">Total</th><th scope="col"><span class="visually-hidden">Action</span></th></tr>
    </thead>
    <tbody>
        ${each(expenses, (e) => html`<tr${e.status === 'void' ? html` class="struck"` : ''}><td><b>${e.description}</b><span class="sub">${cfg.expenseCategories[e.category]}, ${e.full_name}${e.void_reason ? `. Cancelled: ${e.void_reason}` : ''}</span></td><td class="nowrap">${fmtDate(e.expense_date)}</td><td>${statusBadge(e.status)}</td><td class="num">${Number(e.quantity)}</td><td class="num nowrap">${money(e.unit_cost)}</td><td class="num nowrap">${money(e.status === 'void' ? 0 : e.total)}</td><td class="actions">${e.file_id ? html`<a class="btn btn-sm btn-outline-secondary" data-download href="/api/files/maintenance/${e.file_id}?download=1">Invoice</a>` : ''}
    ${e.editable ? html`<a class="btn btn-sm btn-outline-secondary" href="/maintenance/expenses/edit/${e.id}">Edit</a>` : ''}
    </td></tr>`)}
    </tbody>
    </table>
    </div>` : ''}
            <div class="panel-body${size(expenses) ? ' border-top' : ''}">${facts({ 'Parts from stock': money(partsCost), ...Object.fromEntries(entries(byKind).map(([k, v]) => [cfg.expenseCategories[k], money(v)])), Total: money(m.total_cost) })}
    </div>
        ${allow.expense ? html`<details class="panel-body border-top hold"><summary>Record an expense</summary><form data-api="POST /maintenance/${id}/expenses" enctype="multipart/form-data" class="row g-3 mt-0">${maintenanceExpenseFields({ e: null })}<div class="col-12"><button class="btn btn-outline-secondary">Save expense</button></div></form>
    </details>` : ''}
    </section>` : ''}

    ${size(files) ? html`<section class="panel"><header class="panel-head"><h2>Pictures and documents</h2></header>
    <div class="panel-body">${fileList({ files, area: 'maintenance' })}</div></section>` : ''}

    ${work && m.status === 'in_progress' ? html`<form data-api="POST /maintenance/${id}/report" enctype="multipart/form-data" class="panel" data-confirm="Send this report? You cannot change it while it is being verified."><header class="panel-head"><h2>Completion report</h2></header>
        ${openChecks ? html`<div class="panel-body pb-0"><div class="alert alert-warning mb-0">${icon('exclamation-triangle')}<span>Finish the checklist first: ${openChecks} inspection(s) are open.</span></div></div>` : ''}
            <div class="panel-body row g-3">${textFields()}${field('select', 'result', 'Result', m.result, { required: true, options: labels(cfg.maintenanceResults) })}${field('select', 'condition_after', 'Asset condition after the work', m.condition_after, { required: true, options: labels(cfg.assetConditions), hint: 'The asset changes only after the report was verified.' })}
            ${!m.schedule_id ? field('date', 'next_service_date', 'Next maintenance date', m.next_service_date, { min: date('Y-m-d', addDays(today(), 1)) }) : ''}
    ${field('file', 'files[]', 'Pictures or documents', null, { multiple: true, accept })}</div><div class="panel-foot"><button class="btn btn-primary">Send report</button></div></form>` : ''}
    </div><div>
    ${allow.review ? html`<form data-api="POST /maintenance/${id}/complete" class="panel"><header class="panel-head"><h2>Verify the report</h2></header>
    <div class="panel-body row g-3">${field('textarea', 'note', 'Note', null, { col: 'col-12', rows: 3, maxlength: 500, hint: 'Required when you return the report.' })}
    <div class="col-12 d-flex flex-wrap gap-2"><button class="btn btn-primary" data-confirm="Approve the report? The job is completed and the asset gets the status and condition of the report.">Approve</button><button class="btn btn-outline-danger" data-api="POST /maintenance/${id}/return-report">Return for correction</button></div></div></form>` : m.status === 'awaiting_approval' ? html`<div class="alert alert-info">${icon('hourglass-split')}<span>The report waits for verification${Number(m.submitted_by) === auth.user.id ? ' by somebody else' : ''}.</span></div>` : ''}
        ${size(next) ? html`<form data-api="POST /maintenance/${id}/status" class="panel"><header class="panel-head"><h2>Next step</h2></header>
    <div class="panel-body row g-3">${order && !order.approved_at && !m.started_at ? html`<p class="form-text m-0">The work order must be approved before the work starts.</p>` : ''}
    ${field('textarea', 'note', 'Note or reason', null, { col: 'col-12', rows: 2, maxlength: 500, hint: 'Required to pause, hold or cancel.' })}
    <div class="col-12 d-flex flex-wrap gap-2">${each(next, (s) => html`<button class="btn ${{ in_progress: 'btn-primary', cancelled: 'btn-outline-danger' }[s] ?? 'btn-outline-secondary'}" name="status" value="${s}"${s === 'cancelled' ? html` data-confirm="Cancel this job? It cannot be reopened."` : ''}>${{ in_progress: m.started_at ? 'Resume work' : 'Start work', pending: 'Mark pending', on_hold: 'Put on hold', cancelled: 'Cancel job' }[s]}
    </button>`)}
    </div></div></form>` : ''}
        ${canPlan ? html`<form data-api="PUT /maintenance/${id}" class="panel"><header class="panel-head"><h2>Plan and assign</h2><a href="/maintenance/assignments">Workload</a></header>
    <div class="panel-body row g-3">
        ${field('select', 'technician_id', 'Technician', m.technician_id, { options: workload.map((w) => [w.id, `${w.full_name} (${w.branch_name}), ${w.open} open, ${label(w.availability).toLowerCase()}`]), empty: 'Assign later', col: 'col-12' })}
            ${field('date', 'scheduled_date', 'Scheduled date', m.scheduled_date, { required: true, col: 'col-12' })}${field('time', 'start_time', 'From', m.start_time ? m.start_time.slice(0, 5) : null, { col: 'col-6' })}${field('time', 'end_time', 'To', m.end_time ? m.end_time.slice(0, 5) : null, { col: 'col-6' })}${field('date', 'expected_completion', 'Expected completion', m.expected_completion, { col: 'col-12' })}${field('select', 'priority', 'Priority', m.priority, { empty: false, options: labels(cfg.ticketPriorities), col: 'col-12' })}
            ${field('textarea', 'instructions', 'Instructions', size(assignments) && !assignments[0].ended_at ? assignments[0].instructions : null, { col: 'col-12', rows: 2, maxlength: 1000 })}
    ${m.scheduled_date || m.technician_id ? field('text', 'note', 'Reason for the change', null, { col: 'col-12', maxlength: 500, hint: 'Required for a new date or technician.' }) : ''}
    <div class="col-12"><button class="btn btn-outline-secondary">Save plan</button></div></div></form>` : ''}
        ${allow.order ? html`<details class="panel panel-body hold"><summary>Write a work order</summary><form data-api="POST /maintenance/${id}/work-order" class="row g-3 mt-0">${field('textarea', 'instructions', 'Instructions', null, { required: true, col: 'col-12', maxlength: 5000 })}${field('textarea', 'required_parts', 'Required parts', null, { col: 'col-12', rows: 2, maxlength: 2000 })}<div class="col-12"><button class="btn btn-outline-secondary">Create work order</button></div></form>
    </details>` : ''}
        ${order ? html`<section class="panel"><header class="panel-head"><h2>Work order</h2>${statusBadge(order.status)}</header>
    <div class="panel-body"><p class="mb-1"><a class="strong" href="/maintenance/work-orders/${order.id}">${order.work_order_no}</a></p><p class="prose mb-0">${cut(order.instructions, 220)}</p></div></section>` : ''}
        ${work ? html`<form data-api="POST /maintenance/${id}/notes" enctype="multipart/form-data" class="panel"><header class="panel-head"><h2>Record progress</h2></header>
    <div class="panel-body row g-3">${field('textarea', 'note', 'Progress note', null, { col: 'col-12', rows: 2, maxlength: 1000 })}${field('file', 'files[]', 'Pictures or documents', null, { multiple: true, col: 'col-12', accept })}<div class="col-12"><button class="btn btn-outline-secondary">Save progress</button></div></div></form>` : ''}
        ${size(assignments) ? html`<section class="panel"><header class="panel-head"><h2>Assignments</h2></header>
    <div class="panel-body"><ul class="timeline">${each(assignments, (x) => html`<li><p><b>${x.technician_name}</b> ${statusBadge(x.status)}</p>${x.instructions ? html`<p class="prose">${x.instructions}</p>` : ''}<small>Assigned ${fmtDateTime(x.assigned_at)} by ${x.assigner_name ?? 'the schedule'}${x.accepted_at ? `, accepted ${fmtDateTime(x.accepted_at)}` : ''}${x.ended_at ? `, ended ${fmtDateTime(x.ended_at)}` : ''}</small></li>`)}
    </ul></div></section>` : ''}
        <section class="panel"><header class="panel-head"><h2>History</h2></header>
    <div class="panel-body">${maintenanceTimeline({ history })}</div></section>
</div></div>`,
  };
}
