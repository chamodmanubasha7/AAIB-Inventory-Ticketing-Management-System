import { can, cfg, cut, each, emptyState, filterBar, fmtDate, html, icon, label, labels, pagerBar, size, sortTh, statusBadge, viewTabs } from '/assets/js/ui.js';

export default function maintenanceRequestsPage({ branches, f, oversee, pager, rows, total }) {
  return {
    title: oversee ? 'Maintenance requests' : 'My maintenance requests',
    actions: can('maintenance.request') ? html`<a class="btn btn-primary" href="/maintenance/requests/create">${icon('plus-lg')} New request</a>` : '',
    content: html`${oversee ? viewTabs(['pending', 'mine'].includes(f.view) ? f.view : '', { '': 'All requests', pending: 'To be decided', mine: 'My requests' }) : ''}
    <section class="panel">${filterBar(f, { status: ['All statuses', { open: 'All open', ...labels(cfg.maintenanceRequestStatuses) }], type: ['All types', labels(cfg.maintenanceTypes)], priority: ['All priorities', labels(cfg.ticketPriorities)], ...(size(branches) ? { branch_id: ['All branches', branches] } : {}) }, true, 'Request, asset, ticket, person, problem')}
    ${!size(rows) ? emptyState('No requests found', can('maintenance.request') ? 'Report equipment that needs maintenance with “New request”.' : '', 'inbox') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Request', 'no')}${sortTh('Equipment', 'asset')}<th scope="col">Type</th>${sortTh('Priority', 'priority')}<th scope="col">Requester</th><th scope="col">Reported</th>${sortTh('Requested for', 'date')}${sortTh('Status', 'status')}</tr>
    </thead>
    <tbody>
${each(rows, (r) => html`<tr><td><a class="strong" href="/maintenance/requests/${r.id}">${r.request_no}</a><span class="sub">${cut(r.problem_description, 60)}</span></td><td>${r.asset_name}<span class="sub">${r.asset_code}</span></td><td>${label(r.maintenance_type)}</td><td>${statusBadge(r.priority)}</td><td>${r.requester_name}<span class="sub">${r.branch_name}</span></td><td class="nowrap">${fmtDate(r.created_at)}</td><td class="nowrap">${fmtDate(r.requested_date)}</td><td>${statusBadge(r.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
