<?php
/* ملف المتقدم لدى الإدارة: الفرز، المقاييس ومحاولاتها، المواءمة والترشيح، ومؤشرات الموهبة. */
$u = need('admin', 'staff');
$a = row('SELECT * FROM applicants WHERE id=?', [(int) get('id')]);
if (!$a) fail('المتقدم غير موجود.', 404);
$aid = (int) $a['id']; $back = url('applicant', ['id' => $aid]);

if (is_post()) {
    $act = post('act');
    if ($act === 'screen' && in_array($a['status'], ['pending', 'incomplete', 'ineligible', 'eligible', 'assessed'], true)) {
        $to = post('to'); $note = post('note', 500);
        if (in_array($to, ['eligible', 'incomplete', 'ineligible'], true) && ($to === 'eligible' || $note !== '')) {
            screen_apply($a, $to, $note, $u);
            flash('سُجّلت نتيجة الفرز وأُبلغ المتقدم.');
        } else flash('اكتب السبب عند طلب الاستكمال أو عدم الاستيفاء.', 'err');
    } elseif ($act === 'adopt') {
        $r = row('SELECT * FROM assess_results WHERE id=? AND applicant_id=?', [(int) post('rid'), $aid]);
        if ($r) { upd('assess_results', ['adopted' => 0, 'pinned' => 0], 'applicant_id=? AND tool=?', [$aid, $r['tool']]); upd('assess_results', ['adopted' => 1, 'pinned' => 1, 'review' => 0], 'id=?', [$r['id']]); refresh_applicant($aid); audit('assess_adopt', 'applicant', $aid, $r['tool']); flash('اعتُمدت هذه المحاولة وثُبّتت.'); }
    } elseif ($act === 'unlink') {
        $r = row('SELECT * FROM assess_results WHERE id=? AND applicant_id=?', [(int) post('rid'), $aid]);
        if ($r) { upd('assess_results', ['applicant_id' => 0, 'adopted' => 0, 'pinned' => 0, 'match_how' => '', 'review' => 0], 'id=?', [$r['id']]); readopt($aid, $r['tool']); audit('assess_unlink', 'applicant', $aid, $r['tool']); flash('فُكّ ربط النتيجة، وعادت إلى الوارد غير المطابق.'); }
    } elseif ($act === 'manual' && isset(TOOLS[post('tool')])) {
        $tool = post('tool'); $sc = [];
        foreach (TOOLS[$tool]['dims'] as $d => $_) $sc[$d] = post('d_' . $d, 6);
        $ok = ingest_result($tool, ['email' => $a['email'], 'name' => $a['name'], 'mobile' => $a['mobile']], post('taken', 10) ?: today(), ['scores' => $sc], 'manual');
        flash($ok === 'new' ? 'أُضيفت النتيجة.' : ($ok === 'dup' ? 'هذه النتيجة مسجلة من قبل.' : 'تعذّرت الإضافة. راجع الدرجات.'), $ok === 'new' ? 'ok' : 'err');
    } elseif ($act === 'nominate') {
        $o = row("SELECT * FROM opportunities WHERE id=? AND status='open'", [(int) post('opp')]);
        if (!$o) flash('الفرصة غير منشورة.', 'err');
        elseif (!in_array($a['status'], ['eligible', 'assessed', 'nominated', 'prelim', 'interview', 'evaluated'], true)) flash('لا يُرشَّح المتقدم في حالته الحالية.', 'err');
        elseif (active_noms($aid) >= (int) setting('max_noms')) flash('بلغ المتقدم الحد الأعلى من الترشيحات النشطة.', 'err');
        elseif (val("SELECT COUNT(*) FROM nominations WHERE applicant_id=? AND opp_id=? AND status IN ('" . implode("','", NOM_ACTIVE) . "','accepted')", [$aid, $o['id']])) flash('للمتقدم ترشيح قائم على هذه الفرصة.', 'err');
        else {
            $ms = match_score($a, $o, adopted_results($aid));
            if (!$ms) flash('المتقدم لا يستوفي الشروط الحاجبة لهذه الفرصة.', 'err');
            else { $nid = nominate($a, $o, $ms); audit('nominate', 'nomination', $nid); flash('تم الترشيح. ' . ((int) $a['source_org_id'] === (int) $o['org_id'] && $a['source_org_id'] ? 'أُحيل إلى مقابلة جمعيته مباشرة.' : 'ينتظر موافقة المتقدم قبل بث بطاقته.')); }
        }
    } elseif ($act === 'pin') {
        $pin = (string) random_int(100000, 999999);
        upd('users', ['pass' => password_hash($pin, PASSWORD_DEFAULT)], 'id=?', [$a['user_id']]);
        audit('pin_reset', 'applicant', $aid);
        flash('رمز الدخول الجديد: ' . $pin . ' . أبلغه للمتقدم واطلب منه تغييره.');
    } elseif ($act === 'meta') {
        upd('applicants', ['cohort' => post('cohort', 40), 'updated_at' => now()], 'id=?', [$aid]); flash('حُفظت الدفعة.');
    } elseif ($act === 'withdraw') {
        upd('applicants', ['status' => 'withdrawn', 'screen_note' => post('note', 300), 'updated_at' => now()], 'id=?', [$aid]);
        upd('nominations', ['status' => 'closed', 'updated_at' => now()], "applicant_id=? AND status IN ('" . implode("','", NOM_ACTIVE) . "')", [$aid]);
        audit('withdraw', 'applicant', $aid); flash('سُجّل انسحاب المتقدم.');
    }
    go($back);
}

