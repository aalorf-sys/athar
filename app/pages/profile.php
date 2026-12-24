<?php
$u = need('applicant');
$a = row('SELECT * FROM applicants WHERE id=?', [$u['applicant_id']]);
if (!$a) fail('لا يوجد ملف متقدم مرتبط بحسابك.');
if ($a['status'] === 'draft') go(url('apply', ['s' => 2]));
if (is_post()) {
    if (post('act') === 'file') {
        $kind = in_array(post('kind'), ['cv', 'cert', 'exp', 'assess', 'other'], true) ? post('kind') : 'other';
        $r = save_upload('doc', $kind, 'applicant', (int) $a['id']);
        flash(is_string($r) ? $r : ($r ? 'تم رفع المستند.' : 'اختر ملفًا.'), is_int($r) && $r ? 'ok' : 'err');
    } else {
        $prefs = array_slice(array_values(array_intersect(setting_list('fields'), (array) ($_POST['prefs'] ?? []))), 0, 3);
        $d = ['place' => in_array(post('place', 80), setting_list('places'), true) ? post('place', 80) : $a['place'], 'major' => post('major', 150) ?: $a['major'], 'school' => post('school', 150), 'exp_years' => max(0, min(40, (int) ar_digits(post('exp_years', 2)))), 'exp_text' => post('exp_text', 1000), 'skills' => post('skills', 600), 'prefs' => $prefs ? implode('،', $prefs) : $a['prefs'], 'jadarat' => (int) post('jadarat'), 'updated_at' => now()];
        upd('applicants', $d, 'id=?', [$a['id']]);
        flash('تم حفظ ملفك.');
    }
    go(url('profile'));
}
page_head('ملفي');
echo '<div class="card">' . kv(['الاسم' => $a['name'], 'الجوال' => $a['mobile'], 'البريد' => $a['email'], 'المؤهل' => $a['qual'], 'تاريخ الميلاد' => fmt_date($a['birth']), 'مسار الترشيح' => $a['track'] === 'direct' ? 'ترشيح الجمعية مباشرة' : 'ترشح فردي']) . '<p class="hint mt">لتعديل هذه البيانات تواصل مع فريق البرنامج.</p></div>';
echo '<form method="post" class="card">' . csrf_field() . '<h2>بياناتي المهنية</h2>';
echo '<div class="grid g2">' . f_select('place', 'مكان السكن', setting_list('places'), $a['place']) . f_input('major', 'التخصص', $a['major']) . f_input('school', 'الجامعة أو الجهة التعليمية', $a['school']) . f_input('exp_years', 'سنوات الخبرة', $a['exp_years'], ['inputmode' => 'numeric']) . '</div>';
$mine = prefs_of($a);
echo '<fieldset><legend>المجالات المرغوبة: ثلاثة على الأكثر</legend><div class="opts c3" data-max="3">';
foreach (setting_list('fields') as $f) echo '<label class="chk"><input type="checkbox" name="prefs[]" value="' . h($f) . '"' . (in_array($f, $mine, true) ? ' checked' : '') . '><span>' . h($f) . '</span></label>';
echo '</div></fieldset>' . f_area('exp_text', 'وصف مختصر للخبرات', $a['exp_text']) . f_area('skills', 'المهارات', $a['skills']) . f_select('jadarat', 'مسجل في منصة جدارات؟', ['0' => 'لا', '1' => 'نعم'], (string) $a['jadarat'], ['noblank' => true]);
echo '<button class="btn">حفظ</button></form>';
echo '<div class="card"><h2>مستنداتي</h2><ul class="list">';
foreach (files_of('applicant', (int) $a['id']) as $f) echo '<li><a class="row" href="' . url('file', ['id' => $f['id']]) . '" target="_blank" rel="noopener"><span class="t">' . h(FILE_KINDS[$f['kind']] ?? $f['kind']) . '</span><span class="m">' . h($f['orig_name']) . ' · ' . fmt_date($f['created_at']) . '</span></a></li>';
echo '</ul><form method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="act" value="file">' . f_select('kind', 'نوع المستند', ['cv' => 'السيرة الذاتية', 'cert' => 'شهادة المؤهل', 'exp' => 'شهادة خبرة', 'other' => 'مستند آخر'], 'exp', ['noblank' => true]) . f_file('doc', 'الملف', ['required' => true]) . '<button class="btn ghost">رفع</button></form></div>';
page_foot();
