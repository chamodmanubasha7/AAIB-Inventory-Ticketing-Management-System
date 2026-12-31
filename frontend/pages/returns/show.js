import { auth, can, cfg, facts, field, fmtDate, fmtDateTime, html, label, labels, linkTo, statusBadge } from '/assets/js/ui.js';

export default function returnsShowPage({ r }) {
  return {
    title: r.return_no,
    back: ['/returns', 'Asset returns'],
    intro: html`<p>${statusBadge(r.status)}</p>`,
    content: html`<section class="panel"><div class="panel-body">${facts({ Asset: linkTo(can('assets.view') ? `assets/${r.asset_id}` : null, `${r.asset_code} – ${r.asset_name}`), Employee: r.user_name, Branch: r.branch_name, Allocation: linkTo(`allocations/${r.allocation_id}`, r.allocation_no), Issued: fmtDate(r.issued_at), 'Condition when issued': label(r.condition_out), 'Return date': fmtDate(r.return_date), Requested: fmtDateTime(r.created_at), Reason: r.reason, 'Inspected by': r.inspector_name, 'Inspected on': fmtDateTime(r.inspected_at), 'Condition when returned': r.condition_in ? label(r.condition_in) : null, 'Resulting asset status': r.resulting_status ? statusBadge(r.resulting_status) : null, Damage: r.damage_description, 'Inspection notes': r.inspection_notes })}
    </div></section>
${cfg.returnOpen.includes(r.status) && can('allocations.manage') && auth.inScope(r.branch_id) ? html`<form data-api="POST /returns/${r.id}/inspect" class="panel"><header class="panel-head"><h2>Inspection</h2></header>
    <div class="panel-body row g-3">
    ${field('select', 'condition_in', 'Condition', null, { options: labels(cfg.assetConditions) })}${field('select', 'resulting_status', 'Asset status after the return', 'available', { options: labels(['available', 'damaged', 'lost']), empty: false })}
        ${field('textarea', 'damage_description', 'Damage', r.damage_description, { col: 'col-12', rows: 2, maxlength: 1000, hint: 'Required when the equipment is damaged or unserviceable.' })}
    ${field('textarea', 'notes', 'Inspection notes', null, { col: 'col-12', rows: 2, maxlength: 500, hint: 'Required when you reject the return or ask for a further inspection.' })}
    ${field('checkbox', 'maintenance', 'Request maintenance when the asset is damaged')}</div>
    <div class="panel-foot"><button class="btn btn-primary" name="decision" value="approve">Approve return</button><button class="btn btn-outline-secondary" name="decision" value="inspect">Request further inspection</button><button class="btn btn-outline-danger" name="decision" value="reject">Reject return</button></div></form>` : ''}`,
  };
}
