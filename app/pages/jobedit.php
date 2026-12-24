<?php
/* إعلان وظيفة شاغرة: إضافة أو تعديل. الحقول الإلزامية هي عناصر الإعلان التي تنص عليها ضوابط الإعلان عن الشواغر. */
$u = need('org', 'admin', 'staff');
$id = (int) get('id');
$j = $id ? row('SELECT * FROM jobs WHERE id=?', [$id]) : null;
if ($id && !$j) fail('الإعلان غير موجود.', 404);
if ($u['urole'] === 'org' && $j && (int) $j['org_id'] !== (int) $u['org_id']) fail('هذا الإعلان ليس لجمعيتكم.', 403);
if (!$j && $u['urole'] !== 'org') fail('إعلان الوظائف تضيفه الجمعية من حسابها، ولفريق البرنامج تعديله واعتماده.');
$org_id = $j ? (int) $j['org_id'] : (int) $u['org_id'];
$g = row('SELECT * FROM orgs WHERE id=?', [$org_id]);
if (!$g) fail('الجمعية غير موجودة.', 404);
$v = $j ?: ['title' => '', 'occupation' => '', 'ctype' => '', 'field' => '', 'place' => $g['place'], 'work_mode' => 'حضوري', 'hours' => '', 'duration' => '', 'seats' => 1, 'min_qual' => 'ثانوية عامة', 'exp_years' => 0, 'skills' => '', 'tasks' => '', 'benefits' => '', 'pay' => '', 'terms' => '', 'closes_at' => ''];
$err = [];
if (is_post()) {
    foreach (['title' => 150, 'occupation' => 150, 'ctype' => 20, 'field' => 80, 'place' => 80, 'work_mode' => 40, 'hours' => 150, 'duration' => 100, 'min_qual' => 30, 'skills' => 800, 'tasks' => 1500, 'benefits' => 800, 'pay' => 100, 'terms' => 800, 'closes_at' => 10] as $k => $n) $v[$k] = post($k, $n);
    $v['seats'] = max(1, (int) ar_digits(post('seats', 3))); $v['exp_years'] = max(0, min(40, (int) ar_digits(post('exp_years', 2))));
    if ($v['title'] === '') $err[] = 'اكتب المسمى الوظيفي.';
    if (!isset(JOB_TYPES[$v['ctype']])) $err[] = 'اختر نوع التعاقد.';
    if ($v['occupation'] === '') $err[] = 'اكتب المهنة بحسب التصنيف السعودي الموحد للمهن.';
    if (!in_array($v['place'], setting_list('places'), true)) $err[] = 'اختر موقع العمل.';
    if (!in_array($v['work_mode'], JOB_MODES, true)) $err[] = 'اختر طبيعة العمل.';
    if ($v['hours'] === '') $err[] = 'اكتب ساعات العمل.';
    if ($v['ctype'] !== 'gosi' && isset(JOB_TYPES[$v['ctype']]) && $v['duration'] === '') $err[] = 'اكتب مدة التعاقد أو المشروع.';
    if (!in_array($v['min_qual'], array_merge(['دون الثانوية'], QUALS), true)) $err[] = 'اختر الحد الأدنى للمؤهل.';
    if ($v['tasks'] === '') $err[] = 'اكتب المهام الوظيفية.';
    if ($v['skills'] === '') $err[] = 'اكتب المهارات المطلوبة.';
    if ($v['benefits'] === '' && $v['pay'] === '') $err[] = 'اكتب الأجر أو المكافأة، أو المزايا.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['closes_at']) || $v['closes_at'] < today()) $err[] = 'حدد آخر موعد للتقديم، في تاريخ قادم.';
    if (post('nodisc') !== '1') $err[] = 'الإقرار بخلو الإعلان من التمييز لازم.';
    if (!$err) {
        $d = array_intersect_key($v, array_flip(['title', 'occupation', 'ctype', 'field', 'place', 'work_mode', 'hours', 'duration', 'seats', 'min_qual', 'exp_years', 'skills', 'tasks', 'benefits', 'pay', 'terms', 'closes_at'])) + ['nodisc_at' => now()];
        $queue = $g['status'] === 'approved' ? 'pending' : 'draft';
        if ($j) {
            // تعديل الجمعية لإعلان منشور يعيده إلى الاعتماد، حتى لا يُنشر نص لم يُراجَع
            if ($u['urole'] === 'org' && in_array($j['status'], ['open', 'closed'], true)) $d['status'] = $queue;
            upd('jobs', $d, 'id=?', [$j['id']]); $jid = (int) $j['id'];
            if (isset($d['status'])) notify_staff('إعلان وظيفة عُدّل وينتظر الاعتماد: ' . $v['title'], $g['name'], url('vac', ['st' => 'pending']));
        } else {
            $jid = ins('jobs', $d + ['org_id' => $org_id, 'status' => $queue, 'created_at' => now(), 'published_at' => '']);
            notify_staff('إعلان وظيفة جديد بانتظار الاعتماد: ' . $v['title'], $g['name'], url('vac', ['st' => 'pending']));
        }
        audit($j ? 'job_edit' : 'job_new', 'job', $jid);
        flash('حُفظ الإعلان.' . ($u['urole'] === 'org' ? ' يُنشر للجميع بعد اعتماد المنسق.' : ''));
        go(url('vac'));
    }
}
page_head($j ? 'تعديل إعلان وظيفة' : 'إعلان وظيفة شاغرة');
foreach ($err as $m) echo '<div class="flash err">' . h($m) . '</div>';
echo '<form method="post" class="card">' . csrf_field() . '<p class="hint">الجهة المعلِنة: ' . h($g['name']) . ' · ' . h($g['specialty']) . ' · ' . h($g['place']) . '. تظهر هذه البيانات في الإعلان، وتُعدَّل من صفحة «جمعيتي».</p>';
echo '<fieldset><legend>نوع التعاقد <i style="color:var(--bad)">*</i></legend><div class="opts c2">';
foreach (JOB_TYPES as $k => $t) echo '<label class="chk"><input type="radio" name="ctype" value="' . $k . '"' . ($v['ctype'] === $k ? ' checked' : '') . ' required><span><b>' . h($t[0]) . '</b><br><small class="muted">' . h($t[1]) . '</small></span></label>';
echo '</div></fieldset>';
echo f_input('title', 'المسمى الوظيفي', $v['title'], ['required' => true]);
echo f_input('occupation', 'المهنة بحسب التصنيف السعودي الموحد للمهن', $v['occupation'], ['required' => true, 'hint' => 'اكتب مسمى المهنة كما في التصنيف، مثل: كاتب إداري، محاسب، أخصائي تسويق.']);
echo '<div class="grid g2">' . f_select('field', 'المجال الوظيفي', setting_list('fields'), $v['field']) . f_input('seats', 'العدد المطلوب', $v['seats'], ['inputmode' => 'numeric', 'required' => true]) . f_select('place', 'موقع العمل', setting_list('places'), $v['place'], ['required' => true]) . f_select('work_mode', 'طبيعة العمل', JOB_MODES, $v['work_mode'], ['required' => true, 'noblank' => true]) . f_input('hours', 'ساعات العمل', $v['hours'], ['required' => true, 'hint' => 'مثل: 4 ساعات يوميًا من الأحد إلى الخميس، عصرًا.']) . f_input('duration', 'مدة التعاقد أو المشروع', $v['duration'], ['hint' => 'لازمة لغير الوظيفة المسجلة في التأمينات. مثل: 3 أشهر، أو موسم رمضان.']) . f_select('min_qual', 'الحد الأدنى للمؤهل', array_merge(['دون الثانوية'], QUALS), $v['min_qual'], ['required' => true, 'noblank' => true]) . f_input('exp_years', 'سنوات الخبرة المطلوبة', $v['exp_years'], ['inputmode' => 'numeric', 'maxlength' => 2, 'hint' => '0 إن لم تُشترط خبرة.']) . f_input('pay', 'الأجر أو المكافأة', $v['pay'], ['hint' => 'مثل: 2000 ريال شهريًا.']) . f_input('closes_at', 'آخر موعد للتقديم', $v['closes_at'], ['type' => 'date', 'required' => true, 'min' => today()]) . '</div>';
echo f_area('tasks', 'المهام الوظيفية', $v['tasks'], ['required' => true, 'rows' => 4]) . f_area('skills', 'المهارات المطلوبة', $v['skills'], ['required' => true]) . f_area('benefits', 'المزايا', $v['benefits'], ['hint' => 'مثل: بدل مواصلات، شهادة خبرة، تدريب.']) . f_area('terms', 'متطلبات أخرى', $v['terms'], ['hint' => 'متطلبات تتصل بالعمل نفسه فقط.']);
echo '<label class="chk"><input type="checkbox" name="nodisc" value="1" required><span>نقرّ بأن الإعلان لا يتضمن تمييزًا بسبب الجنس أو السن أو الإعاقة أو الحالة الاجتماعية أو غيرها، وبأن بياناته صحيحة، وبأننا نبلّغ كل من نقابله بنتيجته خلال ' . IV_RESULT_DAYS . ' يومًا.</span></label>';
echo '<div class="acts"><a class="btn ghost" href="' . url('vac') . '">إلغاء</a><button class="btn" style="flex:1">حفظ الإعلان</button></div></form>';
page_foot();
