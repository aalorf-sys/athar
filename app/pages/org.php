<?php
/* المرشحون لدى الجمعية: البطاقات الواردة وما قُبل منها. */
$u = need('org');
$g = row('SELECT * FROM orgs WHERE id=?', [$u['org_id']]);
$list = rows("SELECT n.*, o.title, a.name, a.qual, a.major, a.place FROM nominations n JOIN opportunities o ON o.id=n.opp_id JOIN applicants a ON a.id=n.applicant_id WHERE n.org_id=? AND n.status NOT IN ('proposed','app_declined','closed') ORDER BY CASE n.status WHEN 'sent' THEN 0 WHEN 'prelim' THEN 1 WHEN 'interview' THEN 2 WHEN 'evaluated' THEN 3 ELSE 4 END, n.id DESC", [$u['org_id']]);
page_head('المرشحون');
if (setting('gt_on') === '1' && $g && $g['status'] === 'approved') echo '<p><a class="btn sm ghost" href="' . url('gtests') . '">رابط المقاييس الخاص لموظفيكم ومتطوعيكم</a></p>';
if (setting('pool_on') === '1' && $g && $g['status'] === 'approved') echo '<p><a class="btn sm ghost" href="' . url('pool') . '">تصفّح المتقدمين المستوفين (' . count(pool_rows()) . ')</a></p>';
if ($g && $g['status'] !== 'approved') echo '<div class="flash">جمعيتكم ' . h(ORG_STATUS[$g['status']][0]) . '. تصلكم البطاقات بعد اعتمادها ونشر فرصكم.</div>';
if (!$list) echo '<div class="empty"><h2>لا مرشحين بعد</h2><p>تصلكم هنا بطاقات المرشحين لفرصكم المنشورة.</p><p><a class="btn" href="' . url('opp') . '">إضافة فرصة</a></p></div>';
echo '<ul class="list">';
foreach ($list as $n) {
    $masked = $n['status'] === 'sent' || $n['status'] === 'expired' || $n['status'] === 'org_declined';
    $left = $n['status'] === 'sent' ? max(0, (int) setting('sla_org') - days_since($n['sent_at'])) : null;
    echo '<li><a class="row" href="' . url('nom', ['id' => $n['id']]) . '"><span class="t">' . ($masked ? 'مرشح رقم ' . (int) $n['id'] : h($n['name'])) . ' ' . badge(NOM_STATUS[$n['status']][0], NOM_STATUS[$n['status']][1]) . '</span><span class="m">' . h($n['title']) . ' · ' . h($n['qual']) . ' · ' . h($n['major']) . ' · ' . h($n['place']) . ' · المواءمة ' . (float) $n['score'] . ($left !== null ? ' · باقٍ للرد ' . $left . ' يوم' : '') . '</span></a></li>';
}
echo '</ul>';
page_foot();
