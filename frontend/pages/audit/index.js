import { dash, each, emptyState, field, filterBar, fmtDateTime, html, label, pagerBar, size, sortTh } from '/assets/js/ui.js';

/** The backend stores the changed fields as JSON text. */
const parse = (text) => { try { return JSON.parse(text) ?? {}; } catch { return {}; } };

export default function auditIndexPage({ actions, f, modules, pager, rows, total, types, users }) {
  return {
    title: 'Audit logs',
    intro: html`<p>Entries cannot be edited or deleted in the application, and they are kept without a time limit.</p>`,
    content: html`<section class="panel">${filterBar(f, { module: ['All modules', modules], action: ['All actions', actions] }, true, 'User, action, details, IP', true, { user_id: ['All users', users], record_type: ['All record types', types] })}
    ${!size(rows) ? emptyState('No entries found', '', 'journal-text') : html`<div class="table-responsive"><table class="table"><thead><tr>${sortTh('Time', 'date')}${sortTh('User', 'user')}<th scope="col">Action</th><th scope="col">Record</th><th scope="col">Changes</th><th scope="col">IP address</th></tr>
    </thead>
    <tbody>
${each(rows, (r) => { const old = parse(r.old_values); const fresh = parse(r.new_values); const page = r.page; return html`<tr><td class="nowrap">${fmtDateTime(r.created_at)}<span class="sub">Log ${r.id}</span></td><td>${r.full_name ?? 'System'}<span class="sub">${r.employee_no ?? ''}</span></td><td><b>${label(r.action)}</b><span class="sub">${label(r.module)}</span></td><td>${r.description ?? ''}<span class="sub">${r.record_type ? `${label(r.record_type)} ` : ''}${r.record_id ? page ? html`<a href="/${page}">ID ${r.record_id}</a>` : `ID ${r.record_id}` : ''}</span></td>
<td class="changes">${size(old) || size(fresh) ? html`<details><summary>${size(size(fresh) ? fresh : old)} field(s)</summary>${each(Object.keys({ ...old, ...fresh }), (k) => { const s = (v) => typeof v !== 'object' ? v : JSON.stringify(v); return html`<div><b>${label(k)}:</b> ${old[k] != null && old[k] !== '' ? html`<del>${s(old[k])}</del>` : ''}${fresh[k] != null && fresh[k] !== '' ? html`<ins>${s(fresh[k])}</ins>` : ''}</div>`; })}
    </details>` : html`–`}
    </td><td>${dash(r.ip_address)}</td></tr>`; })}
    </tbody>
    </table>
    </div>${pagerBar(pager, total)}`}
    </section>`,
  };
}
