import { avatar, can, dash, each, emptyState, filterBar, fmtDateTime, html, icon, labels, pagerBar, size, sortTh, statusBadge } from '/assets/js/ui.js';

export default function usersIndexPage({ branches, departments, f, pager, roles, rows, total }) {
  return {
    title: 'Employees',
    actions: can('users.manage') ? html`<a class="btn btn-primary" href="/users/create">${icon('person-plus')} Add employee</a>` : '',
    content: html`<section class="panel">
    ${filterBar(f, { branch_id: ['All branches', branches], department_id: ['All departments', departments], role_id: ['All roles', roles], status: ['All states', labels(['active', 'inactive'])] }, false, 'Name, ID, e-mail or phone')}
        ${!size(rows) ? emptyState('No employees found', 'Change the filters.', 'people') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Employee', 'name')}${sortTh('ID', 'no')}${sortTh('Role', 'role')}${sortTh('Branch', 'branch')}<th scope="col">Department</th><th scope="col">State</th>${sortTh('Last sign-in', 'login')}</tr>
    </thead>
    <tbody>
    ${each(rows, (u) => html`<tr><td><div class="d-flex align-items-center gap-2">${avatar(u)}<div><a class="strong" href="/users/${u.id}">${u.full_name}</a><span class="sub">${u.email}</span></div></div></td>
        <td>${u.employee_no}</td><td>${u.role_name}</td><td>${u.branch_name}</td><td>${dash(u.department_name)}</td><td>${statusBadge(u.status)}</td><td class="nowrap">${u.last_login_at ? fmtDateTime(u.last_login_at) : 'Never'}</td></tr>`)}
        </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
