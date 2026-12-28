<?php
/* المتقدمون المستوفون كما تراهم الجمعيات: بيانات مهنية فقط، بلا وسائل اتصال ولا مرفقات. */
$u = need('org');
$g = row('SELECT * FROM orgs WHERE id=?', [$u['org_id']]);
if (!$g || $g['status'] !== 'approved') fail('تُتاح هذه الصفحة للجمعيات المعتمدة.', 403);
if (setting('pool_on') !== '1') fail('عرض المتقدمين المستوفين غير مفعّل حاليًّا.', 404);
$all = pool_rows(); $byId = []; foreach ($all as $a) $byId[(int) $a['id']] = $a;
$opps = rows("SELECT id, title FROM opportunities WHERE org_id=? AND status='open' ORDER BY id DESC", [$u['org_id']]);
$mine = array_flip(array_map('intval', array_column(rows('SELECT applicant_id FROM interests WHERE org_id=?', [$u['org_id']]), 'applicant_id')));

if (is_post() && post('act') === 'interest') {
    $aid = (int) post('aid'); $opp = (int) post('opp');
    if (!isset($byId[$aid])) { flash('هذا المتقدم لم يعد ضمن القائمة.', 'err'); go(url('pool')); }
    if (isset($mine[$aid])) { flash('سبق أن أبديتم اهتمامكم بهذا المتقدم.', 'err'); go(url('pool')); }
    if ($opp && !in_array($opp, array_map('intval', array_column($opps, 'id')), true)) $opp = 0;
    ins('interests', ['org_id' => (int) $u['org_id'], 'applicant_id' => $aid, 'opp_id' => $opp, 'note' => post('note', 300), 'user_id' => (int) $u['id'], 'created_at' => now()]);
    audit('pool_interest', 'applicant', $aid, 'org ' . (int) $u['org_id']);
    notify_staff('اهتمام من ' . $g['name'] . ' بمتقدم', 'أبدت الجمعية اهتمامها بالمتقدم ' . $byId[$aid]['name'] . '. راجع ملفه وقرّر الترشيح.', url('applicant', ['id' => $aid]));
    flash('سُجّل اهتمامكم وأُبلغ فريق البرنامج. إن رُشّح لكم وصلتكم بطاقته في «المرشحون».');
    go(url('pool'));
}

$fp = get('pl', 80); $fq = get('qual', 30); $fg = get('gender', 10); $ff = get('pref', 80); $fm = get('major', 60);
$list = array_values(array_filter($all, fn($a) => ($fp === '' || $a['place'] === $fp) && ($fq === '' || $a['qual'] === $fq) && ($fg === '' || $a['gender'] === $fg) && ($ff === '' || mb_strpos((string) $a['prefs'], $ff) !== false) && ($fm === '' || mb_strpos((string) $a['major'], $fm) !== false)));
$keep = array_filter(['pl' => $fp, 'qual' => $fq, 'gender' => $fg, 'pref' => $ff, 'major' => $fm], 'strlen');
$per = 30; $pg = max(1, (int) get('pg')); $total = count($list); $page = array_slice($list, ($pg - 1) * $per, $per);
audit('pool_view', 'org', (int) $u['org_id'], count($page) . ' من ' . $total . ($keep ? ' · ' . implode('، ', $keep) : ''));

page_head('المتقدمون المستوفون');
echo watermark();
echo '<p class="hint">بيانات مهنية لغرض التوظيف في البرنامج وحده. لا تُنسخ ولا تُتداول خارج الجمعية، وكل اطّلاع عليها مسجَّل باسم المستخدم. وسائل الاتصال والمرفقات تظهر بعد الترشيح والقبول المبدئي.</p>';
$opt = fn(string $k, string $lab, array $vals, string $cur) => '<select name="' . $k . '" aria-label="' . h($lab) . '"><option value="">' . h($lab) . ': الكل</option>' . implode('', array_map(fn($v) => '<option' . ($cur === $v ? ' selected' : '') . '>' . h($v) . '</option>', $vals)) . '</select>';
$uniq = fn(string $c) => array_values(array_unique(array_filter(array_column($all, $c), 'strlen')));
echo '<form class="filters" method="get"><input type="hidden" name="p" value="pool">' . $opt('pl', 'السكن', $uniq('place'), $fp) . $opt('qual', 'المؤهل', $uniq('qual'), $fq) . $opt('gender', 'الجنس', $uniq('gender'), $fg) . $opt('pref', 'الرغبة', setting_list('fields'), $ff) . '<input type="search" name="major" value="' . h($fm) . '" placeholder="التخصص يحوي" aria-label="التخصص"><button class="btn sm">تصفية</button></form>';
echo '<p class="hint">العدد: ' . $total . '</p>';
if (!$page) echo '<div class="empty"><h2>لا متقدمين مطابقين</h2><p>غيّر التصفية، أو عد لاحقًا.</p></div>';
foreach ($page as $a) {
    $aid = (int) $a['id']; $pre = $a['status'] === 'pending'; $done = tests_done($aid);
    $fits = []; if (!$pre) { $res = adopted_results($aid); foreach (setting_list('fields') as $fd) { $s = assess_fit($res, $fd); if ($s !== null) $fits[$fd] = (int) round($s); } arsort($fits); }
    echo '<div class="card"><h2>' . h(pool_label($a)) . ' ' . badge($pre ? 'قبل الفرز' : 'مستوفٍ', $pre ? 'warn' : 'ok') . (isset($mine[$aid]) ? ' ' . badge('أبديتم اهتمامكم', 'ok') : '') . '</h2>';
    echo kv(array_filter(['المؤهل' => trim($a['qual'] . ' ' . $a['major']), 'السكن' => $a['place'], 'الجنس' => $a['gender'], 'العمر' => age_of($a['birth']) ? age_of($a['birth']) . ' سنة' : '', 'الخبرة' => (int) $a['exp_years'] ? (int) $a['exp_years'] . ' سنة' : 'بلا خبرة', 'المهارات' => $a['skills'], 'الرغبات' => $a['prefs'], 'المقاييس' => $done . ' من ' . count(TOOLS), 'أنسب المجالات' => implode('، ', array_map(fn($k, $v) => $k . ' ' . $v, array_keys(array_slice($fits, 0, 3, true)), array_slice($fits, 0, 3, true)))], 'strlen'));
    if (!isset($mine[$aid])) {
        echo '<details><summary class="btn sm ghost">أبدِ اهتمامك</summary><form method="post" action="' . url('pool') . '">' . csrf_field() . '<input type="hidden" name="act" value="interest"><input type="hidden" name="aid" value="' . $aid . '">';
        if ($opps) echo f_select('opp', 'لأي فرصة؟', array_column($opps, 'title', 'id'), '', ['id' => 'opp' . $aid]);
        echo f_input('note', 'ملاحظة لفريق البرنامج', '', ['id' => 'nt' . $aid]) . '<button class="btn sm">أرسل الاهتمام</button></form></details>';
    }
    echo '</div>';
}
echo pager($total, $per, $pg, $keep);
page_foot();
