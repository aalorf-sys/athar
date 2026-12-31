<?php
/**
 * منصة أثر — التهيئة: الإعداد، قاعدة البيانات، الجلسة، الصلاحيات، والأدوات المشتركة.
 */
declare(strict_types=1);

const ATHAR_VERSION = '1.5.0';
define('ROOT', dirname(__DIR__));
date_default_timezone_set('Asia/Riyadh');
mb_internal_encoding('UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$GLOBALS['CFG'] = is_file(ROOT . '/app/config.php') ? require ROOT . '/app/config.php' : null;

function installed(): bool { return is_array($GLOBALS['CFG']); }
function cfg(string $k, $d = null) { return $GLOBALS['CFG'][$k] ?? $d; }
function data_dir(): string { return rtrim((string) cfg('data'), '/'); }

/* ───────────── قاعدة البيانات ───────────── */
function db_connect(array $c): PDO {
    if ($c['driver'] === 'sqlite') {
        $pdo = new PDO('sqlite:' . $c['path']);
        $pdo->exec('PRAGMA journal_mode=WAL');
        $pdo->exec('PRAGMA busy_timeout=5000');
    } else {
        $dsn = 'mysql:host=' . $c['host'] . (empty($c['port']) ? '' : ';port=' . (int) $c['port']) . ';dbname=' . $c['name'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $c['user'], $c['pass']);
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) $pdo = db_connect(cfg('db'));
    return $pdo;
}
function is_mysql(): bool { return (cfg('db')['driver'] ?? '') === 'mysql'; }
function q(string $sql, array $p = []): PDOStatement { $st = db()->prepare($sql); $st->execute($p); return $st; }
function row(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r === false ? null : $r; }
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function val(string $sql, array $p = []) { $r = q($sql, $p)->fetch(PDO::FETCH_NUM); return $r === false ? null : $r[0]; }
function ins(string $table, array $d): int {
    $cols = array_keys($d);
    q('INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($d));
    return (int) db()->lastInsertId();
}
function upd(string $table, array $d, string $where, array $p = []): void {
    if (!$d) return;
    q('UPDATE ' . $table . ' SET ' . implode(',', array_map(fn($c) => $c . '=?', array_keys($d))) . ' WHERE ' . $where, array_merge(array_values($d), $p));
}
function now(): string { return date('Y-m-d H:i:s'); }
function today(): string { return date('Y-m-d'); }

/* ───────────── نصوص وتطبيع ───────────── */
function h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function ar_digits(string $s): string {
    return strtr($s, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
}
function clean(?string $s, int $max = 500): string {
    $s = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $s) ?? '');
    return mb_substr($s, 0, $max);
}
function post(string $k, int $max = 500): string { return clean(isset($_POST[$k]) && is_string($_POST[$k]) ? $_POST[$k] : '', $max); }
function get(string $k, int $max = 200): string { return clean(isset($_GET[$k]) && is_string($_GET[$k]) ? $_GET[$k] : '', $max); }
/** يعيد الجوال بصيغة 05XXXXXXXX أو نصًّا فارغًا إن لم يصح. */
function norm_mobile(string $s): string {
    $d = preg_replace('/\D+/', '', ar_digits($s)) ?? '';
    if (strlen($d) === 12 && str_starts_with($d, '9665')) $d = '0' . substr($d, 3);
    if (strlen($d) === 14 && str_starts_with($d, '009665')) $d = '0' . substr($d, 5);
    if (strlen($d) === 9 && $d[0] === '5') $d = '0' . $d;
    return preg_match('/^05\d{8}$/', $d) ? $d : '';
}
function norm_email(string $s): string { $s = mb_strtolower(trim($s)); return filter_var($s, FILTER_VALIDATE_EMAIL) ? $s : ''; }
/** تطبيع الاسم العربي للمطابقة: يزيل التشكيل ويوحّد الهمزات والتاء المربوطة ويحذف «بن». */
function norm_name(string $s): string {
    $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $s) ?? $s;
    $s = strtr($s, ['أ'=>'ا','إ'=>'ا','آ'=>'ا','ٱ'=>'ا','ى'=>'ي','ئ'=>'ي','ؤ'=>'و','ة'=>'ه']);
    $s = mb_strtolower(preg_replace('/[^\p{L}\s]/u', ' ', $s) ?? $s);
    $t = array_values(array_filter(preg_split('/\s+/u', trim($s)) ?: [], fn($w) => $w !== '' && !in_array($w, ['بن', 'ابن', 'بنت'], true)));
    $t = array_map(fn($w) => in_array($w, ['عبد'], true) ? $w : $w, $t);
    return implode(' ', $t);
}
/** تشابه اسمين مطبَّعين من 0 إلى 1: يشترط تطابق الاسم الأول، ثم نسبة الكلمات المشتركة. */
function name_sim(string $a, string $b): float {
    $x = explode(' ', str_replace('عبد ', 'عبد', $a)); $y = explode(' ', str_replace('عبد ', 'عبد', $b));
    if (!$x[0] || !$y[0] || $x[0] !== $y[0]) return 0.0;
    $common = count(array_intersect($x, $y));
    $sim = $common / max(count($x), count($y));
    if ($common >= 2 && end($x) === end($y)) $sim = max($sim, min(1.0, $common / min(count($x), count($y)) * 0.92));
    return round($sim, 2);
}
function fmt_date(?string $d, bool $time = false): string {
    if (!$d) return '';
    $t = strtotime($d); if (!$t) return h($d);
    return date($time ? 'Y/m/d H:i' : 'Y/m/d', $t);
}
function days_since(?string $d): int { return $d ? (int) floor((time() - strtotime($d)) / 86400) : 0; }

