import { each, emptyState, entries, filterBar, html, query, size, statusBadge } from '/assets/js/ui.js';

export default function searchIndexPage({ f, groups, types }) {
  return {
    title: 'Search',
    content: html`<section class="panel">${filterBar(f, { type: ['Everything', types] }, false, 'Number, name or serial number')}${!size(groups) ? f.q.length < 2 ? emptyState('Enter at least two characters', '', 'search') : emptyState(`Nothing found for “${f.q}”`, 'Only records you may open are searched.', 'search') : html`<div class="search-groups">${entries(groups).map(([key, g]) => html`<section><header><h2>${g.heading}</h2>${g.more ? html`<a href="${f.type === '' ? `/search?${query({ q: f.q, type: key })}` : g.list ? `/${g.list}?${query({ q: f.q })}` : '#'}">Show more</a>` : ''}
    </header>
    <ul>${each(g.rows, (r) => html`<li><div><a class="strong" href="/${r.url}">${r.name ?? '–'}</a><span class="sub">${r.code ?? ''}</span></div>${r.status ? statusBadge(r.status) : ''}</li>`)}
    </ul></section>`)}
    </div>`}
    </section>`,
  };
}
