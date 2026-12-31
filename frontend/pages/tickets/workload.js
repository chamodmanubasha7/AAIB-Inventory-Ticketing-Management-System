import { auth, chart, each, emptyState, html, size } from '/assets/js/ui.js';
import { ticketRows } from '/pages/tickets/rows.js';

export default function ticketsWorkloadPage(data) {
  const { rows, unassigned } = data;
  return {
    title: 'Technician workload',
    back: ['/tickets', 'Tickets'],
    intro: html`<p>Active technicians and their work${auth.branchScope === null ? '' : ` for ${auth.user.branch_name}`}, the busiest first.</p>`,
    content: html`<section class="panel">${!size(rows) ? emptyState('No active technicians', 'Give an employee a role with the permission “Work on assigned tickets”.', 'person-gear') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr><th scope="col">Technician</th><th scope="col" class="num">Open tickets</th><th scope="col" class="num">Not started</th><th scope="col" class="num">In progress</th><th scope="col" class="num">On hold</th><th scope="col" class="num">Critical</th><th scope="col" class="num">Overdue</th><th scope="col" class="num">Resolved in 30 days</th><th scope="col" class="num">Open maintenance</th></tr>
    </thead>
    <tbody>
${each(rows, (w) => html`<tr><td><a class="strong" href="/tickets?technician_id=${w.id}&status=open">${w.full_name}</a><span class="sub">${w.employee_no}, ${w.job_position || w.branch_name}</span></td><td class="num"><b>${w.open}</b></td><td class="num">${w.waiting}</td><td class="num">${w.in_progress}</td><td class="num">${w.pending}</td><td class="num">${w.critical}</td><td class="num">${w.overdue}</td><td class="num">${w.resolved}</td><td class="num">${w.jobs}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>
<div class="grid-2">${chart(data.chart)}<section class="panel"><header class="panel-head"><h2>Unassigned tickets</h2><a href="/tickets?view=unassigned">Show all</a></header>${size(unassigned) ? ticketRows({ rows: unassigned }) : emptyState('Every open ticket has a technician', '', 'check2-circle')}
    </section>
    </div>`,
  };
}
