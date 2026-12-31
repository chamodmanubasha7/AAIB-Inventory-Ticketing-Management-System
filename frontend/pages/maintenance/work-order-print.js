import { dash, fmtDate, fmtDateTime, html, label, setting } from '/assets/js/ui.js';

/** Work order without menu, opened in its own tab for printing */
export default function maintenanceWorkOrderPrintPage({ o }) {
  return {
    title: o.work_order_no,
    bare: true,
    content: html`<div class="paper order"><button type="button" class="btn btn-primary no-print" data-print>Print this work order</button>
<p class="paper-org">${setting('org_name')}</p><h1>Work order ${o.work_order_no}</h1><h2>Maintenance ${o.maintenance_no}, status: ${label(o.status).toLowerCase()}</h2>
<table><tr><th>Asset</th><td>${o.asset_code} – ${o.asset_name}</td><th>Serial number</th><td>${dash(o.serial_number)}</td></tr>
<tr><th>Branch</th><td>${o.branch_name}</td><th>Location</th><td>${dash(o.location_name)}</td></tr>
<tr><th>Type</th><td>${label(o.maintenance_type)}</td><th>Priority</th><td>${label(o.priority)}</td></tr>
<tr><th>Technician</th><td>${dash(o.technician_name)}</td><th>Approved by</th><td>${o.approver_name ? `${o.approver_name}, ${fmtDate(o.approved_at)}` : 'Not approved yet'}</td></tr>
<tr><th>Scheduled</th><td>${fmtDate(o.scheduled_date)}${o.start_time ? `, ${o.start_time.slice(0, 5)}` : ''}</td><th>Expected completion</th><td>${fmtDate(o.expected_completion)}</td></tr>
<tr><th>Started</th><td>${fmtDateTime(o.started_at)}</td><th>Completed</th><td>${fmtDateTime(o.completed_at)}</td></tr>
    </table>
<h3>Problem</h3><div class="box">${o.problem_description}</div><h3>Instructions</h3><div class="box">${o.instructions}</div><h3>Required parts</h3><div class="box">${dash(o.required_parts)}</div><h3>Notes of the technician</h3><div class="box"></div>
<div class="sign"><div>Technician, date</div><div>Verified by, date</div></div></div>`,
  };
}
