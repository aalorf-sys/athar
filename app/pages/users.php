<?php
$u = need('admin');
if (is_post()) {
    $act = post('act');
    if ($act === 'add') {
        $m = norm_mobile(post('mobile', 20)); $role = post('urole'); $pw = (string) ($_POST['pass'] ?? '');
        if (post('name', 150) === '' || $m === '' || !in_array($role, ['admin', 'staff', 'viewer'], true) || mb_strlen($pw) < 8) flash('أكمل الاسم والجوال والصفة وكلمة مرور من ثمانية أحرف.', 'err');
        elseif (val('SELECT COUNT(*) FROM users WHERE mobile=?', [$m])) flash('الجوال مسجل من قبل.', 'err');
        else { $id = ins('users', ['urole' => $role, 'name' => post('name', 150), 'mobile' => $m, 'email' => norm_email(post('email', 150)), 'pass' => password_hash($pw, PASSWORD_DEFAULT), 'org_id' => 0, 'applicant_id' => 0, 'active' => 1, 'last_login' => '', 'created_at' => now()]); audit('user_add', 'user', $id, $role); flash('أُضيف المستخدم.'); }
    } elseif ($act === 'toggle' || $act === 'reset') {
        $x = row('SELECT * FROM users WHERE id=?', [(int) post('id')]);
        if ($x && (int) $x['id'] !== (int) $u['id']) {
            if ($act === 'toggle') { upd('users', ['active' => $x['active'] ? 0 : 1], 'id=?', [$x['id']]); audit('user_toggle', 'user', (int) $x['id']); flash($x['active'] ? 'أُوقف الحساب.' : 'أُعيد تفعيل الحساب.'); }
            else { $pw = bin2hex(random_bytes(5)); upd('users', ['pass' => password_hash($pw, PASSWORD_DEFAULT)], 'id=?', [$x['id']]); audit('pass_reset', 'user', (int) $x['id']); flash('كلمة المرور الجديدة لـ ' . $x['name'] . ': ' . $pw); }
        }
    }
    go(url('users'));
}
$list = rows("SELECT * FROM users WHERE urole IN ('admin','staff','viewer') ORDER BY id");
page_head('المستخدمون');
echo '<ul class="list">';
foreach ($list as $x) {
    echo '<li><div class="row"><span class="t">' . h($x['name']) . ' ' . badge(ROLES[$x['urole']]) . (!$x['active'] ? ' ' . badge('موقوف', 'bad') : '') . '</span><span class="m">' . h($x['mobile']) . ' · آخر دخول: ' . (fmt_date($x['last_login'], true) ?: 'لم يدخل') . '</span>';
    if ((int) $x['id'] !== (int) $u['id']) echo '<form method="post" class="acts" style="margin-top:8px">' . csrf_field() . '<input type="hidden" name="id" value="' . $x['id'] . '"><button class="btn sm ghost" name="act" value="reset" data-confirm="إعادة ضبط كلمة المرور؟">إعادة ضبط كلمة المرور</button><button class="btn sm ghost" name="act" value="toggle">' . ($x['active'] ? 'إيقاف' : 'تفعيل') . '</button></form>';
    echo '</div></li>';
}
echo '</ul><form method="post" class="card">' . csrf_field() . '<input type="hidden" name="act" value="add"><h2>إضافة مستخدم</h2><div class="grid g2">' . f_input('name', 'الاسم', '', ['required' => true]) . f_input('mobile', 'الجوال', '', ['required' => true, 'inputmode' => 'tel']) . f_input('email', 'البريد', '', ['type' => 'email']) . f_select('urole', 'الصفة', ['staff' => 'منسق البرنامج', 'viewer' => 'مطّلع: الشركاء', 'admin' => 'مدير المنصة'], 'staff', ['noblank' => true]) . f_input('pass', 'كلمة المرور', '', ['type' => 'password', 'required' => true, 'minlength' => 8, 'autocomplete' => 'new-password']) . '</div><button class="btn">إضافة</button></form>';
page_foot();
