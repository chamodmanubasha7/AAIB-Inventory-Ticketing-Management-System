import { field, html } from '/assets/js/ui.js';

export default function usersFormPage({ branches, departments, roles, user }) {
  return {
    title: user ? 'Edit employee' : 'Add employee',
    back: ['/users', 'Employees'],
    content: html`<form data-api="${user ? `PUT /users/${user.id}` : 'POST /users'}" class="panel">
    <div class="panel-body row g-3">
        <h2 class="form-section">Person</h2>
        ${field('text', 'full_name', 'Full name', user?.full_name ?? null, { required: true })}
    ${field('text', 'employee_no', 'Employee ID', user?.employee_no ?? null, { required: true })}
    ${field('email', 'email', 'E-mail (used to sign in)', user?.email ?? null, { required: true })}
    ${field('text', 'phone', 'Phone', user?.phone ?? null)}
    <h2 class="form-section">Position and access</h2>
        ${field('select', 'branch_id', 'Branch', user?.branch_id ?? null, { required: true, options: branches })}
    ${field('select', 'department_id', 'Department', user?.department_id ?? null, { options: departments, empty: 'None' })}
            ${field('text', 'job_position', 'Job position', user?.job_position ?? null)}
    ${field('select', 'role_id', 'Role', user?.role_id ?? null, { required: true, options: roles, hint: 'The role decides what this person can see and do.' })}
            ${!user ? field('password', 'password', 'Temporary password', null, { required: true, autocomplete: 'new-password', hint: 'At least 10 characters with upper-case and lower-case letters and a number. It must be changed at the first sign-in.' }) : ''}
        </div>
    <div class="panel-foot"><button class="btn btn-primary">Save</button><a class="btn btn-outline-secondary" href="/${user ? `users/${user.id}` : 'users'}">Cancel</a></div>
</form>`,
  };
}
