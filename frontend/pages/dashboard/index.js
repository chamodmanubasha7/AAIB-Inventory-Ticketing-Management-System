import { auth, can, cfg, chart, cut, dashboardTabs, date, each, emptyState, entries, filterBar, fmtDate, fmtDateTime, html, icon, label, money, num, only, size, statCard, statusBadge, sum } from '/assets/js/ui.js';
import { dashboardFeed } from '/pages/dashboard/feed.js';
import { dashboardTickets } from '/pages/dashboard/tickets.js';
import { dashboardMaintenance } from '/pages/dashboard/maintenance.js';
import { dashboardRequests } from '/pages/dashboard/requests.js';
import { notificationItems } from '/pages/notifications/items.js';

export default function dashboardIndexPage({ activity, allocations, assetHistory, assets, attention, charts, cost, criticalTickets, f, hours, low, maintenance, maintenanceHistory, mine, myActivity, myAssets, myMaintenance, myRequests, myTickets, notes, openRequests, org, oversight, pendingRequests, pendingReturns, recentTickets, returns, stock, tech, techJobs, techTickets, ticketHistory, tickets, transactions, unread, upcoming, warranties }) {
  const feed = (heading, more, rows, map, none, icon = 'inbox') => !rows ? '' : dashboardFeed({ heading, more, rows: rows.map(map), none, icon });
  const b = f.branch_id !== '' ? `&branch_id=${f.branch_id}` : '';
  const at = (path) => `${path}${b ? path.includes('?') ? b : `?${b.slice(1)}` : ''}`;
  return {
    title: 'Dashboard',
    intro: html`<p>Welcome, ${auth.user.full_name}.${oversight ? ` Figures cover ${f.scope_name}.` : ''}</p>`,
    actions: html`${can('requests.create') ? html`<a class="btn btn-outline-secondary" href="/requests/create">${icon('hand-index-thumb')} Request equipment</a>` : ''}
    ${can('tickets.create') ? html`<a class="btn btn-primary" href="/tickets/create">${icon('plus-lg')} New ticket</a>` : ''}`,
    content: html`${oversight ? html`${dashboardTabs()}<div class="panel">${filterBar(f, { branch_id: ['All branches', f.branches] }, true, '', false)}</div>` : ''}

${tech != null ? html`<h2 class="stats-title">My work</h2>
<div class="stats">
    ${statCard('Assigned tickets', tech.assigned, 'ticket-detailed', 'tickets?view=assigned&status=open')}
    ${statCard('Critical tickets', tech.critical, 'exclamation-octagon', 'tickets?view=assigned&priority=critical&status=open', tech.critical ? 'bad' : 'good')}
        ${statCard('Tickets in progress', tech.in_progress, 'play-circle', 'tickets?view=assigned&status=in_progress')}
    ${statCard('Maintenance in progress', tech.m_progress, 'tools', 'maintenance?view=mine&status=in_progress')}
    ${statCard('Pending maintenance', tech.m_pending, 'pause-circle', 'maintenance?view=mine&status=open', 'warn')}
    ${statCard('Upcoming maintenance', tech.m_upcoming, 'calendar-event', 'maintenance?view=mine&status=scheduled')}
    ${statCard('Overdue maintenance', tech.m_overdue, 'alarm', 'maintenance?view=overdue', tech.m_overdue ? 'bad' : 'good')}
    </div>
<h2 class="stats-title">My results</h2>
<div class="stats">
    ${statCard('Tickets resolved, last 30 days', tech.resolved, 'check2-circle', 'tickets?view=assigned', 'good')}
    ${statCard('Average hours to resolve, last 30 days', tech.hours === null ? '–' : String(tech.hours), 'stopwatch')}
        ${statCard('Completed maintenance', tech.m_completed, 'check2-all', 'maintenance/history', 'good')}</div>
<div class="grid-2">
    ${dashboardTickets({ rows: techTickets, heading: 'Tickets assigned to me', more: 'tickets?view=assigned' })}
    ${dashboardMaintenance({ rows: techJobs, heading: 'My maintenance jobs' })}</div>` : ''}

${org != null ? html`<h2 class="stats-title">Organisation</h2>
<div class="stats">${statCard('Registered employees', org.users, 'people', at('users'))}${statCard('Active employees', org.active, 'person-check', at('users?status=active'))}${statCard('Branches', org.branches, 'building', can('branches.manage') ? 'branches' : null)}${statCard('Departments', org.departments, 'diagram-3', can('departments.manage') ? 'departments' : null)}</div>` : ''}
    ${assets != null ? html`<h2 class="stats-title">Assets</h2>
<div class="stats">${statCard('Total assets', assets.total, 'pc-display', at('assets'))}${statCard('Available', assets.available, 'check2-circle', at('assets?status=available'), 'good')}${statCard('Allocated', assets.allocated, 'person-badge', at('assets?status=allocated'))}${statCard('Under maintenance', assets.under_maintenance, 'tools', at('assets?status=under_maintenance'), 'warn')}
    ${statCard('Damaged', assets.damaged, 'exclamation-triangle', at('assets?status=damaged'), assets.damaged ? 'bad' : '')}
    </div>` : ''}
    ${stock != null || pendingRequests != null ? html`<h2 class="stats-title">Stock and requests</h2>
<div class="stats">
    ${stock != null ? html`${statCard('Stock items', stock.items, 'box-seam', at('stock'))}${statCard('Low stock', stock.low, 'graph-down-arrow', at('stock/low'), stock.low ? 'bad' : 'good')}${statCard('Units issued this month', stock.issued, 'box-arrow-up', at('stock/transactions?type=issue'))}${stock.waiting || can('stock.approve') ? statCard('Stock awaiting approval', stock.waiting, 'hourglass-split', at('stock/transactions?status=pending'), 'warn') : ''}` : ''}
        ${pendingRequests != null ? html`${statCard('Pending equipment requests', pendingRequests, 'hand-index-thumb', at('requests?status=open'), 'warn')}
    ${statCard('Returns to inspect', pendingReturns, 'arrow-return-left', at('returns?status=open'), 'warn')}` : ''}
    </div>` : ''}
    ${tickets != null ? html`<h2 class="stats-title">Support</h2>
<div class="stats">${statCard('Open tickets', sum(only(tickets, cfg.ticketOpen)), 'ticket-detailed', at('tickets?status=open'))}${statCard('Critical and open', tickets.critical, 'exclamation-octagon', at('tickets?priority=critical&status=open'), tickets.critical ? 'bad' : 'good')}
    ${statCard('Unassigned', tickets.unassigned, 'person-x', at('tickets?view=unassigned'), tickets.unassigned ? 'warn' : 'good')}
    ${statCard('Overdue', tickets.overdue, 'alarm', at('tickets?view=overdue'), tickets.overdue ? 'bad' : 'good')}${statCard('Resolved', tickets.resolved, 'check2-circle', at('tickets?status=resolved'), 'good')}${statCard('Closed', tickets.closed, 'lock', at('tickets?status=closed'))}${statCard('Average hours to resolve', hours === null ? '–' : String(hours), 'stopwatch', can('reports.tickets') ? 'reports/resolution-time' : null)}
    </div>` : ''}
    ${maintenance != null ? html`<h2 class="stats-title">Maintenance</h2>
<div class="stats">${statCard('New requests', maintenance.new_requests, 'inbox', 'maintenance/requests?status=submitted', maintenance.new_requests ? 'warn' : '')}
    ${statCard('Upcoming', maintenance.upcoming, 'calendar-event', at('maintenance?view=upcoming'))}${statCard('Overdue', maintenance.overdue, 'alarm', at('maintenance?view=overdue'), maintenance.overdue ? 'bad' : 'good')}
    ${statCard('In progress', maintenance.in_progress, 'play-circle', at('maintenance?status=in_progress'))}${statCard('Completed', maintenance.completed, 'check2-circle', at('maintenance?status=completed'), 'good')}${cost !== null ? statCard('Cost in the chosen period', money(cost), 'cash-stack', at(`maintenance/expenses?from=${f.from}&to=${f.to}`), 'wide') : ''}
    </div>` : ''}

${mine != null ? html`<h2 class="stats-title">My overview</h2>
<div class="stats">${statCard('Allocated to me', mine.allocated, 'pc-display', 'allocations?status=active')}${statCard('Open requests', mine.requests, 'hand-index-thumb', 'requests')}${statCard('Open tickets', mine.tickets, 'ticket-detailed', 'tickets?view=mine&status=open')}${statCard('Resolved, to confirm', mine.resolved, 'chat-square-heart', 'tickets?view=mine&status=resolved', 'good')}
    ${statCard('Unread notifications', sum(unread), 'bell', 'notifications?view=unread')}</div>
<div class="grid-2">
    ${feed('My equipment', 'allocations', myAssets, (a) => [`allocations/${a.id}`, a.asset_name, a.asset_code, `Since ${fmtDate(a.issued_at)}`], 'No equipment allocated to you', 'pc-display')}
        ${feed('My tickets', 'tickets?view=mine', myTickets, (t) => [`tickets/${t.id}`, t.subject, `${t.ticket_no}, ${t.technician_name ? `with ${t.technician_name}` : 'not assigned yet'}`, html`${statusBadge(t.status)}<span class="sub">${fmtDate(t.updated_at)}</span>`], 'No tickets', 'ticket-detailed')}
        ${dashboardRequests({ rows: myRequests, heading: 'My equipment requests' })}
    ${feed('My maintenance requests', 'maintenance/requests', myMaintenance, (r) => [`maintenance/requests/${r.id}`, r.asset_name, r.request_no, statusBadge(r.status)], 'No maintenance requests', 'tools')}
        <section class="panel"><header class="panel-head"><h2>Recent notifications</h2><a href="/notifications">Show all</a></header>${notificationItems({ rows: notes })}</section>
    <section class="panel"><header class="panel-head"><h2>My recent activity</h2></header>${!size(myActivity) ? emptyState('Nothing yet', '', 'clock-history') : html`<div class="panel-body"><ul class="timeline">${each(myActivity, (a) => html`<li><p><b>${label(a.action)}</b> ${a.description ?? ''}</p><small>${fmtDateTime(a.created_at)}</small></li>`)}
    </ul></div>`}
    </section>
</div>` : ''}

${size(charts) ? html`<h2 class="stats-title">Trends and distribution</h2><div class="grid-2">${charts.map(chart)}</div>` : ''}

${oversight ? html`<h2 class="stats-title">Needs attention</h2>
<div class="grid-2">
    ${criticalTickets != null ? feed('Critical tickets', at('tickets?priority=critical&status=open'), criticalTickets, (t) => [`tickets/${t.id}`, t.subject, `${t.ticket_no}, ${t.branch_name}`, statusBadge(t.status)], 'No open critical tickets', 'check2-circle') : ''}
        ${low != null ? feed('Low stock', at('stock/low'), low, (l) => [`stock/items/${l.stock_item_id}`, l.name, l.branch_name, html`<b>${num(l.quantity)}</b> of min. ${num(l.min_quantity)}`], 'All stock is above its minimum', 'check2-circle') : ''}
        ${openRequests != null ? dashboardRequests({ rows: openRequests, heading: 'Requests waiting for a decision' }) : ''}
        ${attention != null ? feed(warranties != null ? 'Damaged or lost assets' : 'Damaged assets and warranties', at('assets?status=damaged'), attention, (a) => [`assets/${a.id}`, a.name, a.asset_code, html`${statusBadge(a.status)}${warranties == null && a.warranty_expiry ? html`<span class="sub">Warranty ${fmtDate(a.warranty_expiry)}</span>` : ''}`], 'Nothing needs attention', 'check2-circle') : ''}
        ${upcoming != null ? html`<section class="panel"><header class="panel-head"><h2>Maintenance calendar</h2><a href="/maintenance/calendar">Open calendar</a></header>
        ${!size(upcoming) ? emptyState('No open maintenance', '', 'calendar3') : html`<ul class="agenda">${each(upcoming, (m) => { const late = m.is_late; return html`<li><time${late ? html` class="late"` : ''}>${m.scheduled_date ? html`<b>${date('j', m.scheduled_date)}</b>${date('M', m.scheduled_date)}` : html`<b>–</b>Open`}
    </time><div><a class="strong" href="/maintenance/${m.id}">${m.asset_name}</a><span class="sub">${m.maintenance_no}, ${label(m.maintenance_type)}</span></div>${statusBadge(late ? 'overdue' : m.status)}</li>`; })}
    </ul>`}
    </section>` : ''}
        ${warranties != null ? feed('Warranties ending within 90 days', 'assets?warranty=90', warranties, (a) => [`assets/${a.id}`, a.name, `${a.asset_code}, ${a.branch_name}`, fmtDate(a.warranty_expiry)], 'No warranty ends soon', 'shield-check') : ''}
        <section class="panel"><header class="panel-head"><h2>Unread notifications</h2><a href="/notifications">Show all</a></header>
        ${!sum(unread) ? emptyState('You are up to date', '', 'bell') : html`<div class="table-responsive"><table class="table"><tbody>${entries(unread).filter(([, n]) => Number(n)).map(([c, n]) => html`<tr><td><a class="strong" href="/notifications?view=unread&category=${c}">${icon(cfg.notificationCategories[c][1])} ${cfg.notificationCategories[c][0]}</a></td><td class="num"><b>${num(n)}</b></td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>
</div>
<h2 class="stats-title">Recent</h2>
<div class="grid-2">
    ${recentTickets != null ? dashboardTickets({ rows: recentTickets, heading: 'Tickets', more: at('tickets') }) : ''}
        ${transactions != null ? feed('Stock transactions', at('stock/transactions'), transactions, (t) => [`stock/transactions/${t.id}`, t.item_name, `${t.transaction_no}, ${t.branch_name}`, html`${statusBadge(t.status === 'approved' ? t.type : t.status)} ${cfg.inboundStock.includes(t.type) ? '+' : '−'}${num(t.quantity)}`], 'No transactions yet', 'arrow-left-right') : ''}
        ${allocations != null ? feed('Allocations', at('allocations'), allocations, (a) => [`allocations/${a.id}`, a.asset_name, `${a.user_name}, ${fmtDate(a.issued_at)}`, statusBadge(a.status)], 'No allocations yet', 'person-check') : ''}
        ${returns != null ? feed('Returns', 'returns', returns, (r) => [`returns/${r.id}`, r.asset_name, `${r.return_no}, ${r.user_name}`, statusBadge(r.status)], 'No returns yet', 'arrow-return-left') : ''}
        ${assetHistory != null ? feed('Asset transactions', 'asset-history', assetHistory, (h) => [`assets/${h.asset_id}`, h.asset_name, cut(h.description, 90), html`<span class="nowrap">${fmtDate(h.created_at)}</span>`], 'No asset transactions yet', 'clock-history') : ''}
        ${ticketHistory != null ? feed('Ticket history', 'ticket-history', ticketHistory, (h) => [`tickets/${h.ticket_id}`, `${h.ticket_no} ${h.subject}`, cfg.ticketEvents[h.event] ?? label(h.event), html`<span class="nowrap">${fmtDate(h.created_at)}</span>`], 'No ticket history yet', 'clock-history') : ''}
        ${maintenanceHistory != null ? feed('Maintenance history', 'maintenance/history', maintenanceHistory, (h) => [`maintenance/${h.maintenance_id}`, h.maintenance_no, `${label(h.event === 'status' ? h.to_status : h.event)}, ${h.full_name ?? 'System'}`, html`<span class="nowrap">${fmtDate(h.created_at)}</span>`], 'No maintenance history yet', 'clock-history') : ''}
        ${activity != null ? html`<section class="panel"><header class="panel-head"><h2>Activity</h2><a href="/audit-logs">Show all</a></header>
    <div class="panel-body"><ul class="timeline">
        ${each(activity, (a) => html`<li><p><b>${label(a.action)}</b> ${a.description ?? ''}</p><small>${a.full_name ?? 'System'}, ${fmtDateTime(a.created_at)}</small></li>`)}
    </ul></div></section>` : ''}
    </div>` : ''}`,
  };
}
