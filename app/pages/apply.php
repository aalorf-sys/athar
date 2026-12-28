<?php
/* رحلة تسجيل المتقدم: أسئلة الأهلية، ثم أربع شاشات قصيرة. */
$u = me();
if ($u && $u['urole'] !== 'applicant') go(home_for($u['urole']));
if (get('ref') !== '') $_SESSION['ref'] = get('ref', 20);
$a = $u ? row('SELECT * FROM applicants WHERE id=?', [$u['applicant_id']]) : null;
if ($a && !in_array($a['status'], ['draft', 'incomplete'], true)) go(url('me'));
$ist = intake_state();
if (!$ist['open'] && (!$a || $a['status'] === 'draft')) {
    page_head('استقبال الطلبات');
    echo '<div class="card"><h2>استقبال طلبات التسجيل متوقف</h2><p>' . h($ist['msg']) . '</p>' . ($a ? '<p class="hint">بياناتك التي أدخلتها محفوظة، وتكمل طلبك وترسله حين يُفتح الاستقبال.</p>' : '') . '<div class="acts"><a class="btn" href="' . url('jobs') . '">تصفّح الفرص الوظيفية</a><a class="btn ghost" href="' . url($a ? 'me' : 'home') . '">العودة</a></div></div>';
    page_foot(); return;
}
$s = $a ? max(2, min(4, (int) get('s') ?: 2)) : (isset($_SESSION['elig']) && get('s') === '1' ? 1 : 0);
$yn = ['0' => 'لا', '1' => 'نعم'];
$err = [];