/* ───────────── الجلسة والتنقل ───────────── */
function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') return;
    session_name('athar_sid');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    $idle = 60 * 90;
    if (isset($_SESSION['t']) && time() - $_SESSION['t'] > $idle) { $_SESSION = []; session_regenerate_id(true); }
    $_SESSION['t'] = time();
}
function url(string $p = 'home', array $a = []): string { return 'index.php?p=' . $p . ($a ? '&' . http_build_query($a) : ''); }
function base_url(): string {
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir . '/';
}
function go(string $to): void { header('Location: ' . $to); exit; }
function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'][] = [$type, $msg]; }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function csrf_field(): string { return '<input type="hidden" name="_t" value="' . csrf() . '">'; }
function is_post(): bool {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') return false;
    if (!hash_equals(csrf(), (string) ($_POST['_t'] ?? ''))) { http_response_code(400); fail('انتهت صلاحية الصفحة. أعد فتحها ثم حاول مرة أخرى.'); }
    return true;
}
function fail(string $msg, int $code = 400): void {
    http_response_code($code);
    page_head('تعذّر إتمام الطلب');
    echo '<div class="empty"><h2>تعذّر إتمام الطلب</h2><p>' . h($msg) . '</p><p><a class="btn" href="' . url('home') . '">العودة إلى الرئيسة</a></p></div>';
    page_foot(); exit;
}

