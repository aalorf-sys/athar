<?php
/**
 * منصة أثر — الفرز المتقدم للمتقدمين وتصديرهم إلى Excel.
 * التصفية والترتيب يجريان على مجموعة واحدة تُعرض في الصفحة وتُصدَّر كما هي.
 */
declare(strict_types=1);

const XP_SORTS = ['new' => 'الأحدث إرسالًا', 'old' => 'الأقدم إرسالًا', 'name' => 'الاسم أبجديًّا', 'age_asc' => 'الأصغر سنًّا', 'age_desc' => 'الأكبر سنًّا', 'gpa' => 'الأعلى معدلًا', 'qual' => 'الأعلى مؤهلًا', 'exp' => 'الأكثر خبرة', 'tests' => 'الأكثر إنجازًا للمقاييس', 'stage' => 'الأبعد في المراحل', 'place' => 'السكن', 'fit' => 'الأعلى توافقًا مع المجال المختار'];
const XP_GROUPS = ['elig' => 'بيانات الأهلية', 'person' => 'البيانات الشخصية', 'edu' => 'المؤهل والخبرة', 'files' => 'روابط المرفقات', 'tests' => 'نتائج المقاييس', 'links' => 'روابط الملف والتقرير والاستمارات', 'iv' => 'ورقة استمارة المقابلة'];
const XP_FILEKINDS = ['cv' => 'السيرة الذاتية', 'cert' => 'شهادة المؤهل', 'exp' => 'شهادة الخبرة', 'other' => 'مستند آخر'];

/** مدير المنصة يرى نتائج المقاييس دائمًا. المنسق (الفارز) لا يراها قبل قرار الفرز. */
function can_see_results(string $status): bool { return !results_hidden($status) || (role() === 'admin' && setting('admin_results') === '1'); }

function xp_list(string $k, array $allowed): array { $v = $_GET[$k] ?? []; $v = is_array($v) ? $v : [$v]; return array_values(array_intersect($allowed, array_map('strval', $v))); }
function xp_filters(): array {
    $date = fn(string $k): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', get($k, 10)) ? get($k, 10) : '';
    $num = fn(string $k): ?int => get($k, 4) === '' ? null : max(0, (int) ar_digits(get($k, 4)));
    $yn = fn(string $k): string => in_array(get($k), ['1', '0'], true) ? get($k) : '';
    $letter = fn(string $k, string $tool): string => isset(TOOLS[$tool]['dims'][strtoupper(get($k, 1))]) ? strtoupper(get($k, 1)) : '';
    return [
        'q' => get('q', 80), 'st' => xp_list('st', array_keys(APP_STATUS)), 'stage' => (int) get('stage'), 'pl' => xp_list('pl', setting_list('places')),
        'gender' => in_array(get('gender'), ['ذكر', 'أنثى'], true) ? get('gender') : '', 'qual' => xp_list('qual', QUALS), 'pref' => in_array(get('pref', 80), setting_list('fields'), true) ? get('pref', 80) : '',
        'major' => get('major', 60), 'age1' => $num('age1'), 'age2' => $num('age2'), 'exp1' => $num('exp1'), 'gpa1' => $num('gpa1'), 'd1' => $date('d1'), 'd2' => $date('d2'),
        'tests' => in_array(get('tests'), ['0', 'some', 'all'], true) ? get('tests') : '', 'hol' => $letter('hol', 'holland'), 'dsc' => $letter('dsc', 'disc'), 'her' => $letter('her', 'herrmann'),
        'fit' => in_array(get('fit', 80), setting_list('fields'), true) ? get('fit', 80) : '', 'fit1' => $num('fit1'), 'cv' => $yn('cv'), 'cert' => $yn('cert'), 'xp' => $yn('xp'),
        'jadarat' => $yn('jadarat'), 'elig' => $yn('elig'), 'track' => in_array(get('track'), ['direct', 'open'], true) ? get('track') : '',
        'sort' => isset(XP_SORTS[get('sort')]) ? get('sort') : 'new', 'g' => (isset($_GET['g']) ? xp_list('g', array_keys(XP_GROUPS)) : array_keys(XP_GROUPS)),
    ];
}
/** معاملات الرابط التي تعيد إنتاج التصفية نفسها. */
function xp_query(array $f): array { $o = []; foreach ($f as $k => $v) { if ($v === '' || $v === null || $v === [] || $v === 0) continue; if ($k === 'sort' && $v === 'new') continue; if ($k === 'g' && count($v) === count(XP_GROUPS)) continue; $o[$k] = $v; } return $o; }

