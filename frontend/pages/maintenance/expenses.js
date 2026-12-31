import { can, cfg, each, emptyState, entries, facts, filterBar, fmtDate, html, money, pagerBar, size, sortTh, statusBadge, sum } from '/assets/js/ui.js';

export default function maintenanceExpensesPage({ branches, f, pager, rows, total, totals }) {
  const names = { ...cfg.expenseCategories, spare_parts: 'Spare parts' };
  return {
    title: 'Maintenance expenses',
    intro: html`<p>Labour, services, transport and parts bought directly. The totals also contain the parts taken from stock.</p>`,
    actions: can('reports.maintenance') ? html`<a class="btn btn-outline-secondary" href="/reports/maintenance-cost-asset">By asset</a><a class="btn btn-outline-secondary" href="/reports/branch-maintenance">By branch</a><a class="btn btn-outline-secondary" href="/reports/maintenance-cost-month">By month</a>` : '',
    content: html`<section class="panel">${filterBar(f, { category: ['All categories', cfg.expenseCategories], status: ['All statuses', { draft: 'Draft', approved: 'Approved', void: 'Cancelled' }], ...(size(branches) ? { branch_id: ['All branches', branches] } : {}) }, true, 'Description, maintenance, asset, person')}
    <div class="panel-body border-bottom">${facts({ 'Total for the chosen branch and dates': money(sum(totals)), ...Object.fromEntries(entries(totals).map(([k, v]) => [names[k], money(v)])) })}
    </div>
${!size(rows) ? emptyState('No expenses found', 'Record them on the page of the maintenance job.', 'cash-stack') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr><th scope="col">Expense</th><th scope="col">Maintenance</th>${sortTh('Date', 'date')}<th scope="col">Recorded by</th><th scope="col">Status</th><th scope="col" class="num">Quantity</th><th scope="col" class="num">Unit cost</th>${sortTh('Total', 'total', 'num')}</tr>
    </thead>
    <tbody>
${each(rows, (e) => html`<tr${e.status === 'void' ? html` class="struck"` : ''}><td><b>${e.description}</b><span class="sub">${cfg.expenseCategories[e.category]}</span></td><td><a href="/maintenance/${e.maintenance_id}">${e.maintenance_no}</a><span class="sub">${e.asset_code}, ${e.branch_name}</span></td><td class="nowrap">${fmtDate(e.expense_date)}</td><td>${e.full_name}</td><td>${statusBadge(e.status)}</td><td class="num">${Number(e.quantity)}</td><td class="num nowrap">${money(e.unit_cost)}</td><td class="num nowrap">${money(e.total)}</td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