/* ───────────── المستخدم والصلاحيات ───────────── */
const ROLES = ['admin' => 'مدير المنصة', 'staff' => 'منسق البرنامج', 'viewer' => 'مطّلع', 'org' => 'مسؤول التوظيف', 'applicant' => 'متقدم'];
function me(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = row('SELECT * FROM users WHERE id=? AND active=1', [(int) $_SESSION['uid']]);
            if (!$u) unset($_SESSION['uid']);
        }
    }
    return $u;
}
function role(): string { return me()['urole'] ?? ''; }
function is_staff(): bool { return in_array(role(), ['admin', 'staff'], true); }
function need(string ...$roles): array {
    $u = me();
    if (!$u) { $_SESSION['after'] = $_SERVER['REQUEST_URI'] ?? ''; go(url('login')); }
    if ($roles && !in_array($u['urole'], $roles, true)) fail('هذه الصفحة ليست ضمن صلاحياتك.', 403);
    return $u;
}
function home_for(string $role): string {
    return url(['admin' => 'dash', 'staff' => 'dash', 'viewer' => 'dash', 'org' => 'org', 'applicant' => 'me'][$role] ?? 'home');
}
function client_ip(): string { return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }
function audit(string $action, string $entity = '', int $id = 0, string $detail = ''): void {
    $r = ['user_id' => (int) (me()['id'] ?? 0), 'action' => $action, 'entity' => $entity, 'entity_id' => $id, 'detail' => mb_substr($detail, 0, 500), 'ip' => client_ip(), 'created_at' => now()];
    $r['prev'] = (string) val('SELECT hash FROM audit ORDER BY id DESC LIMIT 1'); $r['hash'] = audit_hash($r['prev'], $r);
    ins('audit', $r);
    if (empty($GLOBALS['anchoring'])) { $GLOBALS['anchoring'] = true; audit_anchor(); $GLOBALS['anchoring'] = false; }
}
function notify(int $uid, string $title, string $body = '', string $link = ''): void {
    if ($uid <= 0) return;
    ins('notifications', ['user_id' => $uid, 'title' => $title, 'body' => $body, 'link' => $link, 'is_read' => 0, 'created_at' => now()]);
    if (setting('mail_on') === '1') {
        $to = (string) val('SELECT email FROM users WHERE id=?', [$uid]);
        if ($to !== '') send_mail($to, $title, $body . ($link ? "\n\n" . base_url() . $link : ''));
    }
}
function notify_staff(string $title, string $body = '', string $link = ''): void {
    foreach (rows("SELECT id FROM users WHERE active=1 AND urole IN ('admin','staff')") as $u) notify((int) $u['id'], $title, $body, $link);
}
function send_mail(string $to, string $subject, string $body): bool {
    $from = setting('mail_from');
    if ($from === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    if (!empty($GLOBALS['mail_defer'])) { mail_queue($to, $subject, $body, (int) $GLOBALS['mail_defer'][0], (int) $GLOBALS['mail_defer'][1]); return true; }
    $name = '=?UTF-8?B?' . base64_encode(setting('site_name')) . '?=';
    $headers = "From: $name <$from>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
    return mail_deliver($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
}
/** يسلّم الرسالة عبر SMTP الموثَّق إن حُفظت كلمة مرور الصندوق، وإلا عبر دالة mail في الخادم. */
function mail_deliver(string $to, string $subject, string $body, string $headers): bool {
    $GLOBALS['mail_error'] = '';
    if (setting('smtp_pass') === '') {
        $ok = @mail($to, $subject, $body, $headers);
        if (!$ok) $GLOBALS['mail_error'] = 'رفض الخادم تسليم الرسالة.';
        return $ok;
    }
    try { smtp_send($to, $subject, $body, $headers); return true; }
    catch (RuntimeException $e) { $GLOBALS['mail_error'] = $e->getMessage(); error_log('[athar mail] ' . $e->getMessage()); return false; }
}
function smtp_send(string $to, string $subject, string $body, string $headers): void {
    $host = setting('smtp_host'); $port = (int) setting('smtp_port'); $from = setting('mail_from');
    if ($host === '' || preg_match('/[\r\n<>]/', $to . $from)) throw new RuntimeException('إعدادات خادم الإرسال ناقصة.');
    $local = $host === '127.0.0.1'; // للاختبار المحلي فقط: بلا تشفير
    $s = @stream_socket_client(($port === 465 && !$local ? 'ssl://' : 'tcp://') . "$host:$port", $en, $es, 15);
    if (!$s) throw new RuntimeException("تعذّر الاتصال بخادم الإرسال: $es");
    stream_set_timeout($s, 20);
    $ask = function (?string $line, array $ok, string $step) use ($s): void {
        if ($line !== null) fwrite($s, $line . "\r\n");
        $reply = '';
        while (($r = fgets($s, 1024)) !== false) { $reply .= $r; if (isset($r[3]) && $r[3] === ' ') break; }
        if (!in_array((int) substr($reply, 0, 3), $ok, true)) throw new RuntimeException("خادم الإرسال رفض خطوة $step: " . trim(substr($reply, 0, 200)));
    };
    try {
        $me = substr((string) strrchr($from, '@'), 1) ?: 'localhost';
        $ask(null, [220], 'الاتصال');
        $ask("EHLO $me", [250], 'التعريف');
        if ($port !== 465 && !$local) {
            $ask('STARTTLS', [220], 'التشفير');
            if (!@stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('تعذّر تشفير الاتصال.');
            $ask("EHLO $me", [250], 'التعريف');
        }
        $ask('AUTH LOGIN', [334], 'الدخول');
        $ask(base64_encode($from), [334], 'الدخول');
        $ask(base64_encode(setting('smtp_pass')), [235], 'الدخول (تحقق من كلمة مرور الصندوق)');
        $ask("MAIL FROM:<$from>", [250], 'المرسل');
        $ask("RCPT TO:<$to>", [250, 251], 'المستلم');
        $ask('DATA', [354], 'البدء');
        $msg = "Date: " . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . "@$me>\r\nTo: <$to>\r\nSubject: $subject\r\n$headers\r\n\r\n" . $body;
        $msg = preg_replace('/\r\n|\r|\n/', "\r\n", $msg);
        fwrite($s, preg_replace('/^\./m', '..', $msg) . "\r\n");
        $ask('.', [250], 'الإرسال');
        @fwrite($s, "QUIT\r\n");
    } finally { fclose($s); }
}
/** بريد نصي مع مرفق واحد. */
function send_mail_attach(string $to, string $subject, string $body, string $filename, string $bytes, string $mime = 'application/pdf'): bool {
    $from = setting('mail_from');
    if ($from === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $name = '=?UTF-8?B?' . base64_encode(setting('site_name')) . '?=';
    $b = 'athar-' . bin2hex(random_bytes(12));
    $headers = "From: $name <$from>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$b\"";
    $msg = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body))
        . "--$b\r\nContent-Type: $mime; name=\"$filename\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$filename\"\r\n\r\n" . chunk_split(base64_encode($bytes)) . "--$b--\r\n";
    return mail_deliver($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $msg, $headers);
}
/** رابط واتساب برسالة جاهزة. */
function wa_link(string $mobile, string $text): string {
    $m = norm_mobile($mobile);
    return $m === '' ? '' : 'https://wa.me/966' . substr($m, 1) . '?text=' . rawurlencode($text);
}

/* ───────────── الإعدادات ───────────── */
function settings_all(bool $reload = false): array {
    static $s = null;
    if ($s === null || $reload) { $s = []; foreach (rows('SELECT k, v FROM settings') as $r) $s[$r['k']] = (string) $r['v']; }
    return $s;
}
function setting(string $k): string { $s = settings_all(); return $s[$k] ?? (string) (DEFAULTS[$k] ?? ''); }
function setting_list(string $k): array { return array_values(array_filter(array_map('trim', preg_split('/[\n،,]+/u', setting($k)) ?: []), 'strlen')); }
function setting_json(string $k): array { $v = json_decode(setting($k), true); return is_array($v) ? $v : []; }
function set_setting(string $k, string $v): void {
    if (val('SELECT COUNT(*) FROM settings WHERE k=?', [$k])) upd('settings', ['v' => $v], 'k=?', [$k]);
    else ins('settings', ['k' => $k, 'v' => $v]);
    settings_all(true);
}

/* ───────────── المرفقات ───────────── */
const UPLOAD_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
const FILE_KINDS = ['cv' => 'السيرة الذاتية', 'cert' => 'شهادة المؤهل', 'exp' => 'شهادة خبرة', 'assess' => 'تقرير مقياس', 'license' => 'الترخيص', 'jd' => 'الوصف الوظيفي', 'logo' => 'الشعار', 'other' => 'مستند آخر'];
/** يحفظ ملفًا مرفوعًا بعد فحص نوعه وحجمه. يعيد رقم الملف، أو نصَّ الخطأ. */
function save_upload(string $field, string $kind, string $owner, int $owner_id) {
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? 4) === UPLOAD_ERR_NO_FILE) return 0;
    if ($f['error'] !== UPLOAD_ERR_OK) return 'تعذّر رفع الملف. قد يكون حجمه أكبر من المسموح.';
    $max = max(1, (int) setting('upload_mb')) * 1048576;
    if ($f['size'] > $max) return 'حجم الملف أكبر من ' . setting('upload_mb') . ' ميغابايت.';
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset(UPLOAD_TYPES[$mime])) return 'الصيغة غير مقبولة. المقبول: PDF أو صورة JPG أو PNG.';
    $dir = data_dir() . '/uploads/' . date('Y');
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) return 'تعذّر تجهيز مجلد المرفقات.';
    $stored = date('Y') . '/' . bin2hex(random_bytes(16)) . '.' . UPLOAD_TYPES[$mime];
    if (!move_uploaded_file($f['tmp_name'], data_dir() . '/uploads/' . $stored)) return 'تعذّر حفظ الملف.';
    return ins('files', ['owner' => $owner, 'owner_id' => $owner_id, 'kind' => $kind, 'orig_name' => mb_substr(basename((string) $f['name']), 0, 150), 'disk_name' => $stored, 'mime' => $mime, 'size' => (int) $f['size'], 'user_id' => (int) (me()['id'] ?? 0), 'created_at' => now()]);
}
function files_of(string $owner, int $id): array { return rows('SELECT * FROM files WHERE owner=? AND owner_id=? ORDER BY id DESC', [$owner, $id]); }

