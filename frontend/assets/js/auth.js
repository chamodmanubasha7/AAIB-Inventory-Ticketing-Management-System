/*
 * The signed-in user, as told by GET /api/auth/me. It is kept only in memory.
 *
 * Permissions decide here which buttons and menu entries are shown. That is a convenience:
 * the backend checks every single request again.
 */
import { api } from './api.js';

export const auth = { user: null, permissions: [], branchScope: null, scopeName: '', unread: 0, timezone: 'Asia/Colombo', settings: {} };

/** Fixed lists of values (statuses, types ...), defined in the backend. */
export const cfg = {};

export async function loadUser() {
  const { data } = await api.get('/auth/me');
  Object.assign(auth, { permissions: [], branchScope: null, scopeName: '', unread: 0 }, data);
  Object.assign(cfg, data.lists);
}

export const can = (...permissions) => permissions.some((p) => auth.permissions.includes(p));
export const setting = (name) => auth.settings[name] ?? '';

/** NULL = every branch, otherwise the one branch the user belongs to. */
auth.inScope = (branch) => auth.branchScope === null || Number(branch) === auth.branchScope;

/** After signing in, people return to the page they wanted. */
export function toLogin() {
  const here = location.pathname + location.search;
  location.replace(here === '/' || here === '/dashboard' ? '/login' : `/login?next=${encodeURIComponent(here)}`);
}
