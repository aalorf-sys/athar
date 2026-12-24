<?php
/* تقديم المرفقات بعد التحقق من الصلاحية. لا يصل أحد إلى مستند برابطه المباشر. */
$u = need();
$f = row('SELECT * FROM files WHERE id=?', [(int) get('id')]);
if (!$f) fail('الملف غير موجود.', 404);
$ok = is_staff() || $f['owner'] === 'setting';
if (!$ok && $f['owner'] === 'applicant') {
    if ($u['urole'] === 'applicant') $ok = (int) $u['applicant_id'] === (int) $f['owner_id'];
    elseif ($u['urole'] === 'org') $ok = (bool) val("SELECT COUNT(*) FROM nominations WHERE applicant_id=? AND org_id=? AND status IN ('prelim','interview','evaluated','accepted')", [$f['owner_id'], $u['org_id']]);
}
if (!$ok && $f['owner'] === 'org') $ok = $u['urole'] === 'org' && (int) $u['org_id'] === (int) $f['owner_id'];
if (!$ok && $f['owner'] === 'opp') $ok = $u['urole'] === 'org' && (int) val('SELECT org_id FROM opportunities WHERE id=?', [$f['owner_id']]) === (int) $u['org_id'];
if (!$ok && $f['owner'] === 'japp') $ok = $u['urole'] === 'org' && (int) val('SELECT org_id FROM job_apps WHERE id=?', [$f['owner_id']]) === (int) $u['org_id'];
if (!$ok) fail('لا تملك صلاحية فتح هذا الملف.', 403);
$path = data_dir() . '/uploads/' . $f['disk_name'];
if (!is_file($path)) fail('الملف غير متاح على الخادم.', 404);
if (in_array($f['owner'], ['applicant', 'japp'], true) && !($u['urole'] === 'applicant')) audit('file_open', 'file', (int) $f['id']);
while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . $f['mime']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . rawurlencode($f['orig_name']) . '"');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
