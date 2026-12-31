import { can, cfg, dash, each, facts, field, fmtDate, fmtDateTime, html, icon, label, linkTo, statusBadge } from '/assets/js/ui.js';

export default function maintenanceInspectionPage({ categories, edit, follow, i, lines, m }) {
  const outcomes = cfg.inspectionOutcomes;
  return {
    title: i.title,
    back: html`<a class="back" href="/maintenance/inspections">Inspections</a><a class="back" href="/maintenance/${i.maintenance_id}">${i.maintenance_no}</a>`,
    intro: html`<p>${i.inspection_no} ${statusBadge(i?.outcome ?? 'open')} ${i.asset_code} – ${i.asset_name}</p>`,
    content: html`<div class="split"><div>
    ${i.instructions ? html`<div class="alert alert-info">${icon('info-circle')}<span class="prose">${i.instructions}</span></div>` : ''}
        ${edit ? html`<form data-api="PUT /maintenance/inspections/${i.id}" class="panel">${each(lines, (l) => html`<fieldset class="panel-body check-line"><legend>${l.position}. ${l.question}</legend>${l.instructions ? html`<p class="form-text mt-0">${l.instructions}</p>` : ''}
    <div class="rating">${each(outcomes, (o) => html`<label><input class="form-check-input" type="radio" name="outcome[${l.id}]" value="${o}"${l.outcome === o ? ' checked' : ''}> ${label(o)}</label>`)}
    </div>
            <input class="form-control mt-2" name="notes[${l.id}]" maxlength="500" value="${l.note}" placeholder="Finding, required for Fail and Requires Attention" aria-label="Finding for ${l.question}"></fieldset>`)}
            <div class="panel-body row g-3 border-top">${field('textarea', 'general', 'General notes', i.notes, { col: 'col-12', rows: 2, maxlength: 5000 })}</div>
        <div class="panel-foot"><button class="btn btn-outline-secondary">Save for later</button><button class="btn btn-primary" name="finish" value="1" data-confirm="Finish this inspection? The answers can no longer be changed.">Finish inspection</button></div></form>` : html`<section class="panel"><div class="table-responsive"><table class="table"><thead><tr><th scope="col">Check</th><th scope="col">Result</th><th scope="col">Finding</th><th scope="col">Recorded by</th></tr>
    </thead>
    <tbody>${each(lines, (l) => html`<tr><td>${l.position}. ${l.question}${l.instructions ? html`<span class="sub">${l.instructions}</span>` : ''}</td><td>${statusBadge(l.outcome)}</td><td>${dash(l.note)}</td><td>${dash(l.full_name)}<span class="sub">${l.recorded_at ? fmtDateTime(l.recorded_at) : ''}</span></td></tr>`)}
    </tbody>
    </table>
    </div>${i.notes ? html`<div class="panel-body border-top"><h3 class="fs-6">General notes</h3><p class="prose">${i.notes}</p></div>` : ''}
    </section>
        ${!i.completed_at && ['requested', 'scheduled'].includes(m.status) ? html`<p class="text-secondary">The checklist can be filled in once the work has started.</p>` : ''}`}
    </div><div>
    ${follow ? html`<section class="panel"><header class="panel-head"><h2>Follow-up</h2></header>
    <form data-api="POST /maintenance/inspections/${i.id}/follow-up" class="panel-body row g-3"><p class="mb-0">The problems found are copied. One follow-up per inspection is possible.</p>${field('select', 'kind', 'Create', 'request', { empty: false, options: { request: 'Maintenance request', ...(can('tickets.create') ? { ticket: 'Ticket' } : {}) }, col: 'col-12' })}
    <div class="col-12" data-show-when="kind=ticket"><div class="row">${field('select', 'category_id', 'Ticket category', null, { required: true, options: categories, col: 'col-12' })}
    </div></div><div class="col-12"><button class="btn btn-primary">Create</button></div></form>
    </section>` : ''}
        <section class="panel"><header class="panel-head"><h2>Details</h2></header>
    <div class="panel-body">${facts({ Maintenance: linkTo(`maintenance/${i.maintenance_id}`, i.maintenance_no), Asset: linkTo(can('assets.view') ? `assets/${i.asset_id}` : null, `${i.asset_code} – ${i.asset_name}`), Branch: i.branch_name, Inspector: i?.inspector_name ?? i.technician_name, Planned: fmtDate(i.scheduled_date), Inspected: fmtDateTime(i.completed_at), 'Follow-up': i.request_no ? linkTo(`maintenance/requests/${i.follow_up_request_id}`, i.request_no) : linkTo(i.follow_up_ticket_id ? `tickets/${i.follow_up_ticket_id}` : null, i.ticket_no) })}
    </div></section>
</div></div>`,
  };
}
