import { auth, can, cfg, emptyState, facts, field, fmtDate, fmtDateTime, html, linkTo, postButton, size, statusBadge, today } from '/assets/js/ui.js';
import { decision } from '/pages/shared/decision.js';

export default function requestsShowPage({ assets, departments, issueStock, level, r }) {
  const own = Number(r.user_id) === auth.user.id;
  const decide = !own && can('requests.approve') && auth.inScope(r.branch_id) && cfg.requestUndecided.includes(r.status);
  return {
    title: r.request_no,
    back: ['/requests', 'Equipment requests'],
    intro: html`<p>${statusBadge(r.status)}</p>`,
    actions: html`${decide && r.status === 'submitted' ? postButton(`POST /equipment-requests/${r.id}/start-review`, 'Start review', 'btn-outline-secondary') : ''}
    ${own && cfg.requestOpen.includes(r.status) ? postButton(`POST /equipment-requests/${r.id}/cancel`, 'Cancel request', 'btn-outline-danger', 'Cancel this request?') : ''}`,
    content: html`<section class="panel"><div class="panel-body">${facts({ Employee: `${r.user_name} (${r.employee_no})`, Branch: r.branch_name, Equipment: r.asset_name ? `${r.asset_code} – ${r.asset_name}` : 'Any item', Category: r.category_name, Quantity: `${r.quantity}${r.unit ? ` ${r.unit}` : ''}`, ...(level !== null ? { 'In stock now': `${level} ${r.unit}` } : {}), 'Needed from': fmtDate(r.needed_from), ...(r.stock_item_id ? {} : { 'Expected return': r.expected_return ? fmtDate(r.expected_return) : 'Permanent use' }), Submitted: fmtDateTime(r.created_at), 'Responsible officer': r.reviewer_name, 'Decided on': fmtDateTime(r.reviewed_at), Comment: r.review_note, Allocation: linkTo(`allocations/${r.allocation_id}`, r.allocation_no) })}
    <hr><h2 class="fs-6">Reason</h2><p class="prose">${r.purpose}</p></div></section>
${decide ? decision({ path: `/equipment-requests/${r.id}`, heading: 'Decide on this request', help: 'The employee is notified.' }) : ''}
    ${assets !== null ? html`<form data-api="POST /allocations" class="panel"><input type="hidden" name="request_id" value="${r.id}"><header class="panel-head"><h2>Issue equipment</h2></header>
    ${!size(assets) ? emptyState('Nothing available to issue', `No available item of “${r.category_name}” is kept in ${r.branch_name}. Transfer one there first.`, 'pc-display') : html`<div class="panel-body row g-3">${field('select', 'asset_id', 'Asset', r.asset_id, { required: true, options: assets })}${field('date', 'expected_return', 'Expected return', r.expected_return, { min: today() })}${field('select', 'department_id', 'For department', null, { options: departments, empty: 'Personal use' })}${field('textarea', 'notes', 'Handover notes', null, { col: 'col-12', rows: 2, placeholder: 'Accessories handed over, remarks' })}
    </div><div class="panel-foot"><button class="btn btn-primary">Issue equipment</button></div>`}
    </form>` : ''}
    ${issueStock ? html`<form data-api="POST /allocations" class="panel"><input type="hidden" name="request_id" value="${r.id}"><input type="hidden" name="kind" value="stock"><header class="panel-head"><h2>Issue from stock</h2></header>
    ${!level ? emptyState('Out of stock', `Receive or transfer stock to ${r.branch_name} first.`, 'box-seam') : html`<div class="panel-body row g-3">${field('number', 'quantity', 'Quantity', Math.min(level, r.quantity), { required: true, min: 1, max: Math.min(level, r.quantity), step: 1, hint: `${r.quantity} approved, ${level} in stock. The request is closed after this issue.` })}
    ${field('select', 'department_id', 'For department', null, { options: departments, empty: 'Personal use' })}${field('textarea', 'notes', 'Handover notes', null, { col: 'col-12', rows: 2 })}</div><div class="panel-foot"><button class="btn btn-primary">Issue items</button></div>`}
    </form>` : ''}`,
  };
}
