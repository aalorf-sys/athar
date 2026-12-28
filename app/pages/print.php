<?php
/* الوثائق المطبوعة: نماذج وخطابات وتقارير بقياس A4، تتولد من البيانات برقم مرجعي. */
$u = need();
$doc = strtoupper(get('doc', 4)); $id = (int) get('id');
if (!isset(DOC_KINDS[$doc])) fail('الوثيقة غير معروفة.', 404);
$staff = is_staff();
$logo = (int) val("SELECT id FROM files WHERE owner='setting' AND kind='logo' ORDER BY id DESC");
$signer = setting('signer_name'); $signerTitle = setting('signer_title');

$open = function (string $title, string $ref, bool $land = false) use ($logo) {
    echo '<section class="sheet' . ($land ? ' land' : '') . '"><div class="lh">' . '<img src="' . ($logo ? url('file', ['id' => $logo]) : 'assets/logo.jpg') . '" alt="">' . '<div class="o"><b>' . h(setting('owner_name')) . '</b><span>' . h(setting('program_name')) . ' · ' . h(setting('site_name')) . '</span></div><div class="r">الرقم: <span dir="ltr">' . h($ref) . '</span><br>التاريخ: ' . date('Y/m/d') . '</div></div><div class="lh-g"></div><h1 class="dt">' . h($title) . '</h1>';
};
$close = function (string $ref) { echo '<div class="df"><span>' . h(setting('site_name')) . ' · <span dir="ltr">' . h($ref) . '</span></span><span>طُبعت ' . date('Y/m/d H:i') . '</span></div></section>'; };
$tbl = function (array $pairs, int $cols = 2) {
    echo '<table>'; $i = 0;
    foreach ($pairs as $k => $v) {
        if ($i % $cols === 0) echo '<tr>';
        echo '<th>' . h(trim((string) $k)) . '</th><td>' . (is_array($v) ? $v[0] : h($v)) . '</td>';
        if ($i % $cols === $cols - 1) echo '</tr>';
        $i++;
    }
    if ($i % $cols) echo str_repeat('<th></th><td></td>', $cols - $i % $cols) . '</tr>';
    echo '</table>';
};
$sig = function (array $who) { echo '<div class="sig">'; foreach ($who as $w => $name) echo '<div><b>' . h($w) . '</b>' . ($name ? h($name) . '<br>' : 'الاسم: ..............................<br>') . 'التوقيع: ............................<br>التاريخ: ....../....../............</div>'; echo '</div>'; };
$scores = function (array $res) {
    foreach ($res as $tool => $r) {
        $mx = dim_max($tool); echo '<table class="wide"><tr><th colspan="' . count(TOOLS[$tool]['dims']) . '">' . h(TOOLS[$tool]['name'] . ': ' . TOOLS[$tool]['what']) . ' · النمط الأعلى <span dir="ltr">' . h($r['top']) . '</span> · ' . fmt_date($r['taken_at']) . '</th></tr><tr>';
        foreach (TOOLS[$tool]['dims'] as $d => $lab) echo '<td style="text-align:center">' . h($lab) . ' (' . $d . ')<br><b>' . (float) ($r['scores'][$d] ?? 0) . '</b> من ' . $mx[$d] . '</td>';
        echo '</tr></table>';
    }
};

