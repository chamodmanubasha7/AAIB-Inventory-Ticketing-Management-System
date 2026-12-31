<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title><?= esc($subject) ?></title></head>
<body style="margin:0;padding:0;background:#f5f7fa;font-family:'Segoe UI',Arial,sans-serif;color:#14233d">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f7fa"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border:1px solid #e3e7ee;border-radius:12px">
<tr><td style="background:#14233d;color:#ffffff;padding:18px 28px;border-radius:12px 12px 0 0;font-size:16px;font-weight:600"><?= esc(setting('org_name')) ?><br><span style="font-size:12px;font-weight:400;color:#c3cde0"><?= esc(setting('system_name')) ?></span></td></tr>
<tr><td style="padding:26px 28px 8px"><h1 style="margin:0 0 14px;font-size:19px;line-height:1.35"><?= esc($subject) ?></h1>
<?php foreach (preg_split('/\n\s*\n/', $text) as $p): ?><p style="margin:0 0 14px;font-size:15px;line-height:1.55"><?= nl2br(esc(trim($p))) ?></p><?php endforeach ?></td></tr>
<?php if ($link): ?><tr><td style="padding:4px 28px 18px"><a href="<?= esc($link, 'attr') ?>" style="display:inline-block;background:#1f5fc6;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:8px;font-size:15px;font-weight:600"><?= esc($button) ?></a></td></tr><?php endif ?>
<tr><td style="padding:14px 28px 22px;border-top:1px solid #e3e7ee;font-size:12px;line-height:1.6;color:#55617a"><?php if ($reference): ?>Reference: <?= esc($reference) ?><br><?php endif ?><?= esc($date) ?><br>
<?php if ($link): ?>If the button does not work, open: <span style="word-break:break-all"><?= esc($link) ?></span><br><?php endif ?>You must sign in to see the record. This message was sent automatically; you can choose which e-mails you receive under Notifications, E-mail preferences.</td></tr>
</table></td></tr></table></body></html>
