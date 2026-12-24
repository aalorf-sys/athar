<?php
/* شعار شريك في الصفحة الرئيسية. ملف عام، ولا يُقدَّم هنا إلا شعارات الشركاء المرفوعة من الإعدادات. */
$f = row("SELECT * FROM files WHERE owner='partner' AND owner_id=? ORDER BY id DESC", [(int) get('k')]);
$path = $f ? data_dir() . '/uploads/' . $f['disk_name'] : '';
if (!$f || !in_array($f['mime'], ['image/png', 'image/jpeg'], true) || !is_file($path)) fail('الشعار غير موجود.', 404);
while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . $f['mime']);
header('Content-Length: ' . filesize($path));
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