audit('profile_view', 'applicant', $aid);
$hide = results_hidden($a['status']); $opps = [];
$res = $hide ? [] : adopted_results($aid);
$files = files_of('applicant', $aid);
$org = $a['source_org_id'] ? row('SELECT id, name FROM orgs WHERE id=?', [$a['source_org_id']]) : null;
page_head($a['name']);
echo '<div class="card"><div class="rowflex">' . app_badge($a['status']) . ($a['track'] === 'direct' ? badge('ترشيح الجمعية مباشرة') : badge('ترشح فردي')) . '<span class="right muted sm">سُجّل ' . fmt_date($a['created_at']) . '</span></div>';
$revs = rows('SELECT r.created_at, g.name AS gname, u.name AS uname FROM reveals r JOIN orgs g ON g.id=r.org_id LEFT JOIN users u ON u.id=r.user_id WHERE r.applicant_id=? ORDER BY r.id DESC', [$aid]);
if ($revs) { echo '<div class="card"><h2>جمعيات اطّلعت على وسيلة التواصل معه</h2><ul>'; foreach ($revs as $r) echo '<li>' . h($r['gname'] . ' · ' . ($r['uname'] ?? '')) . ' · ' . fmt_date($r['created_at'], true) . '</li>'; echo '</ul></div>'; }
$ints = rows('SELECT i.*, g.name AS gname, o.title FROM interests i JOIN orgs g ON g.id=i.org_id LEFT JOIN opportunities o ON o.id=i.opp_id WHERE i.applicant_id=? ORDER BY i.id DESC', [$aid]);
if ($ints) { echo '<div class="card"><h2>جمعيات أبدت اهتمامها به</h2><ul class="list">'; foreach ($ints as $i) echo '<li><span class="row"><span class="t">' . h($i['gname']) . '</span><span class="m">' . h(($i['title'] ? 'للفرصة: ' . $i['title'] . ' · ' : '') . fmt_date($i['created_at'], true) . ($i['note'] !== '' ? ' · ' . $i['note'] : '')) . '</span></span></li>'; echo '</ul><p class="hint">الاهتمام طلب من الجمعية، وليس ترشيحًا. الترشيح يصدر من صفحة المواءمة.</p></div>'; }
echo kv(['الجوال' => $a['mobile'], 'البريد' => $a['email'], 'الجنس' => $a['gender'], 'العمر' => age_of($a['birth']) . ' سنة', 'الجنسية' => $a['nationality'], 'مكان السكن' => $a['place'], 'المؤهل' => $a['qual'], 'التخصص' => $a['major'], 'الجهة التعليمية' => $a['school'], 'سنة التخرج' => $a['grad_year'] ? (string) $a['grad_year'] : '', 'المعدل' => (float) $a['gpa'] > 0 ? (float) $a['gpa'] . ' من ' . (int) $a['gpa_scale'] : '', 'سنوات الخبرة' => (string) (int) $a['exp_years'], 'الخبرات' => $a['exp_text'], 'المهارات' => $a['skills'], 'المجالات المرغوبة' => implode('، ', prefs_of($a)), 'التأمينات الاجتماعية' => $a['gosi'] ? 'مسجل' : 'غير مسجل', 'سجل تجاري' => $a['cr'] ? 'يملك' : 'لا يملك', 'دعم سابق من هدف (تدريب أو دراسة)' => $a['hadaf'] ? 'نعم' : 'لا', 'جدارات' => $a['jadarat'] ? 'مسجل' : 'غير مسجل بعد', 'الجمعية المرشِّحة' => $org['name'] ?? '', 'الدفعة' => $a['cohort'], 'ملاحظة الفرز' => $a['screen_note']]);
$wa = wa_link($a['mobile'], 'السلام عليكم ' . $a['name'] . '، معكم فريق ' . setting('site_name') . '. لديك إجراء ينتظرك: ' . base_url() . 'index.php?p=me');
echo '<div class="acts"><a class="btn sm ghost" href="tel:' . h($a['mobile']) . '">اتصال</a>' . ($wa ? '<a class="btn sm ghost" href="' . h($wa) . '" target="_blank" rel="noopener">واتساب</a>' : '') . '<a class="btn sm ghost" target="_blank" rel="noopener" href="' . url('print', ['doc' => 'F02', 'id' => $aid]) . '">نموذج التسجيل</a>' . ($hide ? '' : '<a class="btn sm ghost" target="_blank" rel="noopener" href="' . url('print', ['doc' => 'R01', 'id' => $aid]) . '">تقرير الملف المهني</a>') . '<a class="btn sm ghost" target="_blank" rel="noopener" href="' . url('print', ['doc' => 'L02', 'id' => $aid]) . '">خطاب إحالة</a></div></div>';

