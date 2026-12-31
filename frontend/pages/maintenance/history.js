import { can, cfg, cut, each, emptyState, filterBar, fmtDate, html, label, labels, money, pagerBar, size, statusBadge, without } from '/assets/js/ui.js';

export default function maintenanceHistoryPage({ asset, branches, categories, f, pager, rows, technicians, total }) {
  const oversee = can('maintenance.view', 'maintenance.manage');
  const costs = can('maintenance.costs');
  return {
    title: asset ? `Maintenance of ${asset.asset_code}` : 'Asset maintenance history',
    back: html`<a class="back" href="/maintenance">Maintenance</a>${asset ? html`<a class="back" href="/maintenance/history">History</a>` : ''}`,
    intro: html`<p>${asset ? html`${asset.name} ${statusBadge(asset.status)} Next service: ${fmtDate(asset.next_service_date)}` : 'Completed and verified work, newest first. It stays here when an asset is deactivated or disposed.'}
    </p>`,
    content: html`<section class="panel">${filterBar(asset ? without(f, ['asset_id']) : f, { type: ['All types', labels(cfg.maintenanceTypes)], ...(asset ? {} : { category_id: ['All asset categories', categories] }), ...(oversee ? { technician_id: ['All technicians', technicians], ...(size(branches) && !asset ? { branch_id: ['All branches', branches] } : {}) } : {}) }, true, 'Number, asset, ticket, technician')}
    ${!size(rows) ? emptyState('No completed maintenance', '', 'clock-history') : html`<div class="panel-body"><ul class="timeline">${each(rows, (m) => html`<li><p><b>${fmtDate(m.completed_at)}</b> ${!asset ? oversee ? html`<a href="/maintenance/history?asset_id=${m.asset_id}">${m.asset_code} ${m.asset_name}</a>` : `${m.asset_code} ${m.asset_name}` : ''}
     ${statusBadge(m.result)}</p>
        <p class="prose">${cut(m.work_performed, 400)}</p>
        <small><a href="/maintenance/${m.id}">${m.maintenance_no}</a>, ${label(m.maintenance_type).toLowerCase()}. ${m.technician_name ?? 'No technician'}. Condition: ${`${label(m.condition_before ?? 'unknown')} → ${label(m.condition_after)}`.toLowerCase()}${m.ticket_no ? `. Ticket ${m.ticket_no}` : ''}${costs ? `. Cost: ${money(m.total_cost)}` : ''}${m.next_service_date ? `. Next maintenance: ${fmtDate(m.next_service_date)}` : ''}</small></li>`)}
    </ul></div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
