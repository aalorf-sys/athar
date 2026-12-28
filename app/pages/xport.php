<?php
/* الفرز المتقدم: تصفية المتقدمين وترتيبهم، ثم تصدير المجموعة نفسها إلى Excel. */
$u = need('admin', 'staff');
$f = xp_filters(); $data = xp_dataset($f); $q = xp_query($f); $n = count($data);

if (get('x') === '1') {
    audit('export', 'applicants', 0, 'xlsx ' . $n . ' · ' . mb_substr(xp_describe($f), 0, 300));
    $sheets = xp_sheets($data, $f, $u);
    if (class_exists('ZipArchive')) xlsx_out('متقدمو منصة أثر ' . date('Y-m-d') . '.xlsx', $sheets);
    // خادم بلا ZipArchive: الورقة الأولى بصيغة CSV، والروابط عناوين صريحة
    csv_out('applicants-' . date('Y-m-d') . '.csv', $sheets[0]['head'], array_map(fn($r) => array_map(fn($v) => is_array($v) ? (string) ($v['link'] ?? '') : $v, $r), $sheets[0]['rows']));
}

$sel = fn(string $k, string $lab, array $opts) => '<label class="fld"><span>' . h($lab) . '</span><select name="' . $k . '"><option value="">الكل</option>' . implode('', array_map(fn($v, $t) => '<option value="' . h((string) $v) . '"' . ((string) $f[$k] === (string) $v && $f[$k] !== '' && $f[$k] !== 0 ? ' selected' : '') . '>' . h($t) . '</option>', array_keys($opts), $opts)) . '</select></label>';
$multi = function (string $k, string $lab, array $opts) use ($f) {
    $o = '<fieldset class="xp-set"><legend>' . h($lab) . '</legend><div class="xp-chips">';
    foreach ($opts as $v => $t) $o .= '<label><input type="checkbox" name="' . $k . '[]" value="' . h((string) $v) . '"' . (in_array((string) $v, $f[$k], true) ? ' checked' : '') . '><span>' . h($t) . '</span></label>';
    return $o . '</div></fieldset>';
};
$num = fn(string $k, string $lab) => f_input($k, $lab, $f[$k] === null ? '' : (string) $f[$k], ['inputmode' => 'numeric']);
$same = fn(array $a) => array_combine($a, $a);
$yn = ['1' => 'مرفوعة', '0' => 'غير مرفوعة'];
$dims = fn(string $tool) => TOOLS[$tool]['dims'];
$fields = $same(setting_list('fields'));
$statuses = []; foreach (APP_STATUS as $k => $s) if ($k !== 'draft') $statuses[$k] = $s[0];

