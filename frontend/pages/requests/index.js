import { auth, can, cfg, each, emptyState, filterBar, fmtDate, html, icon, labels, num, pagerBar, size, sortTh, statusBadge } from '/assets/js/ui.js';

export default function requestsIndexPage({ branches, f, pager, rows, total }) {
  return {
    title: 'Equipment requests',
    actions: can('requests.create') ? html`<a class="btn btn-primary" href="/requests/create">${icon('plus-lg')} New request</a>` : '',
    content: html`<section class="panel">${filterBar(f, { status: ['All statuses', { open: 'Waiting for a decision', ...labels(cfg.requestStatuses) }], ...(can('requests.view', 'requests.approve') ? { mine: ['Everyone', { '1': 'Only mine' }], ...(auth.branchScope === null ? { branch_id: ['All branches', branches] } : {}) } : {}) }, true, 'Number, employee, equipment')}
    ${!size(rows) ? emptyState('No requests found', '', 'hand-index-thumb') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Request', 'no')}<th scope="col">Equipment</th>${sortTh('Employee', 'user')}<th scope="col" class="num">Quantity</th><th scope="col">Branch</th>${sortTh('Needed from', 'needed')}<th scope="col">Status</th></tr>
    </thead>
    <tbody>
${each(rows, (r) => html`<tr><td><a class="strong" href="/requests/${r.id}">${r.request_no}</a><span class="sub">${fmtDate(r.created_at)}</span></td><td>${r.asset_name ?? `Any ${r.category_name}`}<span class="sub">${r.asset_code ?? ''}</span></td><td>${r.user_name}</td><td class="num">${num(r.quantity)}</td><td>${r.branch_name}</td><td>${fmtDate(r.needed_from)}</td><td>${statusBadge(r.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
