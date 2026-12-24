<?php
$u = need();
if (is_post() && post('act') === 'pass') {
    $new = (string) ($_POST['new'] ?? '');
    $min = $u['urole'] === 'applicant' ? 6 : 8;
    if (!password_verify((string) ($_POST['old'] ?? ''), $u['pass'])) flash('الرمز الحالي غير صحيح.', 'err');
    elseif (mb_strlen($new) < $min) flash('الرمز الجديد ' . $min . ' خانات على الأقل.', 'err');
    else { upd('users', ['pass' => password_hash($new, PASSWORD_DEFAULT)], 'id=?', [$u['id']]); audit('password_change', 'user', (int) $u['id']); flash('تم تغيير رمز الدخول.'); }
    go(url('account'));
}
page_head('حسابي');
echo '<div class="card">' . kv(['الاسم' => $u['name'], 'الصفة' => ROLES[$u['urole']], 'الجوال' => $u['mobile'], 'البريد' => $u['email']]) . '</div>';
?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="act" value="pass">
  <h2>تغيير رمز الدخول</h2>
  <div class="grid g2"><?= f_input('old', 'الرمز الحالي', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) . f_input('new', 'الرمز الجديد', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?></div>
  <button class="btn">حفظ</button>
</form>
<form method="post" action="<?= url('logout') ?>"><?= csrf_field() ?><button class="btn ghost block">تسجيل الخروج</button></form>
<?php page_foot();
