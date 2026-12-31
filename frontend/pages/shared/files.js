import { each, fileSize, html, icon, postButton, size } from '/assets/js/ui.js';

export function fileList({ area, deleteAsset, files }) {
  return html`<ul class="files">
    ${each(files, (file) => { const url = `/api/files/${area}/${file.id}`; return html`<li>
            <a class="file" href="${url}" ${file.kind === 'image' ? html`target="_blank" rel="noopener"` : 'data-download'}>
                ${file.kind === 'image' ? html`<img src="${url}" alt="" loading="lazy">` : icon('file-earmark-text')}
    <span title="${file.original_name}">${file.original_name}<small>${fileSize(file.size_bytes)}</small></span>
            </a>
            ${deleteAsset ? postButton(`DELETE /assets/${deleteAsset}/files/${file.id}`, 'Remove', 'btn-link btn-sm p-0', `Remove “${file.original_name}”? This cannot be undone.`) : ''}
            </li>`; })}
    </ul>`;
}

/** Panel with the files of a record; nothing when there are none. */
export const filesPanel = (files, area) => size(files) ? html`<section class="panel"><header class="panel-head"><h2>Pictures and documents</h2></header>
    <div class="panel-body">${fileList({ files, area })}</div></section>` : '';
