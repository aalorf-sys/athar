<?php
/* المقاييس: روابط النتائج، السحب والاستيراد، الوارد غير المطابق، مفاتيح التصحيح، وجدول الربط بالمجالات. */
$u = need('admin', 'staff');
$tab = in_array(get('tab'), ['inbox', 'sources', 'keys', 'map'], true) ? get('tab') : 'inbox';
$back = url('assess', ['tab' => $tab]);
if (is_post()) {
    $act = post('act');
    if ($act === 'pull' && isset(TOOLS[post('tool')])) {
        $tool = post('tool'); $src = setting('src_' . $tool);
        $csv = $src !== '' ? fetch_https($src) : null;
        if ($csv === null) flash('تعذّر جلب رابط النتائج. تأكد أنه رابط https منشور بصيغة CSV.', 'err');
        else { $r = import_csv($tool, $csv, 'url'); set_setting('pulled_' . $tool, now()); audit('assess_pull', 'tool', 0, $tool . ' ' . json_encode($r)); flash(TOOLS[$tool]['name'] . ': صفوف ' . $r['rows'] . '، جديد ' . $r['new'] . '، مكرر ' . $r['dup'] . '، غير صالح ' . $r['bad'] . '.'); }
    } elseif ($act === 'upload' && isset(TOOLS[post('tool')])) {
        $f = $_FILES['csv'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1048576) flash('اختر ملف CSV لا يتجاوز 5 ميغابايت.', 'err');
        else { $r = import_csv(post('tool'), (string) file_get_contents($f['tmp_name']), 'csv'); audit('assess_upload', 'tool', 0, post('tool')); flash(TOOLS[post('tool')]['name'] . ': صفوف ' . $r['rows'] . '، جديد ' . $r['new'] . '، مكرر ' . $r['dup'] . '، غير صالح ' . $r['bad'] . '.'); }
    } elseif ($act === 'link') {
        $r = row('SELECT * FROM assess_results WHERE id=?', [(int) post('rid')]);
        $key = post('who', 150);
        $a = $key === '' ? null : row('SELECT id FROM applicants WHERE mobile=? OR email=? OR id=? ORDER BY id DESC', [norm_mobile($key), norm_email($key), ctype_digit($key) ? (int) $key : 0]);
        if ($r && $a) { upd('assess_results', ['applicant_id' => $a['id'], 'match_how' => 'manual', 'review' => 0], 'id=?', [$r['id']]); readopt((int) $a['id'], $r['tool']); audit('assess_link', 'applicant', (int) $a['id'], $r['tool']); flash('رُبطت النتيجة بالمتقدم.'); }
        else flash('لم أجد متقدمًا بهذا الجوال أو البريد.', 'err');
    } elseif ($act === 'confirm') {
        upd('assess_results', ['review' => 0], 'id=?', [(int) post('rid')]); flash('أُكّد الربط.');
    } elseif ($act === 'drop') {
        q('DELETE FROM assess_results WHERE id=? AND applicant_id=0', [(int) post('rid')]); flash('حُذفت النتيجة غير المطابقة.');
    } elseif ($act === 'sources') {
        foreach (TOOLS as $k => $_) { set_setting('form_' . $k, post('form_' . $k, 300)); $s = post('src_' . $k, 400); set_setting('src_' . $k, $s === '' || str_starts_with($s, 'https://') ? $s : ''); }
        if (post('newtoken') === '1') set_setting('hook_token', bin2hex(random_bytes(16)));
        flash('حُفظت الروابط.');
    } elseif ($act === 'keys') {
        $bad = [];
        foreach (TOOLS as $k => $t) { $txt = post('key_' . $k, 2000); $pk = parse_key($txt); if (array_diff(array_keys($t['dims']), array_keys($pk))) $bad[] = $t['name']; else set_setting('key_' . $k, $txt); }
        flash($bad ? 'مفتاح ناقص لم يُحفظ: ' . implode('، ', $bad) : 'حُفظت مفاتيح التصحيح. تُطبَّق على ما يرد بعد الآن.', $bad ? 'err' : 'ok');
    } elseif ($act === 'map') {
        $map = [];
        foreach (setting_list('fields') as $i => $f) foreach (TOOLS as $k => $t) { $v = strtoupper(preg_replace('/[^A-Za-z,]/', '', str_replace(['،', ' '], [',', ''], post("m_{$i}_$k", 20)))); $map[$f][$k] = implode(',', array_intersect(array_filter(explode(',', $v)), array_keys($t['dims']))); }
        set_setting('fit_map', json_encode($map, JSON_UNESCAPED_UNICODE)); flash('حُفظ جدول الربط.');
    }
    go($back);
}
page_head('المقاييس');
echo '<div class="filters">';
foreach (['inbox' => 'الوارد والمراجعة', 'sources' => 'الروابط والاستيراد', 'keys' => 'مفاتيح التصحيح', 'map' => 'الربط بالمجالات'] as $k => $l) echo '<a class="btn sm ' . ($tab === $k ? '' : 'ghost') . '" href="' . url('assess', ['tab' => $k]) . '">' . h($l) . '</a>';
echo '</div>';
if ($tab === 'inbox') {
    $un = rows('SELECT * FROM assess_results WHERE applicant_id=0 ORDER BY id DESC LIMIT 100');
    $rv = rows('SELECT r.*, a.name AS aname FROM assess_results r JOIN applicants a ON a.id=r.applicant_id WHERE r.review=1 ORDER BY r.id DESC LIMIT 100');
    echo '<h2 class="sec">ربط باسم مقارب يحتاج إلى تأكيد (' . count($rv) . ')</h2>';
    if (!$rv) echo '<p class="muted">لا شيء.</p>';
    echo '<ul class="list">';
    foreach ($rv as $r) echo '<li><div class="row"><span class="t">' . h(TOOLS[$r['tool']]['name']) . ' <b dir="ltr">' . h($r['top']) . '</b></span><span class="m">الوارد: ' . h($r['ident_name'] ?: $r['ident_email']) . ' · رُبط بـ <a href="' . url('applicant', ['id' => $r['applicant_id']]) . '">' . h($r['aname']) . '</a> · ' . fmt_date($r['taken_at'], true) . '</span><form method="post" class="acts" style="margin-top:8px">' . csrf_field() . '<input type="hidden" name="rid" value="' . $r['id'] . '"><button class="btn sm" name="act" value="confirm">الربط صحيح</button><a class="btn sm ghost" href="' . url('applicant', ['id' => $r['applicant_id']]) . '">فتح الملف</a></form></div></li>';
    echo '</ul><h2 class="sec">نتائج بلا متقدم مطابق (' . count($un) . ')</h2><p class="hint">تُربط تلقائيًا إذا سجّل صاحبها لاحقًا بالبريد نفسه. وللربط اليدوي اكتب جوال المتقدم أو بريده.</p>';
    if (!$un) echo '<p class="muted">لا شيء.</p>';
    echo '<ul class="list">';
    foreach ($un as $r) echo '<li><div class="row"><span class="t">' . h(TOOLS[$r['tool']]['name']) . ' <b dir="ltr">' . h($r['top']) . '</b></span><span class="m">' . h(trim($r['ident_name'] . ' ' . $r['ident_email'] . ' ' . $r['ident_mobile'])) . ' · ' . fmt_date($r['taken_at'], true) . '</span><form method="post" class="filters" style="margin:8px 0 0">' . csrf_field() . '<input type="hidden" name="rid" value="' . $r['id'] . '"><input name="who" placeholder="جوال المتقدم أو بريده" aria-label="جوال المتقدم أو بريده"><button class="btn sm" name="act" value="link">ربط</button><button class="btn sm ghost" name="act" value="drop" data-confirm="حذف هذه النتيجة؟">حذف</button></form></div></li>';
    echo '</ul>';
} elseif ($tab === 'sources') {
    $hook = base_url() . 'hook.php?k=' . setting('hook_token') . '&t=';
    echo '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="act" value="sources"><h2>روابط كل مقياس</h2><p class="hint">رابط النموذج يظهر للمتقدم. ورابط النتائج هو ورقة ردود النموذج منشورة على الويب بصيغة CSV: من جدول الردود اختر «ملف» ثم «مشاركة» ثم «النشر على الويب» ثم CSV.</p>';
    foreach (TOOLS as $k => $t) echo '<h3 class="sec">' . h($t['name']) . '</h3>' . f_input('form_' . $k, 'رابط النموذج', setting('form_' . $k), ['dir' => 'ltr', 'type' => 'url']) . f_input('src_' . $k, 'رابط النتائج CSV', setting('src_' . $k), ['dir' => 'ltr', 'type' => 'url', 'hint' => 'آخر سحب: ' . (setting('pulled_' . $k) ?: 'لم يُسحب بعد')]) . '<p class="hint">رابط الاستقبال المباشر: <span dir="ltr" style="overflow-wrap:anywhere">' . h($hook . $k) . '</span></p>';
    echo '<label class="chk"><input type="checkbox" name="newtoken" value="1"><span>توليد رمز استقبال جديد. يُبطل الروابط المباشرة القديمة.</span></label><button class="btn">حفظ الروابط</button></form>';
    echo '<div class="card"><h2>وصول النتيجة تلقائيًا (موصى به)</h2><ol><li>افتح النموذج للتحرير، ثم من القائمة ⋮ اختر Apps Script.</li><li>الصق سكربت المقياس مكان الموجود واحفظ.</li><li>اختر الدالة setup واضغط «تشغيل» ووافق على الأذونات. مرة واحدة لكل نموذج.</li><li>فعّل في إعدادات النموذج «جمع عناوين البريد الإلكتروني».</li></ol>';
    foreach (TOOLS as $k => $t) echo '<details><summary>سكربت ' . h($t['name']) . '</summary><textarea readonly rows="10" dir="ltr" style="width:100%" aria-label="سكربت ' . h($t['name']) . '">' . h(form_script($k, $hook . $k)) . '</textarea></details>';
    echo '</div>';
    echo '<div class="card"><h2>سحب النتائج الآن</h2><form method="post" class="acts">' . csrf_field() . '<input type="hidden" name="act" value="pull">';
    foreach (TOOLS as $k => $t) echo '<button class="btn sm ' . (setting('src_' . $k) === '' ? 'ghost' : '') . '" name="tool" value="' . $k . '"' . (setting('src_' . $k) === '' ? ' disabled' : '') . '>' . h($t['name']) . '</button>';
    echo '</form><p class="hint">السحب آمن عند التكرار: الصف المسجل من قبل لا يُكرَّر، ومحاولة جديدة لصاحب محاولة سابقة تُحفظ معها وتُعتمد الأحدث.</p></div>';
    echo '<form method="post" class="card" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="act" value="upload"><h2>استيراد ملف CSV</h2>' . f_select('tool', 'المقياس', array_map(fn($t) => $t['name'], TOOLS), 'holland', ['noblank' => true]) . '<label class="fld"><span>الملف</span><input type="file" name="csv" accept=".csv,text/csv" required></label><button class="btn ghost">استيراد</button></form>';
} elseif ($tab === 'keys') {
    echo '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="act" value="keys"><h2>مفاتيح التصحيح</h2><p class="hint">لكل نمط أرقام أسئلته بترتيبها في النموذج. مثال: <span dir="ltr">A: 1-14</span> أو <span dir="ltr">R: 2,7,11</span>. مجموع النمط هو مجموع درجات أسئلته، و«نعم» تُحسب 1.</p>';
    foreach (TOOLS as $k => $t) echo f_area('key_' . $k, $t['name'] . ': ' . $t['items'] . ' سؤالًا، والدرجة العليا للسؤال ' . $t['max'], setting('key_' . $k), ['dir' => 'ltr', 'rows' => count($t['dims']) + 1]);
    echo '<button class="btn">حفظ المفاتيح</button></form>';
} else {
    $map = setting_json('fit_map');
    echo '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="act" value="map"><h2>ربط المجالات الوظيفية بأنماط المقاييس</h2><p class="hint">الأنماط التي تناسب كل مجال، بحروفها مفصولة بفاصلة. يراجعها مختص التوجيه المهني، وعليها يُحسب «توافق المقاييس» في المواءمة وتحليل المواهب.</p><div class="tw"><table class="tb"><tr><th>المجال</th>';
    foreach (TOOLS as $t) echo '<th>' . h($t['name']) . '<br><span dir="ltr">' . implode(' ', array_keys($t['dims'])) . '</span></th>';
    echo '</tr>';
    foreach (setting_list('fields') as $i => $f) { echo '<tr><td>' . h($f) . '</td>'; foreach (TOOLS as $k => $t) echo '<td><input name="m_' . $i . '_' . $k . '" value="' . h($map[$f][$k] ?? '') . '" dir="ltr" aria-label="' . h($f . ' ' . $t['name']) . '" style="min-width:5rem"></td>'; echo '</tr>'; }
    echo '</table></div><button class="btn mt">حفظ الجدول</button></form>';
}
page_foot();
