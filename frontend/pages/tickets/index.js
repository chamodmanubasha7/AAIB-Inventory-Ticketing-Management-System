import { can, cfg, dash, each, emptyState, filterBar, fmtDate, html, icon, labels, pagerBar, size, sortTh, statusBadge, ticketDue, viewTabs } from '/assets/js/ui.js';

export default function ticketsIndexPage({ branches, categories, departments, f, oversee, pager, rows, technicians, total }) {
  const wide = oversee || can('tickets.inventory');
  const work = can('tickets.work');
  const tabs = { '': wide || work ? 'All tickets' : 'My tickets', ...(wide || work ? { mine: 'My tickets' } : {}), ...(work ? { assigned: 'Assigned to me' } : {}), ...(oversee ? { unassigned: 'Unassigned' } : {}), new: 'New', overdue: 'Overdue' };
  const view = tabs[f.view] != null ? f.view : '';
  return {
    title: { new: 'New tickets', overdue: 'Overdue tickets', unassigned: 'Unassigned tickets', assigned: 'Tickets assigned to me' }[view] ?? tabs[view],
    actions: can('tickets.create') ? html`<a class="btn btn-primary" href="/tickets/create">${icon('plus-lg')} New ticket</a>` : '',
    content: html`${viewTabs(view, tabs)}<section class="panel">${filterBar(f, { status: ['All statuses', { open: 'All open', ...labels(cfg.ticketStatuses) }], priority: ['All priorities', labels(cfg.ticketPriorities)], category_id: ['All categories', categories], ...(size(technicians) ? { technician_id: ['All technicians', technicians] } : {}), ...(size(branches) ? { branch_id: ['All branches', branches] } : {}) }, false, 'Ticket, subject, person, employee or asset ID', true, { ...(wide ? { department_id: ['All departments', departments] } : {}), from: ['Created from', null], to: ['to', null], due_from: ['Due from', null], due_to: ['to', null] })}
    ${!size(rows) ? emptyState('No tickets found', 'Change the filters or create a ticket.', 'ticket-detailed') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Ticket', 'no')}<th scope="col">Category</th>${sortTh('Priority', 'priority')}${sortTh('Status', 'status')}<th scope="col">Requester</th><th scope="col">Equipment</th><th scope="col">Technician</th>${sortTh('Created', 'created')}${sortTh('Due or age', 'due')}</tr>
    </thead>
    <tbody>
${each(rows, (t) => html`<tr><td><a class="strong" href="/tickets/${t.id}">${t.subject}</a><span class="sub">${t.ticket_no}</span></td><td>${t.category_name}</td><td>${statusBadge(t.priority)}</td><td>${statusBadge(t.status)}</td><td>${t.requester_name}<span class="sub">${t.branch_name}</span></td><td>${dash(t.asset_code)}</td><td>${dash(t.technician_name)}</td><td class="nowrap">${fmtDate(t.created_at)}</td><td class="nowrap">${ticketDue(t)}</td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
