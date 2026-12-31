import { auth, can, cfg, dash, each, emptyState, entries, filterBar, html, icon, label, labels, pagerBar, query, size, sortTh, statusBadge, without } from '/assets/js/ui.js';

export default function assetsIndexPage({ branches, categories, departments, f, pager, rows, suppliers, total }) {
  const qs = query(without(f, ['sort', 'dir']));
  return {
    title: 'Assets',
    actions: html`${entries(({ excel: ['Excel', 'spreadsheet'], pdf: ['PDF', 'pdf'] })).map(([type, [text, ico]]) => html`<a class="btn btn-outline-secondary" data-download href="/api/assets/export/${type}${qs ? `?${qs}` : ''}">${icon(`file-earmark-${ico}`)} ${text}</a>`)}
    ${can('assets.manage') ? html`<a class="btn btn-primary" href="/assets/create">${icon('plus-lg')} Add asset</a>` : ''}`,
    content: html`<section class="panel">
    ${filterBar(f, { category_id: ['All categories', categories], branch_id: ['All branches', auth.branchScope === null ? branches : []], department_id: ['All departments', departments], status: ['All statuses', labels(cfg.assetStatuses)], condition: ['All conditions', labels(cfg.assetConditions)], active: ['Active', { '0': 'Inactive' }] }, false, 'ID, name, serial no., supplier', true, { supplier_id: ['All suppliers', suppliers], warranty: ['Any warranty', { '30': 'Ends within 30 days', '60': 'Ends within 60 days', '90': 'Ends within 90 days', expired: 'Expired', none: 'No warranty date' }], purchased_from: ['Purchased from', null], purchased_to: ['to', null] })}
        ${!size(rows) ? emptyState('No assets found', 'Change the filters or add an asset.', 'pc-display') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Asset', 'name')}${sortTh('Asset ID', 'code')}${sortTh('Category', 'category')}${sortTh('Branch', 'branch')}<th scope="col">Condition</th>${sortTh('Status', 'status')}<th scope="col">Held by</th></tr>
    </thead>
    <tbody>
    ${each(rows, (a) => html`<tr><td><a class="strong" href="/assets/${a.id}">${a.name}</a><span class="sub">${a.serial_number ? `S/N ${a.serial_number}` : a.model ?? ''}</span></td><td class="nowrap">${a.asset_code}</td><td>${a.category_name}</td><td>${a.branch_name}<span class="sub">${a.location_name ?? ''}</span></td><td>${label(a.asset_condition)}</td><td>${statusBadge(a.status)}</td><td>${dash(a.holder_name)}</td></tr>`)}
        </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
