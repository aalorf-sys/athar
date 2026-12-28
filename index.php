<?php
/** منصة أثر — المدخل الوحيد: يوجّه كل طلب إلى صفحته. */
declare(strict_types=1);
require __DIR__ . '/app/boot.php';
if (!installed()) { header('Location: install.php'); exit; }

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: no-store');

$p = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($_GET['p'] ?? 'home'))) ?: 'home';
$GLOBALS['PAGE'] = $p;
$file = ROOT . '/app/pages/' . $p . '.php';
ob_start();
try {
    if (!is_file($file)) fail('الصفحة غير موجودة.', 404);
    if (setting('schema_v') !== ATHAR_VERSION) { migrate(db(), is_mysql()); set_setting('schema_v', ATHAR_VERSION); upgrade_tasks(); }  // ترقية القاعدة آليًا بعد التحديث
    housekeeping();
    link_guard();
    if (is_staff()) mail_drain(3);
    require $file;
} catch (Throwable $e) {
    while (ob_get_level() > 1) ob_end_clean();
    ob_clean();
    error_log('[athar] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    fail('حدث خطأ غير متوقع. حاول مرة أخرى، وإن تكرر فأبلغ إدارة المنصة.', 500);
}
ob_end_flush();
