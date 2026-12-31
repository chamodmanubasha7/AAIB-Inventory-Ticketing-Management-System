/* Bell in the top bar: refreshed when the menu opens, after each step and once a minute while the page is visible. */
import { api } from './api.js';
import { auth, toLogin } from './auth.js';
import { notificationItems } from '/pages/notifications/items.js';
import { emptyState, render } from './ui.js';

const $ = (s) => document.querySelector(s);
let last = 0;

export function showCount(unread) {
  auth.unread = unread;
  $('#notesCount').textContent = unread > 99 ? '99+' : unread;
  $('#notesCount').hidden = !unread;
}

export async function loadNotes() {
  if (auth.user.must_change_password) return;
  last = Date.now();
  try {
    const { data } = await api.get('/notifications/latest');
    $('#notesList').innerHTML = render(notificationItems(data));
    showCount(data.unread);
  } catch (e) {
    if (e.status === 401) toLogin();
    else $('#notesList').innerHTML = render(emptyState('Notifications could not be loaded', 'Check your connection.', 'wifi-off'));
  }
}

/** After changing the page, but not more often than every ten seconds */
export const loadNotesSoon = () => { if (Date.now() - last > 10000) loadNotes(); };

export function startNotifications() {
  $('#notesButton').addEventListener('show.bs.dropdown', loadNotes);
  setInterval(() => document.visibilityState === 'visible' && loadNotes(), 60000);
}