echo '<div class="card"><h2>المستندات</h2>';
if (!$files) echo '<p class="muted">لم يرفع مستندات.</p>';
echo '<ul class="list">';
foreach ($files as $f) echo '<li><a class="row" href="' . url('file', ['id' => $f['id']]) . '" target="_blank" rel="noopener"><span class="t">' . h(FILE_KINDS[$f['kind']] ?? $f['kind']) . '</span><span class="m">' . h($f['orig_name']) . ' · ' . fmt_date($f['created_at']) . '</span></a></li>';
echo '</ul></div>';

if (in_array($a['status'], ['pending', 'incomplete', 'ineligible', 'eligible', 'assessed'], true)) {
    $issues = eligibility_issues($a);
    echo '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="act" value="screen"><h2>الفرز</h2>';
    echo $issues ? '<div class="flash err">تنبيه: ' . h(implode(' ', $issues)) . '</div>' : '<p class="hint">إجاباته في أسئلة الأهلية مستوفية. طابقها على المستندات قبل التأهيل.</p>';
    echo f_area('note', 'السبب أو المطلوب استكماله', $a['status'] === 'pending' ? '' : $a['screen_note'], ['hint' => 'لازم عند طلب الاستكمال أو عدم الاستيفاء، ويصل إلى المتقدم.']);
    echo '<div class="acts"><button class="btn" name="to" value="eligible">مؤهَّل</button><button class="btn ghost" name="to" value="incomplete">مطلوب استكمال</button><button class="btn bad" name="to" value="ineligible" data-confirm="تأكيد عدم الاستيفاء؟">غير مستوفٍ</button></div></form>';
}

