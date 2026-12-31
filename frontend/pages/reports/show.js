import { cfg, each, emptyState, filterBar, formatValue, html, icon, labels, pagerBar, query, size, sortTh, statusBadge } from '/assets/js/ui.js';
import { isNumber, reportTotals } from '/pages/reports/totals.js';

export default function reportsShowPage({ assets, branches, categories, departments, employees, f, pager, report, rows, sums, technicians, total }) {
  const qs = query(f);
  const has = report.has;
  const link = (t) => `${t === 'print' ? '' : '/api'}/reports/${report.key}/${t}${qs ? `?${qs}` : ''}`;
  const dates = has.date || has.periodInQuery;
  return {
    title: report.title,
    back: ['/reports', 'Reports'],
    intro: html`<p>${report.about}</p>`,
    actions: html`<a class="btn btn-outline-secondary" href="${link('print')}" target="_blank" rel="noopener">${icon('printer')} Print</a><a class="btn btn-outline-secondary" data-download href="${link('excel')}">${icon('file-earmark-spreadsheet')} Excel</a><a class="btn btn-outline-secondary" data-download href="${link('pdf')}">${icon('file-earmark-pdf')} PDF</a><a class="btn btn-outline-secondary" data-download href="${link('csv')}">${icon('filetype-csv')} CSV</a>`,
    content: html`<section class="panel">${filterBar(f, { ...((has.branch || has.branchInQuery) && size(branches) ? { branch_id: ['All branches', branches] } : {}), ...(has.category ? { category_id: ['All categories', categories] } : {}), ...(has.status ? { status: [`Any ${(report?.statusLabel ?? 'status').toLowerCase()}`, report?.statusNames ?? labels(report.statuses)] } : {}), ...(has.priority ? { priority: ['All priorities', labels(cfg.ticketPriorities)] } : {}), ...(size(technicians) ? { technician_id: ['All technicians', technicians] } : {}), ...(has.type ? { type: ['All types', labels(report?.types ?? cfg.maintenanceTypes)] } : {}), ...(size(assets) ? { asset_id: ['All assets', assets] } : {}) }, dates, 'Search', has.search, { ...(size(departments) ? { department_id: ['All departments', departments] } : {}), ...(size(employees) ? { employee_id: [`${report?.employeeLabel ?? 'Employee'}: all`, employees] } : {}) })}
    ${!size(rows) ? emptyState('No data for these filters', '', 'bar-chart') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${each(report.columns, (c) => sortTh(c.heading, c.key, isNumber(c) ? 'num' : ''))}
    </tr>
    </thead>
    <tbody>
${each(rows, (r) => html`<tr>${each(report.columns, (c) => html`<td${isNumber(c) ? html` class="num"` : ''}>${['status', 'priority'].includes(c.key) ? statusBadge(r[c.key]) : formatValue(r[c.key], c.format)}</td>`)}
    </tr>`)}
    </tbody>${reportTotals({ report, sums, text: total > size(rows) ? 'Total of all rows' : 'Total' })}</table>
    </div>${pagerBar(pager, total, ['row', 'rows'])}`}
    </section>`,
  };
}
