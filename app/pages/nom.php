<?php
/* بطاقة الترشيح: محجوبة الهوية حتى القبول المبدئي، ثم المقابلة وتقييمها والقرار. */
$u = need('org', 'admin', 'staff');
$n = row('SELECT * FROM nominations WHERE id=?', [(int) get('id')]);
if (!$n) fail('الترشيح غير موجود.', 404);
$isOrg = $u['urole'] === 'org';
if ($isOrg && ((int) $n['org_id'] !== (int) $u['org_id'] || in_array($n['status'], ['proposed', 'app_declined', 'closed'], true))) fail('هذه البطاقة ليست متاحة لكم.', 403);
$a = row('SELECT * FROM applicants WHERE id=?', [$n['applicant_id']]);
$o = row('SELECT * FROM opportunities WHERE id=?', [$n['opp_id']]);
$g = row('SELECT * FROM orgs WHERE id=?', [$n['org_id']]);
$criteria = setting_list('criteria');
$back = url('nom', ['id' => $n['id']]);

if (is_post()) {
    $act = post('act'); $st = $n['status']; $aid = (int) $a['id'];
    $upd = fn(array $d) => upd('nominations', $d + ['updated_at' => now()], 'id=?', [$n['id']]);
    if ($act === 'prelim' && $st === 'sent' && $isOrg) {
        $upd(['status' => 'prelim', 'org_at' => now()]);
        notify((int) $a['user_id'], 'قبلتك جمعية مبدئيًا لفرصة: ' . $o['title'], 'بيانات التواصل متاحة الآن في ترشيحاتك.', url('mynoms'));
        notify_staff('قبول مبدئي: ' . $a['name'], $g['name'] . ' · ' . $o['title'], $back);
        audit('nom_prelim', 'nomination', (int) $n['id']);
        flash('تم القبول المبدئي. بيانات التواصل مكشوفة الآن للطرفين.');
    } elseif ($act === 'decline' && $st === 'sent' && $isOrg) {
        if (post('reason', 250) === '') flash('اكتب سبب الاعتذار.', 'err');
        else { $upd(['status' => 'org_declined', 'org_at' => now(), 'decline_reason' => post('reason', 250)]); notify_staff('اعتذرت جمعية عن مرشح', $g['name'] . ' · ' . $o['title'], url('applicant', ['id' => $aid])); flash('سُجّل الاعتذار.'); }
    } elseif ($act === 'schedule' && in_array($st, ['prelim', 'interview'], true)) {
        $at = post('at', 16);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $at)) flash('حدد موعد المقابلة.', 'err');
        else { $upd(['status' => 'interview', 'interview_at' => str_replace('T', ' ', $at), 'interview_place' => post('place', 200)]); notify((int) $a['user_id'], 'حُدد موعد مقابلتك: ' . str_replace('T', ' ', $at), post('place', 200), url('mynoms')); flash('حُفظ موعد المقابلة وأُبلغ المتقدم.'); }
    } elseif ($act === 'evaluate' && in_array($st, ['prelim', 'interview', 'evaluated'], true)) {
        $sc = []; foreach ($criteria as $i => $c) $sc[$c] = max(1, min(5, (int) post('c' . $i)));
        $total = $sc ? round(array_sum($sc) / (count($sc) * 5) * 100, 1) : 0;
        ins('interviews', ['nomination_id' => $n['id'], 'scores' => json_encode($sc, JSON_UNESCAPED_UNICODE), 'total' => $total, 'recommend' => in_array(post('recommend'), ['accept', 'reserve', 'reject'], true) ? post('recommend') : 'reserve', 'notes' => post('notes', 1000), 'evaluator' => post('evaluator', 150) ?: $u['name'], 'user_id' => $u['id'], 'created_at' => now()]);
        $upd(['status' => 'evaluated']);
        audit('interview_eval', 'nomination', (int) $n['id'], (string) $total);
        flash('حُفظ تقييم المقابلة: ' . $total . '%.');
    } elseif ($act === 'accept' && $st === 'evaluated') {
        $upd(['status' => 'accepted', 'decided_at' => now()]);
        foreach (rows("SELECT n.id, n.org_id FROM nominations n WHERE n.applicant_id=? AND n.id<>? AND n.status IN ('" . implode("','", NOM_ACTIVE) . "')", [$aid, $n['id']]) as $x) {
            upd('nominations', ['status' => 'closed', 'updated_at' => now()], 'id=?', [$x['id']]);
            foreach (rows('SELECT id FROM users WHERE org_id=? AND active=1', [$x['org_id']]) as $ou) notify((int) $ou['id'], 'أُغلق ترشيح لقبول صاحبه في جهة أخرى', '', url('org'));
        }
        if ((int) val("SELECT COUNT(*) FROM nominations WHERE opp_id=? AND status='accepted'", [$o['id']]) >= (int) $o['seats']) upd('opportunities', ['status' => 'filled'], 'id=?', [$o['id']]);
        notify((int) $a['user_id'], 'مبارك: قُبلت في فرصة ' . $o['title'], $g['name'], url('mynoms'));
        notify_staff('قرار قبول: ' . $a['name'], $g['name'] . ' · ' . $o['title'], $back);
        audit('nom_accept', 'nomination', (int) $n['id']);
        flash('سُجّل قرار القبول.');
    } elseif ($act === 'reject' && in_array($st, ['prelim', 'interview', 'evaluated'], true)) {
        if (post('reason', 250) === '') flash('اكتب سبب الاعتذار.', 'err');
        else { $upd(['status' => 'rejected', 'decided_at' => now(), 'decline_reason' => post('reason', 250)]); notify((int) $a['user_id'], 'اعتذرت الجمعية عن فرصة: ' . $o['title'], 'يبقى ملفك متاحًا للترشيح لفرص أخرى.', url('mynoms')); notify_staff('اعتذار بعد المقابلة: ' . $a['name'], $g['name'], url('applicant', ['id' => $aid])); flash('سُجّل الاعتذار.'); }
    } elseif ($act === 'cancel' && is_staff() && in_array($st, NOM_ACTIVE, true)) {
        $upd(['status' => 'closed', 'decline_reason' => 'أُلغي من المنسق']); audit('nom_cancel', 'nomination', (int) $n['id']); flash('أُلغي الترشيح.');
    }
    refresh_applicant($aid);
    go($back);
}