if ($hide) { $dn = tests_done($aid); echo '<div class="card"><div class="rowflex"><h2 style="margin:0">المقاييس</h2><span class="right">' . badge('أتمّ ' . $dn . ' من ' . count(TOOLS), $dn >= count(TOOLS) ? 'ok' : 'warn') . '</span></div><p class="hint">يؤدي المتقدم مقاييسه بالتوازي مع الفرز. تظهر نتائجه ومؤشرات موهبته هنا بعد قرار الفرز، حتى لا تؤثر فيه.</p></div>'; }
else {
echo '<div class="card"><h2>المقاييس</h2><p class="hint">تُعتمد أحدث محاولة تلقائيًا. ولك أن تثبّت محاولة سابقة.</p>';
foreach (TOOLS as $tool => $t) {
    $att = rows('SELECT * FROM assess_results WHERE applicant_id=? AND tool=? ORDER BY taken_at DESC, id DESC', [$aid, $tool]);
    echo '<h3 class="sec" style="margin-top:14px">' . h($t['name']) . ' <span class="muted sm">' . h($t['what']) . '</span></h3>';
    if (!$att) { echo '<p class="muted sm">لم تصل نتيجة.</p>'; continue; }
    $mx = dim_max($tool);
    foreach ($att as $r) {
        $sc = json_decode((string) $r['scores'], true) ?: []; arsort($sc); $first = array_key_first($sc);
        echo '<div style="border:1px solid var(--line);border-radius:10px;padding:10px;margin-bottom:8px"><div class="rowflex"><b dir="ltr">' . h($r['top']) . '</b>' . ($r['adopted'] ? badge($r['pinned'] ? 'معتمدة ومثبّتة' : 'معتمدة', 'ok') : badge('محاولة سابقة')) . ($r['review'] ? badge('ربط باسم مقارب: راجعه', 'warn') : '') . '<span class="right muted sm">' . fmt_date($r['taken_at'], true) . ' · ' . h(MATCH_HOW[$r['match_how']] ?? '') . '</span></div>';
        if ($r['adopted']) { echo '<div class="scores">'; foreach ($t['dims'] as $d => $lab) echo '<div class="' . ($d === $first ? 'top' : '') . '"><span>' . h($lab) . ' (' . $d . ')</span><span class="bar"><i style="width:' . round(($sc[$d] ?? 0) / $mx[$d] * 100) . '%"></i></span><span>' . (float) ($sc[$d] ?? 0) . '</span></div>'; echo '</div>'; }
        echo '<form method="post" class="acts" style="margin-top:8px">' . csrf_field() . '<input type="hidden" name="rid" value="' . $r['id'] . '">' . (!$r['adopted'] || $r['review'] ? '<button class="btn sm ghost" name="act" value="adopt">' . ($r['review'] ? 'تأكيد الربط والاعتماد' : 'اعتماد هذه المحاولة') . '</button>' : '') . '<button class="btn sm ghost" name="act" value="unlink" data-confirm="فك ربط هذه النتيجة بالمتقدم؟">ليست له</button></form></div>';
    }
}
if (adopted_results($aid)) echo '<form method="post" action="' . url('report', ['id' => $aid]) . '" class="acts mt">' . csrf_field() . '<a class="btn sm ghost" target="_blank" rel="noopener" href="' . url('report', ['id' => $aid]) . '">تقرير المقاييس PDF</a><button class="btn sm ghost" name="act" value="mail" data-confirm="إرسال التقرير إلى بريد المتقدم؟">إرسال التقرير بالبريد</button></form>';
echo '<details class="mt"><summary>إضافة نتيجة يدويًا</summary><form method="post" class="mt">' . csrf_field() . '<input type="hidden" name="act" value="manual">' . f_select('tool', 'المقياس', array_map(fn($t) => $t['name'], TOOLS), 'holland', ['noblank' => true]) . f_input('taken', 'تاريخ التطبيق', today(), ['type' => 'date']) . '<p class="hint">املأ خانات المقياس المختار فقط: هولاند R I A S E C، دسك D I S C، هيرمان A B C D.</p><div class="grid g3">';
foreach (['R', 'I', 'A', 'S', 'E', 'C', 'D', 'B'] as $d) echo f_input('d_' . $d, 'مجموع ' . $d, '', ['inputmode' => 'decimal']);
echo '</div><button class="btn sm">إضافة</button></form></details></div>';

/* مؤشرات الموهبة ومواضعه في الشبكة */
$opps = rows("SELECT o.*, g.name AS org_name FROM opportunities o JOIN orgs g ON g.id=o.org_id WHERE o.status='open' ORDER BY o.id DESC");
$idx = talent_indices($a, $opps);
echo '<div class="card"><h2>مؤشرات الموهبة</h2><div class="scores">';
foreach (IDX_LABELS as $k => $lab) echo '<div><span>' . h($lab) . '</span><span class="bar"><i style="width:' . (int) ($idx[$k] ?? 0) . '%"></i></span><span>' . ($idx[$k] === null ? 'لا بيانات' : $idx[$k]) . '</span></div>';
echo '</div><div class="tw mt"><table class="tb"><tr><th>الطريقة</th><th>الموضع</th><th>التوجيه</th></tr>';
foreach (NINE as $k => $m) { $pl = nine_place($idx, $k); echo '<tr><td>' . h($m[0]) . '</td><td>' . ($pl ? '<b>' . h(BOXES[$pl[3]][$pl[2]][0]) . '</b><br><span class="muted sm">' . h($m[1][0]) . ' ' . $pl[0] . ' · ' . h($m[2][0]) . ' ' . $pl[1] . '</span>' : '<span class="muted">بيانات ناقصة</span>') . '</td><td class="sm">' . ($pl ? h(BOXES[$pl[3]][$pl[2]][1]) : '') . '</td></tr>'; }
echo '</table></div></div>';
}

