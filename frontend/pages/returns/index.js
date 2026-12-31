import { auth, can, cfg, each, emptyState, filterBar, fmtDate, html, label, labels, pagerBar, size, sortTh, statusBadge } from '/assets/js/ui.js';

export default function returnsIndexPage({ branches, f, pager, rows, total }) {
  return {
    title: 'Asset returns',
    intro: html`<p>To return equipment, open its allocation.</p>`,
    actions: html`<a class="btn btn-outline-secondary" href="/allocations?status=active">Active allocations</a>`,
    content: html`<section class="panel">${filterBar(f, { status: ['All statuses', { open: 'Waiting for inspection', ...labels(cfg.returnStatuses) }], ...(can('allocations.view', 'allocations.manage') ? auth.branchScope === null ? { branch_id: ['All branches', branches] } : [] : []) }, true, 'Number, asset, employee')}
    ${!size(rows) ? emptyState('No returns found', '', 'arrow-return-left') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Return', 'no')}${sortTh('Asset', 'asset')}${sortTh('Employee', 'user')}<th scope="col">Branch</th>${sortTh('Return date', 'date')}<th scope="col">Condition</th><th scope="col">Status</th></tr>
    </thead>
    <tbody>
${each(rows, (r) => html`<tr><td><a class="strong" href="/returns/${r.id}">${r.return_no}</a></td><td>${r.asset_name}<span class="sub">${r.asset_code}</span></td><td>${r.user_name}</td><td>${r.branch_name}</td><td>${fmtDate(r.return_date)}</td><td>${r.condition_in ? label(r.condition_in) : '–'}</td><td>${statusBadge(r.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
