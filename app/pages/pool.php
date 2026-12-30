<?php
/* المتقدمون المستوفون كما تراهم الجمعيات: بيانات مهنية فقط، بلا وسائل اتصال ولا مرفقات. */
$u = need('org');
$g = row('SELECT * FROM orgs WHERE id=?', [$u['org_id']]);
if (!$g || $g['status'] !== 'approved') fail('تُتاح هذه الصفحة للجمعيات المعتمدة.', 403);
if (setting('pool_on') !== '1') fail('عرض المتقدمين المستوفين غير مفعّل حاليًّا.', 404);
$all = pool_rows(); $byId = []; foreach ($all as $a) $byId[(int) $a['id']] = $a;
$opps = rows("SELECT id, title FROM opportunities WHERE org_id=? AND status='open' ORDER BY id DESC", [$u['org_id']]);
$mine = array_flip(array_map('intval', array_column(rows('SELECT applicant_id FROM interests WHERE org_id=?', [$u['org_id']]), 'applicant_id')));

$QK = ['pl', 'qual', 'gender', 'pref', 'major', 'skill', 'fit', 'fit1', 'age1', 'age2', 'exp1', 'gpa1', 'no', 'q', 'only', 'sort', 'pg'];
$here = array_filter(array_combine($QK, array_map(fn($k) => get($k, 80), $QK)), 'strlen');
$backTo = fn(int $aid = 0) => url('pool', $here + ($aid ? ['show' => $aid] : [])) . ($aid ? '#a' . $aid : '');
if (is_post() && post('act') === 'interest') {
    $aid = (int) post('aid'); $opp = (int) post('opp');
    if (!isset($byId[$aid])) { flash('هذا المتقدم لم يعد ضمن القائمة.', 'err'); go($backTo()); }
    if (isset($mine[$aid])) { flash('سبق أن أبديتم اهتمامكم بهذا المتقدم.', 'err'); go($backTo($aid)); }
    if ($opp && !in_array($opp, array_map('intval', array_column($opps, 'id')), true)) $opp = 0;
    ins('interests', ['org_id' => (int) $u['org_id'], 'applicant_id' => $aid, 'opp_id' => $opp, 'note' => post('note', 300), 'user_id' => (int) $u['id'], 'created_at' => now()]);
    audit('pool_interest', 'applicant', $aid, 'org ' . (int) $u['org_id']);
    notify_staff('اهتمام من ' . $g['name'] . ' بمتقدم', 'أبدت الجمعية اهتمامها بالمتقدم ' . $byId[$aid]['name'] . '. راجع ملفه وقرّر الترشيح.', url('applicant', ['id' => $aid]));
    flash('سُجّل اهتمامكم وأُبلغ فريق البرنامج. إن رُشّح لكم وصلتكم بطاقته في «المرشحون».');
    go($backTo($aid));
}

$canReveal = setting('pool_contact') === '1'; $cap = max(1, (int) setting('pool_cap'));
$shown = array_flip(array_map('intval', array_column(rows('SELECT applicant_id FROM reveals WHERE org_id=?', [$u['org_id']]), 'applicant_id')));
$today = (int) val('SELECT COUNT(*) FROM reveals WHERE org_id=? AND created_at>=?', [$u['org_id'], date('Y-m-d') . ' 00:00:00']);
if (is_post() && post('act') === 'reveal') {
    $aid = (int) post('aid');
    if (!$canReveal || !isset($byId[$aid])) { flash('وسيلة التواصل غير متاحة لهذا المتقدم.', 'err'); go($backTo()); }
    if (!isset($shown[$aid])) {
        if ($today >= $cap) { flash('بلغتم حد اليوم (' . $cap . ' متقدمًا). تابعوا غدًا، أو اطلبوا من إدارة البرنامج رفع الحد.', 'err'); go($backTo($aid)); }
        ins('reveals', ['org_id' => (int) $u['org_id'], 'applicant_id' => $aid, 'user_id' => (int) $u['id'], 'created_at' => now()]);
        audit('pool_reveal', 'applicant', $aid, 'org ' . (int) $u['org_id']);
        flash('ظهرت بيانات المتقدم: الاسم والتواصل والمستندات في بطاقته أدناه.');
        notify((int) $byId[$aid]['user_id'], 'جمعية اطّلعت على وسيلة التواصل معك', $g['name'] . ' اطّلعت على اسمك ووسيلة التواصل معك عبر ' . setting('site_name') . ' لغرض التوظيف، وقد تتواصل معك.', url('me'));
    }
    go($backTo($aid));
}

