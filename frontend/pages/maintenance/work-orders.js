import { cfg, dash, each, emptyState, filterBar, fmtDate, html, label, labels, pagerBar, size, sortTh, statusBadge } from '/assets/js/ui.js';

export default function maintenanceWorkOrdersPage({ branches, f, pager, rows, technicians, total }) {
  return {
    title: 'Work orders',
    intro: html`<p>Write a work order on the page of a maintenance job. Work can start once it is approved.</p>`,
    content: html`<section class="panel">${filterBar(f, { status: ['All statuses', labels(cfg.workOrderStatuses)], type: ['All types', labels(cfg.maintenanceTypes)], technician_id: ['All technicians', technicians], branch_id: ['All branches', branches] }, true, 'Work order, maintenance, asset, technician')}
    ${!size(rows) ? emptyState('No work orders found', '', 'file-earmark-text') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Work order', 'no')}${sortTh('Asset', 'asset')}<th scope="col">Type</th><th scope="col">Technician</th>${sortTh('Scheduled', 'date')}<th scope="col">Approved by</th>${sortTh('Status', 'status')}</tr>
    </thead>
    <tbody>
${each(rows, (o) => html`<tr><td><a class="strong" href="/maintenance/work-orders/${o.id}">${o.work_order_no}</a><span class="sub">${o.maintenance_no}</span></td><td>${o.asset_name}<span class="sub">${o.asset_code}, ${o.branch_name}</span></td><td>${label(o.maintenance_type)}</td><td>${dash(o.technician_name)}</td><td class="nowrap">${fmtDate(o.scheduled_date)}</td><td>${dash(o.approver_name)}</td><td>${statusBadge(o.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