$st = $n['status'];
$masked = $isOrg && in_array($st, ['sent', 'expired', 'org_declined'], true);
$res = adopted_results((int) $a['id']);
$detail = json_decode((string) $n['detail'], true) ?: [];
$iv = row('SELECT * FROM interviews WHERE nomination_id=? ORDER BY id DESC', [$n['id']]);
if ($isOrg) audit('card_view', 'nomination', (int) $n['id'], $masked ? 'masked' : 'open');
page_head($masked ? 'بطاقة مرشح رقم ' . (int) $n['id'] : $a['name']);
if ($isOrg) { echo watermark(); audit('nom_view', 'nomination', (int) $n['id']); }
echo '<div class="card"><div class="rowflex"><h2 style="margin:0">' . h($o['title']) . '</h2><span class="right">' . badge(NOM_STATUS[$st][0], NOM_STATUS[$st][1]) . '</span></div><p class="m muted">' . h($g['name']) . ' · ' . h($o['field']) . ' · ' . h($o['place']) . '</p>';
echo kv(['الاسم' => $masked ? ['<span class="masked">يظهر بعد القبول المبدئي</span>'] : $a['name'], 'الجوال' => $masked ? ['<span class="masked">محجوب</span>'] : $a['mobile'], 'البريد' => $masked ? '' : $a['email'], 'المؤهل' => $a['qual'], 'التخصص' => $a['major'], 'مكان السكن' => $a['place'], 'سنوات الخبرة' => (string) (int) $a['exp_years'], 'المهارات' => $a['skills'], 'الجنس' => $a['gender'], 'سبب الاعتذار' => $n['decline_reason']]);
echo '</div>';
echo '<div class="card"><h2>نقاط المواءمة: ' . (float) $n['score'] . ' من 100</h2><div class="scores">';
foreach (MATCH_LABELS as $k => $lab) { $w = max(1, (float) setting('w_' . $k)); $v = (float) ($detail[$k] ?? 0); echo '<div><span>' . h($lab) . '</span><span class="bar"><i style="width:' . min(100, round($v / $w * 100)) . '%"></i></span><span>' . $v . '/' . (int) $w . '</span></div>'; }
echo '</div></div>';
if ($res) {
    echo '<div class="card"><h2>نتائج المقاييس المعتمدة</h2><p class="hint">نتائج استرشادية ترجّح ولا تستبعد.</p>';
    foreach ($res as $tool => $r) {
        $mx = dim_max($tool); arsort($r['scores']); $first = array_key_first($r['scores']);
        echo '<b>' . h(TOOLS[$tool]['name']) . '</b> <span class="muted sm">' . h(TOOLS[$tool]['what']) . ' · <span dir="ltr">' . h($r['top']) . '</span></span><div class="scores" style="margin-bottom:12px">';
        foreach (TOOLS[$tool]['dims'] as $d => $lab) echo '<div class="' . ($d === $first ? 'top' : '') . '"><span>' . h($lab) . ' (' . $d . ')</span><span class="bar"><i style="width:' . round(($r['scores'][$d] ?? 0) / $mx[$d] * 100) . '%"></i></span><span>' . (float) ($r['scores'][$d] ?? 0) . '</span></div>';
        echo '</div>';
    }
    echo '</div>';
}
if (!$masked) {
    $files = files_of('applicant', (int) $a['id']);
    if ($files) { echo '<div class="card"><h2>المستندات</h2><ul class="list">'; foreach ($files as $f) echo '<li><a class="row" href="' . url('file', ['id' => $f['id']]) . '" target="_blank" rel="noopener"><span class="t">' . h(FILE_KINDS[$f['kind']] ?? $f['kind']) . '</span><span class="m">' . h($f['orig_name']) . '</span></a></li>'; echo '</ul></div>'; }
    $wa = wa_link($a['mobile'], 'السلام عليكم ' . $a['name'] . '، معكم ' . $g['name'] . ' بخصوص فرصة «' . $o['title'] . '».');
    echo '<div class="acts" style="margin:0 0 14px"><a class="btn sm ghost" href="tel:' . h($a['mobile']) . '">اتصال بالمرشح</a>' . ($wa ? '<a class="btn sm ghost" href="' . h($wa) . '" target="_blank" rel="noopener">واتساب</a>' : '') . '</div>';
}
if ($iv) {
    echo '<div class="card"><h2>تقييم المقابلة: ' . (float) $iv['total'] . '%</h2><div class="scores">';
    foreach (json_decode((string) $iv['scores'], true) ?: [] as $c => $v) echo '<div><span>' . h($c) . '</span><span class="bar"><i style="width:' . ((int) $v * 20) . '%"></i></span><span>' . (int) $v . '/5</span></div>';
    echo '</div><p class="hint">المقيّم: ' . h($iv['evaluator']) . ' · ' . fmt_date($iv['created_at']) . ($iv['notes'] ? ' · ' . h($iv['notes']) : '') . '</p></div>';
}
if ($n['interview_at']) echo '<div class="card"><h2>موعد المقابلة</h2><p>' . fmt_date($n['interview_at'], true) . ($n['interview_place'] ? ' · ' . h($n['interview_place']) : '') . '</p></div>';

