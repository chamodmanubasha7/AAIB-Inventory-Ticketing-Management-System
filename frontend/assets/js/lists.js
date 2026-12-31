/* Lists: filter, sort and turn pages. Only the list is replaced, so the field being typed in keeps the cursor. */
import { drawCharts, removeCharts } from './charts.js';
import { build, go, markShown } from './router.js';
import { render } from './ui.js';

const $ = (s, el = document) => el.querySelector(s);
const FILTERS = 'section.panel > form.filters';
let turn = 0;

const addressOf = (form) => {
  const q = new URLSearchParams([...new FormData(form)].filter(([, v]) => v !== ''));
  return (form.getAttribute('action') || location.pathname) + (q.size ? `?${q}` : '');
};

async function show(address, replace = false) {
  const filters = $(FILTERS);
  const url = new URL(address, location.origin);
  const box = filters.parentElement;
  const mine = ++turn;
  box.classList.add('refreshing');
  try {
    const page = await build(url);
    const fresh = document.createElement('div');
    fresh.innerHTML = render(page.content);
    const form = $(FILTERS, fresh);
    if (mine !== turn || !filters.isConnected) return;
    if (!form) throw new Error('no list');
    removeCharts(box);
    while (filters.nextSibling) filters.nextSibling.remove();
    while (form.nextSibling) box.append(form.nextSibling);
    const month = $('[name=month]', filters); // the arrows of the calendar change it, too
    if (month) month.value = $('[name=month]', form).value;
    $('.clear-filters', filters).hidden = $('.clear-filters', form).hidden;
    $('.page-actions').innerHTML = render(page.actions); // export links carry the filters
    $('#listStatus').textContent = $('.pager-bar span', box)?.textContent || $('.empty strong', box)?.textContent || '';
    history[replace ? 'replaceState' : 'pushState']({}, '', url);
    markShown();
    drawCharts(box);
  } catch { await go(address, { how: replace ? 'replace' : 'push' }); }
  if (mine === turn) box.classList.remove('refreshing');
}

/** Filter forms and the search field of the top bar: the answer is a page, not a change. */
export function goFilter(form) {
  if (form.matches(FILTERS)) show(addressOf(form)); else go(addressOf(form));
}

/** Loads the list again. FALSE when the page has none. */
export async function refreshList() {
  if (!$(FILTERS)) return false;
  await show(location.href, true);
  return true;
}

export function startLists() {
  let timer;
  document.addEventListener('input', (e) => {
    const form = e.target.closest(FILTERS);
    if (!form || e.target.type !== 'search') return;
    clearTimeout(timer);
    timer = setTimeout(() => form.isConnected && show(addressOf(form), true), 350);
  });
  // Before the router sees the click
  document.addEventListener('click', (e) => {
    const a = e.target.closest('a.sort, .pagination a, a.clear-filters, a.cal-nav');
    const filters = a && $(FILTERS, a.closest('#page') ?? undefined);
    if (!filters?.parentElement.contains(a) || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    clearTimeout(timer);
    if (a.classList.contains('clear-filters')) filters.querySelectorAll('input:not([type=hidden]),select').forEach((i) => { i.value = ''; });
    show(a.href);
  }, true);
}
