<?php
/* طابور البريد: يرسل المستحق على دفعات، ويحدّث نفسه حتى يفرغ. */
$u = need('admin', 'staff');
$left = mail_drain(15);
$held = (int) val("SELECT COUNT(*) FROM mailq WHERE sent_at='' AND tries<3 AND send_after>?", [now()]);
$failed = (int) val("SELECT COUNT(*) FROM mailq WHERE sent_at='' AND tries>=3");
$sent = (int) val("SELECT COUNT(*) FROM mailq WHERE sent_at<>''");
$next = (string) val("SELECT MIN(send_after) FROM mailq WHERE sent_at='' AND tries<3 AND send_after>?", [now()]);
if ($left) header('Refresh: 4');
page_head('طابور البريد');
echo '<div class="card">' . kv(['أُرسلت' => (string) $sent, 'تنتظر الإرسال الآن' => (string) $left, 'محجوزة لمهلة التراجع' => $held . ($next ? ' · تُستحق ' . fmt_date($next, true) : ''), 'تعذّر إرسالها' => (string) $failed]);
echo $left ? '<p class="hint">الإرسال جارٍ على دفعات. أبقِ الصفحة مفتوحة، فهي تتحدّث وحدها.</p>' : '<p class="hint">' . ($held ? 'لا مستحق الآن. عُد بعد انتهاء مهلة الحجز، أو يكمل الإرسال مع أي تصفّح لفريق البرنامج.' : 'الطابور فارغ.') . '</p>';
if (setting('mail_on') !== '1' || setting('mail_from') === '') echo '<div class="flash err">البريد غير مفعّل في الإعدادات، فالإشعارات تصل داخل المنصة فقط.</div>';
echo '<div class="acts"><a class="btn ghost" href="' . url('xport') . '">عودة إلى الفرز</a></div></div>';
page_foot();
