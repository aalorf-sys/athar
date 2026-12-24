<?php
/* نموذج تحديد الاحتياج الوظيفي: إضافة فرصة أو تعديلها. */
$u = need('org', 'admin', 'staff');
$id = (int) get('id');
$o = $id ? row('SELECT * FROM opportunities WHERE id=?', [$id]) : null;
if ($id && !$o) fail('الفرصة غير موجودة.', 404);
if ($u['urole'] === 'org' && $o && (int) $o['org_id'] !== (int) $u['org_id']) fail('هذه الفرصة ليست لجمعيتكم.', 403);
if (!$o && $u['urole'] !== 'org' && !(int) get('org')) fail('اختر الجمعية أولًا من صفحة الجمعيات.');
$org_id = $o ? (int) $o['org_id'] : ($u['urole'] === 'org' ? (int) $u['org_id'] : (int) get('org'));
$g = row('SELECT * FROM orgs WHERE id=?', [$org_id]);
if (!$g) fail('الجمعية غير موجودة.', 404);
$v = $o ?: ['title' => '', 'field' => '', 'seats' => 1, 'min_qual' => 'ثانوية عامة', 'majors' => '', 'skills' => '', 'tasks' => '', 'work_type' => 'دوام كامل', 'salary' => '', 'terms' => '', 'place' => $g['place'], 'section' => 'any', 'supervisor' => '', 'closes_at' => ''];
$err = [];
if (is_post()) {
    foreach (['title' => 150, 'field' => 80, 'min_qual' => 30, 'majors' => 250, 'skills' => 600, 'tasks' => 1500, 'work_type' => 40, 'salary' => 60, 'terms' => 800, 'place' => 80, 'section' => 20, 'supervisor' => 150, 'closes_at' => 10] as $k => $n) $v[$k] = post($k, $n);
    $v['seats'] = max(1, (int) ar_digits(post('seats', 3)));
    if ($v['title'] === '') $err[] = 'اكتب المسمى الوظيفي.';
    if (!in_array($v['field'], setting_list('fields'), true)) $err[] = 'اختر المجال الوظيفي.';
    if (!in_array($v['place'], setting_list('places'), true)) $err[] = 'اختر مقر العمل.';
    if (!in_array($v['min_qual'], QUALS, true)) $err[] = 'اختر المؤهل الأدنى.';
    if (!isset(SECTIONS[$v['section']])) $v['section'] = 'any';
    if ($v['tasks'] === '') $err[] = 'اكتب المهام.';
    if (!$err) {
        $d = array_intersect_key($v, array_flip(['title', 'field', 'seats', 'min_qual', 'majors', 'skills', 'tasks', 'work_type', 'salary', 'terms', 'place', 'section', 'supervisor', 'closes_at']));
        if ($o) { upd('opportunities', $d, 'id=?', [$o['id']]); $oid = (int) $o['id']; }
        else {
            $d += ['org_id' => $org_id, 'status' => $g['status'] === 'approved' ? 'pending' : 'draft', 'created_at' => now()];
            $oid = ins('opportunities', $d);
            notify_staff('فرصة جديدة بانتظار الاعتماد: ' . $v['title'], $g['name'], url('opps', ['st' => 'pending']));
        }
        $r = save_upload('jd', 'jd', 'opp', $oid);
        audit($o ? 'opp_edit' : 'opp_new', 'opportunity', $oid);
        flash(is_string($r) ? 'حُفظت الفرصة، وتعذّر رفع الوصف الوظيفي: ' . $r : 'حُفظت الفرصة.' . ($o ? '' : ' تُنشر بعد اعتماد المنسق.'));
        go(url('opps'));
    }
}
page_head($o ? 'تعديل فرصة' : 'إضافة فرصة');
foreach ($err as $m) echo '<div class="flash err">' . h($m) . '</div>';
echo '<form method="post" class="card" enctype="multipart/form-data">' . csrf_field() . '<p class="hint">الجمعية: ' . h($g['name']) . '</p>';
echo f_input('title', 'المسمى الوظيفي', $v['title'], ['required' => true]);
echo '<div class="grid g2">' . f_select('field', 'المجال الوظيفي', setting_list('fields'), $v['field'], ['required' => true]) . f_input('seats', 'العدد المطلوب', $v['seats'], ['inputmode' => 'numeric', 'required' => true]) . f_select('place', 'مقر العمل', setting_list('places'), $v['place'], ['required' => true]) . f_select('section', 'قسم العمل', SECTIONS, $v['section'], ['noblank' => true]) . f_select('min_qual', 'المؤهل الأدنى', QUALS, $v['min_qual'], ['required' => true]) . f_input('majors', 'التخصصات المناسبة', $v['majors'], ['hint' => 'افصل بينها بفاصلة. اتركها فارغة إن لم يُشترط تخصص.']) . f_select('work_type', 'نوع الدوام', WORK_TYPES, $v['work_type'], ['noblank' => true]) . f_input('salary', 'الراتب أو المكافأة', $v['salary']) . f_input('supervisor', 'المشرف المباشر', $v['supervisor']) . f_input('closes_at', 'تاريخ إغلاق الفرصة', $v['closes_at'], ['type' => 'date']) . '</div>';
echo f_area('tasks', 'المهام', $v['tasks'], ['required' => true, 'rows' => 4]) . f_area('skills', 'المهارات المطلوبة', $v['skills']) . f_area('terms', 'شروط الترشيح', $v['terms']) . f_file('jd', 'الوصف الوظيفي: اختياري');
echo '<div class="acts"><a class="btn ghost" href="' . url('opps') . '">إلغاء</a><button class="btn" style="flex:1">حفظ الفرصة</button></div></form>';
page_foot();
