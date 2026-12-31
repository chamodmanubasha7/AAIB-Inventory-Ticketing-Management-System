/*
 * Shows pages without loading the whole document again:
 * address -> data from the API + page module -> HTML in <main>.
 */
import { api, ApiError, NO_CONNECTION } from './api.js';
import { auth, toLogin } from './auth.js';
import { drawCharts, removeCharts } from './charts.js';
import { prepareForms } from './forms.js';
import { findRoute } from './routes.js';
import { html, plain, render, resetIds, route, setting } from './ui.js';

const $ = (s, el = document) => el.querySelector(s);
const ICONS = { success: ['success', 'check-circle'], error: ['danger', 'exclamation-circle'], warning: ['warning', 'exclamation-triangle'], info: ['info', 'info-circle'] };
let current = null; // the request of the page being loaded
let shown = ''; // address of the page on the screen
let afterPage = () => {};
/** The address on the screen was changed by a list (see lists.js). */
export const markShown = () => { shown = location.pathname + location.search; };
export const onPage = (fn) => { afterPage = fn; };

export const busy = (on) => document.body.classList.toggle('loading', on);

/** Message above the page */
export function flash(message, level = 'success') {
  const [tone, symbol] = ICONS[level] ?? ICONS.success;
  $('#messages').innerHTML = message ? render(html`<div class="alert alert-${tone} alert-dismissible fade show" role="${level === 'error' ? 'alert' : 'status'}"><i class="bi bi-${symbol}" aria-hidden="true"></i><span>${message}</span><button type="button" class="btn-close position-static" data-bs-dismiss="alert" aria-label="Dismiss"></button></div>`) : '';
}

/** The program of a page. Without a connection the browser only reports a TypeError. */
const load = (file) => import(`/pages/${file}.js`).catch((e) => { throw e instanceof TypeError ? new ApiError(0, NO_CONNECTION) : e; });

/** Loads the data of an address and builds its page, without showing it. */
export async function build(url, signal) {
  const to = findRoute(url.pathname);
  if (!to) throw new ApiError(404, 'The page or record does not exist, or you do not have access to it.');
  const [module, answer] = await Promise.all([load(to.file), to.source === null ? null : api.get(to.source, Object.fromEntries(url.searchParams), signal)]);
  signal?.throwIfAborted();
  Object.assign(route, { path: url.pathname, params: url.searchParams });
  resetIds();
  return module.default(answer?.data ?? {});
}

const problem = (title, text) => ({ title, content: html`<section class="panel"><div class="empty"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><strong>${title}</strong><span>${text}</span><a class="btn btn-primary mt-3" href="/dashboard">Go to the dashboard</a></div></section>` });
function problemPage(e) {
  if (e.status === 403) return problem('You do not have access to this page', 'Your role does not include this permission. Ask an administrator if you need it.');
  if (e.status === 404) return problem('Page not found', 'The page or record does not exist, or you do not have access to it.');
  if (!(e instanceof ApiError)) console.error(e);
  return problem('This page could not be loaded', e instanceof ApiError ? e.message : 'Something went wrong. Please reload the page.');
}

function draw(page) {
  const content = $('#content');
  removeCharts(content);
  const title = plain(page.title);
  document.title = `${title} – ${setting('org_short_name')}`;
  document.body.classList.toggle('bare', page.bare === true); // pages made for printing have no menu
  $('#pageTitle').textContent = title;
  $('#crumbs').innerHTML = route.path === '/dashboard' ? '' : render(html`<nav class="crumbs" aria-label="Breadcrumb"><a href="/dashboard">Dashboard</a>${Array.isArray(page.back) ? html`<a class="back" href="${page.back[0]}">${page.back[1]}</a>` : page.back}<span aria-current="page">${title}</span></nav>`);
  $('#pageHeading').innerHTML = render(html`<h1>${page.title}</h1>${page.intro}`);
  $('.page-actions').innerHTML = render(page.actions);
  $('#page').innerHTML = render(page.content);
  prepareForms(content);
  drawCharts(content);
}

/** Opens an address of this system. how: push (default), replace or none (the address is already right). */
export async function go(target, { how = 'push', message = '', level = 'success', scroll = 0 } = {}) {
  const url = new URL(target, location.origin);
  if (url.pathname === '/') url.pathname = '/dashboard';
  if (auth.user.must_change_password) url.pathname = '/profile/password';
  current?.abort();
  const mine = (current = new AbortController());
  busy(true);
  let page;
  try {
    page = await build(url, mine.signal);
    if (page.redirect) return go(page.redirect, { how, message, level });
  } catch (e) {
    if (mine.signal.aborted) return undefined;
    if (e.status === 401) return toLogin();
    if (e.code === 'password_change_required') { auth.user.must_change_password = 1; return go('/profile/password', { how: 'replace' }); }
    Object.assign(route, { path: url.pathname, params: url.searchParams });
    page = problemPage(e);
  }
  if (how === 'push' && url.href !== location.href) {
    history.replaceState({ scroll: scrollY }, '');
    history.pushState({}, '', url);
  } else if (how !== 'none') history.replaceState({}, '', url);
  markShown();
  draw(page);
  flash(message, level);
  busy(false);
  const goal = url.hash.length > 1 ? document.getElementById(url.hash.slice(1)) : null;
  if (goal) goal.scrollIntoView(); else scrollTo({ top: scroll, behavior: 'instant' });
  if (how === 'push') $('#content').focus({ preventScroll: true }); // so that keyboard and screen reader continue at the new page
  afterPage();
  return undefined;
}

/** The same page with fresh data, e.g. after saving */
export const reload = (options = {}) => go(location.pathname + location.search, { ...options, how: 'none' });

export function startRouter() {
  history.scrollRestoration = 'manual';
  addEventListener('popstate', (e) => {
    if (shown === location.pathname + location.search) return; // only the part after "#" changed
    go(location.href, { how: 'none', scroll: e.state?.scroll ?? 0 });
  });
  document.addEventListener('click', (e) => {
    const a = e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey || a.origin !== location.origin) return;
    if (a.hasAttribute('data-download')) {
      e.preventDefault();
      busy(true);
      api.download(a.href).catch((x) => (x.status === 401 ? toLogin() : flash(x.message, 'error'))).finally(() => busy(false));
      return;
    }
    if (a.target || a.getAttribute('href').startsWith('#') || a.pathname.startsWith('/api/')) return;
    e.preventDefault();
    go(a.href);
  });
  return go(location.href, { how: 'replace' });
}