$can = $isOrg || is_staff();
if ($st === 'sent' && $isOrg) {
    echo '<form method="post" class="card">' . csrf_field() . '<h2>ردّكم على البطاقة</h2><p class="hint">بالقبول المبدئي تُكشف بيانات التواصل للطرفين، ثم تحددون موعد المقابلة.</p>' . f_input('reason', 'سبب الاعتذار، إن اعتذرتم', '') . '<div class="sticky-acts"><button class="btn" name="act" value="prelim">قبول مبدئي</button><button class="btn ghost" name="act" value="decline">اعتذار</button></div></form>';
}
if ($can && in_array($st, ['prelim', 'interview'], true)) {
    echo '<form method="post" class="card">' . csrf_field() . '<h2>موعد المقابلة</h2><div class="grid g2">' . f_input('at', 'التاريخ والوقت', $n['interview_at'] ? str_replace(' ', 'T', $n['interview_at']) : '', ['type' => 'datetime-local', 'required' => true]) . f_input('place', 'المكان أو رابط الاجتماع', $n['interview_place']) . '</div><button class="btn" name="act" value="schedule">حفظ الموعد</button></form>';
}
if ($can && in_array($st, ['prelim', 'interview', 'evaluated'], true)) {
    echo '<form method="post" class="card">' . csrf_field() . '<h2>' . ($iv ? 'إعادة تقييم المقابلة' : 'تقييم المقابلة') . '</h2><p class="hint">من 1 (ضعيف) إلى 5 (ممتاز).</p>';
    foreach ($criteria as $i => $c) echo f_select('c' . $i, $c, ['1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => '5'], '3', ['noblank' => true]);
    echo f_select('recommend', 'التوصية', ['accept' => 'يُقبل', 'reserve' => 'احتياط', 'reject' => 'يُعتذر عنه'], 'accept', ['noblank' => true]) . f_input('evaluator', 'اسم المقيّم', $u['name']) . f_area('notes', 'ملاحظات', '') . '<button class="btn" name="act" value="evaluate">حفظ التقييم</button></form>';
}
if ($can && in_array($st, ['prelim', 'interview', 'evaluated'], true)) {
    echo '<form method="post" class="card">' . csrf_field() . '<h2>القرار</h2>' . ($st !== 'evaluated' ? '<p class="hint">يتاح القبول بعد حفظ تقييم المقابلة.</p>' : '') . f_input('reason', 'سبب الاعتذار، إن اعتُذر عنه', '') . '<div class="acts">' . ($st === 'evaluated' ? '<button class="btn" name="act" value="accept" data-confirm="تأكيد قبول المرشح؟ ستُغلق ترشيحاته الأخرى.">قبول المرشح</button>' : '') . '<button class="btn ghost" name="act" value="reject">اعتذار</button></div></form>';
}
echo '<div class="card"><h2>الوثائق</h2><div class="acts" style="margin:0">';
if (!$masked) echo '<a class="btn sm ghost" target="_blank" rel="noopener" href="' . url('print', ['doc' => 'F04', 'id' => $n['id']]) . '">نموذج تقييم المقابلة</a>';
if (in_array($st, ['evaluated', 'accepted'], true)) echo '<a class="btn sm ghost" target="_blank" rel="noopener" href="' . url('print', ['doc' => 'F05', 'id' => $n['id']]) . '">نموذج الترشيح والقبول</a>';
if (is_staff()) {
    echo '<a class="btn sm ghost" target="_blank" rel="noopener" href="' . url('print', ['doc' => 'L01', 'id' => $n['id']]) . '">خطاب ترشيح</a>';
    if ($st === 'accepted') echo '<a class="btn sm ghost" target="_blank" rel="noopener" href="' . url('print', ['doc' => 'L03', 'id' => $n['id']]) . '">خطاب قبول</a>';
    echo '<a class="btn sm ghost" href="' . url('applicant', ['id' => $a['id']]) . '">ملف المتقدم</a>';
}
echo '</div>';
if (is_staff() && in_array($st, NOM_ACTIVE, true)) {
    $wa = wa_link($g['rec_mobile'], 'السلام عليكم، لديكم بطاقة مرشح لفرصة «' . $o['title'] . '» تنتظر ردّكم: ' . base_url() . $back);
    echo '<form method="post" class="acts">' . csrf_field() . ($wa ? '<a class="btn sm ghost" href="' . h($wa) . '" target="_blank" rel="noopener">تذكير مسؤول التوظيف بواتساب</a>' : '') . '<button class="btn sm bad" name="act" value="cancel" data-confirm="إلغاء هذا الترشيح؟">إلغاء الترشيح</button></form>';
}
echo '</div>';
page_foot();
