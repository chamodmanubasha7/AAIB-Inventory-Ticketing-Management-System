/* Start of the signed-in part: load the user, put the parts of the frame together, open the page. */
import { ApiError } from './api.js';
import { auth, can, loadUser, setting, toLogin } from './auth.js';
import { startForms } from './forms.js';
import { startLists } from './lists.js';
import { loadNotes, loadNotesSoon, showCount, startNotifications } from './notifications.js';
import { onPage, startRouter } from './router.js';
import { avatar, date, render } from './ui.js';

const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];

/** Puts the files of /components where the page asks for them: <div data-component="sidebar"> */
async function loadComponents() {
  for (let places = $$('[data-component]'); places.length; places = $$('[data-component]')) {
    await Promise.all(places.map(async (place) => {
      const r = await fetch(`/components/${place.dataset.component}.html`);
      if (!r.ok) throw new Error(`Component ${place.dataset.component} is missing`);
      place.outerHTML = await r.text();
    }));
  }
}

/** Names, picture and menu entries of the signed-in user */
function fillFrame() {
  const values = { ...auth.settings, year: date('Y'), user_name: auth.user.full_name, role_name: auth.user.role_name };
  $$('[data-text]').forEach((el) => { el.textContent = values[el.dataset.text] ?? ''; });
  $('#userAvatar').innerHTML = render(avatar(auth.user));
  const logo = setting('logo_file');
  $('#brandLogo').hidden = !logo;
  $('#brandMark').hidden = !!logo;
  if (logo) $('#brandLogo').src = `/api/files/logo?v=${logo}`;
  $$('#sidebar [data-needs]').forEach((a) => { a.hidden = !can(...a.dataset.needs.split(',')); });
  $$('#sidebar .nav-title').forEach((title) => { // a heading without entries is hidden, too
    let next = title.nextElementSibling;
    while (next && !next.matches('.nav-title') && next.hidden) next = next.nextElementSibling;
    title.hidden = !next || next.matches('.nav-title');
  });
  showCount(auth.unread);
}

/** The longest entry that fits the address is the current page, so "stock/low" wins over "stock". */
function markMenu() {
  const links = $$('#sidebar .nav-scroll a');
  const fits = links.filter((a) => `${location.pathname}/`.startsWith(`${a.pathname}/`)).sort((a, b) => b.pathname.length - a.pathname.length)[0];
  links.forEach((a) => {
    a.classList.toggle('active', a === fits);
    if (a === fits) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
  });
  fits?.scrollIntoView({ block: 'nearest' });
}

function startMenu() {
  const set = (open) => {
    document.body.classList.toggle('menu-open', open);
    $('.menu-btn').setAttribute('aria-expanded', String(open));
  };
  $('.menu-btn').addEventListener('click', () => set(!document.body.classList.contains('menu-open')));
  $('.backdrop').addEventListener('click', () => set(false));
  document.addEventListener('keydown', (e) => e.key === 'Escape' && set(false));
  return () => set(false);
}

try {
  await Promise.all([loadUser(), loadComponents()]);
  fillFrame();
  const closeMenu = startMenu();
  onPage(() => {
    closeMenu();
    markMenu();
    $$('.topbar .show').forEach((el) => bootstrap.Dropdown.getInstance(el)?.hide());
    loadNotesSoon();
  });
  startLists();
  startForms({ onUser: fillFrame, onNotes: loadNotes });
  startNotifications();
  addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); }); // e.g. "back" after logging out
  await startRouter();
  document.body.classList.remove('starting');
} catch (e) {
  if (e.status === 401) toLogin();
  else {
    if (!(e instanceof ApiError)) console.error(e);
    $('#startProblem').hidden = false;
    $('#startWait').hidden = true;
    $('#startText').textContent = e instanceof ApiError ? e.message : 'The page could not be loaded. Please reload it.';
  }
}
