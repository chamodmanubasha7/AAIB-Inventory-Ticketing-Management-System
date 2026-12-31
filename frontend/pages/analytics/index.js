import { basis, card, chart, dashboardTabs, each, emptyState, entries, filterBar, fmtDate, html, linkTo, only, query, size, statusBadge } from '/assets/js/ui.js';

/** A cell is a text, { status } or { text, path, sub }. */
const cell = (c) => (typeof c !== 'object' || !c ? c : c.status !== undefined ? statusBadge(c.status) : html`${linkTo(c.path, c.text)}${c.sub ? html`<span class="sub">${c.sub}</span>` : ''}`);

export default function analyticsIndexPage({ cards, charts, f, tables, tabs }) {
  const keep = only(f, ['from', 'to', 'branch_id']);
  return {
    title: 'Analytics',
    intro: html`<p>Figures cover ${f.scope_name}, ${fmtDate(f.from)} to ${fmtDate(f.to)}. They show what happened, not why.</p>`,
    content: html`${dashboardTabs()}<div class="panel"><nav class="subtabs" aria-label="Areas">${entries(tabs).map(([k, text]) => html`<a href="/analytics?${query({ view: k, ...keep })}"${k === f.view ? html` class="active" aria-current="page"` : ''}>${text}</a>`)}
    </nav>${filterBar(f, { branch_id: ['All branches', f.branches] }, true, '', false)}</div>
<p class="basis-key">${basis('measured')} counted from the records ${basis('calculated')} worked out from them with a formula ${basis('estimate')} a projection that can turn out differently</p>
<div class="stats">${cards.map(card)}</div>
<div class="grid-2">${charts.map(chart)}</div>
<div class="grid-2">${each(tables, ([heading, kind, note, heads, rows, none]) => html`<section class="panel"><header class="panel-head"><h2>${heading}</h2>${basis(kind)}</header>
    <p class="panel-note">${note}</p>
${!size(rows) ? emptyState(none, '', 'check2-circle') : html`<div class="table-responsive"><table class="table"><thead><tr>${each(heads, (h) => html`<th scope="col">${h}</th>`)}
    </tr>
    </thead>
    <tbody>${each(rows, (r) => html`<tr>${each(r, (c) => html`<td>${cell(c)}</td>`)}
    </tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>`)}
    </div>`,
  };
}