/* ───────────── الواجهة ───────────── */
function nav_items(): array {
    return match (role()) {
        'applicant' => [['me', 'طلبي', 'home'], ['profile', 'ملفي', 'user'], ['mynoms', 'ترشيحاتي', 'star'], ['notif', 'الإشعارات', 'bell']],
        'org' => [['org', 'المرشحون', 'star'], ['opps', 'فرص التدريب', 'grid'], ['vac', 'الوظائف', 'case'], ['orgprofile', 'جمعيتي', 'home'], ['notif', 'الإشعارات', 'bell']],
        'staff' => [['dash', 'اليوم', 'home'], ['applicants', 'المتقدمون', 'user'], ['match', 'المواءمة', 'star'], ['more', 'المزيد', 'grid']],
        'admin' => [['dash', 'المؤشرات', 'home'], ['applicants', 'المتقدمون', 'user'], ['orgs', 'الجمعيات', 'case'], ['more', 'المزيد', 'grid']],
        'viewer' => [['dash', 'المؤشرات', 'home'], ['talent', 'المواهب', 'star'], ['notif', 'الإشعارات', 'bell']],
        default => [],
    };
}
function icon(string $n): string {
    $p = [
        'home' => '<path d="M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/>',
        'star' => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>',
        'bell' => '<path d="M6 16V11a6 6 0 1 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
        'case' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    ][$n] ?? '';
    return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}