if (is_post()) {
    if ($s === 0) {
        $d = ['nationality' => post('nationality', 30), 'birth' => post('birth', 10), 'qual' => post('qual', 30), 'gosi' => (int) post('gosi'), 'cr' => (int) post('cr'), 'hadaf' => (int) post('hadaf'), 'jadarat' => (int) post('jadarat')];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['birth'])) $err[] = 'أدخل تاريخ الميلاد.';
        if (!$err) {
            $issues = eligibility_issues($d);
            if ($issues) {
                page_head('نتيجة أسئلة الأهلية');
                echo '<div class="card"><h2>لا تنطبق عليك شروط البرنامج حاليًا</h2><ul>';
                foreach ($issues as $i) echo '<li>' . h($i) . '</li>';
                echo '</ul><p class="hint">لم نحفظ أي بيانات عنك. إذا تغيّر وضعك فأعد المحاولة.</p><div class="acts"><a class="btn ghost" href="' . url('home') . '">العودة</a></div></div>';
                page_foot(); return;
            }
            $_SESSION['elig'] = $d;
            go(url('apply', ['s' => 1]));
        }
    } elseif ($s === 1) {
        $name = post('name', 150); $mobile = norm_mobile(post('mobile', 20)); $email = norm_email(post('email', 150)); $pin = ar_digits((string) ($_POST['pin'] ?? ''));
        if (post('website') !== '') go(url('home'));
        if ((int) val('SELECT COUNT(*) FROM attempts WHERE ident=? AND ip=? AND created_at>?', ['reg', client_ip(), date('Y-m-d H:i:s', time() - 3600)]) >= 10) $err[] = 'محاولات تسجيل كثيرة من هذا الاتصال. حاول بعد ساعة.';
        if (count(explode(' ', norm_name($name))) < 3) $err[] = 'اكتب اسمك الثلاثي على الأقل.';
        if (!in_array(post('gender'), ['ذكر', 'أنثى'], true)) $err[] = 'اختر الجنس.';
        if ($mobile === '') $err[] = 'رقم الجوال بصيغة 05XXXXXXXX.';
        if ($email === '') $err[] = 'أدخل بريدًا إلكترونيًا صحيحًا. ستستخدمه نفسه في المقاييس.';
        if (!preg_match('/^\d{6}$/', $pin)) $err[] = 'رمز الدخول ستة أرقام.';
        elseif ($pin !== ar_digits((string) ($_POST['pin2'] ?? ''))) $err[] = 'تأكيد الرمز لا يطابقه.';
        if (post('consent') !== '1') $err[] = 'الموافقة على إشعار الخصوصية والإقرار بصحة البيانات لازمان.';
        if (!$err && val('SELECT COUNT(*) FROM users WHERE mobile=?', [$mobile])) $err[] = 'هذا الجوال مسجل من قبل. ادخل به من صفحة الدخول.';
        if (!$err && val('SELECT COUNT(*) FROM applicants WHERE email=?', [$email])) $err[] = 'هذا البريد مسجل من قبل.';
        if (!$err) {
            $e = $_SESSION['elig'];
            $org = isset($_SESSION['ref']) ? row("SELECT id FROM orgs WHERE ref_code=? AND status='approved'", [$_SESSION['ref']]) : null;
            $uid = ins('users', ['urole' => 'applicant', 'name' => $name, 'mobile' => $mobile, 'email' => $email, 'pass' => password_hash($pin, PASSWORD_DEFAULT), 'org_id' => 0, 'applicant_id' => 0, 'active' => 1, 'last_login' => now(), 'created_at' => now()]);
            $aid = ins('applicants', ['user_id' => $uid, 'name' => $name, 'name_norm' => norm_name($name), 'gender' => post('gender'), 'birth' => $e['birth'], 'nationality' => $e['nationality'], 'mobile' => $mobile, 'email' => $email, 'place' => '', 'qual' => $e['qual'], 'major' => '', 'school' => '', 'grad_year' => 0, 'gpa' => 0, 'gpa_scale' => 0, 'exp_years' => 0, 'exp_text' => '', 'skills' => '', 'prefs' => '', 'gosi' => $e['gosi'], 'cr' => $e['cr'], 'hadaf' => $e['hadaf'], 'jadarat' => $e['jadarat'], 'track' => $org ? 'direct' : 'open', 'source_org_id' => $org ? (int) $org['id'] : 0, 'cohort' => '', 'status' => 'draft', 'screen_note' => '', 'screened_by' => 0, 'screened_at' => '', 'consent_at' => now(), 'submitted_at' => '', 'created_at' => now(), 'updated_at' => now()]);
            upd('users', ['applicant_id' => $aid], 'id=?', [$uid]);
            ins('attempts', ['ident' => 'reg', 'ip' => client_ip(), 'ok' => 1, 'created_at' => now()]);
            unset($_SESSION['elig'], $_SESSION['ref']);
            session_regenerate_id(true); $_SESSION['uid'] = $uid;
            // نتائج مقاييس سبقت التسجيل تُربط بالبريد نفسه
            foreach (rows('SELECT id, tool FROM assess_results WHERE applicant_id=0 AND ident_email=?', [$email]) as $r) { upd('assess_results', ['applicant_id' => $aid, 'match_how' => 'email', 'review' => 0], 'id=?', [$r['id']]); readopt($aid, $r['tool']); }
            go(url('apply', ['s' => 2]));
        }
    } elseif ($s === 2) {
        $d = ['place' => post('place', 80), 'major' => post('major', 150), 'school' => post('school', 150), 'grad_year' => (int) ar_digits(post('grad_year', 4)), 'gpa' => (float) ar_digits(post('gpa', 6)), 'gpa_scale' => (int) post('gpa_scale', 3)];
        if (!in_array($d['place'], setting_list('places'), true)) $err[] = 'اختر مكان السكن.';
        if ($d['major'] === '') $err[] = 'اكتب التخصص. ولحامل الثانوية: المسار أو «عام».';
        if ($d['grad_year'] < 1980 || $d['grad_year'] > (int) date('Y') + 1) $err[] = 'سنة التخرج غير صحيحة.';
        if ($d['gpa'] > 0 && !in_array($d['gpa_scale'], [4, 5, 100], true)) $err[] = 'اختر سلّم المعدل.';
        if ($d['gpa'] > 0 && $d['gpa_scale'] > 0 && $d['gpa'] > $d['gpa_scale']) $err[] = 'المعدل أكبر من سلّمه.';
        if (!$err) { upd('applicants', $d + ['updated_at' => now()], 'id=?', [$a['id']]); go(url('apply', ['s' => 3])); }
        $a = $d + $a;
    } elseif ($s === 3) {
        $prefs = array_slice(array_values(array_intersect(setting_list('fields'), (array) ($_POST['prefs'] ?? []))), 0, 3);
        $d = ['exp_years' => max(0, min(40, (int) ar_digits(post('exp_years', 2)))), 'exp_text' => post('exp_text', 1000), 'skills' => post('skills', 600), 'prefs' => implode('،', $prefs)];
        if (!$prefs) $err[] = 'اختر مجالًا واحدًا على الأقل ترغب في العمل فيه.';
        if (!$err) { upd('applicants', $d + ['updated_at' => now()], 'id=?', [$a['id']]); go(url('apply', ['s' => 4])); }
        $a = $d + $a;
    } elseif ($s === 4) {
        foreach (['cv' => 'cv', 'cert' => 'cert', 'exp' => 'exp'] as $field => $kind) { $r = save_upload($field, $kind, 'applicant', (int) $a['id']); if (is_string($r)) $err[] = FILE_KINDS[$kind] . ': ' . $r; }
        $kinds = array_column(files_of('applicant', (int) $a['id']), 'kind');
        if (!in_array('cv', $kinds, true)) $err[] = 'ارفع السيرة الذاتية.';
        if (!in_array('cert', $kinds, true)) $err[] = 'ارفع شهادة المؤهل.';
        if (!$err) {
            upd('applicants', ['status' => 'pending', 'submitted_at' => now(), 'updated_at' => now()], 'id=?', [$a['id']]);
            notify_staff('طلب جديد بانتظار الفرز: ' . $a['name'], '', url('applicant', ['id' => $a['id']]));
            if ($a['status'] === 'draft') stage_notify((int) $a['id'], 'draft', 'pending');
            flash('اكتمل طلبك. ابدأ الآن مقاييسك المهنية الثلاثة، وسيصلك إشعار بنتيجة الفرز.');
            go(url('me'));
        }
    }
}

