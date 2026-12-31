import { avatar, fmtDateTime, html, size } from '/assets/js/ui.js';
import { fileList } from '/pages/shared/files.js';

export function ticketComment({ c, files }) {
  return html`<article class="comment${c.is_internal ? ' internal' : ''}${c.parent_id ? ' reply' : ''}" id="comment-${c.id}">${avatar({ full_name: c.full_name })}<div><header><b>${c.full_name}</b>${c.role_name}<time>${fmtDateTime(c.created_at)}</time>${c.is_internal ? html`<span class="status status-warn">Internal note</span>` : ''}</header>
    <p class="prose">${c.body}</p>${size(files) ? fileList({ files, area: 'ticket' }) : ''}</div></article>`;
}
