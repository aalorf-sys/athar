<?php
if (me()) go(home_for(role()));
$ident = '';
if (is_post()) {
    $ident = post('ident', 150);
    $key = norm_mobile($ident) ?: norm_email($ident);
    $since = date('Y-m-d H:i:s', time() - 900);
    $fails = (int) val('SELECT COUNT(*) FROM attempts WHERE ok=0 AND created_at>? AND (ident=? OR ip=?)', [$since, $key, client_ip()]);
    if ($fails >= 5) flash('محاولات كثيرة خاطئة. انتظر ربع ساعة ثم حاول.', 'err');
    else {
        $u = $key === '' ? null : row('SELECT * FROM users WHERE active=1 AND (mobile=? OR (email<>\'\' AND email=?)) ORDER BY id LIMIT 1', [$key, $key]);
        $good = $u && password_verify((string) ($_POST['pass'] ?? ''), $u['pass']);
        ins('attempts', ['ident' => $key, 'ip' => client_ip(), 'ok' => $good ? 1 : 0, 'created_at' => now()]);
        if ($good) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int) $u['id'];
            upd('users', ['last_login' => now()], 'id=?', [$u['id']]);
            $after = (string) ($_SESSION['after'] ?? ''); unset($_SESSION['after']);
            go($after !== '' && str_contains($after, 'index.php?p=') && !str_contains($after, '//') ? $after : home_for($u['urole']));
        }
        flash('رقم الجوال أو رمز الدخول غير صحيح.', 'err');
    }
    go(url('login'));
}
page_head('الدخول');
?>
<form method="post" class="card" style="max-width:460px;margin-inline:auto"><?= csrf_field() ?>
  <img class="form-logo" src="assets/logo.jpg" alt="">
  <?= f_input('ident', 'رقم الجوال', $ident, ['required' => true, 'inputmode' => 'tel', 'placeholder' => '05XXXXXXXX', 'autocomplete' => 'username', 'hint' => 'ولمن سجّل بريده أن يدخل به.']) ?>
  <?= f_input('pass', 'رمز الدخول', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
  <button class="btn block">دخول</button>
  <p class="hint mt">نسيت الرمز؟ تواصل مع فريق البرنامج ليعيد ضبطه.</p>
  <p class="hint">ليس لديك حساب؟ <a href="<?= url('apply') ?>">سجّل متقدمًا</a> أو <a href="<?= url('orgreg') ?>">سجّل جمعية</a>.</p>
</form>
<?php page_foot();