page_head('الفرز المتقدم والتصدير');
$desc = xp_describe($f);
echo '<form method="get" class="xp-form"><input type="hidden" name="p" value="xport">';
echo '<details class="card"><summary><b>التصفية</b> <span class="hint">' . ($desc === '' ? 'بلا تصفية' : h($desc)) . '</span></summary>';
echo f_input('q', 'بحث بالاسم أو الجوال أو البريد', $f['q'], ['type' => 'search']);
echo '<h3>الحالة والمرحلة</h3>' . $multi('st', 'حالة الطلب', $statuses) . '<div class="grid g2">' . $sel('stage', 'المرحلة', array_slice(STAGES, 0, 4, true)) . $sel('track', 'المسار', ['open' => 'ترشح فردي', 'direct' => 'ترشيح الجمعية مباشرة']) . f_input('d1', 'أرسل طلبه من تاريخ', $f['d1'], ['type' => 'date']) . f_input('d2', 'حتى تاريخ', $f['d2'], ['type' => 'date']) . '</div>';
echo '<h3>البيانات الشخصية والأهلية</h3>' . $multi('pl', 'السكن', $same(setting_list('places'))) . '<div class="grid g2">' . $sel('gender', 'الجنس', ['ذكر' => 'ذكر', 'أنثى' => 'أنثى']) . $sel('jadarat', 'جدارات', ['1' => 'مسجل', '0' => 'غير مسجل']) . $num('age1', 'العمر من') . $num('age2', 'العمر حتى') . $sel('elig', 'شروط الأهلية الحالية', ['1' => 'مستوفٍ', '0' => 'غير مستوفٍ']) . '</div>';
echo '<h3>المؤهل والخبرة</h3>' . $multi('qual', 'المؤهل', $same(QUALS)) . '<div class="grid g2">' . f_input('major', 'التخصص يحوي', $f['major']) . $num('gpa1', 'المعدل % من') . $num('exp1', 'سنوات الخبرة من') . $sel('pref', 'من رغباته', $fields) . '</div>';
echo '<h3>المرفقات</h3><div class="grid g3">' . $sel('cv', 'السيرة الذاتية', $yn) . $sel('cert', 'شهادة المؤهل', $yn) . $sel('xp', 'شهادة الخبرة', $yn) . '</div>';
echo '<h3>المقاييس</h3><div class="grid g2">' . $sel('tests', 'إنجاز المقاييس', ['all' => 'أتمّ الثلاثة', 'some' => 'أنجز بعضها', '0' => 'لم يبدأ']) . $sel('hol', 'الأعلى في هولاند', $dims('holland')) . $sel('dsc', 'الأعلى في DISC', $dims('disc')) . $sel('her', 'الأعلى في هيرمان', $dims('herrmann')) . $sel('fit', 'المجال الوظيفي للتوافق', $fields) . $num('fit1', 'توافقه مع المجال من (0 إلى 100)') . '</div>';
echo '<p class="hint">تصفية الأنماط والتوافق تعمل على النتائج الظاهرة لك فقط. ' . (role() === 'admin' && setting('admin_results') === '1' ? 'بصفتك مدير المنصة ترى نتائج الجميع.' : 'نتائج من لم يصدر قرار فرزه محجوبة عنك.') . '</p>';
echo '</details>';
echo '<div class="card"><div class="grid g2">' . f_select('sort', 'الترتيب', XP_SORTS, $f['sort'], $f['sort'] === 'fit' && $f['fit'] === '' ? ['hint' => 'اختر «المجال الوظيفي للتوافق» من قسم المقاييس ليعمل هذا الترتيب.'] : []) . '</div>';
echo '<fieldset class="xp-set"><legend>ما يشمله ملف Excel</legend><div class="xp-chips">'; foreach (XP_GROUPS as $k => $t) echo '<label><input type="checkbox" name="g[]" value="' . $k . '"' . (in_array($k, $f['g'], true) ? ' checked' : '') . '><span>' . h($t) . '</span></label>'; echo '</div></fieldset>';
echo '<div class="acts"><button class="btn">طبّق التصفية</button><button class="btn gold" name="x" value="1">صدّر إلى Excel (' . $n . ')</button><a class="btn ghost" href="' . url('xport') . '">امسح التصفية</a></div></div></form>';

echo '<p class="hint">النتيجة: <b>' . $n . '</b> متقدمًا · الترتيب: ' . h(XP_SORTS[$f['sort']]) . ($n > 60 ? ' · تُعرض هنا أول 60، والملف يشملهم جميعًا.' : '') . '</p>';
if (!$n) echo '<div class="empty"><h2>لا أحد يطابق هذه التصفية</h2><p>خفّف شرطًا أو امسح التصفية.</p></div>';
echo '<ul class="list">';
foreach (array_slice($data, 0, 60) as $d) {
    $a = $d['a']; $top = array_key_first($d['fits']); $codes = implode(' · ', array_map(fn($t) => $d['code'][$t], array_keys($d['code'])));
    $m = [$a['qual'] . ($a['major'] !== '' ? ' ' . $a['major'] : ''), $a['place'] ?: 'بلا سكن', $a['gender'], $d['age'] ? $d['age'] . ' سنة' : '', $d['gpa'] !== null ? 'المعدل ' . $d['gpa'] . '%' : '', 'المقاييس ' . $d['done'] . '/' . count(TOOLS)];
    if ($codes !== '') $m[] = $codes; elseif ($d['done'] && !$d['see']) $m[] = 'النتائج محجوبة حتى الفرز';
    if ($f['fit'] !== '' && isset($d['fits'][$f['fit']])) $m[] = 'توافقه مع ' . $f['fit'] . ' ' . $d['fits'][$f['fit']]; elseif ($top !== null) $m[] = 'الأنسب: ' . $top . ' ' . $d['fits'][$top];
    echo '<li><a class="row" href="' . url('applicant', ['id' => $a['id']]) . '"><span class="t">' . h($a['name']) . ' ' . app_badge($a['status']) . '</span><span class="m"><bdi>' . implode('</bdi> · <bdi>', array_map('h', array_filter($m, 'strlen'))) . '</bdi></span></a></li>';
}
echo '</ul>';
page_foot();
