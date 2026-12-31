import { can, facts, fmtDate, html, icon, statusBadge } from '/assets/js/ui.js';
import { assetCounts } from '/pages/assets/counts.js';
import { assetList } from '/pages/assets/list.js';

export default function categoriesShowPage({ assets, c, counts }) {
  return {
    ...(can('categories.manage') ? { back: ['/categories', 'Categories'], actions: html`<a class="btn btn-primary" href="/categories/edit/${c.id}">${icon('pencil')} Edit</a>` } : {}),
    title: c.name,
    intro: html`<p>${statusBadge(c.is_active ? 'active' : 'inactive')}</p>`,
    content: html`<section class="panel"><div class="panel-body">${facts({ 'Category ID': c.id, Code: c.code, 'Used for': { asset: 'Tracked assets', consumable: 'Consumable stock', both: 'Both' }[c.kind], 'Stock items': c.item_count, Created: fmtDate(c.created_at), Description: c.description })}
    </div></section>
${can('assets.view') && c.kind !== 'consumable' ? html`${assetCounts({ counts, query: `category_id=${c.id}` })}${assetList({ rows: assets, more: `assets?category_id=${c.id}` })}` : ''}`,
  };
}
