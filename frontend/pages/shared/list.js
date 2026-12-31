import { activeButton, dash, each, emptyState, filterBar, fmtDate, html, icon, num, pagerBar, postButton, size, sortTh, statusBadge } from '/assets/js/ui.js';

export default function masterIndexPage({ columns, extraFilters, f, intro, pager, route, rows, singular, title, total }) {
  return {
    title: title,
    intro: html`<p>${intro}</p>`,
    actions: html`<a class="btn btn-primary" href="/${route}/create">${icon('plus-lg')} Add ${singular.toLowerCase()}</a>`,
    content: html`<section class="panel">
    ${filterBar(f, { ...extraFilters, active: ['All states', [['1', 'Active'], ['0', 'Inactive']]] })}
    ${!size(rows) ? emptyState('Nothing found', 'Change the search or add a new record.') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr>
        ${each(columns, ([heading, sort]) => sort ? sortTh(heading, sort) : html`<th scope="col">${heading}</th>`)}
    <th scope="col">State</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr>
    </thead>
    <tbody>
        ${each(rows, (r) => html`<tr>
            ${each(Object.keys(columns), (c) => html`<td>${c === 'name' ? ['categories', 'suppliers'].includes(route) ? html`<a class="strong" href="/${route}/${r.id}">${r[c]}</a>` : html`<b>${r[c]}</b>` : c === 'asset_count' ? html`<a href="/assets?category_id=${r.id}">${num(r[c])}</a>` : c === 'created_at' ? fmtDate(r[c]) : c === 'kind' ? { asset: 'Tracked assets', consumable: 'Consumable stock', both: 'Both' }[r[c]] : dash(r[c])}
    </td>`)}
                <td>${statusBadge(r.is_active ? 'active' : 'inactive')}</td>
            <td class="actions"><a class="btn btn-outline-secondary btn-sm" href="/${route}/edit/${r.id}">Edit</a>
                ${activeButton(`/${route}/${r.id}/status`, r.is_active, 'Activate', 'Deactivate', 'btn-outline-secondary btn-sm', `Deactivate “${r.name}”? It can no longer be chosen for new records.`)}
                    ${postButton(`DELETE /${route}/${r.id}`, 'Delete', 'btn-outline-danger btn-sm', `Delete “${r.name}” permanently? This only works while nothing uses it.`)}
    </td></tr>`)}
        </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
