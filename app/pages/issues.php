<?php
/* سجل النسخ المصدَّرة، وأداة التحقق من ملف متداول: إلى مَن صدرت هذه النسخة ومتى؟ */
$u = need('admin');
$found = null; $note = ''; $sha = '';
$show = function (array $rowsI): string {
    $o = '<div class="tw"><table class="tb"><tr><th>المعرّف</th><th>النوع</th><th>المستخدم</th><th>الجهة</th><th>الملف</th><th>الوقت</th><th>العنوان الشبكي</th><th>التفصيل</th></tr>';
    foreach ($rowsI as $i) $o .= '<tr><td dir="ltr"><a href="' . h(url('issues', ['c' => $i['code']])) . '">' . h($i['code']) . '</a></td><td>' . h(ISSUE_KINDS[$i['kind']] ?? $i['kind']) . '</td><td>' . h(($i['uname'] ?? 'محذوف') . ' · ' . (ROLES[$i['urole'] ?? ''] ?? '')) . '</td><td>' . h($i['gname'] ?? 'فريق البرنامج') . '</td><td>' . h($i['filename']) . '</td><td>' . fmt_date($i['created_at'], true) . '</td><td dir="ltr">' . h($i['ip']) . '</td><td>' . h($i['detail']) . '</td></tr>';
    return $o . '</table></div>';
};
$J = 'SELECT i.*, u.name AS uname, u.urole, g.name AS gname FROM issues i LEFT JOIN users u ON u.id=i.user_id LEFT JOIN orgs g ON g.id=i.org_id';

if (is_post() && post('act') === 'verify') {
    $codes = []; $up = $_FILES['f'] ?? null;
    if (preg_match(ISSUE_RE, strtoupper(post('code', 40)), $m)) $codes[] = $m[0];
    if ($up && ($up['error'] ?? 4) === UPLOAD_ERR_OK && $up['size'] <= 40 * 1048576) {
        $bin = (string) file_get_contents($up['tmp_name']); $sha = hash('sha256', $bin);
        $bySha = rows($J . ' WHERE i.sha256=? ORDER BY i.id', [$sha]);
        $codes = array_merge($codes, issue_scan($bin));
        $note = $bySha ? 'البصمة مطابقة حرفيًّا لنسخة مسجَّلة: الملف لم يُعدَّل منذ صدوره.' : 'البصمة لا تطابق نسخة مسجَّلة: الملف عُدّل أو أُعيد حفظه، أو لم يصدر من المنصة.';
        $found = $bySha;
    } elseif ($up && ($up['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) $note = 'تعذّر قراءة الملف، أو حجمه فوق 40 ميغابايت.';
    $codes = array_values(array_unique($codes));
    if ($codes) { $byCode = rows($J . ' WHERE i.code IN (' . implode(',', array_fill(0, count($codes), '?')) . ') ORDER BY i.id', $codes); $ids = array_column($found ?? [], 'id'); foreach ($byCode as $r) if (!in_array($r['id'], $ids)) $found[] = $r; if ($byCode && $sha !== '' && !$bySha) $note .= ' لكن وُجد فيه معرّف نسخة مضمَّن.'; }
    if ($found === null) $found = [];
    audit('issue_verify', 'issue', 0, ($sha !== '' ? substr($sha, 0, 16) . ' ' : '') . implode(' ', $codes) . ' → ' . count($found));
}
$c = get('c', 20); $one = $c !== '' && preg_match(ISSUE_RE, $c) ? rows($J . ' WHERE i.code=?', [$c]) : null;

page_head('سجل النسخ والتحقق');
echo '<form method="post" enctype="multipart/form-data" class="card">' . csrf_field() . '<input type="hidden" name="act" value="verify"><h2>تحقق من ملف متداول</h2><p class="hint">ارفع الملف كما وصلك، أو اكتب المعرّف الظاهر في ختمه (يبدأ بـ ATH). الفحص ثلاثة: البصمة الحرفية، ثم المعرّف المضمَّن في خصائص الملف، ثم الختم الخفي في نصه.</p>'
    . '<label class="fld"><span>الملف</span><input type="file" name="f"></label>' . f_input('code', 'أو معرّف النسخة', '', ['dir' => 'ltr', 'placeholder' => 'ATH-XXXXX-XXXXX']) . '<button class="btn">تحقق</button></form>';
if ($found !== null) {
    echo '<div class="card"><h2>نتيجة التحقق</h2>' . ($sha !== '' ? '<p>بصمة الملف SHA-256: <code dir="ltr" class="sha">' . $sha . '</code></p>' : '') . ($note !== '' ? '<p>' . h($note) . '</p>' : '');
    echo $found ? '<p><b>صدرت هذه النسخة إلى:</b></p>' . $show($found) . (count($found) > 1 ? '<p class="hint">أكثر من قيد: الملف نفسه نُزّل أكثر من مرة بلا ختم يميّز كل نسخة (مرفق PDF مثلًا)، فالمصدر أحد هؤلاء.</p>' : '') : '<div class="empty"><h2>لا قيد مطابق</h2><p>إن كان الملف صورة أو ورقة مصوّرة فاقرأ المعرّف من الختم الظاهر واكتبه في الخانة.</p></div>';
    echo '</div>';
}
if ($one !== null) {
    echo '<div class="card"><h2>النسخة <span dir="ltr">' . h($c) . '</span></h2>';
    if (!$one) echo '<p>لا نسخة بهذا المعرّف.</p>';
    else { $i = $one[0]; echo $show($one) . '<p>البصمة: <code dir="ltr" class="sha">' . h($i['sha256'] ?: 'لا بصمة: وثيقة تُطبع من المتصفح') . '</code> · الحجم: ' . (int) $i['size'] . ' بايت</p>';
        $opens = rows("SELECT a.*, u.name AS uname FROM audit a LEFT JOIN users u ON u.id=a.user_id WHERE a.action='link_open' AND a.entity='issue' AND a.entity_id=? ORDER BY a.id DESC LIMIT 50", [$i['id']]);
        if ($opens) { echo '<h3>فتح روابط هذه النسخة</h3><ul>'; foreach ($opens as $o) echo '<li>' . fmt_date($o['created_at'], true) . ' · ' . h($o['uname'] ?? '') . ' · <span dir="ltr">' . h($o['ip']) . '</span></li>'; echo '</ul>'; } }
    echo '</div>';
}
$k = get('k'); $w = isset(ISSUE_KINDS[$k]) ? ' WHERE i.kind=?' : ''; $list = rows($J . $w . ' ORDER BY i.id DESC LIMIT 200', $w ? [$k] : []);
echo '<h2>آخر النسخ الصادرة</h2><form class="filters" method="get"><input type="hidden" name="p" value="issues"><select name="k" aria-label="النوع"><option value="">كل الأنواع</option>'; foreach (ISSUE_KINDS as $kk => $t) echo '<option value="' . $kk . '"' . ($k === $kk ? ' selected' : '') . '>' . h($t) . '</option>'; echo '</select><button class="btn sm">تصفية</button></form>';
echo $list ? $show($list) : '<div class="empty"><h2>لا نسخ مسجَّلة بعد</h2><p>يُقيَّد هنا كل تصدير وتنزيل وطباعة لبيانات المتقدمين.</p></div>';
echo '<p class="hint">إجمالي النسخ المسجَّلة: ' . (int) val('SELECT COUNT(*) FROM issues') . '. السجل لا يُعدَّل ولا يُحذف من واجهة المنصة.</p>';
page_foot();