page_head($s === 0 ? 'أسئلة الأهلية' : 'تسجيل متقدم', ['notitle' => false]);
echo '<ol class="steps" aria-label="الخطوة ' . ($s + 1) . ' من 5">';
for ($i = 0; $i <= 4; $i++) echo '<li class="' . ($i < $s ? 'on' : ($i === $s ? 'now' : '')) . '"></li>';
echo '</ol>';
foreach ($err as $m) echo '<div class="flash err">' . h($m) . '</div>';
$mp = $s === 4 ? ' enctype="multipart/form-data"' : '';
echo '<form method="post" class="card"' . $mp . ' action="' . url('apply', ['s' => $s]) . '">' . csrf_field();
if ($s === 0) {
    echo '<p class="hint">سبعة أسئلة قصيرة تبيّن هل تنطبق عليك شروط البرنامج. لا يُحفظ شيء قبل التسجيل.</p>';
    echo f_select('nationality', 'الجنسية', ['سعودي', 'غير سعودي'], post('nationality'), ['required' => true]);
    echo f_input('birth', 'تاريخ الميلاد', post('birth'), ['type' => 'date', 'required' => true, 'max' => today()]);
    echo f_select('qual', 'أعلى مؤهل', array_merge(['دون الثانوية'], QUALS), post('qual'), ['required' => true]);
    echo f_select('gosi', 'هل أنت مسجل في التأمينات الاجتماعية الآن؟', $yn, post('gosi'), ['required' => true]);
    echo f_select('cr', 'هل تملك سجلًا تجاريًا؟', $yn, post('cr'), ['required' => true]);
    echo f_select('hadaf', 'هل سبق أن دعمك صندوق تنمية الموارد البشرية (هدف) في تدريب أو دراسة؟', $yn, post('hadaf'), ['required' => true, 'hint' => 'برنامج «تمهير» غير مقصود هنا. إن كانت استفادتك من تمهير فقط فأجب بـ«لا».']);
    echo f_select('jadarat', 'هل أنت مسجل في منصة جدارات؟', $yn, post('jadarat'), ['required' => true, 'hint' => 'التسجيل فيها لازم قبل توقيع العقد، ولا يمنع التقديم الآن.']);
    echo '<button class="btn block">التالي</button>';
} elseif ($s === 1) {
    echo f_input('name', 'الاسم الرباعي', post('name', 150), ['required' => true, 'autocomplete' => 'name']);
    echo f_select('gender', 'الجنس', ['ذكر', 'أنثى'], post('gender'), ['required' => true]);
    echo f_input('mobile', 'رقم الجوال', post('mobile'), ['required' => true, 'inputmode' => 'tel', 'placeholder' => '05XXXXXXXX', 'autocomplete' => 'tel']);
    echo f_input('email', 'البريد الإلكتروني', post('email', 150), ['type' => 'email', 'required' => true, 'autocomplete' => 'email', 'hint' => 'يصلك عليه تقرير نتائج مقاييسك المهنية.']);
    echo '<div class="grid g2">' . f_input('pin', 'رمز الدخول: ستة أرقام', '', ['type' => 'password', 'required' => true, 'inputmode' => 'numeric', 'pattern' => '[0-9٠-٩]{6}', 'maxlength' => 6, 'autocomplete' => 'new-password']) . f_input('pin2', 'تأكيد الرمز', '', ['type' => 'password', 'required' => true, 'inputmode' => 'numeric', 'maxlength' => 6, 'autocomplete' => 'new-password']) . '</div>';
    echo '<input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;width:1px;height:1px;opacity:0;pointer-events:none" aria-hidden="true">';
    echo '<label class="chk"><input type="checkbox" name="consent" value="1" required><span>أقرّ بصحة بياناتي، وأوافق على <a href="' . url('privacy') . '" target="_blank" rel="noopener">إشعار الخصوصية</a> وعلى عرض ملفي المهني دون اسمي وبيانات تواصلي على الجمعيات المشاركة.</span></label>';
    echo '<button class="btn block">إنشاء الحساب والمتابعة</button>';
} elseif ($s === 2) {
    echo f_select('place', 'مكان السكن', setting_list('places'), $a['place'], ['required' => true]);
    echo f_input('major', 'التخصص', $a['major'], ['required' => true]);
    echo f_input('school', 'الجامعة أو الجهة التعليمية', $a['school']);
    echo '<div class="grid g3">' . f_input('grad_year', 'سنة التخرج', $a['grad_year'] ?: '', ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 4]) . f_input('gpa', 'المعدل التراكمي', (float) $a['gpa'] ?: '', ['inputmode' => 'decimal']) . f_select('gpa_scale', 'سلّم المعدل', ['4' => 'من 4', '5' => 'من 5', '100' => 'نسبة مئوية'], $a['gpa_scale'] ?: '') . '</div>';
    echo '<button class="btn block">حفظ والتالي</button>';
} elseif ($s === 3) {
    $mine = prefs_of($a);
    echo '<fieldset><legend>المجالات التي ترغب في العمل فيها: ثلاثة على الأكثر <i style="color:var(--bad)">*</i></legend><div class="opts c2" data-max="3">';
    foreach (setting_list('fields') as $f) echo '<label class="chk"><input type="checkbox" name="prefs[]" value="' . h($f) . '"' . (in_array($f, $mine, true) ? ' checked' : '') . '><span>' . h($f) . '</span></label>';
    echo '</div></fieldset>';
    echo f_input('exp_years', 'سنوات الخبرة', $a['exp_years'], ['inputmode' => 'numeric', 'maxlength' => 2, 'hint' => 'اكتب 0 إن لم تكن لك خبرة.']);
    echo f_area('exp_text', 'وصف مختصر للخبرات', $a['exp_text']);
    echo f_area('skills', 'المهارات', $a['skills'], ['hint' => 'افصل بينها بفاصلة، مثل: الحاسب، الإكسل، خدمة العملاء.']);
    echo '<div class="acts"><a class="btn ghost" href="' . url('apply', ['s' => 2]) . '">السابق</a><button class="btn" style="flex:1">حفظ والتالي</button></div>';
} else {
    $have = array_column(files_of('applicant', (int) $a['id']), 'kind');
    echo f_file('cv', 'السيرة الذاتية' . (in_array('cv', $have, true) ? ' (مرفوعة، ارفع بديلًا إن شئت)' : ''), ['required' => !in_array('cv', $have, true)]);
    echo f_file('cert', 'شهادة المؤهل' . (in_array('cert', $have, true) ? ' (مرفوعة)' : ''), ['required' => !in_array('cert', $have, true)]);
    echo f_file('exp', 'شهادة خبرة: اختيارية');
    echo '<div class="acts"><a class="btn ghost" href="' . url('apply', ['s' => 3]) . '">السابق</a><button class="btn" style="flex:1">إرسال الطلب</button></div>';
}
echo '</form>';
if ($s === 0) echo '<p class="hint">لديك حساب؟ <a href="' . url('login') . '">ادخل من هنا</a>.</p>';
page_foot();
