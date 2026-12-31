import { each, entries, field, html } from '/assets/js/ui.js';

export default function rolesFormPage({ granted, modules, role }) {
  const locked = role && role.slug === 'super_admin';
  return {
    title: role ? role.name : 'Add role',
    back: ['/roles', 'Roles and permissions'],
    intro: locked ? html`<p>This role always has every permission and cannot be changed.</p>` : '',
    content: html`<form data-api="${role ? `PUT /roles/${role.id}` : 'POST /roles'}" class="panel">
    <div class="panel-body"><div class="row g-3 mb-4">
        ${field('text', 'name', 'Name', role?.name ?? null, { required: true, disabled: locked })}${field('text', 'description', 'Description', role?.description ?? null, { disabled: locked })}
    ${field('checkbox', 'is_privileged', 'Administrator role', role?.is_privileged ?? false, { disabled: locked, hint: 'Only people who may manage administrators can assign it or edit its users.' })}
    </div>
        <div class="perm-grid">${entries(modules).map(([module, perms]) => html`<fieldset${locked ? ' disabled' : ''}><legend>${module}</legend>
            ${each(perms, (p) => html`<div class="form-check"><input class="form-check-input" type="checkbox" name="permissions[]" value="${p.id}" id="p${p.id}"${(granted ?? []).map(Number).includes(p.id) ? ' checked' : ''}><label class="form-check-label" for="p${p.id}">${p.name}</label></div>`)}
                ${!locked ? html`<button type="button" class="btn btn-link btn-sm p-0 mt-2" data-check-all>Select or clear all</button>` : ''}
    </fieldset>`)}
    </div></div>
    ${!locked ? html`<div class="panel-foot"><button class="btn btn-primary">Save role</button><a class="btn btn-outline-secondary" href="/roles">Cancel</a></div>` : ''}
    </form>`,
  };
}
