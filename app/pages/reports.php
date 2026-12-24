<?php
/* التقارير والتصدير: ملفات CSV تفتح في Excel، وتقارير A4، ونسخة احتياطية للمدير. */
$u = need('admin', 'staff');
$x = get('x');
if ($x === 'applicants') {
    $w = ['1=1']; $p = [];
    if (isset(APP_STATUS[get('st')])) { $w[] = 'status=?'; $p[] = get('st'); }
    if (get('pl', 80) !== '') { $w[] = 'place=?'; $p[] = get('pl', 80); }
    if (in_array(get('tr'), ['direct', 'open'], true)) { $w[] = 'track=?'; $p[] = get('tr'); }
    audit('export', 'applicants');
    $gen = (function () use ($w, $p) { foreach (rows('SELECT * FROM applicants WHERE ' . implode(' AND ', $w) . ' ORDER BY id', $p) as $a) { $r = results_hidden($a['status']) ? [] : adopted_results((int) $a['id']); yield [$a['id'], $a['name'], $a['gender'], age_of($a['birth']), $a['mobile'], $a['email'], $a['place'], $a['qual'], $a['major'], $a['school'], $a['grad_year'], (float) $a['gpa'], $a['gpa_scale'], $a['exp_years'], $a['skills'], $a['prefs'], $a['track'] === 'direct' ? 'ترشيح الجمعية مباشرة' : 'ترشح فردي', app_status_label($a['status']), $r['holland']['top'] ?? '', $r['disc']['top'] ?? '', $r['herrmann']['top'] ?? '', $a['cohort'], $a['submitted_at']]; } })();
    csv_out('applicants-' . today() . '.csv', ['الرقم', 'الاسم', 'الجنس', 'العمر', 'الجوال', 'البريد', 'السكن', 'المؤهل', 'التخصص', 'الجهة التعليمية', 'سنة التخرج', 'المعدل', 'سلّم المعدل', 'سنوات الخبرة', 'المهارات', 'الرغبات', 'المسار', 'الحالة', 'هولاند', 'دسك', 'هيرمان', 'الدفعة', 'تاريخ الإرسال'], $gen);
}
if ($x === 'orgs') { audit('export', 'orgs'); csv_out('orgs-' . today() . '.csv', ['الرقم', 'الاسم', 'التخصص', 'المقر', 'النطاق', 'رقم الترخيص', 'انتهاء الترخيص', 'رئيس المجلس', 'جواله', 'المدير التنفيذي', 'جواله', 'مسؤول التوظيف', 'بريده', 'جواله', 'المقاعد', 'مقاعد الأكاديمية', 'اتفاقية الأكاديمية', 'الحالة'], array_map(fn($g) => [$g['id'], $g['name'], $g['specialty'], $g['place'], $g['scope'], $g['license_no'], $g['license_end'], $g['chair_name'], $g['chair_mobile'], $g['ceo_name'], $g['ceo_mobile'], $g['rec_name'], $g['rec_email'], $g['rec_mobile'], $g['seats'], $g['academy_seats'], $g['academy_agreement'], ORG_STATUS[$g['status']][0]], rows('SELECT * FROM orgs ORDER BY id'))); }
if ($x === 'opps') { audit('export', 'opps'); csv_out('opportunities-' . today() . '.csv', ['الرقم', 'الجمعية', 'المسمى', 'المجال', 'العدد', 'المقبولون', 'المؤهل الأدنى', 'المقر', 'نوع الدوام', 'الراتب', 'الحالة'], array_map(fn($o) => [$o['id'], $o['org_name'], $o['title'], $o['field'], $o['seats'], $o['taken'], $o['min_qual'], $o['place'], $o['work_type'], $o['salary'], OPP_STATUS[$o['status']][0]], rows("SELECT o.*, g.name AS org_name, (SELECT COUNT(*) FROM nominations n WHERE n.opp_id=o.id AND n.status='accepted') AS taken FROM opportunities o JOIN orgs g ON g.id=o.org_id ORDER BY o.id"))); }
if ($x === 'noms') { audit('export', 'noms'); csv_out('nominations-' . today() . '.csv', ['الرقم', 'المتقدم', 'الفرصة', 'الجمعية', 'النقاط', 'الحالة', 'تاريخ الترشيح', 'تاريخ البث', 'رد الجمعية', 'موعد المقابلة', 'القرار', 'سبب الاعتذار'], array_map(fn($n) => [$n['id'], $n['aname'], $n['title'], $n['org_name'], $n['score'], NOM_STATUS[$n['status']][0], $n['created_at'], $n['sent_at'], $n['org_at'], $n['interview_at'], $n['decided_at'], $n['decline_reason']], rows('SELECT n.*, a.name AS aname, o.title, g.name AS org_name FROM nominations n JOIN applicants a ON a.id=n.applicant_id JOIN opportunities o ON o.id=n.opp_id JOIN orgs g ON g.id=n.org_id ORDER BY n.id'))); }
if ($x === 'talent') {
    audit('export', 'talent');
    [, , $all] = talent_dataset('merit_fit');
    $head = ['الرقم', 'الاسم', 'الحالة']; foreach (IDX_LABELS as $l) $head[] = $l; foreach (NINE as $d) $head[] = 'مربع: ' . $d[0];
    $out = [];
    foreach ($all as $r) { $line = [$r['a']['id'], $r['a']['name'], app_status_label($r['a']['status'])]; foreach (IDX_LABELS as $k => $_) $line[] = $r['idx'][$k] ?? ''; foreach (NINE as $k => $_) { $pl = nine_place($r['idx'], $k); $line[] = $pl ? BOXES[$pl[3]][$pl[2]][0] : 'بيانات ناقصة'; } $out[] = $line; }
    csv_out('talent-' . today() . '.csv', $head, $out);
}
if ($x === 'backup' && $u['urole'] === 'admin') {
    if (!class_exists('ZipArchive')) fail('إضافة Zip غير مفعّلة على الخادم.');
    $tmp = tempnam(sys_get_temp_dir(), 'athar'); $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
    foreach (array_keys(schema()) as $t) $z->addFromString('db/' . $t . '.json', json_encode(rows('SELECT * FROM ' . $t), JSON_UNESCAPED_UNICODE));
    $base = data_dir() . '/uploads';
    if (is_dir($base)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile()) $z->addFile($f->getPathname(), 'uploads/' . substr($f->getPathname(), strlen($base) + 1));
    $z->close(); audit('backup');
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="athar-backup-' . date('Ymd-His') . '.zip"'); header('Content-Length: ' . filesize($tmp));
    readfile($tmp); unlink($tmp); exit;
}
page_head('التقارير والتصدير');
echo '<div class="card"><h2>تقارير A4 للطباعة</h2><ul class="list">';
foreach ([['R03', [], 'تقرير المتقدمين وتصنيفهم'], ['R04', [], 'تقرير الاحتياجات والفرص الوظيفية'], ['R02', ['m' => 'all'], 'تقرير تحليل المواهب: الطرق الخمس']] as [$d, $a, $t]) echo '<li><a class="row" target="_blank" rel="noopener" href="' . url('print', ['doc' => $d] + $a) . '"><span class="t">' . h($t) . '</span></a></li>';
echo '</ul></div><div class="card"><h2>تصدير إلى Excel</h2><p class="hint">ملفات CSV بترميز يفتح العربية في Excel مباشرة.</p><ul class="list">';
foreach (['applicants' => 'المتقدمون ونتائج مقاييسهم', 'orgs' => 'الجمعيات', 'opps' => 'الفرص الوظيفية', 'noms' => 'الترشيحات والمقابلات', 'talent' => 'مؤشرات المواهب ومربعاتها'] as $k => $t) echo '<li><a class="row" href="' . url('reports', ['x' => $k]) . '"><span class="t">' . h($t) . '</span></a></li>';
echo '</ul></div>';
if ($u['urole'] === 'admin') echo '<div class="card"><h2>نسخة احتياطية</h2><p class="hint">ملف مضغوط فيه جداول القاعدة والمرفقات. احفظه في مكان آمن، ففيه بيانات شخصية.</p><a class="btn ghost" href="' . url('reports', ['x' => 'backup']) . '">تنزيل نسخة احتياطية</a></div>';
page_foot();
