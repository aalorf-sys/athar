<?php
/* تقديم المرفقات بعد التحقق من الصلاحية. لا يصل أحد إلى مستند برابطه المباشر. */
$u = need();
$f = row('SELECT * FROM files WHERE id=?', [(int) get('id')]);
if (!$f) fail('الملف غير موجود.', 404);
$ok = is_staff() || $f['owner'] === 'setting';
if (!$ok && $f['owner'] === 'applicant') {
    if ($u['urole'] === 'applicant') $ok = (int) $u['applicant_id'] === (int) $f['owner_id'];
    elseif ($u['urole'] === 'org') $ok = (bool) val("SELECT COUNT(*) FROM nominations WHERE applicant_id=? AND org_id=? AND status IN ('prelim','interview','evaluated','accepted')", [$f['owner_id'], $u['org_id']])
        || (setting('pool_on') === '1' && setting('pool_contact') === '1' && (bool) val('SELECT COUNT(*) FROM reveals WHERE org_id=? AND applicant_id=?', [$u['org_id'], $f['owner_id']]));
}
if (!$ok && $f['owner'] === 'org') $ok = $u['urole'] === 'org' && (int) $u['org_id'] === (int) $f['owner_id'];
if (!$ok && $f['owner'] === 'opp') $ok = $u['urole'] === 'org' && (int) val('SELECT org_id FROM opportunities WHERE id=?', [$f['owner_id']]) === (int) $u['org_id'];
if (!$ok && $f['owner'] === 'japp') $ok = $u['urole'] === 'org' && (int) val('SELECT org_id FROM job_apps WHERE id=?', [$f['owner_id']]) === (int) $u['org_id'];
if (!$ok) fail('لا تملك صلاحية فتح هذا الملف.', 403);
$path = data_dir() . '/uploads/' . $f['disk_name'];
if (!is_file($path)) fail('الملف غير متاح على الخادم.', 404);
$bin = null;
if (in_array($f['owner'], ['applicant', 'japp'], true) && !($u['urole'] === 'applicant')) {
    // نسخة لغير صاحبها: تُقيَّد بمعرّف وبصمة، وتُختم إن كانت صورة
    $code = issue_code(); $bin = stamp_image($path, (string) $f['mime'], $code . '  ' . date('Y/m/d H:i') . '  U' . (int) $u['id']);
    $stamped = $bin !== null; if ($bin === null) $bin = (string) file_get_contents($path);
    issue_record($code, 'file', 'file', (int) $f['id'], (string) $f['orig_name'], $bin, ($stamped ? 'مختومة' : 'بلا ختم') . ' · ' . $f['owner'] . ' #' . $f['owner_id']);
    audit('file_open', 'file', (int) $f['id'], $code);
}
while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . $f['mime']);
header('Content-Length: ' . ($bin !== null ? strlen($bin) : filesize($path)));
header('Content-Disposition: inline; filename="' . rawurlencode($f['orig_name']) . '"');
header('X-Content-Type-Options: nosniff');
if ($bin !== null) echo $bin; else readfile($path);
exit;
