import { dash, each, fmtDate, html, label, statusBadge } from '/assets/js/ui.js';

export function maintenanceRows({ rows }) {
  return html`<div class="table-responsive"><table class="table ticket-rows"><tbody>${each(rows, (m) => { const late = m.is_late; return html`<tr><td><a class="strong" href="/maintenance/${m.id}">${m.asset_name}</a><span class="sub">${m.maintenance_no}, ${label(m.maintenance_type).toLowerCase()}</span></td><td>${dash(m.technician_name ?? 'Not assigned')}</td><td class="nowrap">${m.scheduled_date ? fmtDate(m.scheduled_date) : 'Not planned'}</td><td>${statusBadge(late ? 'overdue' : m.status)}</td></tr>`; })}
    </tbody>
    </table>
    </div>`;
}
