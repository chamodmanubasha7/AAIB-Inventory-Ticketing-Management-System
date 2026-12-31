import { each, emptyState, filterBar, fmtDate, html, setting, size, statusBadge } from '/assets/js/ui.js';
import { maintenanceRows } from '/pages/maintenance/rows.js';

export default function maintenanceAssignmentsPage({ branches, f, rows, unassigned }) {
  return {
    title: 'Technician assignment',
    intro: html`<p>Technicians and their open maintenance, the least busy first. From ${setting('maintenance_job_limit')} open jobs on, a technician counts as fully booked.</p>`,
    content: html`<section class="panel">${filterBar(f, { availability: ['Any availability', { available: 'Available', working: 'Working', fully_booked: 'Fully booked' }], branch_id: ['All branches', branches] }, false, 'Name or employee ID')}
    ${!size(rows) ? emptyState('No technicians found', 'Give an employee a role with the permission “Carry out assigned maintenance”.', 'person-gear') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr><th scope="col">Technician</th><th scope="col">Branch and department</th><th scope="col">Contact</th><th scope="col">Availability</th><th scope="col" class="num">Open</th><th scope="col" class="num">Not started</th><th scope="col" class="num">In progress</th><th scope="col" class="num">On hold</th><th scope="col" class="num">Overdue</th><th scope="col" class="num">Done in 30 days</th><th scope="col">Next date</th></tr>
    </thead>
    <tbody>
${each(rows, (w) => html`<tr><td><a class="strong" href="/maintenance?technician_id=${w.id}&status=open">${w.full_name}</a><span class="sub">${w.employee_no}${w.job_position ? `, ${w.job_position}` : ''}</span></td><td>${w.branch_name}<span class="sub">${w.department_name ?? ''}</span></td><td>${w.phone || w.email}</td><td>${statusBadge(w.availability)}</td><td class="num"><b>${w.open}</b></td><td class="num">${w.waiting}</td><td class="num">${w.in_progress}</td><td class="num">${w.paused}</td><td class="num">${w.overdue}</td><td class="num">${w.completed}</td><td class="nowrap">${fmtDate(w.next_date)}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>
<section class="panel"><header class="panel-head"><h2>Jobs without a technician</h2></header>${size(unassigned) ? maintenanceRows({ rows: unassigned }) : emptyState('Every open job has a technician', '', 'check2-circle')}
    </section>`,
  };
}
