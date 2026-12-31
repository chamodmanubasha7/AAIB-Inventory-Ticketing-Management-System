import { avatar, facts, field, html, icon } from '/assets/js/ui.js';

export default function profileIndexPage({ user }) {
  return {
    title: 'My profile',
    actions: html`<a class="btn btn-outline-secondary" href="/profile/password">${icon('key')} Change password</a>`,
    content: html`<section class="panel"><div class="panel-body d-flex gap-4 flex-wrap">${avatar(user, 'lg')}<div class="flex-grow-1">${facts({ Name: user.full_name, 'Employee ID': user.employee_no, 'E-mail': user.email, Role: user.role_name, Branch: user.branch_name, Department: user.department_name, 'Job position': user.job_position })}
    <p class="form-text mt-3 mb-0">An administrator can change these details.</p></div></div></section>
<form data-api="PUT /profile" enctype="multipart/form-data" class="panel"><header class="panel-head"><h2>Contact and picture</h2></header>
    <div class="panel-body row g-3">${field('text', 'phone', 'Phone', user.phone)}${field('file', 'profile_image', 'Profile picture', null, { accept: '.jpg,.jpeg,.png,.webp', hint: 'JPG, PNG or WebP, up to 5 MB.' })}
    </div><div class="panel-foot"><button class="btn btn-primary">Save</button></div></form>`,
  };
}
