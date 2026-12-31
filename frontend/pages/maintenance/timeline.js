import { each, entries, filled, fmtDate, fmtDateTime, html, label, size, ucfirst } from '/assets/js/ui.js';

/** The backend stores the earlier values as JSON text. */
const details = (text) => { try { return JSON.parse(text) ?? {}; } catch { return {}; } };
const shown = (key, v) => (key.endsWith('_at') ? fmtDateTime(v) : key.endsWith('_date') || key === 'expected_completion' ? fmtDate(v) : ['result', 'condition_after', 'priority', 'maintenance_type', 'recurrence'].includes(key) ? label(v) : v);

export function maintenanceTimeline({ history }) {
  const names = { plan: 'Plan', note: 'Note', comment: 'Comment', part: 'Part', expense: 'Expense', inspection: 'Inspection', work_order: 'Work order', correction: 'Correction' };
  return html`<ul class="timeline">${each(history, (h) => { const what = h.event === 'status' ? label(h.to_status) : names[h.event] ?? label(h.event); const before = entries(filled(details(h.details))).filter(([k]) => !k.endsWith('_id')); return html`<li><p><b>${what}</b>${h.note ? ': ' : ''}<span class="prose">${h.note ?? ''}</span></p><small>${h.full_name ?? 'System'}, ${fmtDateTime(h.created_at)}</small>
    ${size(before) ? html`<details class="chart-table"><summary>Earlier version</summary><dl class="facts one">${before.map(([k, v]) => html`<div><dt>${ucfirst(label(k).toLowerCase())}</dt><dd class="prose">${shown(k, v)}</dd></div>`)}
    </dl></details>` : ''}
    </li>`; })}
    </ul>`;
}
