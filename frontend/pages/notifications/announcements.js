import { each, emptyState, field, fmtDateTime, html, icon, size } from '/assets/js/ui.js';

export default function notificationsAnnouncementsPage({ branches, roles, sent }) {
  return {
    title: 'Announcements',
    intro: html`<p>An announcement appears in the notifications of every chosen employee. It cannot be taken back.</p>`,
    content: html`<form data-api="POST /announcements" class="panel" data-confirm="Send this announcement now?"><div class="panel-body row g-3">
    ${field('text', 'title', 'Title', null, { required: true, maxlength: 150, col: 'col-12' })}
    ${field('textarea', 'message', 'Message', null, { required: true, maxlength: 500, col: 'col-12', hint: 'Up to 500 characters.' })}
        ${size(branches) ? field('select', 'branch_id', 'Branch', null, { options: branches, empty: 'All branches' }) : ''}
        ${field('select', 'role_id', 'Role', null, { options: roles, empty: 'All roles' })}</div>
    <div class="panel-foot"><button class="btn btn-primary">${icon('megaphone')} Send</button></div></form>
<section class="panel"><header class="panel-head"><h2>Sent announcements</h2></header>
${!size(sent) ? emptyState('Nothing sent yet', '', 'megaphone') : html`<div class="table-responsive"><table class="table"><thead><tr><th scope="col">Announcement</th><th scope="col">To</th><th scope="col" class="num">Recipients</th><th scope="col">Sent</th></tr>
    </thead>
    <tbody>
${each(sent, (s) => html`<tr><td><b>${s.title}</b><span class="sub">${s.message}</span></td><td>${s.branch === 'All' ? 'All branches' : s.branch}<span class="sub">${s.role === 'All' ? 'All roles' : s.role}</span></td><td class="num">${s.recipients}</td><td class="nowrap">${fmtDateTime(s.created_at)}<span class="sub">${s.full_name ?? ''}</span></td></tr>`)}
    </tbody>
    </table>
    </div>`}
    </section>`,
  };
}
