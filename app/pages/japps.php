<?php
/* المتقدمون على إعلان وظيفة: الاطلاع، والدعوة إلى المقابلة، والقرار مع إبلاغ المتقدم. */
$u = need('org', 'admin', 'staff');
$j = row('SELECT j.*, g.name AS org_name FROM jobs j JOIN orgs g ON g.id=j.org_id WHERE j.id=?', [(int) get('job')]);
if (!$j) fail('الإعلان غير موجود.', 404);
if ($u['urole'] === 'org' && (int) $j['org_id'] !== (int) $u['org_id']) fail('هذا الإعلان ليس لجمعيتكم.', 403);
$can = true;
$back = url('japps', ['job' => $j['id']]);
if (is_post() && $can) {
    $a = row('SELECT * FROM job_apps WHERE id=? AND job_id=?', [(int) post('id'), $j['id']]);
    $act = post('act'); $note = post('note', 600);
    if (!$a) flash('الطلب غير موجود.', 'err');
    elseif ($act === 'invite' && in_array($a['status'], ['new', 'interview'], true)) {
        $at = post('at', 16); $mode = post('mode', 20); $mins = max(5, min(240, (int) ar_digits(post('mins', 3)))); $place = post('place', 200);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $at) || !isset(IV_MODES[$mode])) flash('حدد نوع المقابلة وموعدها.', 'err');
        elseif (workdays_until($at) < IV_NOTICE_WORKDAYS) flash('موعد المقابلة قريب. يجب أن تسبقه الدعوة بثلاثة أيام عمل على الأقل.', 'err');
        elseif ($mode !== 'phone' && $place === '') flash('اكتب مكان المقابلة أو رابطها.', 'err');
        else {
            upd('job_apps', ['status' => 'interview', 'interview_at' => $at, 'interview_mode' => $mode, 'interview_mins' => $mins, 'interview_place' => $place, 'note' => $note, 'invited_at' => now(), 'updated_at' => now()], 'id=?', [$a['id']]);
            $sent = japp_mail($a, 'دعوة إلى مقابلة: ' . $j['title'], 'تدعوك ' . $j['org_name'] . ' إلى مقابلة ' . IV_MODES[$mode] . ' بشأن «' . $j['title'] . "».\nالموعد: " . fmt_date($at, true) . "\nالمدة: " . $mins . ' دقيقة' . ($place !== '' ? "\nالمكان أو الرابط: " . $place : '') . ($note !== '' ? "\n" . $note : ''));
            audit('japp_invite', 'job_app', (int) $a['id']);
            flash('سُجّلت الدعوة. ' . ($sent ? 'أُرسلت إلى بريد المتقدم.' : 'أبلغ المتقدم بها من زر واتساب، وهي ظاهرة له في صفحة متابعة طلبه.'));
        }
    } elseif (in_array($act, ['accept', 'reject'], true) && in_array($a['status'], ['new', 'interview'], true)) {
        if ($act === 'reject' && $note === '') flash('اكتب سبب عدم القبول. يُبلَّغ به المتقدم.', 'err');
        else {
            upd('job_apps', ['status' => $act === 'accept' ? 'accepted' : 'rejected', 'note' => $note, 'decided_at' => now(), 'updated_at' => now()], 'id=?', [$a['id']]);
            $sent = japp_mail($a, 'نتيجة طلبك: ' . $j['title'], $act === 'accept' ? 'مبارك، قُبل طلبك على «' . $j['title'] . '» لدى ' . $j['org_name'] . '.' . ($note !== '' ? "\n" . $note : "\nستتواصل معك الجمعية لاستكمال الإجراءات.") : 'نشكر لك تقدّمك على «' . $j['title'] . '» لدى ' . $j['org_name'] . ". لم يُقبل الطلب هذه المرة.\nالسبب: " . $note);
            audit('japp_' . $act, 'job_app', (int) $a['id']);
            flash('سُجّل القرار. ' . ($sent ? 'أُبلغ المتقدم بالبريد.' : 'أبلغ المتقدم به من زر واتساب، وهو ظاهر له في صفحة متابعة طلبه.'));
        }
    }
    go($back);
}
$list = rows("SELECT * FROM job_apps WHERE job_id=? ORDER BY CASE status WHEN 'interview' THEN 0 WHEN 'new' THEN 1 ELSE 2 END, id DESC", [$j['id']]);
if ($can) audit('japps_view', 'job', (int) $j['id']);
page_head('المتقدمون: ' . $j['title']);
echo '<p class="hint">' . h($j['org_name']) . ' · ' . h(job_type($j['ctype'])) . ' · ' . badge(JOB_STATUS[$j['status']][0], JOB_STATUS[$j['status']][1]) . ' · <a href="' . url('vac') . '">كل الإعلانات</a></p>';
if (!$list) echo '<div class="empty"><h2>لا متقدمين بعد</h2><p>انشروا رابط الإعلان في حساباتكم الرسمية ليصل إلى المهتمين.</p></div>';
foreach ($list as $a) {
    $s = JAPP_STATUS[$a['status']]; $left = iv_days_left($a);
    $files = files_of('japp', (int) $a['id']);
    $track = base_url() . url('jobtrack', ['ref' => $a['ref']]);
    echo '<details class="card"' . ($a['status'] === 'interview' || count($list) === 1 ? ' open' : '') . '><summary><b>' . h($a['name']) . '</b> ' . badge($s[0], $s[1]) . ($left !== null ? ' ' . ($left < 0 ? badge('تجاوزتم مهلة إبلاغه بالنتيجة', 'bad') : badge('باقٍ ' . $left . ' يومًا لإبلاغه بالنتيجة', 'warn')) : '') . '<br><span class="muted sm">' . h($a['qual']) . ' · ' . h($a['major'] ?: 'بلا تخصص') . ' · خبرة ' . (int) $a['exp_years'] . ' سنة · ' . h($a['place']) . ' · ' . fmt_date($a['created_at']) . '</span></summary>';
    echo '<div class="mt">' . kv(['رقم الطلب' => $a['ref'], 'الجوال' => $a['mobile'], 'البريد' => $a['email'], 'نبذة المتقدم' => $a['about'], 'موعد المقابلة' => $a['interview_at'] !== '' ? fmt_date($a['interview_at'], true) . ' · ' . (IV_MODES[$a['interview_mode']] ?? '') . ' · ' . (int) $a['interview_mins'] . ' دقيقة' : '', 'مكانها أو رابطها' => $a['interview_place'], 'الملاحظة أو السبب' => $a['note']]) . '</div>';
    $msg = match ($a['status']) {
        'interview' => 'السلام عليكم ' . $a['name'] . '، ندعوك إلى مقابلة ' . (IV_MODES[$a['interview_mode']] ?? '') . ' بشأن «' . $j['title'] . '» لدى ' . $j['org_name'] . '، موعدها ' . fmt_date($a['interview_at'], true) . '. التفاصيل: ' . $track,
        'accepted' => 'السلام عليكم ' . $a['name'] . '، مبارك، قُبل طلبك على «' . $j['title'] . '» لدى ' . $j['org_name'] . '. التفاصيل: ' . $track,
        'rejected' => 'السلام عليكم ' . $a['name'] . '، نشكر لك تقدّمك على «' . $j['title'] . '» لدى ' . $j['org_name'] . '. لم يُقبل الطلب هذه المرة. السبب والتفاصيل: ' . $track,
        default => 'السلام عليكم ' . $a['name'] . '، وصل طلبك على «' . $j['title'] . '» لدى ' . $j['org_name'] . '. تتابعه من: ' . $track,
    };
    echo '<div class="acts">';
    foreach ($files as $f) echo '<a class="btn sm ghost" target="_blank" rel="noopener" href="' . url('file', ['id' => $f['id']]) . '">السيرة الذاتية</a>';
    if ($can) { $wa = wa_link($a['mobile'], $msg); echo '<a class="btn sm ghost" href="tel:' . h($a['mobile']) . '">اتصال</a>' . ($wa ? '<a class="btn sm ghost" target="_blank" rel="noopener" href="' . h($wa) . '">إبلاغه بواتساب</a>' : ''); }
    echo '</div>';
    if ($can && in_array($a['status'], ['new', 'interview'], true)) {
        echo '<form method="post" class="mt" action="' . $back . '">' . csrf_field() . '<input type="hidden" name="id" value="' . $a['id'] . '"><h3 class="sec">' . ($a['status'] === 'interview' ? 'تعديل موعد المقابلة' : 'دعوة إلى مقابلة') . '</h3><div class="grid g2">' . f_select('mode', 'نوع المقابلة', IV_MODES, $a['interview_mode'], ['id' => 'm' . $a['id']]) . f_input('at', 'الموعد', $a['interview_at'], ['type' => 'datetime-local', 'id' => 't' . $a['id'], 'hint' => 'بعد ثلاثة أيام عمل على الأقل من الدعوة.']) . f_input('mins', 'المدة بالدقائق', (int) $a['interview_mins'] ?: 30, ['inputmode' => 'numeric', 'id' => 'd' . $a['id']]) . f_input('place', 'المكان أو الرابط', $a['interview_place'], ['id' => 'p' . $a['id']]) . '</div>';
        echo f_area('note', 'ملاحظة للمتقدم، أو سبب عدم القبول', '', ['id' => 'n' . $a['id'], 'hint' => 'السبب لازم عند عدم القبول، ويظهر للمتقدم كما تكتبه.']);
        echo '<div class="acts"><button class="btn sm" name="act" value="invite">' . ($a['status'] === 'interview' ? 'حفظ الموعد' : 'إرسال الدعوة') . '</button><button class="btn sm ghost" name="act" value="accept" data-confirm="تأكيد قبول المتقدم؟">قبول</button><button class="btn sm bad" name="act" value="reject" data-confirm="تأكيد عدم القبول وإبلاغ المتقدم بالسبب؟">عدم قبول</button></div></form>';
    }
    echo '</details>';
}
page_foot();
