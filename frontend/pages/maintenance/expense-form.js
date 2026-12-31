import { field, html } from '/assets/js/ui.js';
import { maintenanceExpenseFields } from '/pages/maintenance/expense-fields.js';

export default function maintenanceExpenseFormPage({ e, m }) {
  return {
    title: 'Edit expense',
    back: html`<a class="back" href="/maintenance">Maintenance</a><a class="back" href="/maintenance/${m.id}">${m.maintenance_no}</a>`,
    content: html`<form data-api="PUT /maintenance/expenses/${e.id}" enctype="multipart/form-data" class="panel"><div class="panel-body row g-3">${maintenanceExpenseFields({ e })}</div><div class="panel-foot"><button class="btn btn-primary">Save expense</button><a class="btn btn-outline-secondary" href="/maintenance/${m.id}">Back</a></div></form>
<form data-api="POST /maintenance/expenses/${e.id}/void" class="panel" data-confirm="Cancel this expense? It stays visible but no longer counts."><header class="panel-head"><h2>Cancel the expense</h2></header>
    <div class="panel-body row g-3">${field('text', 'reason', 'Reason', null, { required: true, maxlength: 255 })}<div class="col-12"><button class="btn btn-outline-danger">Cancel expense</button></div></div></form>`,
  };
}
