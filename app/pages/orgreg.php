<?php
/* تسجيل الجمعية: بياناتها وحساب مسؤول التوظيف في نموذج واحد. تُعتمد بعد مراجعة مدير المنصة. */
if (me()) go(home_for(role()));
$err = []; $v = [];
$F = ['name', 'specialty', 'place', 'scope', 'license_no', 'license_end', 'chair_name', 'chair_mobile', 'ceo_name', 'ceo_mobile', 'seats', 'rec_name', 'rec_mobile', 'rec_email'];
foreach ($F as $k) $v[$k] = post($k, 200);
if (is_post()) {
    if (post('website') !== '') go(url('home'));
    $pass = (string) ($_POST['pass'] ?? ''); $rm = norm_mobile($v['rec_mobile']);
    if ((int) val('SELECT COUNT(*) FROM attempts WHERE ident=? AND ip=? AND created_at>?', ['reg', client_ip(), date('Y-m-d H:i:s', time() - 3600)]) >= 10) $err[] = 'محاولات تسجيل كثيرة من هذا الاتصال. حاول بعد ساعة.';
    if (mb_strlen($v['name']) < 4) $err[] = 'اكتب اسم الجمعية.';
    if ($v['license_no'] === '') $err[] = 'اكتب رقم الترخيص.';
    if (!in_array($v['place'], setting_list('places'), true)) $err[] = 'اختر مقر الجمعية.';
    if ($v['rec_name'] === '' || $rm === '') $err[] = 'اكتب اسم مسؤول التوظيف وجواله بصيغة 05XXXXXXXX.';
    if (norm_email($v['rec_email']) === '') $err[] = 'اكتب بريد مسؤول التوظيف، فعليه تصله الإشعارات.';
    if (mb_strlen($pass) < 8) $err[] = 'كلمة المرور ثمانية أحرف على الأقل.';
    if (post('consent') !== '1') $err[] = 'الإقرار بصحة البيانات لازم.';
    if (!$err && val('SELECT COUNT(*) FROM users WHERE mobile=?', [$rm])) $err[] = 'جوال مسؤول التوظيف مسجل من قبل.';
    if (!$err && val('SELECT COUNT(*) FROM orgs WHERE license_no=?', [$v['license_no']])) $err[] = 'رقم الترخيص مسجل من قبل.';
    if (!$err) {
        $oid = ins('orgs', ['name' => $v['name'], 'specialty' => $v['specialty'], 'place' => $v['place'], 'scope' => $v['scope'], 'license_no' => $v['license_no'], 'license_end' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['license_end']) ? $v['license_end'] : '', 'chair_name' => $v['chair_name'], 'chair_mobile' => norm_mobile($v['chair_mobile']), 'ceo_name' => $v['ceo_name'], 'ceo_mobile' => norm_mobile($v['ceo_mobile']), 'rec_name' => $v['rec_name'], 'rec_email' => norm_email($v['rec_email']), 'rec_mobile' => $rm, 'seats' => max(0, (int) ar_digits($v['seats'])), 'academy_seats' => 0, 'academy_agreement' => '', 'notes' => '', 'ref_code' => strtoupper(bin2hex(random_bytes(3))), 'status' => 'pending', 'created_at' => now(), 'approved_at' => '']);
        $uid = ins('users', ['urole' => 'org', 'name' => $v['rec_name'], 'mobile' => $rm, 'email' => norm_email($v['rec_email']), 'pass' => password_hash($pass, PASSWORD_DEFAULT), 'org_id' => $oid, 'applicant_id' => 0, 'active' => 1, 'last_login' => now(), 'created_at' => now()]);
        $r = save_upload('license', 'license', 'org', $oid);
        ins('attempts', ['ident' => 'reg', 'ip' => client_ip(), 'ok' => 1, 'created_at' => now()]);
        session_regenerate_id(true); $_SESSION['uid'] = $uid;
        notify_staff('جمعية جديدة بانتظار الاعتماد: ' . $v['name'], '', url('orgview', ['id' => $oid]));
        flash('سُجّلت الجمعية. يمكنكم إضافة احتياجكم الوظيفي الآن، ويُنشر بعد اعتماد الجمعية.' . (is_string($r) ? ' تعذّر رفع الترخيص: ' . $r : ''));
        go(url('opps'));
    }
}
page_head('تسجيل جمعية');
foreach ($err as $m) echo '<div class="flash err">' . h($m) . '</div>';
echo '<form method="post" enctype="multipart/form-data">' . csrf_field();
echo '<div class="card"><h2>بيانات الجمعية</h2>' . f_input('name', 'اسم الجمعية', $v['name'], ['required' => true]);
echo '<div class="grid g2">' . f_input('specialty', 'التخصص', $v['specialty']) . f_select('place', 'المقر', setting_list('places'), $v['place'], ['required' => true]) . f_input('scope', 'النطاق الجغرافي', $v['scope']) . f_input('seats', 'المقاعد التدريبية المتاحة', $v['seats'], ['inputmode' => 'numeric']) . f_input('license_no', 'رقم الترخيص', $v['license_no'], ['required' => true]) . f_input('license_end', 'تاريخ انتهاء الترخيص', $v['license_end'], ['type' => 'date']) . '</div>' . f_file('license', 'صورة الترخيص') . '</div>';
echo '<div class="card"><h2>القيادة</h2><div class="grid g2">' . f_input('chair_name', 'رئيس مجلس الإدارة', $v['chair_name']) . f_input('chair_mobile', 'جواله', $v['chair_mobile'], ['inputmode' => 'tel']) . f_input('ceo_name', 'المدير التنفيذي', $v['ceo_name']) . f_input('ceo_mobile', 'جواله', $v['ceo_mobile'], ['inputmode' => 'tel']) . '</div></div>';
echo '<div class="card"><h2>مسؤول التوظيف وحساب الدخول</h2><p class="hint">تصله إشعارات المرشحين مباشرة، ويدخل برقم جواله.</p><div class="grid g2">' . f_input('rec_name', 'الاسم', $v['rec_name'], ['required' => true]) . f_input('rec_mobile', 'الجوال', $v['rec_mobile'], ['required' => true, 'inputmode' => 'tel', 'placeholder' => '05XXXXXXXX']) . f_input('rec_email', 'البريد الإلكتروني', $v['rec_email'], ['type' => 'email', 'required' => true]) . f_input('pass', 'كلمة المرور', '', ['type' => 'password', 'required' => true, 'minlength' => 8, 'autocomplete' => 'new-password', 'hint' => 'ثمانية أحرف على الأقل.']) . '</div>';
echo '<input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;width:1px;height:1px;opacity:0;pointer-events:none" aria-hidden="true">';
echo '<label class="chk"><input type="checkbox" name="consent" value="1" required><span>أقرّ بصحة البيانات، وبأن بيانات المرشحين التي تصلنا تُستعمل لغرض التوظيف في البرنامج وحده.</span></label></div>';
echo '<button class="btn block">تسجيل الجمعية</button></form>';
page_foot();
