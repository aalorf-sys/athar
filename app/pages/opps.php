<?php
/* الفرص الوظيفية: للجمعية فرصها، وللإدارة كل الفرص مع الاعتماد والإغلاق. */
$u = need('org', 'admin', 'staff', 'viewer');
$mine = $u['urole'] === 'org';
if (is_post() && is_staff()) {
    $o = row('SELECT * FROM opportunities WHERE id=?', [(int) post('id')]);
    $to = post('to');
    if ($o && isset(OPP_STATUS[$to])) {
        upd('opportunities', ['status' => $to], 'id=?', [$o['id']]);
        audit('opp_status', 'opportunity', (int) $o['id'], $to);
        if ($to === 'open') foreach (rows('SELECT id FROM users WHERE org_id=? AND active=1', [$o['org_id']]) as $ou) notify((int) $ou['id'], 'اعتُمدت فرصتكم ونُشرت: ' . $o['title'], '', url('opps'));
        flash('تم تحديث حالة الفرصة.');
    }
    go(url('opps', ['st' => get('st')]));
}
$w = ['1=1']; $p = [];
if ($mine) { $w[] = 'o.org_id=?'; $p[] = $u['org_id']; }
if (get('st') !== '' && isset(OPP_STATUS[get('st')])) { $w[] = 'o.status=?'; $p[] = get('st'); }
$list = rows("SELECT o.*, g.name AS org_name, (SELECT COUNT(*) FROM nominations n WHERE n.opp_id=o.id AND n.status='accepted') AS taken FROM opportunities o JOIN orgs g ON g.id=o.org_id WHERE " . implode(' AND ', $w) . ' ORDER BY o.id DESC', $p);
page_head('الفرص الوظيفية');
echo '<form class="filters" method="get"><input type="hidden" name="p" value="opps"><select name="st" aria-label="الحالة"><option value="">كل الحالات</option>';
foreach (OPP_STATUS as $k => $s) echo '<option value="' . $k . '"' . (get('st') === $k ? ' selected' : '') . '>' . h($s[0]) . '</option>';
echo '</select><button class="btn sm ghost">تصفية</button>' . ($mine ? '<a class="btn sm" href="' . url('opp') . '">إضافة فرصة</a>' : '') . '</form>';
if (!$list) echo '<div class="empty"><h2>لا فرص بعد</h2><p>' . ($mine ? 'أضيفوا احتياجكم الوظيفي الأول.' : 'لم تضف الجمعيات فرصًا بهذه الحالة.') . '</p></div>';
echo '<ul class="list">';
foreach ($list as $o) {
    echo '<li><div class="row"><span class="t">' . h($o['title']) . ' ' . badge(OPP_STATUS[$o['status']][0], OPP_STATUS[$o['status']][1]) . '</span><span class="m">' . ($mine ? '' : h($o['org_name']) . ' · ') . h($o['field']) . ' · ' . h($o['place']) . ' · المقاعد: ' . (int) $o['taken'] . ' من ' . (int) $o['seats'] . '</span>';
    echo '<div class="acts" style="margin-top:8px">';
    if ($mine || is_staff()) echo '<a class="btn sm ghost" href="' . url('opp', ['id' => $o['id']]) . '">تعديل</a>';
    if (is_staff()) {
        echo '<a class="btn sm ghost" href="' . url('match', ['opp' => $o['id']]) . '">المواءمة</a>';
        echo '<form method="post" class="rowflex">' . csrf_field() . '<input type="hidden" name="id" value="' . $o['id'] . '">';
        if ($o['status'] === 'pending' || $o['status'] === 'draft') echo '<button class="btn sm" name="to" value="open">اعتماد ونشر</button>';
        if ($o['status'] === 'open') echo '<button class="btn sm ghost" name="to" value="closed" data-confirm="إغلاق الفرصة؟">إغلاق</button>';
        if (in_array($o['status'], ['closed', 'filled'], true)) echo '<button class="btn sm ghost" name="to" value="open">إعادة فتح</button>';
        echo '</form>';
    }
    if ($u['urole'] !== 'viewer') echo '<a class="btn sm ghost" href="' . url('print', ['doc' => 'F03', 'id' => $o['id']]) . '" target="_blank" rel="noopener">طباعة</a>';
    echo '</div></div></li>';
}
echo '</ul>';
page_foot();