/* تجهيز بيانات كل متقدم مرة واحدة: العمر والمعدل وإنجاز المقاييس وتوافقه مع المجالات */
$fields = setting_list('fields'); $qi = array_flip(QUALS); $E = [];
foreach ($all as $a) {
    $aid = (int) $a['id']; $res = adopted_results($aid); $fits = [];
    foreach ($fields as $fd) { $sc = assess_fit($res, $fd); if ($sc !== null) $fits[$fd] = (int) round($sc); }
    arsort($fits); $tops = [];
    foreach ($res as $tool => $x) { $l = array_filter(array_map(fn($c) => TOOLS[$tool]['dims'][$c] ?? '', str_split(substr((string) $x['top'], 0, $tool === 'holland' ? 2 : 1))), 'strlen'); if ($l) $tops[] = str_replace('مقياس ', '', TOOLS[$tool]['name']) . ': ' . implode(' ثم ', $l); }
    $E[] = ['a' => $a, 'age' => age_of($a['birth']), 'gpa' => $a['gpa_scale'] > 0 && $a['gpa'] > 0 ? (int) round($a['gpa'] / $a['gpa_scale'] * 100) : null, 'done' => count($res), 'fits' => $fits, 'tops' => $tops, 'qi' => $qi[$a['qual']] ?? -1];
}
const POOL_SORTS = ['new' => 'الأحدث تسجيلًا', 'fit' => 'الأعلى توافقًا مع المجال المختار', 'gpa' => 'الأعلى معدلًا', 'qual' => 'الأعلى مؤهلًا', 'exp' => 'الأكثر خبرة', 'age' => 'الأصغر سنًّا'];
$num = fn(string $k): ?int => get($k, 4) === '' ? null : max(0, (int) ar_digits(get($k, 4)));
$fp = get('pl', 80); $fq = get('qual', 30); $fg = get('gender', 10); $ff = get('pref', 80); $fm = get('major', 60); $fs = get('skill', 60);
$fit = in_array(get('fit', 80), $fields, true) ? get('fit', 80) : ''; $fit1 = $num('fit1'); $age1 = $num('age1'); $age2 = $num('age2'); $exp1 = $num('exp1'); $gpa1 = $num('gpa1');
$qq = trim(get('q', 60)); $no = (int) preg_replace('/\D+/', '', ar_digits(get('no', 12)));
if ($qq !== '' && preg_match('/^[\s\d٠-٩م\-]+$/u', $qq) && preg_match('/\d/', ar_digits($qq))) { $no = (int) preg_replace('/\D+/', '', ar_digits($qq)); $qq = ''; }
$qtok = array_values(array_filter(explode(' ', norm_name($qq)), 'strlen')); $fullNames = setting('pool_name') === 'full';
$only = in_array(get('only'), ['shown', 'mine', 'new'], true) ? get('only') : ''; $sort = isset(POOL_SORTS[get('sort')]) ? get('sort') : ($fit !== '' ? 'fit' : 'new');
$list = array_values(array_filter($E, function ($d) use ($fp, $fq, $fg, $ff, $fm, $fs, $fit, $fit1, $age1, $age2, $exp1, $gpa1, $only, $shown, $mine, $no, $qtok, $fullNames) {
    $a = $d['a']; $id = (int) $a['id'];
    if ($qtok) {  // البحث بالاسم يطابق من يظهر اسمه للجمعية فقط: الكل إن كانت الأسماء معروضة، وإلا من أُظهرت بياناتهم
        if (!$fullNames && !isset($shown[$id])) return false;
        foreach ($qtok as $tk) if (mb_strpos((string) $a['name_norm'], $tk) === false) return false;
    }
    return ($no === 0 || $id === $no) && ($fp === '' || $a['place'] === $fp) && ($fq === '' || $a['qual'] === $fq) && ($fg === '' || $a['gender'] === $fg)
        && ($ff === '' || mb_strpos((string) $a['prefs'], $ff) !== false) && ($fm === '' || mb_stripos((string) $a['major'], $fm) !== false) && ($fs === '' || mb_stripos((string) $a['skills'], $fs) !== false)
        && ($age1 === null || $d['age'] >= $age1) && ($age2 === null || $d['age'] <= $age2) && ($exp1 === null || (int) $a['exp_years'] >= $exp1) && ($gpa1 === null || ($d['gpa'] !== null && $d['gpa'] >= $gpa1))
        && ($fit === '' || $fit1 === null || ($d['fits'][$fit] ?? -1) >= $fit1)
        && ($only === '' || ($only === 'shown' && isset($shown[$id])) || ($only === 'mine' && isset($mine[$id])) || ($only === 'new' && !isset($shown[$id]) && !isset($mine[$id])));
}));
usort($list, fn($x, $y) => (match ($sort) {
    'fit' => ($y['fits'][$fit] ?? -1) <=> ($x['fits'][$fit] ?? -1), 'gpa' => ($y['gpa'] ?? -1) <=> ($x['gpa'] ?? -1), 'qual' => $y['qi'] <=> $x['qi'] ?: ($y['gpa'] ?? -1) <=> ($x['gpa'] ?? -1),
    'exp' => $y['a']['exp_years'] <=> $x['a']['exp_years'], 'age' => $x['age'] <=> $y['age'], default => 0,
}) ?: $y['a']['id'] <=> $x['a']['id']);
$keep = array_filter(['pl' => $fp, 'qual' => $fq, 'gender' => $fg, 'pref' => $ff, 'major' => $fm, 'skill' => $fs, 'fit' => $fit, 'fit1' => $fit1 === null ? '' : (string) $fit1, 'age1' => $age1 === null ? '' : (string) $age1, 'age2' => $age2 === null ? '' : (string) $age2, 'exp1' => $exp1 === null ? '' : (string) $exp1, 'gpa1' => $gpa1 === null ? '' : (string) $gpa1, 'no' => $no ? (string) $no : '', 'q' => $qq, 'only' => $only, 'sort' => $sort === 'new' ? '' : $sort], 'strlen');
$per = 30; $pg = max(1, (int) get('pg')); $total = count($list); $show = (int) get('show'); $pinned = false;
if ($show) { $at = array_search($show, array_map(fn($d) => (int) $d['a']['id'], $list), true); if ($at !== false) $pg = intdiv($at, $per) + 1; }
$page = array_slice($list, ($pg - 1) * $per, $per);
if ($show && $at === false) foreach ($E as $d) if ((int) $d['a']['id'] === $show) { array_unshift($page, $d); $pinned = true; break; }
audit('pool_view', 'org', (int) $u['org_id'], count($page) . ' من ' . $total . ($keep ? ' · ' . implode('، ', $keep) : ''));

