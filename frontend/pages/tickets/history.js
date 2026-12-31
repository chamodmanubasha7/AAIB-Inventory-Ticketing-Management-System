import { can, cfg, dash, each, emptyState, filterBar, fmtDateTime, html, label, labels, pagerBar, size, statusBadge } from '/assets/js/ui.js';

export default function ticketsHistoryPage({ branches, f, pager, rows, total }) {
  return {
    title: 'Ticket history',
    back: ['/tickets', 'Tickets'],
    intro: html`<p>Every change of the tickets you may see, newest first. Entries cannot be changed or deleted.</p>`,
    content: html`<section class="panel">${filterBar(f, { event: ['All changes', cfg.ticketEvents], status: ['Any new status', labels(cfg.ticketStatuses)], ...(size(branches) && can('tickets.view', 'tickets.assign') ? { branch_id: ['All branches', branches] } : {}) }, true, 'Ticket, note, person')}
    ${!size(rows) ? emptyState('No history found', 'Change the filters.', 'clock-history') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr><th scope="col">Date and time</th><th scope="col">Ticket</th><th scope="col">Change</th><th scope="col">Previous</th><th scope="col">New</th><th scope="col" style="min-width:240px">Note</th><th scope="col">By</th></tr>
    </thead>
    <tbody>
${each(rows, (h) => { const moved = h.event === 'status'; return html`<tr><td class="nowrap">${fmtDateTime(h.created_at)}</td><td><a class="strong" href="/tickets/${h.ticket_id}">${h.subject}</a><span class="sub">${h.ticket_no}</span></td><td>${cfg.ticketEvents[h.event] ?? label(h.event)}</td><td>${moved ? statusBadge(h.from_status) : '–'}</td><td>${moved ? statusBadge(h.to_status) : '–'}</td><td>${dash(h.note)}</td><td>${h.full_name ?? 'System'}</td></tr>`; })}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
