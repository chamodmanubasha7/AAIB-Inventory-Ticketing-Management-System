import { cfg, each, entries, field, html, label, labels, statusBadge, viewTabs, without } from '/assets/js/ui.js';

export default function ticketsPoliciesPage({ policies, rules, steps, view }) {
  return {
    title: 'SLA and workflow',
    intro: html`<p>${view ? 'Which status can follow which, and who may change it. A step that is switched off is kept in the list.' : 'Response and resolution targets, working hours and general ticket rules.'}
    </p>`,
    content: html`${viewTabs(view, { '': 'Targets and rules', workflow: 'Status workflow' })}${!view ? (() => { const days = rules.sla_days.split(','); return html`<form data-api="PUT /ticket-policies/targets" class="panel"><header class="panel-head"><h2>Targets by priority</h2></header>
    <p class="panel-body pb-0 text-secondary mb-0">In hours. Leave a field empty when AAIB has no rule: the ticket then only shows its age and is never marked as late. Changes apply to new tickets and to tickets whose priority changes or that are reopened.</p>
    <div class="panel-body row g-3">${entries(policies).map(([p, x]) => html`<div class="col-12 col-lg-2 align-self-center">${statusBadge(p)}</div>${field('text', `description_${p}`, 'Meaning', x.description, { required: true, maxlength: 255, col: 'col-12 col-lg-6' })}
    ${field('number', `response_${p}`, 'First response', x.response_hours, { min: 0.1, max: 8760, step: 0.1, placeholder: 'No target', col: 'col-6 col-lg-2' })}
    ${field('number', `resolution_${p}`, 'Resolution', x.resolution_hours, { min: 0.1, max: 8760, step: 0.1, placeholder: 'No target', col: 'col-6 col-lg-2' })}`)}
    </div>
    <div class="panel-foot"><button class="btn btn-primary">Save targets</button></div></form>
<form data-api="PUT /ticket-policies/rules" class="panel"><header class="panel-head"><h2>Working time and rules</h2></header>
    <div class="panel-body row g-3">
    ${field('select', 'sla_calendar', 'Time that counts', rules.sla_calendar, { required: true, empty: false, options: { always: 'Every hour, day and night', working: 'Only working hours' }, col: 'col-md-6' })}
        <div class="col-12 row g-3 m-0 p-0" data-show-when="sla_calendar=working"><fieldset class="col-12"><legend class="form-label fs-6">Working days</legend><div class="d-flex flex-wrap gap-3">${['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'].map((d, i) => html`<label class="form-check m-0"><input class="form-check-input" type="checkbox" name="sla_days[]" value="${i + 1}"${days.includes(String(i + 1)) ? ' checked' : ''}> ${d}</label>`)}
    </div></fieldset>
        ${field('time', 'sla_start', 'Start of work', rules.sla_start, { col: 'col-6 col-md-3' })}${field('time', 'sla_end', 'End of work', rules.sla_end, { col: 'col-6 col-md-3' })}${field('textarea', 'sla_holidays', 'Holidays', rules.sla_holidays, { col: 'col-md-6', rows: 3, placeholder: '2027-01-14', hint: 'One date on each line, written as year-month-day.' })}
    </div>
    ${field('number', 'ticket_reminder_hours', 'Remind before the due date (hours)', rules.ticket_reminder_hours, { required: true, min: 1, max: 720, col: 'col-md-4' })}
    ${field('number', 'ticket_reopen_days', 'Requesters may reopen for (days)', rules.ticket_reopen_days, { required: true, min: 0, max: 365, col: 'col-md-4', hint: '0 means without limit.' })}
    ${field('select', 'ticket_feedback_scale', 'Rating scale', rules.ticket_feedback_scale, { required: true, empty: false, options: [[3, '1 to 3'], [5, '1 to 5'], [10, '1 to 10']], col: 'col-md-4' })}
    </div>
    <div class="panel-foot"><button class="btn btn-primary">Save rules</button></div></form>`; })() : (() => { const always = cfg.noteAlways; const statuses = labels(cfg.ticketStatuses); return html`<form data-api="PUT /ticket-policies/workflow" class="panel"><div class="table-responsive"><table class="table table-hover"><thead><tr><th scope="col">From</th><th scope="col">To</th><th scope="col">Ticket manager</th><th scope="col">Technician</th><th scope="col">Requester</th><th scope="col">Reason required</th><th scope="col">In use</th></tr>
    </thead>
    <tbody>
${each(steps, (s) => { const name = `${label(s.from_status)} to ${label(s.to_status)}`; return html`<tr><td>${statusBadge(s.from_status)}</td><td>${statusBadge(s.to_status)}</td>
    ${entries(({ by_manager: 'ticket manager', by_technician: 'technician', by_requester: 'requester', note_required: 'reason required', is_active: 'in use' })).map(([c, text]) => { const fixed = c === 'note_required' && always.includes(s.to_status); return html`<td><input type="checkbox" class="form-check-input" name="step[${s.id}][${c}]" value="1"${s[c] ? ' checked' : ''}${fixed ? ' disabled' : ''} aria-label="${name}: ${text}"></td>`; })}
    </tr>`; })}
    </tbody>
    </table>
    </div>
    <p class="panel-body mb-0 text-secondary">“Assigned” is always set by assigning a technician. A text is always needed to resolve, reject or reopen. A ticket manager is anyone who may assign tickets.</p>
    <div class="panel-foot"><button class="btn btn-primary" data-confirm="Save the workflow? It applies to all tickets at once.">Save workflow</button></div></form>
<form data-api="POST /ticket-policies/steps" class="panel"><header class="panel-head"><h2>Add a step</h2></header>
    <div class="panel-body row g-3">${field('select', 'from_status', 'From', null, { required: true, options: statuses, col: 'col-md-4' })}${field('select', 'to_status', 'To', null, { required: true, options: without(statuses, ['submitted', 'assigned']), col: 'col-md-4' })}
    ${field('select', 'who', 'Allowed for', null, { required: true, options: { by_manager: 'Ticket manager', by_technician: 'Technician', by_requester: 'Requester' }, col: 'col-md-4' })}
    </div><div class="panel-foot"><button class="btn btn-outline-secondary">Add step</button></div></form>`; })()}`,
  };
}
