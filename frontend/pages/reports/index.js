import { each, html } from '/assets/js/ui.js';

export default function reportsIndexPage({ groups }) {
  return {
    title: 'Reports',
    intro: html`<p>Filter any report by date, branch, category or status, then print it or export it to PDF, Excel or CSV.</p>`,
    content: each(groups, (g) => html`<section class="panel"><header class="panel-head"><h2>${g.name}</h2></header>
    <div class="card-grid">${each(g.reports, (r) => html`<a class="tile" href="/reports/${r.key}"><h3>${r.title}</h3><p>${r.about}</p></a>`)}</div></section>`),
  };
}