/* تحميل الكيان والتحقق من الصلاحية */
$n = $a = $o = $g = null;
if (in_array($doc, ['F04', 'F05', 'L01', 'L03'], true)) {
    $n = row('SELECT * FROM nominations WHERE id=?', [$id]); if (!$n) fail('الترشيح غير موجود.', 404);
    $a = row('SELECT * FROM applicants WHERE id=?', [$n['applicant_id']]); $o = row('SELECT * FROM opportunities WHERE id=?', [$n['opp_id']]); $g = row('SELECT * FROM orgs WHERE id=?', [$n['org_id']]);
    $open_card = in_array($n['status'], ['prelim', 'interview', 'evaluated', 'accepted', 'rejected'], true);
    if (!$staff && !($u['urole'] === 'org' && (int) $u['org_id'] === (int) $n['org_id'] && $open_card)) fail('لا تملك صلاحية هذه الوثيقة.', 403);
    if (in_array($doc, ['L01', 'L03'], true) && !$staff) fail('الخطابات تصدرها إدارة البرنامج.', 403);
} elseif (in_array($doc, ['F02', 'R01', 'L02', 'F06'], true)) {
    $a = row('SELECT * FROM applicants WHERE id=?', [$id]); if (!$a) fail('المتقدم غير موجود.', 404);
    $orgF06 = $doc === 'F06' && $u['urole'] === 'org' && setting('pool_on') === '1' && (bool) val('SELECT COUNT(*) FROM reveals WHERE org_id=? AND applicant_id=?', [(int) $u['org_id'], $id]);
    if ($orgF06) $g = row('SELECT * FROM orgs WHERE id=?', [$u['org_id']]);
    if (!$staff && !$orgF06 && !($doc === 'F02' && $u['urole'] === 'applicant' && (int) $u['applicant_id'] === $id)) fail('لا تملك صلاحية هذه الوثيقة.', 403);
} elseif ($doc === 'F01') {
    $g = row('SELECT * FROM orgs WHERE id=?', [$id]); if (!$g) fail('الجمعية غير موجودة.', 404);
    if (!$staff && !($u['urole'] === 'org' && (int) $u['org_id'] === $id)) fail('لا تملك صلاحية هذه الوثيقة.', 403);
} elseif ($doc === 'F03') {
    $o = row('SELECT * FROM opportunities WHERE id=?', [$id]); if (!$o) fail('الفرصة غير موجودة.', 404);
    $g = row('SELECT * FROM orgs WHERE id=?', [$o['org_id']]);
    if (!$staff && !($u['urole'] === 'org' && (int) $u['org_id'] === (int) $o['org_id'])) fail('لا تملك صلاحية هذه الوثيقة.', 403);
} elseif (!$staff && !($doc === 'R04' && $u['urole'] === 'viewer')) fail('التقارير لفريق البرنامج.', 403);
$pcode = $u['urole'] === 'applicant' ? '' : issue_code();
if ($pcode !== '') issue_record($pcode, 'print', $doc, $id, DOC_KINDS[$doc], null, $doc);
audit('print', $doc, $id, $pcode);

header('Content-Type: text/html; charset=UTF-8');
echo '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . h(DOC_KINDS[$doc]) . '</title><link rel="stylesheet" href="assets/app.css?v=' . ATHAR_VERSION . '"></head><body class="doc"><div class="bar-top"><button class="btn gold sm" data-print>طباعة أو حفظ PDF</button><a class="btn sm ghost" style="color:#fff;box-shadow:inset 0 0 0 1.5px #fff" href="' . home_for($u['urole']) . '">عودة</a></div>';
if ($pcode !== '') echo watermark($pcode);

