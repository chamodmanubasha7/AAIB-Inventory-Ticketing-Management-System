import { each, html, icon, postButton } from '/assets/js/ui.js';

export default function rolesIndexPage({ roles }) {
  return {
    title: 'Roles and permissions',
    actions: html`<a class="btn btn-primary" href="/roles/create">${icon('plus-lg')} Add role</a>`,
    content: html`<section class="panel"><div class="table-responsive"><table class="table table-hover"><thead><tr><th scope="col">Role</th><th scope="col" class="num">Users</th><th scope="col" class="num">Permissions</th><th scope="col">Type</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr>
    </thead>
    <tbody>
${each(roles, (r) => html`<tr><td><b>${r.name}</b><span class="sub">${r.description ?? ''}</span></td><td class="num">${r.user_count}</td><td class="num">${r.permission_count}</td><td>${r.is_system ? 'Built in' : 'Custom'}${r.is_privileged ? ', administrator' : ''}</td>
    <td class="actions"><a class="btn btn-outline-secondary btn-sm" href="/roles/edit/${r.id}">${r.slug === 'super_admin' ? 'View' : 'Edit'}</a> ${!r.is_system && !r.user_count ? postButton(`DELETE /roles/${r.id}`, 'Delete', 'btn-outline-danger btn-sm', `Delete the role “${r.name}”?`) : ''}
    </td></tr>`)}
    </tbody>
    </table>
    </div></section>`,
  };
}
