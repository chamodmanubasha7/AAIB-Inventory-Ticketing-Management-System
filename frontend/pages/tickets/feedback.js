import { dash, each, emptyState, filterBar, fmtDateTime, html, pagerBar, range, setting, size, sortTh } from '/assets/js/ui.js';

export default function ticketsFeedbackPage({ branches, f, pager, rows, technicians, total }) {
  const scale = Math.max(5, Number(setting('ticket_feedback_scale')));
  const old = f.state === 'withdrawn';
  return {
    title: 'Ticket feedback',
    back: ['/tickets', 'Tickets'],
    intro: html`<p>What requesters said after their ticket was resolved. Each ticket has one valid feedback.</p>`,
    content: html`<section class="panel">${filterBar(f, { technician_id: ['All technicians', technicians], rating: ['Any rating', range(1, scale).map((n) => [n, n])], ...(size(branches) ? { branch_id: ['All branches', branches] } : {}), state: ['Valid feedback', { withdrawn: 'Withdrawn feedback' }] }, true, 'Ticket, person, comment')}
    ${!size(rows) ? emptyState('No feedback found', 'Requesters can rate a ticket when it is resolved.', 'chat-square-heart') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr><th scope="col">Ticket</th>${sortTh('Rating', 'rating')}<th scope="col" style="min-width:220px">Comment</th><th scope="col">Requester</th><th scope="col">Technician</th>${sortTh('Submitted', 'date')}<th scope="col">${old ? 'Withdrawn' : html`<span class="visually-hidden">Actions</span>`}</th></tr>
    </thead>
    <tbody>
${each(rows, (x) => html`<tr><td><a class="strong" href="/tickets/${x.ticket_id}">${x.subject}</a><span class="sub">${x.ticket_no}</span></td><td class="nowrap"><b>${x.rating}</b> of ${x.scale}</td><td>${dash(x.comment)}</td><td>${x.requester_name}</td><td>${dash(x.technician_name)}</td><td class="nowrap">${fmtDateTime(x.created_at)}</td>
    <td>${x.withdrawn_at ? html`${x.withdraw_reason}<span class="sub">${x.withdrawer_name ?? 'System'}, ${fmtDateTime(x.withdrawn_at)}</span>` : x.withdrawable ? html`<details class="reply-box"><summary>Withdraw</summary><form data-api="POST /ticket-feedback/${x.id}/withdraw"><input class="form-control" name="reason" required maxlength="255" placeholder="Reason" aria-label="Reason"><button class="btn btn-outline-danger btn-sm mt-2">Withdraw feedback</button></form>
    </details>` : ''}
    </td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