if ($doc === 'F01') {
    $ref = doc_ref($doc, 'org', $id); $open(DOC_KINDS[$doc], $ref);
    echo '<h2>بيانات الجمعية</h2>'; $tbl(['اسم الجمعية' => $g['name'], 'التخصص' => $g['specialty'], 'المقر' => $g['place'], 'النطاق الجغرافي' => $g['scope'], 'رقم الترخيص' => $g['license_no'], 'انتهاء الترخيص' => fmt_date($g['license_end']), 'المقاعد التدريبية' => (string) (int) $g['seats'], 'حالة التسجيل' => ORG_STATUS[$g['status']][0]]);
    echo '<h2>القيادة ومسؤول التوظيف</h2>'; $tbl(['رئيس مجلس الإدارة' => $g['chair_name'], 'جواله' => $g['chair_mobile'], 'المدير التنفيذي' => $g['ceo_name'], 'جواله ' => $g['ceo_mobile'], 'مسؤول التوظيف' => $g['rec_name'], 'جواله  ' => $g['rec_mobile'], 'بريده' => $g['rec_email']]);
    echo '<h2>الإقرار</h2><p>تقرّ الجمعية بصحة البيانات أعلاه، وبأن بيانات المرشحين التي تصلها عبر المنصة تُستعمل لغرض التوظيف في البرنامج وحده، وبالتزامها باشتراطات البرنامج المعتمدة.</p>';
    $sig(['المدير التنفيذي للجمعية' => $g['ceo_name'], 'الختم' => ' ']); $close($ref);
} elseif ($doc === 'F02') {
    $ref = doc_ref($doc, 'applicant', $id); $open(DOC_KINDS[$doc], $ref);
    echo '<h2>البيانات الشخصية</h2>'; $tbl(['الاسم' => $a['name'], 'الجنس' => $a['gender'], 'تاريخ الميلاد' => fmt_date($a['birth']), 'الجنسية' => $a['nationality'], 'الجوال' => $a['mobile'], 'البريد' => $a['email'], 'مكان السكن' => $a['place'], 'مسار الترشيح' => $a['track'] === 'direct' ? 'ترشيح الجمعية مباشرة' : 'ترشح فردي']);
    echo '<h2>المؤهل والخبرة</h2>'; $tbl(['المؤهل' => $a['qual'], 'التخصص' => $a['major'], 'الجهة التعليمية' => $a['school'], 'سنة التخرج' => $a['grad_year'] ? (string) $a['grad_year'] : '', 'المعدل' => (float) $a['gpa'] > 0 ? (float) $a['gpa'] . ' من ' . (int) $a['gpa_scale'] : '', 'سنوات الخبرة' => (string) (int) $a['exp_years']]);
    $tbl(['الخبرات' => $a['exp_text'], 'المهارات' => $a['skills'], 'المجالات المرغوبة' => implode('، ', prefs_of($a))], 1);
    echo '<h2>شروط الأهلية</h2>'; $tbl(['مسجل في التأمينات الاجتماعية' => $a['gosi'] ? 'نعم' : 'لا', 'يملك سجلًا تجاريًا' => $a['cr'] ? 'نعم' : 'لا', 'سبق دعمه من هدف في تدريب أو دراسة' => $a['hadaf'] ? 'نعم' : 'لا', 'مسجل في جدارات' => $a['jadarat'] ? 'نعم' : 'لا']);
    echo '<h2>الإقرار</h2><p>أقرّ بصحة البيانات أعلاه، وأوافق على إشعار الخصوصية وعلى عرض ملفي المهني على الجمعيات المشاركة وفق ضوابط المنصة. تاريخ الموافقة الإلكترونية: ' . fmt_date($a['consent_at'], true) . '.</p>';
    $sig(['المتقدم' => $a['name']]); $close($ref);
} elseif ($doc === 'F03') {
    $ref = doc_ref($doc, 'opp', $id); $open(DOC_KINDS[$doc], $ref);
    $tbl(['الجمعية' => $g['name'], 'المسمى الوظيفي' => $o['title'], 'المجال الوظيفي' => $o['field'], 'العدد المطلوب' => (string) (int) $o['seats'], 'مقر العمل' => $o['place'], 'قسم العمل' => SECTIONS[$o['section']] ?? '', 'المؤهل الأدنى' => $o['min_qual'], 'التخصصات المناسبة' => $o['majors'], 'نوع الدوام' => $o['work_type'], 'الراتب أو المكافأة' => $o['salary'], 'المشرف المباشر' => $o['supervisor'], 'حالة الفرصة' => OPP_STATUS[$o['status']][0]]);
    $tbl(['المهام' => [nl2br(h($o['tasks']))], 'المهارات المطلوبة' => [nl2br(h($o['skills']))], 'شروط الترشيح' => [nl2br(h($o['terms']))]], 1);
    $sig(['مسؤول التوظيف' => $g['rec_name'], 'المدير التنفيذي للجمعية' => $g['ceo_name']]); $close($ref);
} elseif ($doc === 'F04') {
    $ref = doc_ref($doc, 'nomination', $id); $open(DOC_KINDS[$doc], $ref);
    $iv = row('SELECT * FROM interviews WHERE nomination_id=? ORDER BY id DESC', [$id]); $sc = $iv ? (json_decode((string) $iv['scores'], true) ?: []) : [];
    $tbl(['المرشح' => $a['name'], 'الجوال' => $a['mobile'], 'المؤهل' => $a['qual'], 'التخصص' => $a['major'], 'الجمعية' => $g['name'], 'الفرصة' => $o['title'], 'موعد المقابلة' => $n['interview_at'] ? fmt_date($n['interview_at'], true) : '', 'المكان' => $n['interview_place']]);
    echo '<h2>معايير التقييم: من 1 (ضعيف) إلى 5 (ممتاز)</h2><table class="wide"><tr><th>المعيار</th><th style="width:22mm">الدرجة</th><th style="width:70mm">ملاحظات</th></tr>';
    foreach (setting_list('criteria') as $c) echo '<tr><td>' . h($c) . '</td><td style="text-align:center">' . (isset($sc[$c]) ? (int) $sc[$c] . ' / 5' : '&nbsp;') . '</td><td>&nbsp;</td></tr>';
    echo '<tr><th>النتيجة</th><td style="text-align:center"><b>' . ($iv ? (float) $iv['total'] . '%' : '&nbsp;') . '</b></td><td>التوصية: ' . ($iv ? h(['accept' => 'يُقبل', 'reserve' => 'احتياط', 'reject' => 'يُعتذر عنه'][$iv['recommend']] ?? '') : '☐ يُقبل &nbsp; ☐ احتياط &nbsp; ☐ يُعتذر عنه') . '</td></tr></table>';
    echo '<h2>ملاحظات المقيّم</h2><p style="min-height:22mm">' . ($iv ? nl2br(h($iv['notes'])) : '') . '</p>';
    $sig(['المقيّم' => $iv['evaluator'] ?? '', 'مسؤول التوظيف' => $g['rec_name']]); $close($ref);
} elseif ($doc === 'F06') {
    $ref = doc_ref($doc, 'applicant', $id); $open(DOC_KINDS[$doc], $ref);
    $tbl(['المتقدم' => $a['name'], 'الجوال' => $a['mobile'], 'المؤهل' => $a['qual'], 'التخصص' => $a['major'], 'السكن' => $a['place'], 'سنوات الخبرة' => (int) $a['exp_years'], 'الجهة المقابِلة' => $g['name'] ?? '', 'الوظيفة أو المجال' => '', 'تاريخ المقابلة' => '', 'المكان أو الوسيلة' => '']);
    echo '<h2>معايير التقييم: من 1 (ضعيف) إلى 5 (ممتاز)</h2><table class="wide"><tr><th>المعيار</th><th style="width:22mm">الدرجة</th><th style="width:78mm">ملاحظات</th></tr>';
    $crit = setting_list('criteria');
    foreach ($crit as $c) echo '<tr><td>' . h($c) . '</td><td>&nbsp;</td><td>&nbsp;</td></tr>';
    echo '<tr><th>المجموع من ' . count($crit) * 5 . '</th><td>&nbsp;</td><td>النسبة: ............ %</td></tr></table>';
    echo '<h2>التوصية</h2><p>☐ يُقبل &nbsp;&nbsp; ☐ احتياط &nbsp;&nbsp; ☐ يُعتذر عنه</p>';
    echo '<h2>ملاحظات المقيّم</h2><p style="min-height:30mm">&nbsp;</p>';
    $sig(['المقيّم' => '', 'مسؤول التوظيف' => $g['rec_name'] ?? '']); $close($ref);
} elseif ($doc === 'F05') {
    $ref = doc_ref($doc, 'nomination', $id); $open(DOC_KINDS[$doc], $ref);
    $iv = row('SELECT * FROM interviews WHERE nomination_id=? ORDER BY id DESC', [$id]); $det = json_decode((string) $n['detail'], true) ?: [];
    echo '<h2>المرشح</h2>'; $tbl(['الاسم' => $a['name'], 'الجوال' => $a['mobile'], 'المؤهل' => $a['qual'], 'التخصص' => $a['major'], 'مكان السكن' => $a['place'], 'مسار الترشيح' => $a['track'] === 'direct' ? 'ترشيح الجمعية مباشرة' : 'ترشح فردي']);
    echo '<h2>الفرصة</h2>'; $tbl(['الجمعية' => $g['name'], 'المسمى الوظيفي' => $o['title'], 'المجال' => $o['field'], 'مقر العمل' => $o['place']]);
    echo '<h2>أساس الترشيح</h2><table class="wide"><tr>'; foreach (MATCH_LABELS as $k => $lab) echo '<th style="text-align:center">' . h($lab) . '</th>'; echo '<th style="text-align:center">المجموع</th></tr><tr>';
    foreach (MATCH_LABELS as $k => $lab) echo '<td style="text-align:center">' . (float) ($det[$k] ?? 0) . ' / ' . (int) setting('w_' . $k) . '</td>'; echo '<td style="text-align:center"><b>' . (float) $n['score'] . '</b></td></tr></table>';
    $tbl(['تاريخ الترشيح' => fmt_date($n['created_at']), 'موافقة المتقدم' => fmt_date($n['consent_at']), 'القبول المبدئي' => fmt_date($n['org_at']), 'درجة المقابلة' => $iv ? (float) $iv['total'] . '%' : '']);
    echo '<h2>القرار</h2><p>' . ($n['status'] === 'accepted' ? 'قرّرت الجمعية <b>قبول</b> المرشح في الفرصة أعلاه بتاريخ ' . fmt_date($n['decided_at']) . '، على أن تُستكمل نقاط التحقق الخارجية قبل توقيع الاتفاقية.' : '☐ يُقبل المرشح &nbsp;&nbsp; ☐ يُعتذر عنه، والسبب: ............................................................') . '</p>';
    $sig(['مسؤول التوظيف في الجمعية' => $g['rec_name'], 'المدير التنفيذي للجمعية' => $g['ceo_name'], 'منسق البرنامج' => '']); $close($ref);
} elseif (in_array($doc, ['L01', 'L02', 'L03'], true)) {
    $ent = $doc === 'L02' ? 'applicant' : 'nomination'; $ref = doc_ref($doc, $ent, $id); $open(DOC_KINDS[$doc], $ref);
    if ($doc === 'L01') {
        $named = in_array($n['status'], ['prelim', 'interview', 'evaluated', 'accepted'], true);
        echo '<p><b>سعادة المدير التنفيذي لـ' . h($g['name']) . '</b> &nbsp; حفظه الله</p><p>السلام عليكم ورحمة الله وبركاته، وبعد:</p>';
        echo '<p>فإشارةً إلى احتياجكم الوظيفي المسجَّل في ' . h(setting('site_name')) . ' بمسمى «' . h($o['title']) . '»، نرشّح لكم ' . ($named ? 'المتقدم <b>' . h($a['name']) . '</b>' : 'المرشح رقم <b>' . (int) $n['id'] . '</b>') . '، الحاصل على ' . h($a['qual']) . ($a['major'] ? ' في ' . h($a['major']) : '') . '، وقد بلغت نقاط مواءمته مع الفرصة ' . (float) $n['score'] . ' من 100.</p>';
        echo '<p>نأمل الاطلاع على بطاقته في المنصة والرد عليها خلال ' . (int) setting('sla_org') . ' أيام. ' . ($named ? '' : 'وتُكشف بيانات التواصل للطرفين عند قبولكم المبدئي.') . '</p>';
    } elseif ($doc === 'L02') {
        $to = get('to', 150) ?: 'الأكاديمية الوطنية للقطاع غير الربحي';
        echo '<p><b>السادة/ ' . h($to) . '</b> &nbsp; حفظهم الله</p><p>السلام عليكم ورحمة الله وبركاته، وبعد:</p>';
        echo '<p>نحيل إليكم المتقدم <b>' . h($a['name']) . '</b>، الحاصل على ' . h($a['qual']) . ($a['major'] ? ' في ' . h($a['major']) : '') . '، وجواله ' . h($a['mobile']) . '، وهو من المسجلين في ' . h(setting('program_name')) . ' لدينا وحالته «' . h(app_status_label($a['status'])) . '»، لاستكمال ما يلزم من إجراءات لديكم.</p><p>شاكرين تعاونكم.</p>';
    } else {
        if ($n['status'] !== 'accepted') fail('خطاب القبول يصدر بعد قرار القبول.');
        echo '<p><b>المكرم/ ' . h($a['name']) . '</b> &nbsp; وفقه الله</p><p>السلام عليكم ورحمة الله وبركاته، وبعد:</p>';
        echo '<p>يسرّنا إبلاغك بقبولك في فرصة «' . h($o['title']) . '» لدى ' . h($g['name']) . ' ضمن ' . h(setting('program_name')) . '، بقرار الجمعية المؤرخ ' . fmt_date($n['decided_at']) . '.</p>';
        echo '<p>ويُستكمل قبولك بتوقيع الاتفاقية بعد اكتمال اشتراطات البرنامج، ومنها التسجيل في منصة جدارات. وسيتواصل معك مسؤول التوظيف في الجمعية: ' . h($g['rec_name']) . '، جوال ' . h($g['rec_mobile']) . '.</p><p>نسأل الله لك التوفيق.</p>';
    }
    echo '<p style="margin-top:8mm">والسلام عليكم ورحمة الله وبركاته.</p><div class="sig" style="grid-template-columns:1fr 70mm"><span></span><div style="border:0;text-align:center"><b>' . h($signerTitle) . '</b>' . h($signer ?: '..............................') . '<br><br>التوقيع: ............................</div></div>';
    $close($ref);
} elseif ($doc === 'R01') {
    $ref = doc_ref($doc, 'applicant', $id); $open(DOC_KINDS[$doc], $ref);
    if (results_hidden($a['status'])) fail('يُتاح تقرير الملف المهني بعد قرار الفرز.', 403);
    $res = adopted_results($id); $idx = talent_indices($a, rows("SELECT * FROM opportunities WHERE status='open'"));
    $tbl(['الاسم' => $a['name'], 'الحالة' => app_status_label($a['status']), 'المؤهل' => $a['qual'], 'التخصص' => $a['major'], 'مكان السكن' => $a['place'], 'سنوات الخبرة' => (string) (int) $a['exp_years'], 'المجالات المرغوبة' => implode('، ', prefs_of($a)), 'المهارات' => $a['skills']]);
    echo '<h2>نتائج المقاييس المعتمدة</h2>'; if ($res) $scores($res); else echo '<p>لم تصل نتائج بعد.</p>';
    echo '<h2>مؤشرات الموهبة من 100</h2><table class="wide"><tr>'; foreach (IDX_LABELS as $lab) echo '<th style="text-align:center">' . h($lab) . '</th>'; echo '</tr><tr>'; foreach (IDX_LABELS as $k => $_) echo '<td style="text-align:center"><b>' . ($idx[$k] === null ? 'لا بيانات' : $idx[$k]) . '</b></td>'; echo '</tr></table>';
    echo '<h2>موضعه في شبكة المربعات التسعة</h2><table class="wide"><tr><th>الطريقة</th><th>الأفقي</th><th>الرأسي</th><th>المربع</th><th>التوجيه</th></tr>';
    foreach (NINE as $k => $m) { $pl = nine_place($idx, $k); echo '<tr><td>' . h($m[0]) . '</td><td>' . ($pl ? h($m[1][0]) . ' ' . $pl[0] : 'ناقص') . '</td><td>' . ($pl ? h($m[2][0]) . ' ' . $pl[1] : 'ناقص') . '</td><td><b>' . ($pl ? h(BOXES[$pl[3]][$pl[2]][0]) : 'لا يُحسب') . '</b></td><td>' . ($pl ? h(BOXES[$pl[3]][$pl[2]][1]) : '') . '</td></tr>'; }
    echo '</table><p style="font-size:9pt;color:#555">نتائج المقاييس والمؤشرات استرشادية: ترجّح ولا تستبعد، ولا تغني عن المقابلة وتقدير المختص.</p>';
    $close($ref);
} elseif ($doc === 'R02') {
    $ref = doc_ref($doc, 'talent', (int) date('Ymd'));
    $methods = get('m') === 'all' || !isset(NINE[get('m')]) ? array_keys(NINE) : [get('m')];
    foreach ($methods as $mk) {
        [$grid, $missing, $all] = talent_dataset($mk); $d = NINE[$mk];
        $open(DOC_KINDS[$doc] . ': ' . $d[0], $ref);
        echo '<p>' . h($d[3]) . '</p>'; $tbl(['المحور الأفقي: ' . $d[1][0] => axis_desc($d[1][1]), 'المحور الرأسي: ' . $d[2][0] => axis_desc($d[2][1]), 'حدود المستويات' => 'منخفض دون ' . setting('box_lo') . '، مرتفع من ' . setting('box_hi'), 'العينة' => 'ن=' . (count($all) - count($missing)) . ' من ' . count($all) . ' مؤهَّلًا'], 2);
        echo nine_html($mk, $grid, true, 30);
        echo '<h2>التوجيه المقترح</h2><table class="wide"><tr><th>المربع</th><th>العدد</th><th>التوجيه</th></tr>';
        for ($y = 2; $y >= 0; $y--) for ($x = 2; $x >= 0; $x--) if ($grid[$y][$x]) echo '<tr><td><b>' . h(BOXES[$y][$x][0]) . '</b></td><td>' . count($grid[$y][$x]) . '</td><td>' . h(BOXES[$y][$x][1]) . '</td></tr>';
        echo '</table>' . ($missing ? '<p style="font-size:9.5pt">بيانات ناقصة لهذه الطريقة: ' . count($missing) . ' متقدمًا.</p>' : '') . '<p style="font-size:9pt;color:#555">المؤشرات مركّبة من بيانات الملف والمقابلة والمقاييس. وهي أداة ترتيب وتوجيه، لا حكم نهائي.</p>';
        $close($ref);
    }
} elseif ($doc === 'R03') {
    $ref = doc_ref($doc, 'report', (int) date('Ymd')); $open(DOC_KINDS[$doc], $ref, true);
    $cnt = []; foreach (rows('SELECT status, COUNT(*) c FROM applicants GROUP BY status') as $r) $cnt[$r['status']] = (int) $r['c'];
    echo '<table class="wide"><tr>'; foreach (APP_STATUS as $k => $s) echo '<th style="text-align:center">' . h($s[0]) . '</th>'; echo '</tr><tr>'; foreach (APP_STATUS as $k => $s) echo '<td style="text-align:center"><b>' . ($cnt[$k] ?? 0) . '</b></td>'; echo '</tr></table>';
    echo '<table class="wide"><tr><th>م</th><th>الاسم</th><th>المؤهل</th><th>التخصص</th><th>السكن</th><th>المسار</th><th>الحالة</th><th>هولاند</th><th>دسك</th><th>هيرمان</th></tr>';
    foreach (rows("SELECT * FROM applicants WHERE status<>'draft' ORDER BY status, name") as $i => $x) { $r = results_hidden($x['status']) ? [] : adopted_results((int) $x['id']); echo '<tr><td>' . ($i + 1) . '</td><td>' . h($x['name']) . '</td><td>' . h($x['qual']) . '</td><td>' . h($x['major']) . '</td><td>' . h($x['place']) . '</td><td>' . ($x['track'] === 'direct' ? 'مباشر' : 'فردي') . '</td><td>' . h(app_status_label($x['status'])) . '</td><td dir="ltr">' . h($r['holland']['top'] ?? '') . '</td><td dir="ltr">' . h($r['disc']['top'] ?? '') . '</td><td dir="ltr">' . h($r['herrmann']['top'] ?? '') . '</td></tr>'; }
    echo '</table>'; $close($ref);
} elseif ($doc === 'R04') {
    $ref = doc_ref($doc, 'report', (int) date('Ymd')); $open(DOC_KINDS[$doc], $ref, true);
    echo '<table class="wide"><tr><th>م</th><th>الجمعية</th><th>المسمى الوظيفي</th><th>المجال</th><th>المقر</th><th>المؤهل الأدنى</th><th>المعلن</th><th>المشغول</th><th>الشاغر</th><th>الحالة</th></tr>'; $ts = 0; $tt = 0;
    foreach (rows("SELECT o.*, g.name AS org_name, (SELECT COUNT(*) FROM nominations n WHERE n.opp_id=o.id AND n.status='accepted') AS taken FROM opportunities o JOIN orgs g ON g.id=o.org_id WHERE o.status<>'draft' ORDER BY g.name, o.id") as $i => $x) { $ts += (int) $x['seats']; $tt += (int) $x['taken']; echo '<tr><td>' . ($i + 1) . '</td><td>' . h($x['org_name']) . '</td><td>' . h($x['title']) . '</td><td>' . h($x['field']) . '</td><td>' . h($x['place']) . '</td><td>' . h($x['min_qual']) . '</td><td>' . (int) $x['seats'] . '</td><td>' . (int) $x['taken'] . '</td><td>' . max(0, (int) $x['seats'] - (int) $x['taken']) . '</td><td>' . h(OPP_STATUS[$x['status']][0]) . '</td></tr>'; }
    echo '<tr><th colspan="6">الإجمالي</th><td><b>' . $ts . '</b></td><td><b>' . $tt . '</b></td><td><b>' . max(0, $ts - $tt) . '</b></td><td></td></tr></table>'; $close($ref);
}
echo '<script src="assets/app.js?v=' . ATHAR_VERSION . '" defer></script></body></html>';
