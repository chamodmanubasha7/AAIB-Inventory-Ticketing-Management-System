import { can, each, emptyState, filterBar, fmtDate, html, linkTo, money, pagerBar, size, sortTh } from '/assets/js/ui.js';

export default function maintenancePartsPage({ branches, f, pager, rows, total }) {
  const prices = can('maintenance.costs', 'stock.manage');
  return {
    title: 'Spare parts usage',
    intro: html`<p>Parts taken from stock for maintenance. Record them on the page of the job.</p>`,
    content: html`<section class="panel">${filterBar(f, { state: ['Used and returned', { used: 'Used', returned: 'Returned to stock' }], branch_id: ['All branches', branches] }, true, 'Part, item code, maintenance, asset, transaction, person')}
    ${!size(rows) ? emptyState('No parts found', '', 'nut') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Part', 'part')}${sortTh('Used', 'date')}${sortTh('Quantity', 'quantity', 'num')}${prices ? html`<th scope="col" class="num">Unit cost</th><th scope="col" class="num">Cost</th>` : ''}<th scope="col">Maintenance</th><th scope="col">Recorded by</th><th scope="col">Stock transaction</th></tr>
    </thead>
    <tbody>
${each(rows, (p) => html`<tr${p.voided_at ? html` class="struck"` : ''}><td><b>${p.part_name}</b><span class="sub">${[p.item_code, p.description].filter(Boolean).join(', ')}</span></td><td class="nowrap">${fmtDate(p.used_on)}</td><td class="num">${p.quantity}</td>${prices ? html`<td class="num nowrap">${money(p.unit_cost)}</td><td class="num nowrap">${money(p.voided_at ? 0 : p.quantity * p.unit_cost)}</td>` : ''}
    <td><a href="/maintenance/${p.maintenance_id}">${p.maintenance_no}</a><span class="sub">${p.asset_code}, ${p.branch_name}</span></td><td>${p.full_name}</td><td>${p.transaction_no ? linkTo(can('stock.view') ? `stock/transactions/${p.stock_transaction_id}` : null, p.transaction_no) : 'Bought directly'}
    ${p.return_no ? html`<span class="sub">Returned: ${p.return_no}</span>` : ''}</td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
