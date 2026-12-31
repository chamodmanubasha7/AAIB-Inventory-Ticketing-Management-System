import { each, html, statusBadge, ticketDue } from '/assets/js/ui.js';

export function ticketRows({ rows }) {
  return html`<div class="table-responsive"><table class="table ticket-rows"><tbody>
${each(rows, (t) => html`<tr><td><a class="strong" href="/tickets/${t.id}">${t.subject}</a><span class="sub">${t.ticket_no}, ${t.branch_name}</span></td><td>${statusBadge(t.priority)}</td><td>${statusBadge(t.status)}</td><td class="num nowrap">${ticketDue(t)}</td></tr>`)}
    </tbody>
    </table>
    </div>`;
}
