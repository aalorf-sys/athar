<?php
/** منصة أثر — معالج التثبيت. يعمل مرة واحدة، ثم يقفل نفسه بوجود ملف الإعداد. */
declare(strict_types=1);
require __DIR__ . '/app/boot.php';
if (installed()) { header('Location: index.php'); exit; }
start_session();

$checks = [
    'PHP 8.1 فأحدث' => PHP_VERSION_ID >= 80100,
    'PDO' => extension_loaded('pdo'),
    'MySQL أو SQLite' => extension_loaded('pdo_mysql') || extension_loaded('pdo_sqlite'),
    'mbstring' => extension_loaded('mbstring'),
    'fileinfo' => extension_loaded('fileinfo'),
    'مجلد app قابل للكتابة' => is_writable(ROOT . '/app'),
];
$ok = !in_array(false, $checks, true);
$err = '';
$v = ['driver' => extension_loaded('pdo_mysql') ? 'mysql' : 'sqlite', 'host' => 'localhost', 'name' => '', 'user' => '', 'site' => 'منصة أثر', 'admin' => '', 'mobile' => '', 'email' => ''];

if ($ok && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && hash_equals(csrf(), (string) ($_POST['_t'] ?? ''))) {
    foreach ($v as $k => $_) $v[$k] = post($k, 150);
    $pass = (string) ($_POST['pass'] ?? ''); $dbpass = (string) ($_POST['dbpass'] ?? '');
    $mobile = norm_mobile($v['mobile']);
    try {
        if ($v['admin'] === '' || $mobile === '') throw new RuntimeException('أدخل اسم مدير المنصة ورقم جواله بصيغة 05XXXXXXXX.');
        if (mb_strlen($pass) < 8) throw new RuntimeException('كلمة مرور المدير ثمانية أحرف على الأقل.');
        // مجلد البيانات: خارج المجلد العام إن أمكن، وإلا داخل storage المحمي
        $data = '';
        $outside = dirname(ROOT) . '/athar_data_' . bin2hex(random_bytes(4));
        if (is_writable(dirname(ROOT)) && @mkdir($outside, 0750)) $data = $outside;
        else {
            $data = ROOT . '/storage';
            if (!is_dir($data) && !@mkdir($data, 0750)) throw new RuntimeException('تعذّر إنشاء مجلد البيانات. اجعل مجلد المنصة قابلًا للكتابة.');
            file_put_contents($data . '/.htaccess', "Require all denied\n");
            file_put_contents($data . '/index.html', '');
        }
        @mkdir($data . '/uploads', 0750);
        if ($v['driver'] === 'sqlite') {
            if (!extension_loaded('pdo_sqlite')) throw new RuntimeException('SQLite غير متاح على هذا الخادم.');
            $dbc = ['driver' => 'sqlite', 'path' => $data . '/athar_' . bin2hex(random_bytes(6)) . '.sqlite'];
        } else {
            if ($v['name'] === '' || $v['user'] === '') throw new RuntimeException('أدخل اسم قاعدة البيانات واسم مستخدمها.');
            $dbc = ['driver' => 'mysql', 'host' => $v['host'] ?: 'localhost', 'name' => $v['name'], 'user' => $v['user'], 'pass' => $dbpass];
        }
        try { $pdo = db_connect($dbc); } catch (Throwable $e) { throw new RuntimeException('تعذّر الاتصال بقاعدة البيانات. راجع البيانات الأربعة: ' . $e->getMessage()); }
        migrate($pdo, $dbc['driver'] === 'mysql');
        $cfg = ['db' => $dbc, 'data' => $data, 'key' => bin2hex(random_bytes(24)), 'installed_at' => date('c')];
        $php = "<?php\n// ملف إعداد منصة أثر — يُنشئه معالج التثبيت. لا يُرفع إلى المستودع.\nreturn " . var_export($cfg, true) . ";\n";
        if (file_put_contents(ROOT . '/app/config.php', $php, LOCK_EX) === false) throw new RuntimeException('تعذّر كتابة ملف الإعداد في مجلد app.');
        @chmod(ROOT . '/app/config.php', 0640);
        $GLOBALS['CFG'] = $cfg;
        if (!val('SELECT COUNT(*) FROM users')) {
            $uid = ins('users', ['urole' => 'admin', 'name' => $v['admin'], 'mobile' => $mobile, 'email' => norm_email($v['email']), 'pass' => password_hash($pass, PASSWORD_DEFAULT), 'org_id' => 0, 'applicant_id' => 0, 'active' => 1, 'last_login' => '', 'created_at' => now()]);
            $_SESSION['uid'] = $uid;
        }
        set_setting('site_name', $v['site'] ?: 'منصة أثر');
        set_setting('hook_token', bin2hex(random_bytes(16)));
        session_regenerate_id(true);
        header('Location: index.php?p=dash'); exit;
    } catch (Throwable $e) { $err = $e->getMessage(); }
}

page_head('تثبيت منصة أثر');
echo '<div class="card"><h2>1. فحص المتطلبات</h2><ul class="list">';
foreach ($checks as $k => $pass) echo '<li><div class="row"><span class="t">' . h($k) . ' ' . badge($pass ? 'متوفر' : 'ناقص', $pass ? 'ok' : 'bad') . '</span></div></li>';
echo '</ul></div>';
if (!$ok) { echo '<div class="flash err">أكمل المتطلبات الناقصة ثم أعد فتح الصفحة.</div>'; page_foot(); exit; }
if ($err) echo '<div class="flash err">' . h($err) . '</div>';
echo '<form method="post" autocomplete="off">' . csrf_field();
echo '<div class="card"><h2>2. قاعدة البيانات</h2>';
$drivers = [];
if (extension_loaded('pdo_mysql')) $drivers['mysql'] = 'MySQL أو MariaDB (الموصى به)';
if (extension_loaded('pdo_sqlite')) $drivers['sqlite'] = 'SQLite: ملف واحد دون إعداد';
echo f_select('driver', 'النوع', $drivers, $v['driver'], ['noblank' => true, 'hint' => 'مع SQLite تُترك الحقول الأربعة التالية فارغة.']);
echo '<div class="grid g2">' . f_input('host', 'الخادم', $v['host']) . f_input('name', 'اسم القاعدة', $v['name']) . f_input('user', 'المستخدم', $v['user']) . f_input('dbpass', 'كلمة المرور', '', ['type' => 'password', 'autocomplete' => 'new-password']) . '</div></div>';
echo '<div class="card"><h2>3. مدير المنصة</h2>' . f_input('site', 'اسم المنصة', $v['site'], ['required' => true]);
echo '<div class="grid g2">' . f_input('admin', 'اسم المدير', $v['admin'], ['required' => true]) . f_input('mobile', 'رقم الجوال', $v['mobile'], ['required' => true, 'inputmode' => 'tel', 'placeholder' => '05XXXXXXXX']) . f_input('email', 'البريد الإلكتروني', $v['email'], ['type' => 'email']) . f_input('pass', 'كلمة المرور', '', ['type' => 'password', 'required' => true, 'minlength' => 8, 'autocomplete' => 'new-password', 'hint' => 'ثمانية أحرف على الأقل.']) . '</div></div>';
echo '<button class="btn block">تثبيت المنصة</button></form>';
page_foot();
