import { field, html } from '/assets/js/ui.js';

export default function maintenanceChecklistFormPage({ categories, items, t }) {
  return {
    title: t ? 'Edit checklist' : 'Add checklist',
    back: ['/maintenance/checklists', 'Checklist templates'],
    content: html`<form data-api="${t ? `PUT /maintenance/checklists/${t.id}` : 'POST /maintenance/checklists'}" class="panel"><div class="panel-body row g-3">
    ${field('text', 'name', 'Name', t?.name ?? null, { required: true, maxlength: 150 })}${field('select', 'category_id', 'Asset category', t?.category_id ?? null, { options: categories, empty: 'All categories' })}
    ${field('textarea', 'instructions', 'Instructions', t?.instructions ?? null, { col: 'col-12', rows: 2, maxlength: 1000 })}
        ${field('textarea', 'questions', 'Questions', items.map((i) => `${i.question}${i.instructions ? ` | ${i.instructions}` : ''}`).join('\n'), { required: true, col: 'col-12', rows: 12, hint: 'One per line, up to 50. Add a hint after a vertical bar: “Battery condition | Measure the voltage”. Inspections that already exist keep their questions.' })}
    </div>
    <div class="panel-foot"><button class="btn btn-primary">Save checklist</button><a class="btn btn-outline-secondary" href="/maintenance/checklists">Cancel</a></div></form>`,
  };
}
