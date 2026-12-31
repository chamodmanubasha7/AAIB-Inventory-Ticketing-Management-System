import { field, html } from '/assets/js/ui.js';

/** Approve or reject: two buttons that send the same note to different addresses */
export const decision = ({ path, heading, help }) => html`<form data-api="POST ${path}/approve" class="panel"><header class="panel-head"><h2>${heading}</h2></header><div class="panel-body row g-3">
    ${field('textarea', 'note', 'Note', null, { col: 'col-12', rows: 2, hint: `${help} A note is required when you reject.` })}
    <div class="col-12 d-flex gap-2"><button class="btn btn-primary">Approve</button><button class="btn btn-outline-danger" data-api="POST ${path}/reject">Reject</button></div></div></form>`;
