import { can, cfg, chart, dashboardTabs, emptyState, entries, filterBar, html, icon, label, size, statCard } from '/assets/js/ui.js';
import { ticketRows } from '/pages/tickets/rows.js';

export default function ticketsDashboardPage(data) {
  const { charts, f, monthly, n, oversee, workload } = data;
  return {
    title: 'Ticket dashboard',
    intro: html`<p>${!!size(charts) ? `Figures cover ${f.scope_name}${oversee ? '' : ', tickets linked to equipment and your own'}.` : `Figures cover the tickets you reported${can('tickets.work') ? ' or are assigned to' : ''}.`}
    </p>`,
    actions: html`<a class="btn btn-outline-secondary" href="/tickets">${icon('list-ul')} All tickets</a>${can('tickets.create') ? html`<a class="btn btn-primary" href="/tickets/create">${icon('plus-lg')} New ticket</a>` : ''}`,
    content: html`${dashboardTabs()}${!!size(charts) ? html`<div class="panel">${filterBar(f, { branch_id: ['All branches', f.branches] }, true, '', false)}</div>` : ''}
    <h2 class="stats-title">Attention</h2><div class="stats">
    ${statCard('Total tickets', n.total, 'ticket-detailed', 'tickets')}${statCard(`New in the last ${cfg.newTicketDays} days`, n.new, 'stars', 'tickets?view=new')}
    ${statCard('Critical and open', n.critical, 'exclamation-octagon', 'tickets?priority=critical&status=open', n.critical ? 'bad' : 'good')}
    ${statCard('Overdue', n.overdue, 'alarm', 'tickets?view=overdue', n.overdue ? 'bad' : 'good')}</div>
<h2 class="stats-title">Status</h2><div class="stats">
    ${entries(({ submitted: ['inbox', ''], under_review: ['search', ''], assigned: ['person-check', ''], in_progress: ['play-circle', ''], pending: ['pause-circle', 'warn'], resolved: ['check2-circle', 'good'], closed: ['lock', 'good'], reopened: ['arrow-counterclockwise', 'warn'] })).map(([s, [ico, tone]]) => statCard(label(s), n[s], ico, `tickets?status=${s}`, tone))}
    </div>
${!!size(charts) ? html`<div class="grid-2">${charts.map(chart)}${chart(workload)}</div>
<h2 class="stats-title">By month</h2>
<div class="grid-2">${monthly.map(chart)}</div>` : ''}
    <div class="grid-2">
${entries(({ assigned: ['My assigned tickets', 'tickets?view=assigned&status=open', 'Nothing is assigned to you'], critical: ['Critical tickets', 'tickets?priority=critical&status=open', 'No open critical tickets'], unassigned: ['Unassigned tickets', 'tickets?view=unassigned', 'Every open ticket has a technician'], overdue: ['Overdue tickets', 'tickets?view=overdue', 'No overdue tickets'], recent: ['Recently created', 'tickets', 'No tickets yet'], updated: ['Recently updated', 'tickets?sort=updated&dir=desc', 'No tickets yet'] })).map(([key, [heading, more, none]]) => data[key] ? html`<section class="panel"><header class="panel-head"><h2>${heading}</h2>${size(data[key]) ? html`<a href="/${more}">Show all</a>` : ''}</header>${size(data[key]) ? ticketRows({ rows: data[key] }) : emptyState(none, '', 'ticket-detailed')}</section>` : '')}
    </div>`,
  };
}
