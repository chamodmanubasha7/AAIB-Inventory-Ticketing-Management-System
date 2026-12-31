import { can, dash, each, emptyState, filterBar, fmtDateTime, html, icon, pagerBar, size, sortTh, statusBadge } from '/assets/js/ui.js';

export default function maintenanceInspectionsPage({ branches, f, pager, rows, total }) {
  return {
    title: 'Inspections',
    actions: can('maintenance.settings') ? html`<a class="btn btn-outline-secondary" href="/maintenance/checklists">${icon('ui-checks')} Checklist templates</a>` : '',
    content: html`<section class="panel">${filterBar(f, { outcome: ['All results', { open: 'Not finished', pass: 'Pass', requires_attention: 'Requires attention', fail: 'Fail' }], branch_id: ['All branches', branches] }, true, 'Inspection, checklist, maintenance, asset, inspector')}
    ${!size(rows) ? emptyState('No inspections found', 'Add a checklist to a maintenance job or to a schedule.', 'clipboard-data') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Inspection', 'no')}${sortTh('Asset', 'asset')}<th scope="col">Checklist</th><th scope="col">Inspector</th>${sortTh('Inspected', 'date')}<th scope="col">Result</th><th scope="col">Follow-up</th></tr>
    </thead>
    <tbody>
${each(rows, (i) => html`<tr><td><a class="strong" href="/maintenance/inspections/${i.id}">${i.inspection_no}</a><span class="sub">${i.maintenance_no}</span></td><td>${i.asset_name}<span class="sub">${i.asset_code}, ${i.branch_name}</span></td><td>${i.title}<span class="sub">${i.answered} of ${i.questions} answered</span></td><td>${dash(i.inspector_name ?? i.technician_name)}</td><td class="nowrap">${fmtDateTime(i.completed_at)}</td><td>${statusBadge(i.outcome ?? 'open')}</td><td>${dash(i.request_no ?? i.ticket_no)}</td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