function xp_dataset(array $f): array {
    $w = ["status<>'draft'"]; $p = [];
    if ($f['q'] !== '') { $w[] = '(name_norm LIKE ? OR name LIKE ? OR mobile LIKE ? OR email LIKE ?)'; array_push($p, '%' . norm_name($f['q']) . '%', '%' . $f['q'] . '%', '%' . ar_digits($f['q']) . '%', '%' . mb_strtolower($f['q']) . '%'); }
    foreach (['st' => 'status', 'pl' => 'place', 'qual' => 'qual'] as $k => $col) if ($f[$k]) { $w[] = $col . ' IN (' . implode(',', array_fill(0, count($f[$k]), '?')) . ')'; array_push($p, ...$f[$k]); }
    if ($f['gender'] !== '') { $w[] = 'gender=?'; $p[] = $f['gender']; }
    if ($f['track'] !== '') { $w[] = 'track=?'; $p[] = $f['track']; }
    if ($f['major'] !== '') { $w[] = 'major LIKE ?'; $p[] = '%' . $f['major'] . '%'; }
    if ($f['pref'] !== '') { $w[] = 'prefs LIKE ?'; $p[] = '%' . $f['pref'] . '%'; }
    if ($f['exp1'] !== null) { $w[] = 'exp_years>=?'; $p[] = $f['exp1']; }
    if ($f['jadarat'] !== '') { $w[] = 'jadarat=?'; $p[] = (int) $f['jadarat']; }
    if ($f['d1'] !== '') { $w[] = 'submitted_at>=?'; $p[] = $f['d1'] . ' 00:00:00'; }
    if ($f['d2'] !== '') { $w[] = "submitted_at<=? AND submitted_at<>''"; $p[] = $f['d2'] . ' 23:59:59'; }
    $apps = rows('SELECT * FROM applicants WHERE ' . implode(' AND ', $w) . ' ORDER BY id', $p);
    $res = []; foreach (rows('SELECT applicant_id, tool, scores, top, taken_at FROM assess_results WHERE adopted=1') as $r) $res[$r['applicant_id']][$r['tool']] = ['scores' => json_decode((string) $r['scores'], true) ?: [], 'top' => $r['top'], 'taken_at' => $r['taken_at']];
    $files = []; foreach (rows("SELECT id, owner_id, kind, orig_name FROM files WHERE owner='applicant' ORDER BY id") as $x) $files[$x['owner_id']][isset(XP_FILEKINDS[$x['kind']]) ? $x['kind'] : 'other'][] = (int) $x['id'];
    $fields = setting_list('fields'); $qi = array_flip(QUALS); $out = [];
    foreach ($apps as $a) {
        $id = (int) $a['id']; $r = $res[$id] ?? []; $done = count($r); $see = can_see_results($a['status']); $fl = $files[$id] ?? [];
        $age = age_of($a['birth']); $gpa = $a['gpa_scale'] > 0 && $a['gpa'] > 0 ? (int) round($a['gpa'] / $a['gpa_scale'] * 100) : null; $stage = stage_of($a['status']);
        $issues = eligibility_issues($a);
        if ($f['stage'] && $stage !== $f['stage']) continue;
        if ($f['age1'] !== null && $age < $f['age1']) continue;
        if ($f['age2'] !== null && $age > $f['age2']) continue;
        if ($f['gpa1'] !== null && ($gpa === null || $gpa < $f['gpa1'])) continue;
        if ($f['tests'] === '0' && $done > 0) continue;
        if ($f['tests'] === 'some' && ($done === 0 || $done >= count(TOOLS))) continue;
        if ($f['tests'] === 'all' && $done < count(TOOLS)) continue;
        foreach (['cv' => 'cv', 'cert' => 'cert', 'xp' => 'exp'] as $k => $kind) if ($f[$k] !== '' && (isset($fl[$kind]) ? '1' : '0') !== $f[$k]) continue 2;
        if ($f['elig'] !== '' && ($issues ? '0' : '1') !== $f['elig']) continue;
        $vis = $see ? $r : []; $pct = []; $code = [];
        foreach ($vis as $tool => $x) { $pct[$tool] = pct_scores($tool, $x['scores']); $code[$tool] = $x['top']; }
        foreach (['hol' => 'holland', 'dsc' => 'disc', 'her' => 'herrmann'] as $k => $tool) if ($f[$k] !== '' && substr((string) ($code[$tool] ?? ''), 0, 1) !== $f[$k]) continue 2;
        $fits = []; if ($vis) foreach ($fields as $fd) { $s = assess_fit($vis, $fd); if ($s !== null) $fits[$fd] = (int) round($s); }
        arsort($fits);
        if ($f['fit1'] !== null && $f['fit'] !== '' && ($fits[$f['fit']] ?? -1) < $f['fit1']) continue;
        $out[] = ['a' => $a, 'age' => $age, 'gpa' => $gpa, 'stage' => $stage, 'done' => $done, 'see' => $see, 'pct' => $pct, 'code' => $code, 'res' => $vis, 'fits' => $fits, 'files' => $fl, 'issues' => $issues, 'qi' => $qi[$a['qual']] ?? -1];
    }
    $by = $f['sort']; $ff = $f['fit'];
    usort($out, function ($x, $y) use ($by, $ff) {
        $c = match ($by) {
            'old' => strcmp($x['a']['submitted_at'] ?: '9', $y['a']['submitted_at'] ?: '9'),
            'name' => strcmp($x['a']['name_norm'], $y['a']['name_norm']),
            'age_asc' => $x['age'] <=> $y['age'], 'age_desc' => $y['age'] <=> $x['age'],
            'gpa' => ($y['gpa'] ?? -1) <=> ($x['gpa'] ?? -1), 'qual' => $y['qi'] <=> $x['qi'] ?: ($y['gpa'] ?? -1) <=> ($x['gpa'] ?? -1),
            'exp' => $y['a']['exp_years'] <=> $x['a']['exp_years'], 'tests' => $y['done'] <=> $x['done'], 'stage' => $y['stage'] <=> $x['stage'],
            'place' => strcmp($x['a']['place'], $y['a']['place']), 'fit' => ($y['fits'][$ff] ?? -1) <=> ($x['fits'][$ff] ?? -1),
            default => strcmp($y['a']['submitted_at'], $x['a']['submitted_at']),
        };
        return $c ?: $y['a']['id'] <=> $x['a']['id'];
    });
    return $out;
}
/** نتيجة المقياس نصًّا: الرمز ثم نسب أبعاده مرتبة. */
function xp_detail(string $tool, array $pct): string { arsort($pct); $o = []; foreach ($pct as $d => $v) $o[] = TOOLS[$tool]['dims'][$d] . ' ' . $v . '%'; return implode('، ', $o); }

