<?php
/* إعلان وظيفي عام ونموذج التقدّم عليه. التقديم بلا حساب، ويتابع المتقدم طلبه برقمه وجواله. */
$j = row('SELECT j.*, g.name AS org_name, g.specialty AS org_specialty, g.place AS org_place FROM jobs j JOIN orgs g ON g.id=j.org_id WHERE j.id=?', [(int) get('id')]);
$u = me();
$insider = $u && (is_staff() || ($u['urole'] === 'org' && $j && (int) $u['org_id'] === (int) $j['org_id']));
if (!$j || (!job_live($j) && !$insider)) fail('هذا الإعلان غير متاح. قد يكون أُغلق أو انتهى موعد التقديم عليه.', 404);
$live = job_live($j);
$self = url('job', ['id' => $j['id']]);
$me_app = $u && $u['urole'] === 'applicant' ? row('SELECT * FROM applicants WHERE id=?', [$u['applicant_id']]) : null;
$v = ['name' => $me_app['name'] ?? '', 'mobile' => $me_app['mobile'] ?? '', 'email' => $me_app['email'] ?? '', 'place' => $me_app['place'] ?? '', 'qual' => $me_app['qual'] ?? '', 'major' => $me_app['major'] ?? '', 'exp_years' => $me_app['exp_years'] ?? '', 'about' => ''];
$err = []; $done = null;