page_head('المتقدمون المستوفون');
echo '<p class="hint">بيانات مهنية لغرض التوظيف في البرنامج وحده. لا تُنسخ ولا تُتداول خارج الجمعية. كل اطّلاع مسجَّل باسم المستخدم، وكل ملف تنزّلونه يحمل ختمًا ومعرّفًا باسمكم. ' . ($canReveal ? 'إظهار وسيلة التواصل لأي متقدم يُسجَّل باسمكم ويُبلَّغ به المتقدم. أظهرتم اليوم ' . $today . ' من ' . $cap . '.' : 'وسائل الاتصال والمرفقات تظهر بعد الترشيح والقبول المبدئي.') . '</p>';
$opt = fn(string $k, string $lab, array $vals, string $cur, array $labels = []) => '<label class="fld"><span>' . h($lab) . '</span><select name="' . $k . '"><option value="">الكل</option>' . implode('', array_map(fn($v) => '<option value="' . h($v) . '"' . ($cur === $v ? ' selected' : '') . '>' . h($labels[$v] ?? $v) . '</option>', $vals)) . '</select></label>';
$uniq = fn(string $c) => array_values(array_unique(array_filter(array_column($all, $c), 'strlen')));
$nin = fn(string $k, string $lab, ?int $v) => f_input($k, $lab, $v === null ? '' : (string) $v, ['inputmode' => 'numeric', 'id' => 'pf_' . $k]);
$nf = count(array_diff_key($keep, ['sort' => 1, 'no' => 1, 'q' => 1]));
echo '<form method="get" class="pool-find"><input type="hidden" name="p" value="pool"><label for="pq">ابحث عن متقدم</label><div><input id="pq" type="search" name="q" value="' . h($qq !== '' ? $qq : ($no ? (string) $no : '')) . '" placeholder="' . ($fullNames ? 'الاسم أو جزء منه، أو رقم المتقدم' : 'رقم المتقدم، أو اسم من أظهرتم بياناته') . '" autocomplete="off"><button class="btn">ابحث</button></div>' . ($qq !== '' || $no ? '<a class="pool-clear" href="' . h(url('pool', array_diff_key($keep, ['q' => 1, 'no' => 1]))) . '">امسح البحث واعرض الجميع</a>' : '') . '</form>';
echo '<form method="get" class="xp-form"><input type="hidden" name="p" value="pool"><details class="card"' . ($nf ? ' open' : '') . '><summary><b>التصفية والترتيب</b> <span class="hint">' . ($nf ? $nf . ' شروط مطبّقة' : 'اضغط لتحديد شروطك') . '</span></summary>';
echo '<h3>المجال الذي تبحثون له</h3><div class="grid">' . $opt('fit', 'المجال الوظيفي', $fields, $fit) . $nin('fit1', 'أدنى توافق (0 إلى 100)', $fit1) . '</div><p class="hint">اختيار المجال يرتّب المتقدمين بحسب توافق مقاييسهم المهنية معه، الأعلى أولًا.</p>';
echo '<h3>المؤهل والخبرة</h3><div class="grid">' . $opt('qual', 'المؤهل', $uniq('qual'), $fq) . f_input('major', 'التخصص يحوي', $fm, ['id' => 'pf_major']) . $nin('gpa1', 'المعدل % من', $gpa1) . $nin('exp1', 'سنوات الخبرة من', $exp1) . f_input('skill', 'مهارة بعينها', $fs, ['id' => 'pf_skill']) . $opt('pref', 'من رغباته', $fields, $ff) . '</div>';
echo '<h3>بيانات عامة</h3><div class="grid">' . $opt('pl', 'السكن', $uniq('place'), $fp) . $opt('gender', 'الجنس', $uniq('gender'), $fg) . $nin('age1', 'العمر من', $age1) . $nin('age2', 'العمر حتى', $age2) . $opt('only', 'اعرض', ['new', 'shown', 'mine'], $only, ['new' => 'مَن لم أتعامل معهم بعد', 'shown' => 'مَن أظهرت بياناتهم', 'mine' => 'مَن أبديت اهتمامي بهم']) . f_select('sort', 'الترتيب', POOL_SORTS, $sort, ['noblank' => true, 'id' => 'pf_sort']) . '</div>';
echo '<div class="acts"><button class="btn">طبّق</button><a class="btn ghost" href="' . url('pool') . '">امسح الشروط</a></div></details></form>';
echo '<p class="hint">العدد: ' . $total . '</p>';
if (!$page) echo '<div class="empty"><h2>لا متقدمين مطابقين</h2><p>غيّر التصفية، أو عد لاحقًا.</p></div>';
foreach ($page as $d) {
    $a = $d['a']; $aid = (int) $a['id']; $pre = $a['status'] === 'pending'; $done = $d['done']; $fits = $d['fits']; $open = $canReveal && isset($shown[$aid]);
    $chips = fn(string $txt, string $cls = '') => implode('', array_map(fn($x) => '<li' . ($cls ? ' class="' . $cls . '"' : '') . '>' . h($x) . '</li>', array_filter(array_map('trim', preg_split('/[،,\n؛;]+/u', $txt) ?: []), 'strlen')));
    if ($pinned && $aid === $show) echo '<p class="hint">هذه البطاقة خرجت من تصفيتكم الحالية بعد الإجراء، وأبقيناها هنا لتكملوا العمل عليها.</p>';
    echo '<article class="card pc' . ($aid === $show ? ' pc-on' : '') . '" id="a' . $aid . '"><header class="pc-h"><div><h2>' . h($open ? $a['name'] : pool_label($a)) . '</h2><p class="pc-sub">' . h(implode(' · ', array_filter([$open || setting('pool_name') === 'full' ? 'م-' . $aid : '', $a['gender'], $d['age'] ? $d['age'] . ' سنة' : '', $a['place']], 'strlen'))) . '</p></div><div class="pc-b">' . badge($pre ? 'قبل الفرز' : 'مستوفٍ', $pre ? 'warn' : 'ok') . (isset($mine[$aid]) ? badge('أبديتم اهتمامكم', 'ok') : '') . '</div></header>';
    if ($fit !== '' && isset($fits[$fit])) echo '<div class="pc-fit"><span>توافقه مع «' . h($fit) . '»</span><b>' . $fits[$fit] . ' من 100</b><i><u style="width:' . $fits[$fit] . '%"></u></i></div>';
    echo '<div class="pc-facts"><div><span>المؤهل</span><b>' . h(trim($a['qual'] . ' ' . $a['major'])) . '</b></div><div><span>المعدل</span><b>' . ($d['gpa'] !== null ? $d['gpa'] . '%' : 'غير مذكور') . '</b></div><div><span>الخبرة</span><b>' . ((int) $a['exp_years'] ? (int) $a['exp_years'] . ' سنة' : 'بلا خبرة') . '</b></div></div>';
    if ((int) $a['exp_years'] && trim((string) $a['exp_text']) !== '') echo '<p class="pc-note">' . h($a['exp_text']) . '</p>';
    if (trim((string) $a['skills']) !== '') echo '<div class="pc-sec"><span>المهارات</span><ul class="pc-chips">' . $chips((string) $a['skills']) . '</ul></div>';
    if (trim((string) $a['prefs']) !== '') echo '<div class="pc-sec"><span>الرغبات</span><ul class="pc-chips">' . $chips((string) $a['prefs'], 'g') . '</ul></div>';
    if ($d['tops']) { echo '<div class="pc-sec"><span>نتائج المقاييس</span><div class="pc-tests">'; foreach ($d['tops'] as $t) { [$tn, $tv] = explode(': ', $t, 2); echo '<div><small>' . h($tn) . '</small><b>' . h($tv) . '</b></div>'; } echo '</div></div>'; }
    else echo '<div class="pc-sec"><span>نتائج المقاييس</span><p class="pc-note">أنجز ' . $done . ' من ' . count(TOOLS) . '</p></div>';
    if ($fits) { echo '<div class="pc-sec"><span>أنسب المجالات</span><ul class="pc-bars">'; foreach (array_slice($fits, 0, 3, true) as $k => $v) echo '<li><span>' . h($k) . '</span><i><u style="width:' . $v . '%"></u></i><b>' . $v . '</b></li>'; echo '</ul></div>'; }
    if ($open) {
        $wa = '966' . substr((string) $a['mobile'], 1);
        echo '<div class="pc-sec pc-open"><span>التواصل</span><div class="pool-contact"><a class="btn sm" href="tel:' . h($a['mobile']) . '" dir="ltr">' . h($a['mobile']) . '</a><a class="btn sm ghost" href="https://wa.me/' . h($wa) . '" rel="noopener noreferrer" target="_blank">واتساب</a><a class="btn sm ghost" href="mailto:' . h($a['email']) . '" dir="ltr">' . h($a['email']) . '</a></div>';
        echo '<span>المستندات</span><div class="pool-contact pc-docs">'; $cnt = [];
        foreach (rows("SELECT id, kind FROM files WHERE owner='applicant' AND owner_id=? ORDER BY id", [$aid]) as $fl) { $k = isset(XP_FILEKINDS[$fl['kind']]) ? $fl['kind'] : 'other'; $cnt[$k] = ($cnt[$k] ?? 0) + 1; echo '<a class="btn sm ghost" href="' . h(url('file', ['id' => $fl['id']])) . '">' . h(XP_FILEKINDS[$k] . ($cnt[$k] > 1 ? ' ' . $cnt[$k] : '')) . '</a>'; }
        if ($d['done']) echo '<a class="btn sm ghost" href="' . h(url('report', ['id' => $aid])) . '">تقرير المقاييس PDF</a>';
        echo '<a class="btn sm gold" href="' . h(url('print', ['doc' => 'F06', 'id' => $aid])) . '">اطبع استمارة المقابلة</a></div></div>';
    } elseif ($canReveal) echo '<form method="post" action="' . h(url('pool', $keep + ($pg > 1 ? ['pg' => $pg] : []))) . '" class="pool-reveal">' . csrf_field() . '<input type="hidden" name="act" value="reveal"><input type="hidden" name="aid" value="' . $aid . '"><input type="hidden" name="pg" value="' . $pg . '"><button class="btn sm">أظهر الاسم ووسيلة التواصل والمستندات</button></form>';
    if (!isset($mine[$aid])) {
        echo '<details><summary class="btn sm ghost">أبدِ اهتمامك</summary><form method="post" action="' . h(url('pool', $keep + ($pg > 1 ? ['pg' => $pg] : []))) . '">' . csrf_field() . '<input type="hidden" name="act" value="interest"><input type="hidden" name="aid" value="' . $aid . '">';
        if ($opps) echo f_select('opp', 'لأي فرصة؟', array_column($opps, 'title', 'id'), '', ['id' => 'opp' . $aid]);
        echo f_input('note', 'ملاحظة لفريق البرنامج', '', ['id' => 'nt' . $aid]) . '<button class="btn sm">أرسل الاهتمام</button></form></details>';
    }
    echo '</article>';
}
echo pager($total, $per, $pg, $keep);
page_foot();
