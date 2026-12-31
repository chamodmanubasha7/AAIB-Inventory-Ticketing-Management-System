/*
 * The only place that talks to the backend.
 *
 *   api.get('/assets', { page: 2 })      api.post('/assets', values)
 *   api.put(...)  api.patch(...)         api.delete(...)
 *
 * Every answer has the form { success, message, data }. A call returns that object;
 * any failure throws an ApiError with a message that can be shown to people.
 *
 * The sign-in lives in an HttpOnly session cookie, which scripts cannot read. The browser sends it
 * by itself, because pages and API share one address. Nothing about the sign-in is kept in localStorage.
 */
export const API_BASE_URL = '/api';

export class ApiError extends Error {
  constructor(status, message, code = '', errors = {}) {
    super(message);
    this.status = status; // 0 = no connection
    this.code = code;
    this.errors = errors; // field => message
  }
}

export const NO_CONNECTION = 'The system cannot be reached. Check your connection and try again.';
const MESSAGES = {
  400: 'The request could not be read.', 401: 'Please sign in to continue.', 403: 'You do not have permission to do this.',
  404: 'The record does not exist or you do not have access to it.', 413: 'The files are too large.', 429: 'Too many attempts. Wait a few minutes and try again.',
  503: 'The system is not available right now. Please try again in a moment.',
};

let token = ''; // protects against requests that other websites try to send (CSRF)
const loadToken = async () => { token = (await send('GET', '/app')).data.csrf; };

const query = (values) => {
  const q = new URLSearchParams(Object.entries(values).filter(([, v]) => v !== null && v !== undefined && v !== ''));
  return q.size ? `?${q}` : '';
};

async function send(method, path, values = null, signal = undefined) {
  const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
  let body;
  let verb = method;
  if (method !== 'GET') {
    headers['X-CSRF-TOKEN'] = token;
    if (values instanceof FormData) { // with files; PHP reads those only from POST
      if (method !== 'POST') { values.set('_method', method); verb = 'POST'; }
      body = values;
    } else {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(values ?? {});
    }
  }
  let response;
  let answer = null;
  try {
    response = await fetch(API_BASE_URL + path, { method: verb, headers, body, signal, credentials: 'same-origin', cache: 'no-store' });
  } catch (e) {
    if (e.name === 'AbortError') throw e;
    throw new ApiError(0, NO_CONNECTION);
  }
  try { answer = await response.json(); } catch { /* not JSON: a proxy or server answered instead of the application */ }
  if (response.ok && answer?.success) {
    if (answer.data?.csrf) token = answer.data.csrf;
    return answer;
  }
  throw new ApiError(response.ok ? 500 : response.status, answer?.message || MESSAGES[response.status] || 'Something went wrong. Please try again.', answer?.code, answer?.errors);
}

/** Changes need the CSRF token. It is loaded when it is missing, and once more when it has expired. */
async function change(method, path, values) {
  if (!token) await loadToken();
  try {
    return await send(method, path, values);
  } catch (e) {
    if (e.code !== 'csrf') throw e;
    await loadToken();
    return send(method, path, values);
  }
}

/** Gets a file and hands it to the browser, so that a refusal can be shown as a message. */
async function download(path) {
  let response;
  try { response = await fetch(path, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }); } catch { throw new ApiError(0, NO_CONNECTION); }
  if (!response.ok) {
    const answer = await response.json().catch(() => null);
    throw new ApiError(response.status, answer?.message || MESSAGES[response.status] || 'The file could not be created. Please try again.', answer?.code);
  }
  const header = response.headers.get('Content-Disposition') ?? '';
  const encoded = header.match(/filename\*=UTF-8''([^;]+)/i)?.[1];
  const link = document.createElement('a');
  link.href = URL.createObjectURL(await response.blob());
  link.download = encoded ? decodeURIComponent(encoded) : header.match(/filename="?([^";]+)/i)?.[1] ?? 'download';
  link.click();
  setTimeout(() => URL.revokeObjectURL(link.href), 60000);
}

export const api = {
  get: (path, values = {}, signal = undefined) => send('GET', path + query(values), null, signal),
  post: (path, values) => change('POST', path, values),
  put: (path, values) => change('PUT', path, values),
  patch: (path, values) => change('PATCH', path, values),
  delete: (path, values) => change('DELETE', path, values),
  download,
};