if ($live && is_post()) {
    if (post('website') !== '') go(url('jobs'));
    foreach (['name' => 150, 'place' => 80, 'qual' => 30, 'major' => 150, 'about' => 1200] as $k => $n) $v[$k] = post($k, $n);
    $v['mobile'] = norm_mobile(post('mobile', 20)); $v['email'] = norm_email(post('email', 150)); $v['exp_years'] = max(0, min(45, (int) ar_digits(post('exp_years', 2))));
    if ((int) val('SELECT COUNT(*) FROM attempts WHERE ident=? AND ip=? AND created_at>?', ['japp', client_ip(), date('Y-m-d H:i:s', time() - 3600)]) >= 10) $err[] = 'طلبات كثيرة من هذا الاتصال. حاول بعد ساعة.';
    if (count(explode(' ', norm_name($v['name']))) < 3) $err[] = 'اكتب اسمك الثلاثي على الأقل.';
    if ($v['mobile'] === '') $err[] = 'رقم الجوال بصيغة 05XXXXXXXX.';
    if ($v['email'] === '') $err[] = 'أدخل بريدًا إلكترونيًا صحيحًا. يصلك عليه ما يستجد في طلبك.';
    if (!in_array($v['place'], setting_list('places'), true)) $err[] = 'اختر مكان السكن.';
    if (!in_array($v['qual'], array_merge(['دون الثانوية'], QUALS), true)) $err[] = 'اختر أعلى مؤهل.';
    if (post('consent') !== '1') $err[] = 'الموافقة على مشاركة بياناتك مع الجمعية المعلِنة لازمة للتقديم.';
    if (!$err && val('SELECT COUNT(*) FROM job_apps WHERE job_id=? AND mobile=?', [$j['id'], $v['mobile']])) $err[] = 'سبق أن تقدمت على هذه الفرصة بهذا الجوال. تابع طلبك من صفحة «متابعة طلب».';
    if (!$err && (($_FILES['cv']['error'] ?? 4) === UPLOAD_ERR_NO_FILE)) $err[] = 'ارفع سيرتك الذاتية.';
    if (!$err) {
        $ref = japp_ref();
        $id = ins('job_apps', ['job_id' => $j['id'], 'org_id' => $j['org_id'], 'ref' => $ref, 'name' => $v['name'], 'mobile' => $v['mobile'], 'email' => $v['email'], 'place' => $v['place'], 'qual' => $v['qual'], 'major' => $v['major'], 'exp_years' => $v['exp_years'], 'about' => $v['about'], 'status' => 'new', 'note' => '', 'interview_at' => '', 'interview_mode' => '', 'interview_mins' => 0, 'interview_place' => '', 'invited_at' => '', 'decided_at' => '', 'user_id' => (int) ($u['id'] ?? 0), 'consent_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $r = save_upload('cv', 'cv', 'japp', $id);
        if (is_string($r)) { q('DELETE FROM job_apps WHERE id=?', [$id]); $err[] = 'السيرة الذاتية: ' . $r; }
        else {
            ins('attempts', ['ident' => 'japp', 'ip' => client_ip(), 'ok' => 1, 'created_at' => now()]);
            foreach (rows('SELECT id FROM users WHERE org_id=? AND active=1', [$j['org_id']]) as $ou) notify((int) $ou['id'], 'متقدم جديد على: ' . $j['title'], $v['name'], url('japps', ['job' => $j['id']]));
            $app = row('SELECT * FROM job_apps WHERE id=?', [$id]);
            japp_mail($app, 'استلمنا طلبك: ' . $j['title'], 'استلمنا طلبك على «' . $j['title'] . '» لدى ' . $j['org_name'] . ".\nرقم طلبك: " . $ref . "\nتدرس الجمعية الطلبات، ويصلك ما يستجد.");
            $done = $app;
        }
    }
}

$desc = job_type($j['ctype']) . ' لدى ' . $j['org_name'] . ' في ' . $j['place'] . ($j['closes_at'] !== '' ? '. آخر موعد للتقديم ' . fmt_date($j['closes_at']) : '') . '.';
page_head($j['title'], ['desc' => $desc]);
if ($done) {
    echo '<div class="card okbox"><h2>وصل طلبك</h2><p>رقم طلبك:</p><p class="refno" dir="ltr">' . h($done['ref']) . '</p><p>احتفظ بالرقم. تتابع به حالة طلبك مع رقم جوالك، ' . (setting('mail_on') === '1' ? 'ويصلك ما يستجد على بريدك.' : 'فحالة الطلب ونتيجته تظهران في صفحة المتابعة.') . '</p><div class="acts"><a class="btn" href="' . url('jobtrack', ['ref' => $done['ref']]) . '">متابعة طلبي</a><a class="btn ghost" href="' . url('jobs') . '">فرص أخرى</a></div></div>';
    page_foot(); return;
}
if (!$live) echo '<div class="flash">معاينة: هذا الإعلان ' . h(JOB_STATUS[$j['status']][0]) . '، ولا يراه الزوار.</div>';
echo '<div class="card"><div class="rowflex">' . badge(job_type($j['ctype']), $j['ctype'] === 'gosi' ? 'ok' : '') . ($j['closes_at'] !== '' ? '<span class="right muted sm">آخر موعد للتقديم: ' . fmt_date($j['closes_at']) . '</span>' : '') . '</div>';
echo '<p class="hint" style="margin:6px 0 12px">' . h(JOB_TYPES[$j['ctype']][1] ?? '') . '</p>';
echo kv(['الجهة المعلِنة' => $j['org_name'], 'نشاطها' => $j['org_specialty'], 'مقرها' => $j['org_place'], 'موقع العمل' => $j['place'], 'المهنة بحسب التصنيف السعودي الموحد' => $j['occupation'], 'المجال' => $j['field'], 'طبيعة العمل' => $j['work_mode'], 'ساعات العمل' => $j['hours'], 'مدة التعاقد' => $j['duration'], 'العدد المطلوب' => (string) (int) $j['seats'], 'الحد الأدنى للمؤهل' => $j['min_qual'], 'سنوات الخبرة المطلوبة' => (int) $j['exp_years'] ? ar_count((int) $j['exp_years'], 'سنة واحدة', 'سنتان', 'سنوات') : 'لا تُشترط خبرة', 'الأجر أو المكافأة' => $j['pay']]);
echo '</div>';
foreach (['tasks' => 'المهام الوظيفية', 'skills' => 'المهارات المطلوبة', 'benefits' => 'المزايا', 'terms' => 'متطلبات أخرى'] as $k => $lab) if (trim((string) $j[$k]) !== '') echo '<div class="card"><h2>' . $lab . '</h2><p class="pre">' . h($j[$k]) . '</p></div>';
$link = base_url() . $self; $share = $j['title'] . ' — ' . $j['org_name'] . "\n" . $link;
echo '<div class="card"><h2>طريقة التقديم</h2><p>التقديم إلكتروني عبر النموذج أدناه. تُدرس الطلبات على أساس المؤهل والمهارة والخبرة وحدها، دون تمييز بسبب الجنس أو السن أو الإعاقة أو الحالة الاجتماعية. ومن يُدعَ إلى مقابلة يُبلَّغ بنتيجتها خلال ' . IV_RESULT_DAYS . ' يومًا من انعقادها.</p>';
echo '<div class="acts"><a class="btn sm ghost" target="_blank" rel="noopener" href="https://wa.me/?text=' . rawurlencode($share) . '">مشاركة في واتساب</a><a class="btn sm ghost" target="_blank" rel="noopener" href="https://x.com/intent/post?text=' . rawurlencode($share) . '">مشاركة في إكس</a><button type="button" class="btn sm ghost" data-copy="' . h($link) . '">نسخ الرابط</button></div></div>';
if ($live) {
    foreach ($err as $m) echo '<div class="flash err">' . h($m) . '</div>';
    echo '<form method="post" class="card" enctype="multipart/form-data" action="' . $self . '#apply" id="apply">' . csrf_field() . '<h2>نموذج التقدّم</h2>';
    echo f_input('name', 'الاسم الرباعي', $v['name'], ['required' => true, 'autocomplete' => 'name']);
    echo '<div class="grid g2">' . f_input('mobile', 'رقم الجوال', $v['mobile'], ['required' => true, 'inputmode' => 'tel', 'placeholder' => '05XXXXXXXX', 'autocomplete' => 'tel']) . f_input('email', 'البريد الإلكتروني', $v['email'], ['type' => 'email', 'required' => true, 'autocomplete' => 'email']);
    echo f_select('place', 'مكان السكن', setting_list('places'), $v['place'], ['required' => true]) . f_select('qual', 'أعلى مؤهل', array_merge(['دون الثانوية'], QUALS), $v['qual'], ['required' => true]);
    echo f_input('major', 'التخصص', $v['major']) . f_input('exp_years', 'سنوات الخبرة', $v['exp_years'], ['inputmode' => 'numeric', 'maxlength' => 2, 'hint' => 'اكتب 0 إن لم تكن لك خبرة.']) . '</div>';
    echo f_area('about', 'لماذا تناسبك هذه الفرصة؟', $v['about'], ['hint' => 'اختياري. سطران عن خبرتك ومهاراتك المتصلة بالمهام.']);
    echo f_file('cv', 'السيرة الذاتية', ['required' => true]);
    echo '<input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;width:1px;height:1px;opacity:0;pointer-events:none" aria-hidden="true">';
    echo '<label class="chk"><input type="checkbox" name="consent" value="1" required><span>أقرّ بصحة بياناتي، وأوافق على مشاركتها مع سيرتي الذاتية مع ' . h($j['org_name']) . ' وفريق ' . h(setting('site_name')) . ' لغرض هذا التقدّم، وفق <a href="' . url('privacy') . '" target="_blank" rel="noopener">إشعار الخصوصية</a>.</span></label>';
    echo '<button class="btn block">إرسال الطلب</button></form>';
}
echo '<p class="hint"><a href="' . url('jobs') . '">كل الفرص الوظيفية</a> · <a href="' . url('jobtrack') . '">متابعة طلب سابق</a></p>';
page_foot();
