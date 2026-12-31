import { activeButton, can, cfg, each, emptyState, facts, field, fmtDate, fmtDateTime, html, icon, label, labels, linkTo, money, size, statusBadge, today } from '/assets/js/ui.js';
import { fileList } from '/pages/shared/files.js';
import { ticketRows } from '/pages/tickets/rows.js';

export default function assetsShowPage({ a, allocations, files, history, maintenance, tickets }) {
  const live = a.status !== 'disposed';
  return {
    title: a.name,
    back: ['/assets', 'Assets'],
    intro: html`<p>${a.asset_code} ${statusBadge(a.status)} ${a.is_active ? '' : statusBadge('inactive')}</p>`,
    actions: html`${live && a.is_active ? html`${a.status === 'available' && can('allocations.manage') ? html`<a class="btn btn-primary" href="/allocations/create?asset=${a.id}">${icon('person-check')} Issue</a>` : ''}
        ${['available', 'damaged'].includes(a.status) && can('transfers.manage') ? html`<a class="btn btn-outline-secondary" href="/transfers/create?asset=${a.id}">${icon('arrow-left-right')} Transfer</a>` : ''}
        ${a.status !== 'lost' && can('maintenance.manage') ? html`<a class="btn btn-outline-secondary" href="/maintenance/create?asset=${a.id}">${icon('tools')} Maintenance</a>` : live && can('maintenance.request') ? html`<a class="btn btn-outline-secondary" href="/maintenance/requests/create?asset=${a.id}">${icon('tools')} Request maintenance</a>` : ''}
        ${can('tickets.create') ? html`<a class="btn btn-outline-secondary" href="/tickets/create?asset=${a.id}">${icon('ticket-detailed')} Report problem</a>` : ''}` : ''}
    ${live && can('assets.manage') ? html`<a class="btn btn-outline-secondary" href="/assets/edit/${a.id}">${icon('pencil')} Edit</a>` : ''}`,
    content: html`<div class="split"><div>
    <section class="panel"><header class="panel-head"><h2>Details</h2></header>
    <div class="panel-body">${facts({ Category: a.category_name, 'Serial number': a.serial_number, Model: a.model, Manufacturer: a.manufacturer, Condition: label(a.asset_condition), Branch: a.branch_name, Department: a.department_name, Location: a.location_name, 'Held by': a.holder_id ? linkTo(can('allocations.view') ? `allocations/${a.allocation_id}` : null, a.holder_name) : null, 'Purchase date': fmtDate(a.purchase_date), 'Purchase cost': money(a.purchase_cost), 'Invoice number': a.invoice_no, Supplier: linkTo(a.supplier_id ? `suppliers/${a.supplier_id}` : null, a.supplier_name), Warranty: a.warranty_start || a.warranty_expiry ? `${fmtDate(a.warranty_start)} to ${fmtDate(a.warranty_expiry)}${a.warranty_expiry && a.warranty_expiry < today() ? ' (expired)' : ''}` : null, 'Next service': fmtDate(a.next_service_date), Registered: fmtDateTime(a.created_at), 'Registered by': a.creator_name, 'Last updated': fmtDateTime(a.updated_at), ...(live ? [] : { 'Disposed on': fmtDate(a.disposed_at), 'Disposal reason': a.disposal_reason }) })}
            ${a.description ? html`<hr><p class="prose">${a.description}</p>` : ''}</div></section>
    <section class="panel"><header class="panel-head"><h2>Pictures and documents</h2></header>${!size(files) ? emptyState('No files', '', 'paperclip') : html`<div class="panel-body">${fileList({ files, area: 'asset', deleteAsset: can('assets.manage') ? a.id : null })}</div>`}
    </section>
    <section class="panel"><header class="panel-head"><h2>Allocation history</h2></header>${!size(allocations) ? emptyState('Never allocated', '', 'person-check') : html`<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Employee</th><th scope="col">Allocation</th><th scope="col">Issued</th><th scope="col">Returned</th><th scope="col">Status</th></tr>
    </thead>
    <tbody>
        ${each(allocations, (x) => html`<tr><td>${x.user_name}</td><td>${can('allocations.view') ? linkTo(`allocations/${x.id}`, x.allocation_no) : x.allocation_no}</td><td>${fmtDate(x.issued_at)}</td><td>${fmtDate(x.returned_at)}</td><td>${statusBadge(x.status)}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>
    <section class="panel"><header class="panel-head"><h2>Tickets</h2>${size(tickets) ? html`<a href="/tickets?asset_id=${a.id}">Show all</a>` : ''}</header>${!size(tickets) ? emptyState('No tickets you may see', '', 'ticket-detailed') : ticketRows({ rows: tickets })}
    </section>
    ${can('maintenance.view', 'maintenance.manage') ? html`<section class="panel"><header class="panel-head"><h2>Maintenance history</h2><a href="/maintenance/history?asset_id=${a.id}">Timeline</a></header>${!size(maintenance) ? emptyState('No maintenance recorded', '', 'tools') : html`<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Maintenance</th><th scope="col">Type</th><th scope="col">Date</th><th scope="col">Status</th>${can('maintenance.costs') ? html`<th scope="col" class="num">Cost</th>` : ''}</tr>
    </thead>
    <tbody>
        ${each(maintenance, (m) => html`<tr><td><a href="/maintenance/${m.id}">${m.maintenance_no}</a></td><td>${label(m.maintenance_type)}</td><td>${fmtDate(m.completed_at ?? m.scheduled_date)}</td><td>${statusBadge(m.status)}</td>${can('maintenance.costs') ? html`<td class="num">${money(m.total_cost)}</td>` : ''}</tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>` : ''}
    </div><div>
    ${live && can('assets.manage') ? html`<form data-api="POST /assets/${a.id}/status" class="panel"><header class="panel-head"><h2>Update status</h2></header>
    <div class="panel-body row g-3">
        ${field('select', 'status', 'Status', cfg.manualAssetStatuses.includes(a.status) ? a.status : null, { required: true, col: 'col-6', options: labels(cfg.manualAssetStatuses) })}
    ${field('select', 'asset_condition', 'Condition', a.asset_condition, { required: true, col: 'col-6', options: labels(cfg.assetConditions) })}
            ${field('textarea', 'note', 'Reason', null, { required: true, col: 'col-12', rows: 2, hint: '“Allocated” and “Under maintenance” are set by those processes.' })}
    <div class="col-12"><button class="btn btn-outline-secondary">Update</button></div></div></form>` : ''}
        <section class="panel"><header class="panel-head"><h2>History</h2><a href="/assets/${a.id}/history">Show all</a></header>
    <div class="panel-body"><ul class="timeline">${each(history, (h) => html`<li><p>${h.description}</p><small>${h.reference_no ? html`${linkTo(h.reference_link, h.reference_no)}, ` : ''}${h.full_name ?? 'System'}, ${fmtDateTime(h.created_at)}</small></li>`)}
    </ul></div></section>
    ${live && can('assets.dispose') ? html`<form data-api="POST /assets/${a.id}/dispose" class="panel" data-confirm="Dispose of ${a.asset_code}? This cannot be undone."><header class="panel-head"><h2>Dispose</h2></header>
    <div class="panel-body row g-3">${field('textarea', 'reason', 'Reason and approval reference', null, { required: true, col: 'col-12', rows: 2 })}<div class="col-12"><button class="btn btn-outline-danger">Dispose of asset</button></div></div></form>` : ''}
        ${live && can('assets.manage') ? activeButton(`/assets/${a.id}/active`, a.is_active, 'Activate asset', 'Deactivate asset', 'btn-outline-secondary w-100', 'Deactivate this asset? It disappears from lists and cannot be issued.') : ''}
    </div></div>`,
  };
}
