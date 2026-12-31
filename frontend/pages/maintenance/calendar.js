import { addMonths, can, cfg, date, each, filterBar, fmtDate, html, icon, label, labels, query, range, route, size, today, without } from '/assets/js/ui.js';

export default function maintenanceCalendarPage({ assets, branches, days, f, first, months, technicians }) {
  const count = date('t', first);
  const lead = date('N', first) - 1;
  const now = today();
  const go = (by) => `${route.path}?${query({ ...without(f, ['sort', 'dir']), month: date('Y-m', addMonths(first, by)) })}`;
  const event = (e) => { if (e.schedule != null) { const s = e.schedule; return html`<a class="cal-event planned" href="/maintenance/schedules/${s.id}" title="${`${s.title}: ${s.asset_code} ${s.asset_name}. From the schedule, no job yet.`}">${icon('arrow-repeat')} ${s.asset_code}<span>${s.title}</span></a>`; } const m = e.job; const late = m.is_late; const state = late ? 'overdue' : m.status; return html`<a class="cal-event ${late ? 'late' : m.status === 'completed' ? 'done' : ''}" href="/maintenance/${m.id}" title="${m.maintenance_no}: ${m.asset_name}, ${label(m.maintenance_type)}, ${label(state)}${m.technician_name ? `, ${m.technician_name}` : ''}">${m.start_time ? `${m.start_time.slice(0, 5)} ` : ''}${m.asset_code}<span>${label(m.maintenance_type)}, ${label(state).toLowerCase()}</span></a>`; };
  const blank = (n) => range(1, n).map(() => html`<div class="cal-day blank"></div>`);
  return {
    title: 'Maintenance calendar',
    actions: html`${can('maintenance.view', 'maintenance.manage') ? html`<a class="btn btn-outline-secondary" href="/maintenance/schedules">${icon('calendar-week')} Schedules</a>` : ''}
    ${can('maintenance.manage') ? html`<a class="btn btn-primary" href="/maintenance/create">${icon('plus-lg')} New maintenance</a>` : ''}`,
    content: html`<section class="panel">${filterBar(f, { month: ['This month', months], type: ['All types', labels(cfg.maintenanceTypes)], asset_id: ['All assets', assets], technician_id: ['All technicians', technicians], branch_id: ['All branches', branches] }, false, 'Number, asset, technician')}
    <div class="cal-head"><a class="btn btn-outline-secondary btn-sm cal-nav" href="${go(-1)}">${icon('chevron-left')}<span class="visually-hidden">Previous month</span></a><h2 aria-live="polite">${date('F Y', first)}</h2><a class="btn btn-outline-secondary btn-sm cal-nav" href="${go(1)}">${icon('chevron-right')}<span class="visually-hidden">Next month</span></a>
    <ul class="cal-key"><li class="job">Job</li><li class="late">Overdue</li><li class="done">Completed</li><li class="planned">From a schedule, no job yet</li></ul></div>
${!size(days) ? html`<p class="text-secondary px-3 mb-2">Nothing is planned in this month.</p>` : ''}<div class="cal">${(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']).map((d) => html`<div class="cal-name" aria-hidden="true">${d}</div>`)}
    ${blank(lead)}${range(1, count).map((i) => { const day = `${first.slice(0, 8)}${String(i).padStart(2, '0')}`; const list = days?.[day] ?? []; const fresh = can('maintenance.manage') && day >= now; return html`<div class="cal-day${day === now ? ' today' : ''}${size(list) ? '' : ' free'}">
    ${fresh ? html`<a class="cal-no" href="/maintenance/create?date=${day}" title="New maintenance on ${fmtDate(day)}">${i}<span class="cal-week"> ${date('l', day)}</span></a>` : html`<span class="cal-no">${i}<span class="cal-week"> ${date('l', day)}</span></span>`}
        ${each((list.slice(0, 3)), (e) => event(e))}
    ${size(list) > 3 ? html`<details><summary>${size(list) - 3} more</summary>${each(list.slice(3), (e) => event(e))}
    </details>` : ''}
    </div>`; })}${blank((7 - ((lead + count) % 7)) % 7)}</div></section>`,
  };
}
