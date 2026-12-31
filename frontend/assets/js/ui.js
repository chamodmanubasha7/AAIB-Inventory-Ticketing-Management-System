/*
 * Building blocks of all pages.
 *
 * Pages are written with html`...`. Everything inserted with ${...} is escaped, unless it is itself
 * the result of html`...`. So data from the database can never become code (XSS).
 */
import { auth, can, cfg, setting } from './auth.js';
import { age, date, dash, fmtDateTime, label, num } from './format.js';

export { auth, can, cfg, setting } from './auth.js';
export * from './format.js';

class Raw { constructor(text) { this.text = text; } toString() { return this.text; } }

const ESCAPE = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
const show = (v) => {
  if (v === null || v === undefined || v === false || v === true) return '';
  if (v instanceof Raw) return v.text;
  if (Array.isArray(v)) return v.map(show).join('');
  return String(v).replace(/[&<>"']/g, (c) => ESCAPE[c]);
};
export const html = (parts, ...values) => new Raw(parts.reduce((out, part, i) => out + show(values[i - 1]) + part));
export const render = (content) => show(content);
/** Text of something that may be html`...`, e.g. for the title of the window */
export const plain = (content) => (content instanceof Raw ? new DOMParser().parseFromString(content.text, 'text/html').body.textContent : String(content ?? ''));

// ---- Lists and objects

/** Number of entries; 0 also for null, '', 0 and false */
export const size = (v) => (!v || v === '0' ? 0 : v instanceof Raw ? v.text.length : typeof v === 'object' ? (Array.isArray(v) ? v.length : Object.keys(v).length) : 1);
export const each = (list, fn) => (Array.isArray(list) ? list : Object.values(list ?? {})).map((v) => fn(v));
export const entries = (list) => Object.entries(list ?? {});
export const range = (from, to) => Array.from({ length: Math.max(0, to - from + 1) }, (_, i) => from + i);
export const sum = (list) => Object.values(list ?? {}).reduce((a, b) => a + Number(b), 0);
export const without = (object, names) => Object.fromEntries(entries(object).filter(([k]) => !names.includes(k)));
export const only = (object, names) => Object.fromEntries(entries(object).filter(([k]) => names.includes(k)));
/** Without empty values */
export const filled = (object) => Object.fromEntries(entries(object).filter(([, v]) => v !== null && v !== undefined && v !== ''));
export const nameOf = (list, id) => (list ?? []).find((x) => x.id === Number(id))?.name;
/** Choices may come as [{id, name}], as [[value, text]] or as { value: text }. */
const choices = (list) => (Array.isArray(list) ? list.map((x) => (Array.isArray(x) ? x : [x.id, x.name])) : entries(list));

// ---- Address of the page. The router sets it before a page is built.

export const route = { path: '', params: new URLSearchParams() };
export const query = (values) => new URLSearchParams(entries(filled(values))).toString();

// ---- Small parts

export const icon = (name) => html`<i class="bi bi-${name}" aria-hidden="true"></i>`;

const TONES = {
  good: ['sent', 'available', 'active', 'approved', 'completed', 'resolved', 'received', 'excellent', 'good', 'issued', 'low', 'met', 'pass', 'repaired', 'serviced'],
  info: ['allocated', 'assigned', 'in_progress', 'scheduled', 'dispatched', 'transfer_in', 'submitted', 'under_review', 'ordered', 'medium', 'receive', 'adjust_in', 'requested', 'accepted', 'running', 'working', 'open'],
  warn: ['pending', 'further_inspection', 'under_maintenance', 'on_hold', 'partially_received', 'fair', 'high', 'reopened', 'low_stock', 'awaiting_approval', 'requires_attention', 'draft', 'created', 'fully_booked', 'paused'],
  bad: ['failed', 'damaged', 'unserviceable', 'lost', 'rejected', 'critical', 'missed', 'overdue', 'fail', 'not_repairable'],
};
export const statusBadge = (status) => (status ? html`<span class="status status-${Object.keys(TONES).find((t) => TONES[t].includes(status)) ?? 'mute'}">${label(status)}</span>` : '–');

export const linkTo = (path, text) => (path && text ? html`<a href="/${path}">${text}</a>` : dash(text));
export const emptyState = (title, text = '', symbol = 'inbox') => html`<div class="empty">${icon(symbol)}<strong>${title}</strong>${text ? html`<span>${text}</span>` : ''}</div>`;

/** Two-column list of facts: { Name: value } */
export const facts = (rows) => html`<dl class="facts">${entries(rows).map(([name, value]) => html`<div><dt>${name}</dt><dd>${dash(value)}</dd></div>`)}</dl>`;

export function avatar(user, size = '') {
  if (user.profile_image) return html`<img class="avatar ${size}" src="/api/files/avatar/${user.id}?v=${user.profile_image}" alt="">`;
  const words = user.full_name.trim().split(/\s+/);
  return html`<span class="avatar ${size}" aria-hidden="true">${((words[0][0] ?? '') + (words.length > 1 ? words.at(-1)[0] : '')).toUpperCase()}</span>`;
}

/** Due date of a ticket; without one its age, never a claim that it is late. */
export function ticketDue(t) {
  const open = cfg.ticketOpen.includes(t.status);
  if (t.due_at && open && t.due_at < date('Y-m-d H:i:s')) return html`${statusBadge('overdue')}<span class="sub">${fmtDateTime(t.due_at)}</span>`;
  return t.due_at ? fmtDateTime(t.due_at) : html`<span class="text-secondary">${open ? `Open for ${age(t.created_at)}` : '–'}</span>`;
}

// ---- Forms

let used = {};
/** Every page starts counting the ids of its fields again. */
export const resetIds = () => { used = {}; };

/**
 * One labelled form control. forms.js adds the message of the backend when a value is refused.
 *
 * Options: required, options (select), placeholder, hint, col, rows, min, max, step, accept, multiple, empty, list, autocomplete, disabled
 */
export function field(type, name, text, value = null, o = {}) {
  let id = `f_${name.replace(/\W+/g, '_').replace(/^_+|_+$/g, '')}`;
  used[id] = (used[id] ?? 0) + 1;
  if (used[id] > 1) id += `_${used[id]}`;
  const hint = o.hint ? html`<div class="form-text" id="${id}_hint">${o.hint}</div>` : '';
  const style = { select: 'form-select', checkbox: 'form-check-input' }[type] ?? 'form-control';
  const attributes = html` id="${id}" name="${name}"${o.required ? html` required` : ''}${o.disabled ? html` disabled` : ''}${['placeholder', 'min', 'max', 'step', 'accept', 'maxlength', 'autocomplete', 'list'].map((k) => (o[k] !== undefined && o[k] !== null ? html` ${k}="${o[k]}"` : ''))}${hint ? html` aria-describedby="${id}_hint"` : ''} class="${style}"`;
  if (type === 'checkbox') return html`<div class="${o.col ?? 'col-12'}"><div class="form-check form-switch"><input type="checkbox" value="1"${attributes}${Number(value) || value === true ? html` checked` : ''}><label class="form-check-label" for="${id}">${text}</label>${hint}</div></div>`;
  const chosen = String(value ?? '');
  const control = type === 'select'
    ? html`<select${attributes}>${o.empty === false ? '' : html`<option value="">${o.empty ?? 'Choose…'}</option>`}${choices(o.options).map(([k, t]) => html`<option value="${k}"${String(k) === chosen ? html` selected` : ''}>${t}</option>`)}</select>`
    : type === 'textarea' ? html`<textarea${attributes} rows="${o.rows ?? 3}">${chosen}</textarea>`
      : html`<input type="${type}"${attributes}${o.multiple ? html` multiple` : ''}${['password', 'file'].includes(type) ? '' : html` value="${chosen}"`}>`;
  return html`<div class="${o.col ?? 'col-md-6'}"><label class="form-label" for="${id}">${text}${o.required ? html` <span class="req" title="Required">*</span>` : ''}</label>${control}${hint}</div>`;
}

/**
 * Button that sends one request, e.g. postButton('DELETE /roles/5', 'Delete', ..., 'Delete the role?').
 * quiet: only the list and the counter in the top bar follow.
 */
export const postButton = (target, text, style = 'btn-outline-secondary btn-sm', confirm = '', symbol = '', values = {}, quiet = false) => html`<form data-api="${target}" class="d-inline"${confirm ? html` data-confirm="${confirm}"` : ''}${quiet ? html` data-quiet` : ''}>${entries(values).map(([k, v]) => html`<input type="hidden" name="${k}" value="${v}">`)}<button class="btn ${style}">${symbol ? html`${icon(symbol)} ` : ''}${text}</button></form>`;

/** Switches a record on or off */
export const activeButton = (path, active, on = 'Activate', off = 'Deactivate', style = undefined, confirm = '') => postButton(`PATCH ${path}`, active ? off : on, style, active ? confirm : '', '', { status: active ? 'inactive' : 'active' });

// ---- Lists

/** Column header that sorts and keeps the filters */
export function sortTh(text, key, style = '') {
  const current = route.params.get('sort') === key ? route.params.get('dir') || 'asc' : '';
  const next = query({ ...Object.fromEntries(route.params), sort: key, dir: current === 'asc' ? 'desc' : 'asc', page: 1 });
  return html`<th scope="col" class="${style}"${current ? html` aria-sort="${current === 'asc' ? 'ascending' : 'descending'}"` : ''}><a class="sort" href="${route.path}?${next}">${text} ${icon({ asc: 'chevron-up', desc: 'chevron-down' }[current] ?? 'chevron-expand')}</a></th>`;
}

/**
 * Search and filter row above a list. selects: { name: [text, choices] }; more: the same behind a button, where choices NULL = a date.
 * In a panel, lists.js refreshes only the list.
 */
export function filterBar(f, selects = {}, dates = false, placeholder = 'Search', search = true, more = {}) {
  const view = f.view && !selects.view ? f.view : '';
  const select = (name, text, list) => html`<select name="${name}" class="form-select" data-autosubmit aria-label="${text}"><option value="">${text}</option>${choices(list).map(([k, t]) => html`<option value="${k}"${String(k) === String(f[name] ?? '') ? html` selected` : ''}>${t}</option>`)}</select>`;
  const day = (name, text) => html`<label class="filter-date"><span>${text}</span><input type="date" name="${name}" class="form-control" value="${f[name] ?? ''}" data-autosubmit></label>`;
  const active = size(filled(without(f, ['branches', 'scope_name', 'sort', 'dir', 'date_column', 'view', 'month'])));
  return html`<form class="filters" role="search">${view ? html`<input type="hidden" name="view" value="${view}">` : ''}${search ? html`<div class="filter-search">${icon('search')}<input type="search" name="q" class="form-control" value="${f.q ?? ''}" placeholder="${placeholder}" aria-label="${placeholder}"></div>` : ''}${entries(selects).map(([name, [text, list]]) => (size(list) ? select(name, text, list) : ''))}${dates ? html`${day('from', 'From')}${day('to', 'To')}` : ''}${size(more) ? html`<details class="filter-more"${size(filled(only(f, Object.keys(more)))) ? html` open` : ''}><summary>More filters</summary><div>${entries(more).map(([name, [text, list]]) => (list === null ? day(name, text) : select(name, text, list)))}</div></details>` : ''}<button class="btn btn-outline-secondary">Apply</button><a class="btn btn-link clear-filters" href="${route.path}${view ? `?view=${view}` : ''}"${active ? '' : html` hidden`}>Clear filters</a></form>`;
}

/** Links that switch between parts of a list, e.g. current records and history: [[view, text]] or { view: text } */
export const viewTabs = (current, tabs) => html`<nav class="tabs" aria-label="Views">${choices(tabs).map(([view, text]) => html`<a href="${route.path}${view === '' ? '' : `?view=${view}`}"${String(view) === String(current ?? '') ? html` class="active" aria-current="page"` : ''}>${text}</a>`)}</nav>`;

export function pagerBar(pager, total, [one, many] = ['record', 'records']) {
  const { page, pages } = pager;
  const link = (n, text, name) => html`<li class="page-item${name ? '' : n === page ? ' active' : ''}"><a class="page-link" href="${route.path}?${query({ ...Object.fromEntries(route.params), page: n })}"${name ? html` aria-label="${name}"` : n === page ? html` aria-current="page"` : ''}>${text}</a></li>`;
  return html`<div class="pager-bar"><span>${num(total)} ${Number(total) === 1 ? one : many}</span>${pages > 1 ? html`<nav aria-label="Pages"><ul class="pagination">${page > 1 ? html`${link(1, '«', 'First page')}${link(page - 1, '‹', 'Previous page')}` : ''}${range(Math.max(1, page - 2), Math.min(pages, page + 2)).map((n) => link(n, n))}${page < pages ? html`${link(page + 1, '›', 'Next page')}${link(pages, '»', 'Last page')}` : ''}</ul></nav>` : ''}</div>`;
}

// ---- Dashboards

/** Statistic card. Links to the matching list when a path is given. */
export function statCard(text, value, symbol, path = null, tone = '') {
  const inner = html`<span class="stat-icon ${tone}">${icon(symbol)}</span><span class="stat-value">${typeof value === 'number' ? num(value) : value}</span><span class="stat-label">${text}</span>`;
  return path ? html`<a class="stat" href="/${path}">${inner}</a>` : html`<div class="stat">${inner}</div>`;
}
/** The same for a card that comes ready from the backend */
export const card = (c) => statCard(c.label, c.value, c.icon, c.path, c.tone);

const BASIS = { measured: 'Counted from the records', calculated: 'Worked out from the records with a formula', estimate: 'A projection. It can turn out differently' };
/** Tells measured figures from calculated ones and from estimates. */
export const basis = (kind) => html`<span class="basis basis-${kind}" title="${BASIS[kind]}">${label(kind)}</span>`;

/** Chart with a table of the same figures. The backend sends the data; charts.js draws it. */
export function chart(c) {
  if (!c) return '';
  const head = html`<header class="panel-head"><h2>${c.title}</h2>${c.basis ? basis(c.basis) : ''}</header>${c.note ? html`<p class="panel-note">${c.note}</p>` : ''}`;
  if (!c.series.some((s) => sum(s.values))) return html`<section class="panel">${head}${emptyState(c.empty, '', 'bar-chart')}</section>`;
  const figure = (v, all) => (v === null ? '–' : num(v, all.some((x) => !Number.isInteger(Number(x))) ? 2 : 0));
  return html`<section class="panel">${head}<div class="panel-body"><div class="chart-box"><canvas role="img" aria-label="${c.title}" data-chart="${JSON.stringify(c)}"></canvas></div><details class="chart-table"><summary>Show as table</summary><table class="table table-sm"><thead><tr><th scope="col"></th>${c.series.map((s) => html`<th scope="col" class="num">${s.name}</th>`)}</tr></thead><tbody>${c.labels.map((l, i) => html`<tr><th scope="row">${l}</th>${c.series.map((s) => html`<td class="num">${figure(s.values[i], s.values)}</td>`)}</tr>`)}</tbody></table></details></div></section>`;
}

/** Links between the central dashboard and its detailed parts */
export function dashboardTabs() {
  const tabs = [['dashboard', 'Overview', []], ['inventory', 'Inventory', ['assets.view', 'stock.view']], ['tickets/dashboard', 'Tickets', ['tickets.create', 'tickets.view', 'tickets.work', 'tickets.assign', 'tickets.inventory']],
    ['maintenance/dashboard', 'Maintenance', ['maintenance.view', 'maintenance.manage', 'maintenance.work']], ['analytics', 'Analytics', ['reports.inventory', 'reports.tickets', 'reports.maintenance']]];
  return html`<nav class="tabs" aria-label="Dashboards">${tabs.filter((t) => !t[2].length || can(...t[2])).map(([path, text]) => html`<a href="/${path}"${route.path === `/${path}` ? html` class="active" aria-current="page"` : ''}>${text}</a>`)}</nav>`;
}
