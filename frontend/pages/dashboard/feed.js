import { each, emptyState, html, icon, size } from '/assets/js/ui.js';

export function dashboardFeed({ heading, icon, more, none, rows }) {

// heading, more (path or null), rows ([path, title, line below, HTML at the end]), none

  return html`<section class="panel"><header class="panel-head"><h2>${heading}</h2>${more && size(rows) ? html`<a href="/${more}">Show all</a>` : ''}</header>
${!size(rows) ? emptyState(none, '', icon ?? 'inbox') : html`<div class="table-responsive"><table class="table"><tbody>
${each(rows, ([path, title, sub, end]) => html`<tr><td>${path ? html`<a class="strong" href="/${path}">${title}</a>` : html`<b>${title}</b>`}<span class="sub">${sub}</span></td><td class="num">${end}</td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>`;
}
