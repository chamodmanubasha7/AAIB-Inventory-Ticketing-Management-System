import { cfg, field, html, setting, today } from '/assets/js/ui.js';

export function maintenanceExpenseFields({ e }) {
  return html`${field('select', 'category', 'Category', e?.category ?? null, { required: true, options: cfg.expenseCategories })}
    ${field('text', 'description', 'Description', e?.description ?? null, { required: true, maxlength: 255 })}${field('number', 'quantity', 'Quantity', e ? Number(e.quantity) : 1, { min: '0.01', step: '0.01', col: 'col-md-4' })}${field('number', 'unit_cost', `Unit cost (${setting('currency')})`, e?.unit_cost ?? null, { required: true, min: 0, step: '0.01', col: 'col-md-4' })}
    ${field('date', 'expense_date', 'Date', e?.expense_date ?? today(), { required: true, max: today(), col: 'col-md-4' })}
    ${field('file', 'files[]', 'Invoice', null, { col: 'col-12', accept: '.jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx', hint: 'Only people who may see costs can open it.' })}`;
}
