import { auth, can, each, emptyState, filterBar, fmtDate, html, icon, num, pagerBar, size, sortTh, statusBadge, today, viewTabs } from '/assets/js/ui.js';

export default function allocationsIndexPage({ branches, f, pager, rows, total }) {
  return {
    title: can('allocations.view', 'allocations.manage') ? 'Asset allocations' : 'My equipment',
    actions: can('allocations.manage') ? html`<a class="btn btn-primary" href="/allocations/create">${icon('plus-lg')} Issue equipment</a>` : '',
    content: html`${viewTabs(f.view, { '': 'All', current: 'In use', history: 'History' })}<section class="panel">${filterBar(f, { status: ['All statuses', { active: 'Active', overdue: 'Overdue', returned: 'Returned', issued: 'Issued (consumables)' }], ...(can('allocations.view', 'allocations.manage') ? { mine: ['Everyone', { '1': 'Only mine' }], ...(auth.branchScope === null ? { branch_id: ['All branches', branches] } : {}) } : {}) }, true, 'Number, asset, employee')}
    ${!size(rows) ? emptyState('No allocations found', '', 'person-check') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Allocation', 'no')}${sortTh('Asset', 'asset')}${sortTh('Employee', 'user')}<th scope="col">Branch</th>${sortTh('Issued', 'issued')}${sortTh('Expected return', 'due')}<th scope="col">Status</th></tr>
    </thead>
    <tbody>
${each(rows, (a) => { const late = a.status === 'active' && a.expected_return && a.expected_return < today(); return html`<tr><td><a class="strong" href="/allocations/${a.id}">${a.allocation_no}</a></td><td>${a.asset_name}<span class="sub">${a.asset_code}${a.stock_item_id ? `, ${num(a.quantity)} ${a.unit}` : ''}</span></td><td>${a.user_name}<span class="sub">${a.for_department ?? ''}</span></td><td>${a.branch_name}</td><td>${fmtDate(a.issued_at)}</td><td>${fmtDate(a.expected_return)}</td><td>${statusBadge(late ? 'overdue' : a.status)}</td></tr>`; })}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
