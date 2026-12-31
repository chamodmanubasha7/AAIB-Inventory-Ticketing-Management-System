import { each, field, html } from '/assets/js/ui.js';

export default function masterFormPage({ fields, route, row, singular, title }) {
  return {
    title: `${row ? 'Edit' : 'Add'} ${singular.toLowerCase()}`,
    back: [`/${route}`, title],
    content: html`<form data-api="${row ? `PUT /${route}/${row.id}` : `POST /${route}`}" class="panel">
    <div class="panel-body row g-3">${each(fields, (x) => field(x.type, x.name, x.label, row?.[x.name], x.options))}
    </div>
    <div class="panel-foot"><button class="btn btn-primary">Save</button><a class="btn btn-outline-secondary" href="/${route}">Cancel</a></div>
</form>`,
  };
}
