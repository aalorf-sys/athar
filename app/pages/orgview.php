<?php
$u = need('admin', 'staff');
$g = row('SELECT * FROM orgs WHERE id=?', [(int) get('id')]);
if (!$g) fail('الجمعية غير موجودة.', 404);
$back = url('orgview', ['id' => $g['id']]);
if (is_post()) {
    $act = post('act');
    if (in_array($act, ['approved', 'suspended', 'pending'], true)) {
        if ($u['urole'] !== 'admin') fail('اعتماد الجمعيات لمدير المنصة.', 403);
        upd('orgs', ['status' => $act, 'approved_at' => $act === 'approved' ? now() : $g['approved_at']], 'id=?', [$g['id']]);
        if ($act === 'approved') {
            upd('opportunities', ['status' => 'pending'], "org_id=? AND status='draft'", [$g['id']]);
            foreach (rows('SELECT id FROM users WHERE org_id=? AND active=1', [$g['id']]) as $ou) notify((int) $ou['id'], 'اعتُمدت جمعيتكم في ' . setting('site_name'), 'تُنشر فرصكم بعد اعتماد المنسق.', url('opps'));
        }
        if ($act === 'suspended') upd('opportunities', ['status' => 'closed'], "org_id=? AND status='open'", [$g['id']]);
        audit('org_status', 'org', (int) $g['id'], $act);
        flash('تم تحديث حالة الجمعية.');
    } elseif ($act === 'meta') {
        upd('orgs', ['academy_seats' => max(0, (int) ar_digits(post('academy_seats', 4))), 'academy_agreement' => post('academy_agreement', 20), 'license_end' => preg_match('/^\d{4}-\d{2}-\d{2}$/', post('license_end', 10)) ? post('license_end', 10) : '', 'notes' => post('notes', 1000)], 'id=?', [$g['id']]);
        flash('حُفظت بيانات المتابعة.');
    } elseif ($act === 'pass') {
        $ou = row('SELECT id FROM users WHERE org_id=? ORDER BY id LIMIT 1', [$g['id']]);
        if ($ou) { $pw = bin2hex(random_bytes(5)); upd('users', ['pass' => password_hash($pw, PASSWORD_DEFAULT)], 'id=?', [$ou['id']]); audit('pass_reset', 'org', (int) $g['id']); flash('كلمة المرور الجديدة لمسؤول التوظيف: ' . $pw); }
    }
    go($back);
}
page_head($g['name']);
echo '<div class="card"><div class="rowflex">' . badge(ORG_STATUS[$g['status']][0], ORG_STATUS[$g['status']][1]) . '<span class="right muted sm">سُجّلت ' . fmt_date($g['created_at']) . '</span></div>';
echo kv(['التخصص' => $g['specialty'], 'المقر' => $g['place'], 'النطاق الجغرافي' => $g['scope'], 'رقم الترخيص' => $g['license_no'], 'انتهاء الترخيص' => fmt_date($g['license_end']), 'رئيس مجلس الإدارة' => trim($g['chair_name'] . ' ' . $g['chair_mobile']), 'المدير التنفيذي' => trim($g['ceo_name'] . ' ' . $g['ceo_mobile']), 'مسؤول التوظيف' => $g['rec_name'], 'جواله' => $g['rec_mobile'], 'بريده' => $g['rec_email'], 'المقاعد التدريبية' => (string) (int) $g['seats'], 'رمز رابط التسجيل' => $g['ref_code']]);
echo '<ul class="list mt">';
foreach (files_of('org', (int) $g['id']) as $f) echo '<li><a class="row" href="' . url('file', ['id' => $f['id']]) . '" target="_blank" rel="noopener"><span class="t">' . h(FILE_KINDS[$f['kind']] ?? $f['kind']) . '</span><span class="m">' . h($f['orig_name']) . '</span></a></li>';
echo '</ul>';
if ($g['license_end'] && $g['license_end'] < today()) echo '<div class="flash err">انتهى ترخيص الجمعية في ' . fmt_date($g['license_end']) . '.</div>';
echo '<form method="post" class="acts">' . csrf_field();
if ($u['urole'] === 'admin') {
    if ($g['status'] !== 'approved') echo '<button class="btn" name="act" value="approved">اعتماد الجمعية</button>';
    if ($g['status'] === 'approved') echo '<button class="btn bad" name="act" value="suspended" data-confirm="إيقاف الجمعية وإغلاق فرصها المنشورة؟">إيقاف</button>';
}
echo '<a class="btn ghost" href="' . url('opp', ['org' => $g['id']]) . '">إضافة فرصة لها</a><a class="btn ghost" target="_blank" rel="noopener" href="' . url('print', ['doc' => 'F01', 'id' => $g['id']]) . '">نموذج التسجيل</a><button class="btn ghost" name="act" value="pass" data-confirm="إعادة ضبط كلمة مرور مسؤول التوظيف؟">إعادة ضبط كلمة المرور</button></form></div>';
echo '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="act" value="meta"><h2>نقاط التحقق الخارجية</h2><div class="grid g3">' . f_input('academy_seats', 'المقاعد المعتمدة من الأكاديمية', $g['academy_seats'], ['inputmode' => 'numeric']) . f_select('academy_agreement', 'اتفاقية الجمعية مع الأكاديمية', ['' => 'غير محددة', 'لم توقَّع' => 'لم توقَّع', 'موقَّعة' => 'موقَّعة'], $g['academy_agreement'], ['noblank' => true]) . f_input('license_end', 'انتهاء الترخيص', $g['license_end'], ['type' => 'date']) . '</div>' . f_area('notes', 'ملاحظات المتابعة', $g['notes']) . '<button class="btn sm">حفظ</button></form>';
$opps = rows('SELECT * FROM opportunities WHERE org_id=? ORDER BY id DESC', [$g['id']]);
echo '<div class="card"><h2>فرصها</h2><ul class="list">';
foreach ($opps as $o) echo '<li><a class="row" href="' . url('opp', ['id' => $o['id']]) . '"><span class="t">' . h($o['title']) . ' ' . badge(OPP_STATUS[$o['status']][0], OPP_STATUS[$o['status']][1]) . '</span><span class="m">' . h($o['field']) . ' · العدد ' . (int) $o['seats'] . '</span></a></li>';
if (!$opps) echo '<li><div class="row"><span class="m">لم تضف فرصًا بعد.</span></div></li>';
echo '</ul></div>';
page_foot();
