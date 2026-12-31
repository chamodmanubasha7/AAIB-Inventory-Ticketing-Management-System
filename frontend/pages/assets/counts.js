import { html, statCard } from '/assets/js/ui.js';

export function assetCounts({ counts, query }) {
  return html`<div class="stats">${statCard('Registered', counts.registered, 'pc-display', `assets?${query}`)}${statCard('Available', counts.available, 'check2-circle', `assets?${query}&status=available`, 'good')}${statCard('Allocated', counts.allocated, 'person-badge', `assets?${query}&status=allocated`)}${statCard('Under maintenance', counts.under_maintenance, 'tools', `assets?${query}&status=under_maintenance`, 'warn')}
    ${statCard('Damaged', counts.damaged, 'exclamation-triangle', `assets?${query}&status=damaged`, 'bad')}${statCard('Disposed', counts.disposed, 'archive', `assets?${query}&status=disposed`)}</div>`;
}
