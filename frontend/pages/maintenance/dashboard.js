import { can, chart, cut, dashboardTabs, each, emptyState, entries, filterBar, fmtDate, fmtDateTime, html, icon, label, money, size, statCard, statusBadge } from '/assets/js/ui.js';
import { maintenanceRows } from '/pages/maintenance/rows.js';

export default function maintenanceDashboardPage({ attention, branches, charts, cost, f, lists, n, oversee, recent }) {
  const q = `${f.branch_id !== '' ? `&branch_id=${f.branch_id}` : ''}&from=${f.from}&to=${f.to}`;
  return {
    title: 'Maintenance dashboard',
    intro: html`<p>${oversee ? `Figures cover ${f.scope_name}` : 'Figures cover the jobs assigned to you'}
    , ${fmtDate(f.from)} to ${fmtDate(f.to)}.</p>`,
    actions: html`<a class="btn btn-outline-secondary" href="/maintenance/calendar">${icon('calendar3')} Calendar</a>${can('maintenance.request') ? html`<a class="btn btn-outline-secondary" href="/maintenance/requests/create">${icon('plus-lg')} New request</a>` : ''}
    ${can('maintenance.manage') ? html`<a class="btn btn-primary" href="/maintenance/create">${icon('plus-lg')} New maintenance</a>` : ''}`,
    content: html`${dashboardTabs()}<div class="panel">${filterBar(f, branches ? { branch_id: ['All branches', branches] } : {}, true, '', false)}</div>
<h2 class="stats-title">Jobs opened in this period</h2><div class="stats">
    ${statCard('Total maintenance', n.total, 'tools', `maintenance?${q.slice(1)}`)}${statCard('To be planned', n.requested, 'hourglass-split', `maintenance?status=requested${q}`, 'warn')}${statCard('Scheduled', n.scheduled, 'calendar-check', `maintenance?status=scheduled${q}`)}${statCard('In progress', n.in_progress, 'play-circle', `maintenance?status=in_progress${q}`)}
    ${statCard('Pending or on hold', Number(n.pending) + Number(n.on_hold), 'pause-circle', `maintenance?status=open${q}`, 'warn')}${statCard('Reports to verify', n.awaiting_approval, 'clipboard-check', `maintenance?view=reports&status=awaiting_approval${q}`, n.awaiting_approval ? 'warn' : '')}
    ${statCard('Completed', n.completed, 'check2-circle', `maintenance?status=completed${q}`, 'good')}${statCard('Cancelled', n.cancelled, 'x-circle', `maintenance?status=cancelled${q}`)}</div>
<h2 class="stats-title">Attention</h2><div class="stats">
    ${statCard('New requests', n.new_requests, 'inbox', 'maintenance/requests?status=submitted', n.new_requests ? 'warn' : '')}
    ${statCard('Requests under review', n.reviewing, 'search', 'maintenance/requests?status=under_review')}
    ${statCard('Overdue', n.overdue, 'alarm', `maintenance?view=overdue${q}`, n.overdue ? 'bad' : 'good')}${statCard('Upcoming', n.upcoming, 'calendar-event', `maintenance?view=upcoming${q}`)}${statCard('Assets under maintenance', n.assets_out, 'pc-display', can('assets.view') ? 'assets?status=under_maintenance' : null, 'warn')}
    ${statCard('Equipment to inspect', n.to_inspect, 'clipboard-data', 'maintenance?type=inspection&status=open')}
    ${cost !== null ? statCard('Maintenance expenses', money(cost), 'cash-stack', `maintenance/expenses?${q.slice(1)}`, 'wide') : ''}
    </div>
<div class="grid-2">${charts.map(chart)}</div>
<div class="grid-2">
${entries(({ mine: ['My tasks', 'maintenance?view=mine&status=open', 'Nothing is assigned to you'], critical: ['Critical repairs', 'maintenance?priority=critical&status=open', 'No open emergencies or critical jobs'], overdue: ['Overdue', 'maintenance?view=overdue', 'Nothing is overdue'], upcoming: ['Upcoming', 'maintenance?view=upcoming', 'Nothing is planned'], assigned: ['Technicians at work', 'maintenance?status=in_progress', 'No work is in progress'] })).map(([key, [heading, more, none]]) => lists[key] != null ? html`<section class="panel"><header class="panel-head"><h2>${heading}</h2>${size(lists[key]) ? html`<a href="/${more}">Show all</a>` : ''}</header>${size(lists[key]) ? maintenanceRows({ rows: lists[key] }) : emptyState(none, '', 'tools')}</section>` : '')}
    ${attention !== null ? html`<section class="panel"><header class="panel-head"><h2>Assets that need attention</h2>${can('reports.maintenance') ? html`<a href="/reports/assets-to-maintain">Show all</a>` : ''}</header>${!size(attention) ? emptyState('No asset is waiting for maintenance', '', 'check2-circle') : html`<div class="table-responsive"><table class="table ticket-rows"><tbody>${each(attention, (a) => html`<tr><td><a class="strong" href="/assets/${a.id}">${a.name}</a><span class="sub">${a.asset_code}</span></td><td>${statusBadge(a.asset_condition)}</td><td class="nowrap">${a.next_service_date ? `Service due ${fmtDate(a.next_service_date)}` : ''}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>` : ''}
    <section class="panel"><header class="panel-head"><h2>Recent activity</h2></header>
    <div class="panel-body">${!size(recent) ? html`<p class="text-secondary mb-0">Nothing recorded yet.</p>` : html`<ul class="timeline">${each(recent, (h) => html`<li><p><a href="/maintenance/${h.maintenance_id}">${h.maintenance_no}</a> <b>${label(h.event === 'status' ? h.to_status : h.event)}</b>${h.note ? `: ${cut(h.note, 110)}` : ''}</p><small>${h.full_name ?? 'System'}, ${fmtDateTime(h.created_at)}</small></li>`)}
    </ul>`}
    </div></section>
    </div>`,
  };
}