function xp_sheets(array $data, array $f, array $u, string $code = ''): array {
    $g = array_flip($f['g']); $base = base_url(); $yn = fn($v) => (int) $v === 1 ? 'نعم' : 'لا'; $link = fn(string $page, array $q, string $text) => ['link' => $base . url($page, $q + ($code !== '' ? ['xl' => $code] : [])), 'text' => $text];
    $maxk = []; foreach (XP_FILEKINDS as $k => $_) $maxk[$k] = 1;
    foreach ($data as $d) foreach ($d['files'] as $k => $ids) $maxk[$k] = max($maxk[$k], min(4, count($ids)));
    $head = ['الرقم', 'الاسم', 'الحالة', 'المرحلة']; $wd = [8, 34, 20, 22];
    $add = function (array $cols) use (&$head, &$wd) { foreach ($cols as $h => $w) { $head[] = $h; $wd[] = $w; } };
    if (isset($g['elig'])) $add(['الجنسية' => 12, 'تاريخ الميلاد' => 13, 'العمر' => 8, 'مسجل في التأمينات' => 12, 'يملك سجلًّا تجاريًّا' => 12, 'دعم سابق من هدف (تدريب أو دراسة)' => 16, 'مسجل في جدارات' => 12, 'مطابقة شروط الأهلية الحالية' => 34]);
    if (isset($g['person'])) $add(['الجنس' => 8, 'الجوال' => 14, 'البريد' => 28, 'السكن' => 16, 'المسار' => 18, 'الدفعة' => 12, 'تاريخ الإرسال' => 18, 'تاريخ الفرز' => 18, 'ملاحظة الفرز' => 30]);
    if (isset($g['edu'])) $add(['المؤهل' => 13, 'التخصص' => 24, 'الجهة التعليمية' => 26, 'سنة التخرج' => 10, 'المعدل' => 9, 'سلّم المعدل' => 9, 'المعدل %' => 9, 'سنوات الخبرة' => 9, 'وصف الخبرة' => 36, 'المهارات' => 32, 'الرغبات' => 34]);
    if (isset($g['files'])) foreach (XP_FILEKINDS as $k => $lab) for ($i = 1; $i <= $maxk[$k]; $i++) $add([$lab . ($i > 1 ? ' ' . $i : '') => 14]);
    if (isset($g['tests'])) { $add(['المقاييس المنجزة' => 10]); foreach (TOOLS as $tool => $T) $add([str_replace('مقياس ', '', $T['name']) . ': الرمز' => 10, str_replace('مقياس ', '', $T['name']) . ': النسب' => 52]); $add(['أنسب مجال 1' => 22, 'توافقه' => 8, 'أنسب مجال 2' => 22, 'توافقه ' => 8, 'أنسب مجال 3' => 22, 'توافقه  ' => 8]); }
    if (isset($g['links'])) $add(['ملف المتقدم' => 13, 'تقرير المقاييس PDF' => 16, 'استمارة المقابلة' => 15, 'نموذج التسجيل' => 14]);
    $rows = [];
    foreach ($data as $d) {
        $a = $d['a']; $id = (int) $a['id'];
        $r = [$id, $a['name'], app_status_label($a['status']), STAGES[$d['stage']] ?? ''];
        if (isset($g['elig'])) array_push($r, $a['nationality'], $a['birth'], $d['age'] ?: '', $yn($a['gosi']), $yn($a['cr']), $yn($a['hadaf']), $yn($a['jadarat']), $d['issues'] ? implode(' ', $d['issues']) : 'مستوفٍ');
        if (isset($g['person'])) array_push($r, $a['gender'], $a['mobile'], $a['email'], $a['place'], $a['track'] === 'direct' ? 'ترشيح الجمعية مباشرة' : 'ترشح فردي', $a['cohort'], $a['submitted_at'], $a['screened_at'], $a['screen_note']);
        if (isset($g['edu'])) array_push($r, $a['qual'], $a['major'], $a['school'], (int) $a['grad_year'] ?: '', (float) $a['gpa'] ?: '', (int) $a['gpa_scale'] ?: '', $d['gpa'] ?? '', (int) $a['exp_years'], $a['exp_text'], $a['skills'], $a['prefs']);
        if (isset($g['files'])) foreach (XP_FILEKINDS as $k => $lab) for ($i = 0; $i < $maxk[$k]; $i++) $r[] = isset($d['files'][$k][$i]) ? $link('file', ['id' => $d['files'][$k][$i]], 'فتح') : '';
        if (isset($g['tests'])) {
            $r[] = $d['done'] . ' من ' . count(TOOLS);
            foreach (TOOLS as $tool => $_) { if (isset($d['code'][$tool])) { $r[] = $d['code'][$tool]; $r[] = xp_detail($tool, $d['pct'][$tool]); } else { $r[] = $d['done'] && !$d['see'] ? 'محجوبة حتى الفرز' : ''; $r[] = ''; } }
            $top = array_slice($d['fits'], 0, 3, true); foreach ($top as $fd => $s) { $r[] = $fd; $r[] = $s; } for ($i = count($top); $i < 3; $i++) { $r[] = ''; $r[] = ''; }
        }
        if (isset($g['links'])) array_push($r, $link('applicant', ['id' => $id], 'فتح الملف'), $d['res'] ? $link('report', ['id' => $id], 'تنزيل التقرير') : '', $link('print', ['doc' => 'F06', 'id' => $id], 'فتح الاستمارة'), $link('print', ['doc' => 'F02', 'id' => $id], 'فتح النموذج'));
        $rows[] = $r;
    }
    $sheets = [['name' => 'المتقدمون', 'head' => $head, 'rows' => $rows, 'widths' => $wd, 'freeze' => 2]];
    if (isset($g['iv'])) {
        $crit = setting_list('criteria'); $n = count($crit); $c0 = 5; $cl = $c0 + $n - 1;
        $h2 = array_merge(['الرقم', 'الاسم', 'الجوال', 'المؤهل والتخصص', 'موعد المقابلة'], $crit, ['المجموع', 'النسبة %', 'التوصية', 'ملاحظات المقيّم', 'المقيّم']);
        $w2 = array_merge([8, 34, 14, 28, 16], array_fill(0, $n, 14), [10, 10, 16, 40, 22]); $r2 = []; $i = 1;
        foreach ($data as $d) { $i++; $a = $d['a']; $rg = xlsx_col($c0) . $i . ':' . xlsx_col($cl) . $i;
            $r2[] = array_merge([(int) $a['id'], $a['name'], $a['mobile'], trim($a['qual'] . ' ' . $a['major']), ''], array_fill(0, $n, ''), [['f' => 'IF(COUNT(' . $rg . ')=0,"",SUM(' . $rg . '))'], ['f' => 'IF(COUNT(' . $rg . ')=0,"",ROUND(SUM(' . $rg . ')/(' . $n . '*5)*100,0))'], '', '', '']); }
        $sheets[] = ['name' => 'استمارة المقابلة', 'head' => $h2, 'rows' => $r2, 'widths' => $w2, 'freeze' => 2, 'fill' => array_merge([4], range($c0, $cl), [$cl + 3, $cl + 4, $cl + 5]), 'valid' => [$c0, $cl]];
    }
    $desc = xp_describe($f);
    $info = [['معرّف النسخة', $code], ['تاريخ التصدير', date('Y-m-d H:i')], ['المصدِّر', $u['name']], ['عدد المتقدمين', count($data)], ['الترتيب', XP_SORTS[$f['sort']]], ['التصفية', $desc ?: 'بلا تصفية: كل من أرسل طلبه']];
    $info[] = ['الروابط', 'تفتح لمن سجّل دخوله في المنصة بحساب من فريق البرنامج، ولمدة ' . max(1, (int) setting('link_days')) . ' يومًا من تاريخ التصدير. لا تعمل للمتقدمين ولا للجمعيات.'];
    $info[] = ['نتائج المقاييس', role() === 'admin' && setting('admin_results') === '1' ? 'ظاهرة لكل من أدّى مقياسًا، لأن المصدِّر مدير المنصة.' : 'محجوبة عمّن لم يصدر قرار فرزه، حتى لا تؤثر في الفرز. يراها مدير المنصة.'];
    $info[] = ['أنسب المجالات', 'محسوبة من جدول ربط المجالات بالأنماط في المنصة. استرشادية، ولا تُستخدم وحدها لاستبعاد أحد.'];
    if (isset($g['iv'])) $info[] = ['استمارة المقابلة', 'الخانات الصفراء تُعبَّأ: درجة كل معيار من 1 إلى 5، ويُحسب المجموع والنسبة آليًّا.'];
    $info[] = ['سرية الملف', 'يحوي بيانات شخصية. يُحفظ ويُتداول داخل فريق البرنامج فقط. هذه النسخة مسجَّلة باسم مصدِّرها ومعرّفها وبصمتها، ويمكن ردّ أي نسخة متداولة إلى مصدرها.'];
    $sheets[] = ['name' => 'معلومات التصدير', 'head' => ['البند', 'القيمة'], 'rows' => $info, 'widths' => [22, 110], 'nofilter' => true];
    return $sheets;
}
/** وصف التصفية بالكلمات، يُعرض في الصفحة ويُكتب في ملف التصدير. */
function xp_describe(array $f): string {
    $o = []; $L = ['q' => 'بحث', 'gender' => 'الجنس', 'pref' => 'من رغباته', 'major' => 'التخصص يحوي', 'd1' => 'أرسل من', 'd2' => 'أرسل حتى', 'fit' => 'المجال المختار'];
    foreach ($L as $k => $lab) if ($f[$k] !== '') $o[] = $lab . ': ' . $f[$k];
    if ($f['st']) $o[] = 'الحالة: ' . implode(' أو ', array_map('app_status_label', $f['st']));
    if ($f['stage']) $o[] = 'المرحلة: ' . (STAGES[$f['stage']] ?? '');
    if ($f['pl']) $o[] = 'السكن: ' . implode(' أو ', $f['pl']);
    if ($f['qual']) $o[] = 'المؤهل: ' . implode(' أو ', $f['qual']);
    if ($f['age1'] !== null) $o[] = 'العمر من ' . $f['age1']; if ($f['age2'] !== null) $o[] = 'العمر حتى ' . $f['age2'];
    if ($f['exp1'] !== null) $o[] = 'خبرة ' . $f['exp1'] . ' سنة فأكثر'; if ($f['gpa1'] !== null) $o[] = 'معدل ' . $f['gpa1'] . '% فأكثر';
    if ($f['tests'] !== '') $o[] = 'المقاييس: ' . ['0' => 'لم يبدأ', 'some' => 'أنجز بعضها', 'all' => 'أتمّ الثلاثة'][$f['tests']];
    foreach (['hol' => 'holland', 'dsc' => 'disc', 'her' => 'herrmann'] as $k => $tool) if ($f[$k] !== '') $o[] = 'الأعلى في ' . str_replace('مقياس ', '', TOOLS[$tool]['name']) . ': ' . TOOLS[$tool]['dims'][$f[$k]];
    if ($f['fit1'] !== null && $f['fit'] !== '') $o[] = 'توافقه ' . $f['fit1'] . ' فأكثر';
    foreach (['cv' => 'السيرة الذاتية', 'cert' => 'شهادة المؤهل', 'xp' => 'شهادة الخبرة'] as $k => $lab) if ($f[$k] !== '') $o[] = $lab . ': ' . ($f[$k] === '1' ? 'مرفوعة' : 'غير مرفوعة');
    if ($f['jadarat'] !== '') $o[] = 'جدارات: ' . ($f['jadarat'] === '1' ? 'مسجل' : 'غير مسجل');
    if ($f['elig'] !== '') $o[] = $f['elig'] === '1' ? 'مستوفٍ لشروط الأهلية الحالية' : 'غير مستوفٍ لشروط الأهلية الحالية';
    if ($f['track'] !== '') $o[] = 'المسار: ' . ($f['track'] === 'direct' ? 'ترشيح الجمعية مباشرة' : 'ترشح فردي');
    return implode('، ', $o);
}

/** حالة استقبال طلبات التسجيل: مفتوح أو مغلق، مع الرسالة التي تُعرض للزائر. */
function intake_state(): array {
    $mode = setting('intake'); $from = setting('intake_from'); $until = setting('intake_until'); $now = date('Y-m-d\TH:i'); $msg = trim(setting('intake_msg'));
    if ($mode === 'closed') return ['open' => false, 'msg' => $msg !== '' ? $msg : 'استقبال الطلبات متوقف حاليًّا.'];
    if ($mode === 'window') {
        if ($from !== '' && $now < $from) return ['open' => false, 'msg' => ($msg !== '' ? $msg . ' ' : '') . 'يُفتح استقبال الطلبات في ' . fmt_date($from, true) . '.'];
        if ($until !== '' && $now > $until) return ['open' => false, 'msg' => $msg !== '' ? $msg : 'انتهت فترة استقبال الطلبات في ' . fmt_date($until, true) . '.'];
        return ['open' => true, 'msg' => $until !== '' ? 'يُغلق استقبال الطلبات في ' . fmt_date($until, true) . '.' : ''];
    }
    return ['open' => true, 'msg' => ''];
}
