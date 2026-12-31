import { auth, can, cfg, entries, facts, field, html, label, labels, statusBadge } from '/assets/js/ui.js';

export default function ticketsFormPage({ asset, assets, categories, ownPriority, policies, t }) {
  const me = auth.user;
  return {
    title: t ? `Edit ${t.ticket_no}` : 'New ticket',
    back: ['/tickets', 'Tickets'],
    content: html`<div class="split"><div>
<form data-api="${t ? `PUT /tickets/${t.id}` : 'POST /tickets'}" enctype="multipart/form-data" class="panel"><div class="panel-body row g-3">
    ${field('text', 'subject', 'Subject', t?.subject ?? null, { required: true, col: 'col-12', maxlength: 200, placeholder: 'Short summary of the problem' })}
        ${field('select', 'category_id', 'Category', t?.category_id ?? null, { required: true, options: categories, col: 'col-md-6' })}
    ${ownPriority ? field('select', 'priority', 'Priority', t?.priority ?? 'medium', { required: true, options: labels(cfg.ticketPriorities), empty: false, col: 'col-md-6' }) : ''}
        ${field('select', 'asset_id', 'Related equipment', t?.asset_id ?? (asset || null), { options: assets, empty: 'None', col: 'col-12', hint: can('assets.view') ? 'Assets of the branches you may see.' : 'Equipment that was issued to you.' })}
        ${field('textarea', 'description', 'Problem description', t?.description ?? null, { required: true, col: 'col-12', rows: 6, maxlength: 5000, placeholder: 'What happened, since when, and what did you try?' })}
        ${!t ? field('file', 'files[]', 'Attachments', null, { multiple: true, col: 'col-12', accept: '.jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt', hint: 'Optional. Pictures up to 5 MB; documents up to 10 MB.' }) : ''}
    </div>
    <div class="panel-foot"><button class="btn btn-primary">${t ? 'Save ticket' : 'Submit ticket'}</button><a class="btn btn-outline-secondary" href="/${t ? `tickets/${t.id}` : 'tickets'}">Cancel</a></div></form>
</div><div>
    <section class="panel"><header class="panel-head"><h2>Requester</h2></header>
    <div class="panel-body">${facts(t ? { Name: t.requester_name, 'Employee ID': t.requester_no, Branch: t.branch_name, Department: t.department_name, Status: label(t.status) } : { Name: me.full_name, 'Employee ID': me.employee_no, Branch: me.branch_name, Department: me.department_name ?? null, 'Reference number': 'Given when you submit' })}
    </div></section>
    ${ownPriority ? html`<section class="panel"><header class="panel-head"><h2>Which priority?</h2></header>
    <div class="panel-body"><dl class="facts one">${entries(policies).map(([p, x]) => html`<div><dt>${statusBadge(p)}</dt><dd>${x.description}</dd></div>`)}
    </dl></div></section>` : ''}
    </div></div>`,
  };
}
