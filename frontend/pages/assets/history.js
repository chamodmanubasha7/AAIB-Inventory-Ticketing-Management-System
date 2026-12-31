import { auth, cfg, each, emptyState, filterBar, fmtDateTime, html, label, labels, linkTo, pagerBar, size } from '/assets/js/ui.js';

export default function assetsHistoryPage({ a, branches, f, pager, rows, total }) {
  return {
    ...(a ? { back: html`<a class="back" href="/assets">Assets</a><a class="back" href="/assets/${a.id}">${a.name}</a>` } : {}),
    title: a ? `History of ${a.asset_code}` : 'Asset history',
    intro: html`<p>Everything that happened to ${a ? a.name : 'the assets'}, newest first. Entries cannot be changed or deleted.</p>`,
    content: html`<section class="panel">${filterBar(f, { activity: ['All activities', labels(Object.keys(cfg.assetActivities))], ...(!a && auth.branchScope === null ? { branch_id: ['All branches', branches] } : {}) }, true, a ? 'Description, reference' : 'Asset, description, reference')}
    ${!size(rows) ? emptyState('No history found', 'Change the filters.', 'clock-history') : html`<div class="table-responsive"><table class="table table-hover"><thead><tr><th scope="col">Date and time</th>${!a ? html`<th scope="col">Asset</th>` : ''}<th scope="col">Activity</th><th scope="col" style="min-width:240px">Description</th><th scope="col">Reference</th><th scope="col">User</th></tr>
    </thead>
    <tbody>
${each(rows, (h) => html`<tr><td class="nowrap">${fmtDateTime(h.created_at)}</td>${!a ? html`<td><a class="strong" href="/assets/${h.asset_id}">${h.asset_name}</a><span class="sub">${h.asset_code}</span></td>` : ''}
    <td>${label(h.event)}</td><td>${h.description}</td><td class="nowrap">${linkTo(h.reference_link, h.reference_no)}</td><td>${h.full_name ?? 'System'}</td></tr>`)}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