/* المواءمة والترشيح */
if (in_array($a['status'], ['eligible', 'assessed', 'nominated', 'prelim', 'interview', 'evaluated'], true)) {
    $sug = [];
    foreach ($opps as $o) { $ms = match_score($a, $o, $res); if ($ms) $sug[] = [$o, $ms]; }
    usort($sug, fn($x, $y) => $y[1]['total'] <=> $x[1]['total']);
    echo '<div class="card"><h2>أنسب الفرص المنشورة</h2>';
    if (count($res) < count(TOOLS)) echo '<p class="hint">لم تكتمل نتائج مقاييسه، فنقاط «توافق المقاييس» ناقصة.</p>';
    if (!$sug) echo '<p class="muted">لا فرص منشورة يستوفي شروطها الحاجبة.</p>';
    echo '<ul class="list">';
    foreach (array_slice($sug, 0, 8) as [$o, $ms]) {
        $parts = []; foreach (MATCH_LABELS as $k => $lab) $parts[] = $lab . ' ' . $ms['detail'][$k];
        echo '<li><div class="row"><span class="t">' . h($o['title']) . ' ' . badge($ms['total'] . ' نقطة', $ms['total'] >= 60 ? 'ok' : '') . ((int) $o['org_id'] === (int) $a['source_org_id'] ? ' ' . badge('جمعيته', 'warn') : '') . '</span><span class="m">' . h($o['org_name']) . ' · ' . h($o['field']) . ' · ' . h($o['place']) . '</span><br><span class="m">' . h(implode(' · ', $parts)) . '</span><form method="post" class="acts" style="margin-top:8px">' . csrf_field() . '<input type="hidden" name="act" value="nominate"><input type="hidden" name="opp" value="' . $o['id'] . '"><button class="btn sm">ترشيح</button></form></div></li>';
    }
    echo '</ul></div>';
}
$noms = rows('SELECT n.*, o.title, g.name AS org_name FROM nominations n JOIN opportunities o ON o.id=n.opp_id JOIN orgs g ON g.id=n.org_id WHERE n.applicant_id=? ORDER BY n.id DESC', [$aid]);
if ($noms) {
    echo '<div class="card"><h2>الترشيحات</h2><ul class="list">';
    foreach ($noms as $n) echo '<li><a class="row" href="' . url('nom', ['id' => $n['id']]) . '"><span class="t">' . h($n['title']) . ' ' . badge(NOM_STATUS[$n['status']][0], NOM_STATUS[$n['status']][1]) . '</span><span class="m">' . h($n['org_name']) . ' · ' . (float) $n['score'] . ' نقطة · ' . fmt_date($n['created_at']) . ($n['decline_reason'] ? ' · ' . h($n['decline_reason']) : '') . '</span></a></li>';
    echo '</ul></div>';
}
echo '<details class="card"><summary>إجراءات أخرى</summary><form method="post" class="mt">' . csrf_field() . f_input('cohort', 'الدفعة', $a['cohort']) . '<div class="acts"><button class="btn sm ghost" name="act" value="meta">حفظ الدفعة</button><button class="btn sm ghost" name="act" value="pin" data-confirm="إعادة ضبط رمز دخول المتقدم؟">إعادة ضبط رمز الدخول</button></div></form>';
if ($a['status'] !== 'withdrawn') echo '<form method="post" class="mt">' . csrf_field() . f_input('note', 'سبب الانسحاب', '') . '<button class="btn sm bad" name="act" value="withdraw" data-confirm="تسجيل انسحاب المتقدم وإغلاق ترشيحاته؟">تسجيل انسحاب</button></form>';
echo '</details>';
page_foot();
