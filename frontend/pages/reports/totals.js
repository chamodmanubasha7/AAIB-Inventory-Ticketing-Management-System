import { each, formatValue, html } from '/assets/js/ui.js';

export const isNumber = (column) => ['number', 'money', 'decimal'].includes(column.format);

export const reportTotals = ({ report, sums, text }) => (Object.keys(sums ?? {}).length ? html`<tfoot><tr>${each(report.columns, (c) => html`<td${isNumber(c) ? html` class="num"` : ''}>${sums[c.key] !== undefined ? html`<b>${formatValue(sums[c.key], c.format)}</b>` : c === report.columns[0] ? html`<b>${text}</b>` : ''}</td>`)}</tr></tfoot>` : '');
