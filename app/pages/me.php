<?php
/* «أين طلبي؟»: المراحل الست، والحالة، والإجراء المطلوب الآن. */
$u = need('applicant');
$a = row('SELECT * FROM applicants WHERE id=?', [$u['applicant_id']]);
if (!$a) fail('لا يوجد ملف متقدم مرتبط بحسابك.');
$st = $a['status']; $stage = APP_STATUS[$st][1] ?? 1;
$pending = (int) val("SELECT COUNT(*) FROM nominations WHERE applicant_id=? AND status='proposed'", [$a['id']]);
$full = tests_done((int) $a['id']) >= count(TOOLS);
page_head('طلبي');
echo '<div class="card"><div class="rowflex"><h2 style="margin:0">' . h($a['name']) . '</h2><span class="right">' . app_badge($st) . '</span></div>';
$next = match (true) {
    $st === 'draft' => ['أكمل تسجيلك وارفع مستنداتك.', url('apply', ['s' => 2]), 'إكمال التسجيل'],
    $st === 'incomplete' => ['طُلب منك استكمال: ' . $a['screen_note'], url('apply', ['s' => 2]), 'استكمال الطلب'],
    $st === 'pending' => [$full ? 'أتممت مقاييسك، وطلبك لدى فريق البرنامج للفرز. سيصلك إشعار بالنتيجة.' : 'طلبك لدى فريق البرنامج للفرز. لا تنتظر النتيجة: أكمل مقاييسك المهنية الثلاثة أدناه.', '', ''],
    $st === 'ineligible' => ['لم يستوفِ طلبك شروط البرنامج: ' . $a['screen_note'], '', ''],
    $pending > 0 => ['لديك ترشيح ينتظر موافقتك.', url('mynoms'), 'عرض الترشيح'],
    $st === 'eligible' => ['أكمل المقاييس المهنية الثلاثة أدناه. هي قصيرة، وتظهر نتيجتها فورًا.', '', ''],
    $st === 'assessed' => ['اكتملت نتائجك. فريق البرنامج يبحث لك عن أنسب فرصة.', '', ''],
    $st === 'nominated' => ['بطاقتك لدى الجمعية. ننتظر ردّها.', url('mynoms'), 'ترشيحاتي'],
    in_array($st, ['prelim', 'interview', 'evaluated'], true) => ['قبلتك جمعية مبدئيًا. تابع موعد المقابلة وبيانات التواصل.', url('mynoms'), 'ترشيحاتي'],
    $st === 'accepted' => ['مبارك، قُبلت. سيتواصل معك فريق البرنامج لاستكمال الاتفاقية.', url('mynoms'), 'عرض القبول'],
    default => ['', '', ''],
};
if ($next[0] !== '') echo '<p style="margin:10px 0 0"><strong>المطلوب الآن:</strong> ' . h($next[0]) . '</p>';
if ($next[1] !== '') echo '<div class="acts"><a class="btn gold" href="' . $next[1] . '">' . h($next[2]) . '</a></div>';
echo '</div>';

if (in_array($st, TEST_OPEN, true)) {
    $ts = tests_state((int) $a['id']); $total = count(TOOLS);
    echo '<div class="card"><div class="rowflex"><h2 style="margin:0">المقاييس المهنية</h2><span class="right">' . badge($ts['done'] . ' من ' . $total, $ts['done'] >= $total ? 'ok' : 'warn') . '</span></div>';
    echo '<div class="prog" role="progressbar" aria-valuenow="' . $ts['pct'] . '" aria-valuemin="0" aria-valuemax="100"><i style="width:' . $ts['pct'] . '%"></i></div>';
    echo '<p class="hint">' . ($ts['done'] >= $total ? (results_hidden($st) ? 'اكتملت مقاييسك الثلاثة. تُعتمد لترشيحك فور اجتياز طلبك الفرز.' : 'اكتملت مقاييسك الثلاثة. نتائجك لدى فريق البرنامج لترشيحك للفرصة الأنسب.') : ($ts['done'] === 0 && $ts['pct'] === 0 ? 'ثلاثة مقاييس قصيرة تؤديها هنا، في نحو ' . h(ar_minutes($ts['left_min'])) . ' إجمالًا. تتوقف متى شئت ويُحفظ تقدّمك.' : 'أنجزت ' . $ts['pct'] . '% من المقاييس. بقي نحو ' . h(ar_minutes($ts['left_min'])) . ' فقط.')) . '</p><ul class="list">';
    foreach (TOOLS as $k => $t) {
        $x = $ts['tools'][$k]; $r = $x['res'];
        $bd = $x['st'] === 'draft' ? badge('جارٍ: ' . $x['pct'] . '%', 'warn') : ($r ? badge('مكتمل', 'ok') : badge('لم يبدأ'));
        echo '<li><div class="row"><span class="t">' . h($t['name']) . ' ' . $bd . '</span><span class="m">' . h($t['what']) . ' · ' . ($r && $x['st'] !== 'draft' ? 'النمط الأعلى: <b dir="ltr">' . h($r['top']) . '</b> · ' . fmt_date($r['taken_at']) : $x['n'] . ' عبارة · نحو ' . h(ar_minutes($x['st'] === 'draft' ? $x['left'] : $x['min']))) . '</span>';
        echo '<div class="acts" style="margin-top:8px">';
        if ($x['st'] === 'draft') echo '<a class="btn sm" href="' . url('test', ['t' => $k]) . '">أكمل المقياس</a>';
        elseif ($r) echo '<a class="btn sm ghost" href="' . url('test', ['t' => $k, 'view' => 'result']) . '">عرض النتيجة</a><a class="btn sm ghost" href="' . url('test', ['t' => $k]) . '">إعادة المقياس</a>';
        else echo '<a class="btn sm" href="' . url('test', ['t' => $k]) . '">ابدأ المقياس</a>';
        echo '</div></div></li>';
    }
    echo '</ul>';
    if ($ts['done'] >= $total) echo '<div class="acts mt"><a class="btn gold" style="flex:1" href="' . url('report') . '" target="_blank" rel="noopener">تقريري المهني PDF</a></div>';
    echo '</div>';
}
$nj = count(live_jobs());
if ($nj) echo '<div class="card"><h2>فرص وظيفية أخرى</h2><p class="hint">تعلن الجمعيات شواغر خارج هذا البرنامج: تطوع بمكافأة، وعقود جزئية وموسمية، ووظائف. التقدّم عليها لا يؤثر في طلبك هنا.</p><div class="acts"><a class="btn sm ghost" href="' . url('jobs') . '">تصفّح ' . h(ar_count($nj, 'الفرصة المنشورة', 'الفرصتين المنشورتين', 'فرص منشورة')) . '</a></div></div>';
echo '<div class="card"><h2>مراحل الرحلة</h2><ol class="trk">';
$desc = [1 => 'أسئلة الأهلية، والتسجيل، والمقاييس الثلاثة، وفرز الطلب.', 2 => 'اعتماد نتائجك، ثم ترشيحك لفرصة.', 3 => 'مقابلة الجمعية وقرارها.', 4 => 'استكمال الشواهد وتوقيع الاتفاقية.', 5 => 'المباشرة والمتابعة الدورية.', 6 => 'التوظيف ومتابعة الاستقرار.'];
$cur = $st === 'accepted' ? 4 : $stage;
foreach (STAGES as $n => $name) echo '<li data-n="' . $n . '" class="' . ($n < $cur ? 'done' : ($n === $cur ? 'now' : '')) . '"><b>' . h($name) . '</b><small>' . h($desc[$n]) . '</small></li>';
echo '</ol></div>';
page_foot();
