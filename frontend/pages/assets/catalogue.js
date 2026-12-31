import { auth, can, each, emptyState, filterBar, html, num, pagerBar, size, statusBadge } from '/assets/js/ui.js';

export default function assetsCataloguePage({ categories, f, pager, rows, stock, total }) {
  return {
    title: 'Available equipment',
    intro: html`<p>Equipment of ${auth.user.branch_name} that can be requested now.</p>`,
    content: html`<section class="panel">${filterBar(f, { category_id: ['All categories', categories] })}${!size(rows) ? emptyState('No equipment available', can('requests.create') ? 'You can still request any item of a category from “Equipment Requests”.' : '', 'grid') : html`<div class="card-grid">
${each(rows, (a) => html`<article class="tile"><h3>${a.name}</h3><p>${a.asset_code}, ${a.category_name}</p><p>${`${a.manufacturer ?? ''} ${a.model ?? ''}`.trim() || (a.location_name ?? '')}</p><div>${statusBadge(a.asset_condition)}</div>${can('requests.create') ? html`<a class="btn btn-outline-secondary btn-sm" href="/requests/create?asset=${a.id}">Request<span class="visually-hidden"> ${a.name}</span></a>` : ''}
    </article>`)}
    </div>${pagerBar(pager, total)}`}
    ${size(stock) ? html`<header class="panel-head border-top"><h2>Consumable items in stock</h2></header>
    <div class="table-responsive"><table class="table"><tbody>${each(stock, (i) => html`<tr><td><b>${i.name}</b><span class="sub">${i.item_code}, ${i.category_name}</span></td><td class="num">${num(i.quantity)} ${i.unit}</td><td class="actions">${can('requests.create') ? html`<a class="btn btn-outline-secondary btn-sm" href="/requests/create?item=${i.id}">Request<span class="visually-hidden"> ${i.name}</span></a>` : ''}
    </td></tr>`)}
    </tbody>
    </table>
    </div>` : ''}
    </section>`,
  };
}
