import { cfg, entries, field, html, postButton } from '/assets/js/ui.js';

export default function notificationsTemplatePage({ name, preview, slug, t }) {
  return {
    title: name,
    back: ['/notification-settings?view=templates', 'E-mail templates'],
    actions: t.changed ? postButton(`POST /notification-settings/templates/${slug}/reset`, 'Use the original text', 'btn-outline-secondary', 'Replace your text by the original one?') : '',
    content: html`<div class="split"><div>
<form data-api="PUT /notification-settings/templates/${slug}" class="panel"><div class="panel-body row g-3">
    ${field('text', 'subject', 'Subject', t.subject, { required: true, maxlength: 200, col: 'col-12' })}
    ${field('textarea', 'body', 'Text', t.body, { required: true, rows: 9, maxlength: 5000, col: 'col-12', hint: 'Plain text. An empty line starts a new paragraph. The button with the link, the reference and the footer are added automatically.' })}
    </div>
    <div class="panel-foot"><button class="btn btn-primary">Save template</button></div></form>
<section class="panel"><header class="panel-head"><h2>Preview of the saved text</h2></header>
    <div class="panel-body p-0"><iframe class="mail-preview" title="Preview" sandbox="" srcdoc="${preview}"></iframe></div></section>
    </div>
<section class="panel"><header class="panel-head"><h2>Placeholders</h2></header>
    <div class="panel-body"><dl class="facts one">${entries(cfg.emailPlaceholders).map(([p, meaning]) => html`<div><dt>${meaning}</dt><dd><code>{${p}}</code></dd></div>`)}
    </dl></div></section>
    </div>`,
  };
}
