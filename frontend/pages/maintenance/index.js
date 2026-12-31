import { can, cfg, dash, each, emptyState, filterBar, fmtDate, fmtDateTime, html, icon, label, labels, money, pagerBar, size, sortTh, statusBadge, viewTabs } from '/assets/js/ui.js';

export default function maintenanceIndexPage({ branches, categories, departments, f, pager, rows, technicians, total }) {
  const titles = cfg.maintenanceTitles;
  const view = titles[f.view] != null ? f.view : '';
  const oversee = can('maintenance.view', 'maintenance.manage');
  const costs = can('maintenance.costs');
  const report = view === 'reports';
  return {
    title: titles[view],
    actions: html`<a class="btn btn-outline-secondary" href="/maintenance/history">${icon('clock-history')} Asset history</a>${can('maintenance.request') ? html`<a class="btn btn-outline-secondary" href="/maintenance/requests/create">${icon('plus-lg')} New request</a>` : ''}
    ${can('maintenance.manage') ? html`<a class="btn btn-primary" href="/maintenance/create">${icon('plus-lg')} New maintenance</a>` : ''}`,
    content: html`${viewTabs(view, { '': 'All records', ...(oversee && can('maintenance.work') ? { mine: 'Mine' } : {}), upcoming: 'Upcoming', overdue: 'Overdue', reports: 'Completion reports' })}
    <section class="panel">${filterBar(f, { status: ['All statuses', report ? { awaiting_approval: 'Awaiting approval', completed: 'Approved' } : { open: 'All open', ...labels(cfg.maintenanceStatuses) }], type: ['All types', labels(cfg.maintenanceTypes)], priority: ['All priorities', labels(cfg.ticketPriorities)], ...(oversee ? { technician_id: ['All technicians', technicians], ...(size(branches) ? { branch_id: ['All branches', branches] } : {}) } : {}) }, false, 'Number, work order, asset, ticket, technician, branch', true, { category_id: ['All asset categories', categories], ...(oversee ? { department_id: ['All departments', departments] } : {}), ...(view === 'overdue' ? {} : { overdue: ['Overdue or not', { '1': 'Only overdue' }] }), from: ['Opened from', null], to: ['to', null] })}
    ${!size(rows) ? emptyState({ upcoming: 'Nothing is planned', overdue: 'Nothing is overdue', reports: 'No completion reports' }[view] ?? 'No maintenance found', 'Change the filters to see more.', 'tools') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Maintenance', 'no')}${sortTh('Asset', 'asset')}${sortTh('Type', 'type')}${sortTh('Priority', 'priority')}<th scope="col">Technician</th>${report ? html`<th scope="col">Sent</th><th scope="col">Result</th>` : sortTh('Scheduled', 'date')}${sortTh('Status', 'status')}${costs ? html`<th scope="col" class="num">Cost</th>` : ''}</tr>
    </thead>
    <tbody>
${each(rows, (m) => { const late = m.is_late; return html`<tr><td><a class="strong" href="/maintenance/${m.id}">${m.maintenance_no}</a><span class="sub">${m.work_order_no ? `${m.work_order_no}, ${m.branch_name}` : m.branch_name}</span></td><td>${m.asset_name}<span class="sub">${m.asset_code}</span></td><td>${label(m.maintenance_type)}</td><td>${statusBadge(m.priority)}</td><td>${dash(m.technician_name)}</td>
${report ? html`<td class="nowrap">${fmtDateTime(m.submitted_at)}</td><td>${label(m.result)}</td>` : html`<td class="nowrap">${fmtDate(m.scheduled_date)}${m.start_time ? html`<span class="sub">${m.start_time.slice(0, 5)}</span>` : ''}</td>`}
    <td>${statusBadge(m.status)}${late ? html` ${statusBadge('overdue')}` : ''}</td>${costs ? html`<td class="num nowrap">${money(m.total_cost)}</td>` : ''}</tr>`; })}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
