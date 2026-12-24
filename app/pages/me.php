<?php
/* «أين طلبي؟»: المراحل الست، والحالة، والإجراء المطلوب الآن. */
$u = need('applicant');
$a = row('SELECT * FROM applicants WHERE id=?', [$u['applicant_id']]);
if (!$a) fail('لا يوجد ملف متقدم مرتبط بحسابك.');
$st = $a['status']; $stage = APP_STATUS[$st][1] ?? 1;
$res = adopted_results((int) $a['id']);
$pending = (int) val("SELECT COUNT(*) FROM nominations WHERE applicant_id=? AND status='proposed'", [$a['id']]);
page_head('طلبي');
echo '<div class="card"><div class="rowflex"><h2 style="margin:0">' . h($a['name']) . '</h2><span class="right">' . app_badge($st) . '</span></div>';
$next = match (true) {
    $st === 'draft' => ['أكمل تسجيلك وارفع مستنداتك.', url('apply', ['s' => 2]), 'إكمال التسجيل'],
    $st === 'incomplete' => ['طُلب منك استكمال: ' . $a['screen_note'], url('apply', ['s' => 2]), 'استكمال الطلب'],
    $st === 'pending' => ['طلبك لدى فريق البرنامج للفرز. سيصلك إشعار بالنتيجة.', '', ''],
    $st === 'ineligible' => ['لم يستوفِ طلبك شروط البرنامج: ' . $a['screen_note'], '', ''],
    $pending > 0 => ['لديك ترشيح ينتظر موافقتك.', url('mynoms'), 'عرض الترشيح'],
    $st === 'eligible' => ['أكمل المقاييس الثلاثة أدناه بالبريد الذي سجّلت به: ' . $a['email'], '', ''],
    $st === 'assessed' => ['اكتملت نتائجك. فريق البرنامج يبحث لك عن أنسب فرصة.', '', ''],
    $st === 'nominated' => ['بطاقتك لدى الجمعية. ننتظر ردّها.', url('mynoms'), 'ترشيحاتي'],
    in_array($st, ['prelim', 'interview', 'evaluated'], true) => ['قبلتك جمعية مبدئيًا. تابع موعد المقابلة وبيانات التواصل.', url('mynoms'), 'ترشيحاتي'],
    $st === 'accepted' => ['مبارك، قُبلت. سيتواصل معك فريق البرنامج لاستكمال الاتفاقية.', url('mynoms'), 'عرض القبول'],
    default => ['', '', ''],
};
if ($next[0] !== '') echo '<p style="margin:10px 0 0"><strong>المطلوب الآن:</strong> ' . h($next[0]) . '</p>';
if ($next[1] !== '') echo '<div class="acts"><a class="btn gold" href="' . $next[1] . '">' . h($next[2]) . '</a></div>';
echo '</div>';

if (in_array($st, ['eligible', 'assessed', 'nominated', 'prelim', 'interview', 'evaluated', 'accepted'], true)) {
    echo '<div class="card"><h2>المقاييس المهنية</h2><p class="hint">اكتب في كل مقياس بريدك نفسه: <b dir="ltr">' . h($a['email']) . '</b>. تظهر النتيجة هنا بعد وصولها.</p><ul class="list">';
    foreach (TOOLS as $k => $t) {
        $r = $res[$k] ?? null; $link = setting('form_' . $k);
        echo '<li><div class="row"><span class="t">' . h($t['name']) . ' ' . ($r ? badge('وصلت النتيجة', 'ok') : badge('لم تصل بعد', 'warn')) . '</span><span class="m">' . h($t['what']) . ($r ? ' · النمط الأعلى: <b dir="ltr">' . h($r['top']) . '</b> · ' . fmt_date($r['taken_at']) : '') . '</span>';
        if ($link !== '') echo '<div class="acts" style="margin-top:8px"><a class="btn sm ' . ($r ? 'ghost' : '') . '" href="' . h($link) . '" target="_blank" rel="noopener">' . ($r ? 'إعادة المقياس' : 'ابدأ المقياس') . '</a></div>';
        else echo '<span class="m">رابط المقياس غير متاح بعد، وسيظهر هنا عند تفعيله من فريق البرنامج.</span>';
        echo '</div></li>';
    }
    echo '</ul></div>';
}
echo '<div class="card"><h2>مراحل الرحلة</h2><ol class="trk">';
$desc = [1 => 'أسئلة الأهلية، والتسجيل، وفرز الطلب.', 2 => 'المقاييس الثلاثة، ثم ترشيحك لفرصة.', 3 => 'مقابلة الجمعية وقرارها.', 4 => 'استكمال الشواهد وتوقيع الاتفاقية.', 5 => 'المباشرة والمتابعة الدورية.', 6 => 'التوظيف ومتابعة الاستقرار.'];
$cur = $st === 'accepted' ? 4 : $stage;
foreach (STAGES as $n => $name) echo '<li data-n="' . $n . '" class="' . ($n < $cur ? 'done' : ($n === $cur ? 'now' : '')) . '"><b>' . h($name) . '</b><small>' . h($desc[$n]) . '</small></li>';
echo '</ol></div>';
page_foot();
