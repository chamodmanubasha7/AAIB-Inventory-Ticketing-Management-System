import { activeButton, auth, avatar, can, each, emptyState, facts, field, fmtDate, fmtDateTime, html, icon, label, linkTo, size, statusBadge } from '/assets/js/ui.js';

export default function usersShowPage({ activity, allocations, mayChange, user }) {
  return {
    title: user.full_name,
    back: ['/users', 'Employees'],
    actions: mayChange ? html`<a class="btn btn-primary" href="/users/edit/${user.id}">${icon('pencil')} Edit</a>
    ${Number(user.id) === auth.user.id ? '' : activeButton(`/users/${user.id}/status`, user.status === 'active', 'Activate', 'Deactivate', user.status === 'active' ? 'btn-outline-danger' : 'btn-outline-secondary', `Deactivate ${user.full_name}? The person is signed out at once.`)}` : '',
    content: html`<div class="split"><div>
    <section class="panel"><div class="panel-body d-flex gap-4 flex-wrap align-items-start">${avatar(user, 'lg')}<div class="flex-grow-1">${facts({ 'Employee ID': user.employee_no, 'E-mail': user.email, Phone: user.phone, 'Job position': user.job_position, Branch: user.branch_name, Department: user.department_name, Role: user.role_name, State: statusBadge(user.status), Created: fmtDateTime(user.created_at), 'Last sign-in': user.last_login_at ? fmtDateTime(user.last_login_at) : 'Never' })}
    </div></div></section>
    <section class="panel"><header class="panel-head"><h2>Equipment held</h2></header>${!size(allocations) ? emptyState('No equipment allocated', '', 'pc-display') : html`<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Asset</th><th scope="col">Allocation</th><th scope="col">Issued</th><th scope="col">Expected return</th></tr>
    </thead>
    <tbody>
        ${each(allocations, (a) => html`<tr><td><b>${a.asset_name}</b><span class="sub">${a.asset_code}</span></td><td>${can('allocations.view') ? linkTo(`allocations/${a.id}`, a.allocation_no) : a.allocation_no}</td><td>${fmtDate(a.issued_at)}</td><td>${fmtDate(a.expected_return)}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>
</div><div>
    ${mayChange && Number(user.id) !== auth.user.id ? html`<form data-api="POST /users/${user.id}/password" class="panel" data-confirm="Set a new temporary password? Current sessions of this person end."><header class="panel-head"><h2>Reset password</h2></header>
    <div class="panel-body row g-3">${field('password', 'new_password', 'Temporary password', null, { col: 'col-12', required: true, autocomplete: 'new-password', hint: 'At least 10 characters, upper and lower case and a number.' })}
    <div class="col-12"><button class="btn btn-outline-secondary">Set password</button></div></div></form>` : ''}
        ${activity !== null ? html`<section class="panel"><header class="panel-head"><h2>Activity</h2><a href="/audit-logs?user_id=${user.id}">Show all</a></header>
    <div class="panel-body">${!size(activity) ? html`No activity yet.` : html`<ul class="timeline">${each(activity, (a) => html`<li><p>${label(a.action)}</p><small>${fmtDateTime(a.created_at)}</small></li>`)}
    </ul>`}
    </div></section>` : ''}
    </div></div>`,
  };
}
