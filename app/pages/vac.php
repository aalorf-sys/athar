<?php
/* الوظائف الشاغرة: للجمعية إعلاناتها، ولفريق البرنامج كل الإعلانات مع الاعتماد والنشر والإغلاق. */
$u = need('org', 'admin', 'staff', 'viewer');
$mine = $u['urole'] === 'org';
if (is_post()) {
    $j = row('SELECT * FROM jobs WHERE id=?', [(int) post('id')]);
    $to = post('to');
    if ($j && is_staff() && in_array($to, ['open', 'closed', 'pending'], true)) {
        upd('jobs', ['status' => $to] + ($to === 'open' && $j['published_at'] === '' ? ['published_at' => now()] : []), 'id=?', [$j['id']]);
        audit('job_status', 'job', (int) $j['id'], $to);
        if ($to === 'open') foreach (rows('SELECT id FROM users WHERE org_id=? AND active=1', [$j['org_id']]) as $ou) notify((int) $ou['id'], 'اعتُمد إعلانكم ونُشر: ' . $j['title'], 'انشروا رابطه في حساباتكم الرسمية.', url('vac'));
        flash('تم تحديث حالة الإعلان.');
    } elseif ($j && $mine && (int) $j['org_id'] === (int) $u['org_id'] && $to === 'closed' && $j['status'] === 'open') {
        upd('jobs', ['status' => 'closed'], 'id=?', [$j['id']]); audit('job_status', 'job', (int) $j['id'], 'closed'); flash('أُغلق الإعلان، ولن يستقبل طلبات جديدة.');
    }
    go(url('vac', ['st' => get('st')]));
}
$g = $mine ? row('SELECT * FROM orgs WHERE id=?', [$u['org_id']]) : null;
$w = ['1=1']; $p = [];
if ($mine) { $w[] = 'j.org_id=?'; $p[] = $u['org_id']; }
if (isset(JOB_STATUS[get('st')])) { $w[] = 'j.status=?'; $p[] = get('st'); }
$list = rows("SELECT j.*, g.name AS org_name, (SELECT COUNT(*) FROM job_apps a WHERE a.job_id=j.id) AS apps, (SELECT COUNT(*) FROM job_apps a WHERE a.job_id=j.id AND a.status='new') AS fresh FROM jobs j JOIN orgs g ON g.id=j.org_id WHERE " . implode(' AND ', $w) . ' ORDER BY j.id DESC', $p);
page_head('الوظائف الشاغرة');
echo '<p class="hint">فرص بلا دعم من هدف: تطوع بمكافأة، وعقود جزئية وموسمية، ووظائف مسجلة في التأمينات. تُنشر للجميع في <a href="' . url('jobs') . '" target="_blank" rel="noopener">صفحة الفرص الوظيفية</a> بعد اعتماد المنسق.</p>';
if ($g && $g['status'] !== 'approved') echo '<div class="flash">جمعيتكم ' . h(ORG_STATUS[$g['status']][0]) . '. تُرفع إعلاناتكم للاعتماد بعد اعتماد الجمعية.</div>';
echo '<form class="filters" method="get"><input type="hidden" name="p" value="vac"><select name="st" aria-label="الحالة"><option value="">كل الحالات</option>';
foreach (JOB_STATUS as $k => $s) echo '<option value="' . $k . '"' . (get('st') === $k ? ' selected' : '') . '>' . h($s[0]) . '</option>';
echo '</select><button class="btn sm ghost">تصفية</button>' . ($mine ? '<a class="btn sm" href="' . url('jobedit') . '">إعلان وظيفة</a>' : '') . '</form>';
if (!$list) echo '<div class="empty"><h2>لا إعلانات بعد</h2><p>' . ($mine ? 'أعلنوا عن أول فرصة لديكم.' : 'لم تضف الجمعيات إعلانات بهذه الحالة.') . '</p></div>';
echo '<ul class="list">';
foreach ($list as $j) {
    $flags = is_staff() ? job_flags($j) : [];
    $ended = $j['status'] === 'open' && $j['closes_at'] !== '' && $j['closes_at'] < today();
    echo '<li><div class="row"><span class="t">' . h($j['title']) . ' ' . badge(JOB_STATUS[$j['status']][0], JOB_STATUS[$j['status']][1]) . ($ended ? ' ' . badge('انتهى موعد التقديم', 'warn') : '') . ((int) $j['fresh'] ? ' ' . badge((int) $j['fresh'] . ' طلب جديد', 'warn') : '') . '</span>';
    echo '<span class="m">' . ($mine ? '' : h($j['org_name']) . ' · ') . h(job_type($j['ctype'])) . ' · ' . h($j['place']) . ' · المتقدمون: ' . (int) $j['apps'] . ($j['closes_at'] !== '' ? ' · آخر موعد ' . fmt_date($j['closes_at']) : '') . '</span>';
    if ($flags) echo '<div class="flash err" style="margin:8px 0 0">راجع قبل الاعتماد: قد يتضمن الإعلان شرطًا تمييزيًا («' . h(implode('»، «', $flags)) . '»).</div>';
    echo '<div class="acts" style="margin-top:8px">' . ($u['urole'] === 'viewer' ? '' : '<a class="btn sm ghost" href="' . url('japps', ['job' => $j['id']]) . '">المتقدمون</a>');
    if ($mine || is_staff()) echo '<a class="btn sm ghost" href="' . url('jobedit', ['id' => $j['id']]) . '">تعديل</a>';
    echo '<a class="btn sm ghost" target="_blank" rel="noopener" href="' . url('job', ['id' => $j['id']]) . '">' . ($j['status'] === 'open' ? 'صفحة الإعلان' : 'معاينة') . '</a>';
    if (is_staff() || ($mine && $j['status'] === 'open')) {
        echo '<form method="post" class="rowflex" action="' . url('vac', ['st' => get('st')]) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . $j['id'] . '">';
        if (is_staff() && in_array($j['status'], ['pending', 'draft'], true)) echo '<button class="btn sm" name="to" value="open">اعتماد ونشر</button>';
        if ($j['status'] === 'open') echo '<button class="btn sm ghost" name="to" value="closed" data-confirm="إغلاق الإعلان؟">إغلاق</button>';
        if (is_staff() && $j['status'] === 'closed') echo '<button class="btn sm ghost" name="to" value="open">إعادة نشر</button>';
        echo '</form>';
    }
    echo '</div></div></li>';
}
echo '</ul>';
page_foot();
