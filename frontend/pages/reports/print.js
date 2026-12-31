import { auth, date, each, formatValue, html, num, setting, size } from '/assets/js/ui.js';
import { isNumber, reportTotals } from '/pages/reports/totals.js';

/** Report without menu, opened in its own tab for printing */
export default function reportPrintPage({ criteria, report, rows, sums, total, truncated }) {
  return {
    title: report.title,
    bare: true,
    content: html`<div class="paper"><button type="button" class="btn btn-primary no-print" data-print>Print this report</button><p class="paper-org">${setting('org_name')}</p><h1>${report.title}</h1>
<p class="meta">${criteria}<br>Created ${date('d M Y, H:i')} by ${auth.user.full_name}</p>
<table><thead><tr>${each(report.columns, (c) => html`<th${isNumber(c) ? html` class="num"` : ''}>${c.heading}</th>`)}</tr></thead>
<tbody>${each(rows, (r) => html`<tr>${each(report.columns, (c) => html`<td${isNumber(c) ? html` class="num"` : ''}>${formatValue(r[c.key], c.format)}</td>`)}</tr>`)}
${size(rows) ? '' : html`<tr><td colspan="${size(report.columns)}">No data for these filters.</td></tr>`}</tbody>${reportTotals({ report, sums, text: truncated ? `Total of all ${num(total)} rows` : 'Total' })}</table>
<p class="meta">${num(size(rows))} ${truncated ? `of ${num(total)} rows. The list is shortened; narrow the filters or use Excel for the rest.` : size(rows) === 1 ? 'row' : 'rows'}</p></div>`,
  };
}
