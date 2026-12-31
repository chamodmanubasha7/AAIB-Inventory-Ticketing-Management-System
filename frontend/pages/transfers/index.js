import { auth, can, cfg, each, emptyState, filterBar, fmtDate, html, icon, labels, num, pagerBar, size, sortTh, statusBadge, viewTabs } from '/assets/js/ui.js';

export default function transfersIndexPage({ branches, f, pager, rows, total }) {
  return {
    title: 'Branch transfers',
    actions: can('transfers.manage') ? html`<a class="btn btn-primary" href="/transfers/create">${icon('plus-lg')} New transfer</a>` : '',
    content: html`${viewTabs(f.view, { '': 'All', current: 'Open', history: 'History' })}<section class="panel">${filterBar(f, { status: ['All statuses', labels(cfg.transferStatuses)], ...(auth.branchScope === null ? { branch_id: ['All branches', branches] } : {}) }, true, 'Number or asset')}
    ${!size(rows) ? emptyState('No transfers found', '', 'arrow-left-right') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Transfer', 'no')}${sortTh('Asset or item', 'asset')}<th scope="col">From</th><th scope="col">To</th>${sortTh('Requested', 'date')}<th scope="col">Status</th></tr>
    </thead>
    <tbody>
${each(rows, (t) => html`<tr><td><a class="strong" href="/transfers/${t.id}">${t.transfer_no}</a></td><td>${t.asset_name}<span class="sub">${t.asset_code}${t.stock_item_id ? `, ${num(t.quantity)} ${t.unit}` : ''}</span></td><td>${t.from_name}</td><td>${t.to_name}</td><td>${fmtDate(t.created_at)}</td><td>${statusBadge(t.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