function page_head(string $title, array $o = []): void {
    $u = installed() ? me() : null;
    $site = installed() ? setting('site_name') : 'منصة أثر';
    $cur = $GLOBALS['PAGE'] ?? '';
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($title) . ' | ' . h($site) . '</title>';
    if (!empty($o['desc'])) echo '<meta name="description" content="' . h($o['desc']) . '"><meta property="og:title" content="' . h($title) . '"><meta property="og:description" content="' . h($o['desc']) . '"><meta property="og:type" content="website"><meta property="og:image" content="' . h(base_url()) . 'assets/logo.jpg">';
    echo '<meta name="theme-color" content="#2F6B5A"><link rel="manifest" href="assets/manifest.webmanifest"><link rel="icon" href="assets/icon.svg" type="image/svg+xml">';
    echo '<link rel="stylesheet" href="assets/app.css?v=' . ATHAR_VERSION . '"></head><body class="' . h($o['class'] ?? '') . ($u ? ' has-nav' : '') . '">';
    echo '<header class="top"><a class="brand" href="' . ($u ? home_for($u['urole']) : url('home')) . '"><img src="assets/logo-mark.jpg" alt="" width="36" height="36"><span>' . h($site) . '</span></a>';
    if ($u) {
        $n = (int) val('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0', [$u['id']]);
        echo '<nav class="topnav">';
        foreach (nav_items() as [$p, $label]) echo '<a href="' . url($p) . '"' . ($cur === $p ? ' aria-current="page"' : '') . '>' . h($label) . '</a>';
        echo '</nav><a class="who" href="' . url('account') . '" title="حسابي">' . ($n ? '<b class="dot">' . $n . '</b>' : '') . '<span>' . h(mb_strimwidth($u['name'], 0, 22, '…')) . '</span></a>';
    } elseif (installed() && empty($o['bare'])) {
        echo '<a class="toplink" href="' . url('jobs') . '"' . (in_array($cur, ['jobs', 'job', 'jobtrack'], true) ? ' aria-current="page"' : '') . '>الفرص الوظيفية</a><a class="btn sm ghost" href="' . url('login') . '">دخول</a>';
    }
    echo '</header><main class="wrap">';
    if (!empty($_SESSION['flash'])) {
        foreach ($_SESSION['flash'] as [$t, $m]) echo '<div class="flash ' . h($t) . '" role="status">' . h($m) . '</div>';
        unset($_SESSION['flash']);
    }
    if (empty($o['notitle'])) echo '<h1 class="pt">' . h($title) . '</h1>';
}
function page_foot(): void {
    echo '</main>';
    if (installed() && me()) {
        $cur = $GLOBALS['PAGE'] ?? '';
        echo '<nav class="tabbar" aria-label="التنقل الرئيس">';
        foreach (nav_items() as [$p, $label, $ic]) echo '<a href="' . url($p) . '"' . ($cur === $p ? ' aria-current="page"' : '') . '>' . icon($ic) . '<span>' . h($label) . '</span></a>';
        echo '</nav>';
    }
    echo '<script src="assets/app.js?v=' . ATHAR_VERSION . '" defer></script></body></html>';
}
/* حقول النماذج */
function attrs(array $a): string {
    $o = '';
    foreach ($a as $k => $v) { if ($v === false || $v === null || in_array($k, ['hint'], true)) continue; $o .= $v === true ? " $k" : ' ' . $k . '="' . h($v) . '"'; }
    return $o;
}
function f_input(string $name, string $label, $val = '', array $a = []): string {
    $a += ['type' => 'text', 'id' => 'f_' . $name];
    $hint = isset($a['hint']) ? '<small>' . h($a['hint']) . '</small>' : '';
    return '<label class="fld"><span>' . h($label) . (!empty($a['required']) ? ' <i>*</i>' : '') . '</span><input name="' . h($name) . '" value="' . h($val) . '"' . attrs($a) . '>' . $hint . '</label>';
}
function f_area(string $name, string $label, $val = '', array $a = []): string {
    $a += ['rows' => 3, 'id' => 'f_' . $name];
    $hint = isset($a['hint']) ? '<small>' . h($a['hint']) . '</small>' : '';
    return '<label class="fld"><span>' . h($label) . (!empty($a['required']) ? ' <i>*</i>' : '') . '</span><textarea name="' . h($name) . '"' . attrs($a) . '>' . h($val) . '</textarea>' . $hint . '</label>';
}
function f_select(string $name, string $label, array $opts, $val = '', array $a = []): string {
    $a += ['id' => 'f_' . $name];
    $o = empty($a['noblank']) ? '<option value="">اختر</option>' : '';
    unset($a['noblank']);
    foreach ($opts as $k => $t) { $k = is_int($k) && array_is_list($opts) ? $t : $k; $o .= '<option value="' . h($k) . '"' . ((string) $k === (string) $val ? ' selected' : '') . '>' . h($t) . '</option>'; }
    $hint = isset($a['hint']) ? '<small>' . h($a['hint']) . '</small>' : '';
    return '<label class="fld"><span>' . h($label) . (!empty($a['required']) ? ' <i>*</i>' : '') . '</span><select name="' . h($name) . '"' . attrs($a) . '>' . $o . '</select>' . $hint . '</label>';
}
function f_file(string $name, string $label, array $a = []): string {
    $a += ['accept' => '.pdf,.jpg,.jpeg,.png,application/pdf,image/*', 'id' => 'f_' . $name];
    return '<label class="fld"><span>' . h($label) . (!empty($a['required']) ? ' <i>*</i>' : '') . '</span><input type="file" name="' . h($name) . '"' . attrs($a) . '><small>PDF أو صورة، بحد أقصى ' . h(setting('upload_mb')) . ' ميغابايت.</small></label>';
}
function badge(string $text, string $tone = ''): string { return '<span class="bdg ' . h($tone) . '">' . h($text) . '</span>'; }
function kv(array $pairs): string {
    $o = '<dl class="kv">';
    foreach ($pairs as $k => $v) if ($v !== '' && $v !== null) $o .= '<div><dt>' . h($k) . '</dt><dd>' . (is_array($v) ? $v[0] : h($v)) . '</dd></div>';
    return $o . '</dl>';
}
function pager(int $total, int $per, int $page, array $keep): string {
    $pages = (int) ceil($total / $per);
    if ($pages < 2) return '';
    $o = '<nav class="pager">';
    if ($page > 1) $o .= '<a class="btn sm ghost" href="' . url($GLOBALS['PAGE'], $keep + ['pg' => $page - 1]) . '">السابق</a>';
    $o .= '<span>صفحة ' . $page . ' من ' . $pages . '</span>';
    if ($page < $pages) $o .= '<a class="btn sm ghost" href="' . url($GLOBALS['PAGE'], $keep + ['pg' => $page + 1]) . '">التالي</a>';
    return $o . '</nav>';
}
function csv_out(string $filename, array $head, iterable $rowsIter): void {
    $code = issue_code(); $o = fopen('php://temp', 'w+');
    fwrite($o, "\xEF\xBB\xBF");
    if ($head) $head[0] .= zw_mark($code);  // ختم خفي في أول ترويسة
    fputcsv($o, $head); $n = 0;
    foreach ($rowsIter as $r) { $n++; fputcsv($o, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, array_values($r))); }
    fputcsv($o, ['معرّف النسخة', $code, 'صدّرها ' . (me()['name'] ?? '') . ' في ' . now()]);
    rewind($o); $bin = (string) stream_get_contents($o); fclose($o);
    issue_record($code, 'csv', 'export', 0, $filename, $bin, $n . ' صفًّا');
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($bin));
    echo $bin; exit;
}

require ROOT . '/app/domain.php';
if (PHP_SAPI !== 'cli') start_session();
