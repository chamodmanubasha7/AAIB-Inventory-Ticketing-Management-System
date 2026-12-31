/* Dates, amounts and names as text. Dates are always those of the server (Sri Lanka), wherever the browser is. */
import { auth, setting } from './auth.js';

const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const two = (n) => String(n).padStart(2, '0');

/** Now, as a Date whose UTC parts are the server's clock. All dates below use that form. */
export function now() {
  const p = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: auth.timezone, hourCycle: 'h23', year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', second: 'numeric' }).formatToParts(new Date()).map((x) => [x.type, Number(x.value)]));
  return new Date(Date.UTC(p.year, p.month - 1, p.day, p.hour, p.minute, p.second));
}

/** "2026-05-31" or "2026-05-31 14:05:00", or a Date */
export function parseDate(text) {
  if (text instanceof Date) return text;
  const [, y, m, d, h = 0, i = 0, s = 0] = String(text).match(/^(\d{4})-(\d\d)-(\d\d)(?:[ T](\d\d):(\d\d)(?::(\d\d))?)?/) ?? [];
  return y ? new Date(Date.UTC(y, m - 1, d, h, i, s)) : null;
}
export const addDays = (day, n) => { const d = new Date(parseDate(day)); d.setUTCDate(d.getUTCDate() + n); return d; };
export const addMonths = (day, n) => { const d = new Date(parseDate(day)); d.setUTCMonth(d.getUTCMonth() + n); return d; };

/** Formats a date: Y m d H i s, j = day, D/l = weekday, N = weekday number (Monday 1), M/F = month, t = days of the month */
export function date(format, day = now()) {
  const d = parseDate(day);
  if (!d) return '';
  const part = {
    Y: d.getUTCFullYear(), m: two(d.getUTCMonth() + 1), d: two(d.getUTCDate()), H: two(d.getUTCHours()), i: two(d.getUTCMinutes()), s: two(d.getUTCSeconds()),
    j: d.getUTCDate(), l: DAYS[d.getUTCDay()], D: DAYS[d.getUTCDay()].slice(0, 3), N: d.getUTCDay() || 7,
    F: MONTHS[d.getUTCMonth()], M: MONTHS[d.getUTCMonth()].slice(0, 3), t: new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0)).getUTCDate(),
  };
  return format.replace(/[YmdHisjlDNFMt]/g, (c) => part[c]);
}
export const today = () => date('Y-m-d');
export const inputTime = (value) => (value ? date('Y-m-d', value) + 'T' + date('H:i', value) : null);
export const fmtDate = (value) => (value ? date('d M Y', value) : '–');
export const fmtDateTime = (value) => (value ? date('d M Y, H:i', value) : '–');

/** Time since a moment in words, e.g. "3 days" */
export function age(from, to = null) {
  const minutes = Math.max(0, Math.floor(((to ? parseDate(to) : now()) - parseDate(from)) / 60000));
  const [n, unit] = minutes < 60 ? [minutes, 'minute'] : minutes < 1440 ? [Math.floor(minutes / 60), 'hour'] : [Math.floor(minutes / 1440), 'day'];
  return `${n} ${unit}${n === 1 ? '' : 's'}`;
}

/** 1234.5 -> "1,235", or with two decimals "1,234.50" */
export const num = (value, decimals = 0) => Number(value ?? 0).toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
export const money = (value) => (value === null || value === undefined || value === '' ? '–' : `${setting('currency')} ${num(value, 2)}`);
export const dash = (value) => (value === null || value === undefined || value === '' ? '–' : value);
export const fileSize = (bytes) => (bytes >= 1048576 ? `${Math.round(bytes / 104857.6) / 10} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
export const cut = (text, length) => { const t = [...String(text ?? '')]; return t.length > length ? `${t.slice(0, length - 1).join('')}…` : t.join(''); };

/** under_maintenance -> Under Maintenance */
export const label = (value) => String(value ?? '').replaceAll('_', ' ').replace(/(^|\s)\S/g, (c) => c.toUpperCase());
/** ['a_b'] -> { a_b: 'A B' }, for select boxes */
export const labels = (values) => Object.fromEntries((values ?? []).map((v) => [v, label(v)]));
export const ucfirst = (text) => text.charAt(0).toUpperCase() + text.slice(1);
export const lcfirst = (text) => text.charAt(0).toLowerCase() + text.slice(1);

/** Values of a report column */
export function formatValue(value, format) {
  if (value === null || value === undefined || value === '') return '–';
  const as = { date: fmtDate, datetime: fmtDateTime, money: (v) => num(v, 2), number: num, decimal: (v) => num(v, 1), label };
  return as[format] ? as[format](value) : String(value);
}
