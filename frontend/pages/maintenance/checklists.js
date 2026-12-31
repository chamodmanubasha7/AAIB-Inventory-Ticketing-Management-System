import { activeButton, each, emptyState, filterBar, html, icon, pagerBar, size, sortTh, statusBadge } from '/assets/js/ui.js';

export default function maintenanceChecklistsPage({ categories, f, pager, rows, total }) {
  return {
    title: 'Checklist templates',
    intro: html`<p>Questions for inspections. The two examples are a starting point, not an official AAIB standard; change or deactivate them.</p>`,
    actions: html`<a class="btn btn-primary" href="/maintenance/checklists/create">${icon('plus-lg')} Add checklist</a>`,
    content: html`<section class="panel">${filterBar(f, { category_id: ['All asset categories', categories], active: ['All states', [['1', 'Active'], ['0', 'Inactive']]] }, false, 'Name')}
    ${!size(rows) ? emptyState('No checklists found', '', 'ui-checks') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>${sortTh('Checklist', 'name')}<th scope="col">Asset category</th><th scope="col" class="num">Questions</th><th scope="col" class="num">Inspections</th><th scope="col">State</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr>
    </thead>
    <tbody>
${each(rows, (t) => html`<tr><td><b>${t.name}</b></td><td>${t.category_name ?? 'All'}</td><td class="num">${t.questions}</td><td class="num">${t.used}</td><td>${statusBadge(t.is_active ? 'active' : 'inactive')}</td><td class="actions"><a class="btn btn-outline-secondary btn-sm" href="/maintenance/checklists/edit/${t.id}">Edit</a> ${activeButton(`/maintenance/checklists/${t.id}/status`, t.is_active)}</td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
