<?php
/* المقياس المهني داخل المنصة: تعريف ومدة، ثم صفحات قصيرة يُحفظ بعدها التقدّم، ثم النتيجة فورًا. */
$u = need('applicant');
$a = row('SELECT * FROM applicants WHERE id=?', [$u['applicant_id']]);
if (!$a) fail('لا يوجد ملف متقدم مرتبط بحسابك.');
if (!in_array($a['status'], ['eligible', 'assessed', 'nominated', 'prelim', 'interview', 'evaluated', 'accepted'], true)) fail('تُفتح المقاييس بعد اجتياز طلبك مرحلة الفرز.', 403);
$tool = get('t', 20);
if (!isset(TOOLS[$tool])) fail('المقياس غير معروف.', 404);
$T = TOOLS[$tool]; $META = TEST_META[$tool]; $ITEMS = TEST_ITEMS[$tool]; $N = count($ITEMS); $PP = $META['per_page']; $PAGES = (int) ceil($N / $PP);
$aid = (int) $a['id']; $yn = $tool === 'herrmann'; $max = $T['max'];
$draft = draft_of($aid, $tool);
$self = fn(array $x = []) => url('test', ['t' => $tool] + $x);

if (is_post()) {
    $act = post('act');
    if ($act === 'start') {
        q('DELETE FROM assess_drafts WHERE applicant_id=? AND tool=?', [$aid, $tool]);
        ins('assess_drafts', ['applicant_id' => $aid, 'tool' => $tool, 'answers' => '{}', 'secs' => 0, 'started_at' => now(), 'updated_at' => now()]);
        $_SESSION['tpage'] = time();
        go($self(['pg' => 1]));
    }
    if ($act === 'save' && $draft) {
        $pg = max(1, min($PAGES, (int) post('pg')));
        $ans = $draft['answers'];
        for ($i = ($pg - 1) * $PP; $i < min($N, $pg * $PP); $i++) {
            $v = $_POST['q'][$i] ?? null;
            if (is_string($v) && ctype_digit($v) && (int) $v <= $max) $ans[$i] = (int) $v;
        }
        $spent = min(600, max(0, time() - (int) ($_SESSION['tpage'] ?? time()))); $_SESSION['tpage'] = time();
        upd('assess_drafts', ['answers' => json_encode($ans), 'secs' => (int) $draft['secs'] + $spent, 'updated_at' => now()], 'id=?', [$draft['id']]);
        if (post('go') === 'back') go($self(['pg' => max(1, $pg - 1)]));
        $missing = array_values(array_diff(range(($pg - 1) * $PP, min($N, $pg * $PP) - 1), array_keys($ans)));
        if ($missing) { flash('بقيت عبارات لم تجب عنها في هذه الصفحة.', 'err'); go($self(['pg' => $pg])); }
        if ($pg < $PAGES) go($self(['pg' => $pg + 1]));
        // الصفحة الأخيرة: تحقق من الاكتمال ومن أن الإجابات ليست نمطية ثم سجّل النتيجة
        $first = null; for ($i = 0; $i < $N; $i++) if (!isset($ans[$i])) { $first = $i; break; }
        if ($first !== null) { flash('بقيت عبارات لم تجب عنها.', 'err'); go($self(['pg' => intdiv($first, $PP) + 1])); }
        ksort($ans);
        if (answers_flat($ans)) { flash('اخترت الإجابة نفسها في كل العبارات، فلا تظهر لك نتيجة معبّرة. راجع إجاباتك ثم أرسل.', 'err'); go($self(['pg' => 1])); }
        $st = record_platform_result($a, $tool, array_values($ans), (int) $draft['secs'] + $spent);
        flash($st['done'] >= count(TOOLS) ? 'أحسنت! أتممت المقاييس الثلاثة.' : 'أحسنت! أتممت ' . $T['name'] . '.');
        go($self(['view' => 'result']));
    }
    if ($act === 'cancel' && $draft) { q('DELETE FROM assess_drafts WHERE id=?', [$draft['id']]); flash('أُلغيت المحاولة الجارية.'); go(url('me')); }
    go($self());
}

$state = tests_state($aid);
$mins = test_minutes($tool);
$res = $state['tools'][$tool]['res'];
$view = get('view');

/* ── النتيجة ── */
if ($view === 'result' && $res) {
    $an = analyze($tool, $res['scores']);
    page_head('نتيجة ' . $T['name']);
    echo '<div class="card"><div class="rowflex"><h2 style="margin:0">' . h($T['name']) . '</h2><span class="right">' . badge('مكتمل', 'ok') . '</span></div><p class="m muted">' . h($T['what']) . ' · ' . fmt_date($res['taken_at']) . '</p>';
    echo '<div class="scores">';
    foreach ($T['dims'] as $d => $lab) echo '<div class="' . ($d === $an['rank'][0] ? 'top' : '') . '"><span>' . h($lab) . ' (' . $d . ')</span><span class="bar"><i style="width:' . $an['pct'][$d] . '%"></i></span><span>' . $an['pct'][$d] . '%</span></div>';
    echo '</div><p style="margin:12px 0 4px"><strong>الرمز: <span dir="ltr">' . h($an['code']) . '</span></strong>' . ($tool === 'holland' ? ' <span class="muted sm">· التمايز: ' . h($an['diff']) . ' · الاتساق: ' . h($an['cons']) . '</span>' : '') . '</p><p style="margin:0 0 6px">' . h($an['text']) . '</p><p class="hint" style="margin:0">' . h($an['note']) . '</p></div>';
    $total = count(TOOLS);
    echo '<div class="card"><h2>تقدّمك في المقاييس</h2><div class="prog" role="progressbar" aria-valuenow="' . $state['pct'] . '" aria-valuemin="0" aria-valuemax="100"><i style="width:' . $state['pct'] . '%"></i></div><p style="margin:0 0 10px">أنجزت <b>' . $state['done'] . ' من ' . $total . '</b>' . ($state['done'] < $total ? '، وبقي نحو ' . h(ar_minutes($state['left_min'])) . '.' : '. اكتملت مرحلة المقاييس.') . '</p>';
    $next = null; foreach ($state['tools'] as $k => $x) if (!$x['res']) { $next = $k; break; }
    if ($next) echo '<div class="acts"><a class="btn gold" style="flex:1" href="' . url('test', ['t' => $next]) . '">' . ($state['tools'][$next]['st'] === 'draft' ? 'أكمل ' : 'التالي: ') . h(TOOLS[$next]['name']) . ' · نحو ' . h(ar_minutes($state['tools'][$next]['left'])) . '</a></div>';
    else echo '<div class="acts"><a class="btn gold" style="flex:1" href="' . url('report') . '" target="_blank" rel="noopener">تقريري المهني PDF</a></div><p class="hint mt">تقرير من صفحة واحدة بنتائجك الثلاث وتوجيهاتك المهنية' . (setting('mail_on') === '1' ? '، وتصلك نسخة منه على بريدك.' : '.') . '</p>';
    echo '<p class="mt"><a href="' . url('me') . '">العودة إلى طلبي</a></p></div>';
    page_foot(); return;
}

/* ── صفحة أسئلة ── */
if ($draft && get('pg') !== '') {
    $pg = max(1, min($PAGES, (int) get('pg')));
    $ans = $draft['answers']; $done = count($ans); $from = ($pg - 1) * $PP; $to = min($N, $pg * $PP);
    $pct = (int) floor($done / $N * 100);
    $leftMin = max(1, (int) ceil($mins * ($N - $done) / $N));
    $_SESSION['tpage'] = time();
    $cheer = $pg === 1 ? 'بداية موفقة.' : ($pg === $PAGES ? 'الصفحة الأخيرة.' : ($pct >= 50 ? 'تجاوزت نصف الطريق.' : 'أنت تتقدم جيدًا.'));
    page_head($T['name']);
    echo '<div class="tbar"><div class="rowflex"><b>الصفحة ' . $pg . ' من ' . $PAGES . '</b><span class="right muted sm">' . ($done < $N ? 'بقي نحو ' . h(ar_minutes($leftMin)) : 'اكتملت الإجابات') . '</span></div><div class="prog" role="progressbar" aria-valuenow="' . $pct . '" aria-valuemin="0" aria-valuemax="100"><i style="width:' . $pct . '%"></i></div><span class="muted sm">' . $done . ' من ' . $N . ' عبارة · ' . h($cheer) . '</span></div>';
    echo '<form method="post" class="card" action="' . $self() . '">' . csrf_field() . '<input type="hidden" name="act" value="save"><input type="hidden" name="pg" value="' . $pg . '">';
    if ($pg === 1) echo '<p class="hint">' . h($META['lead']) . '</p>';
    for ($i = $from; $i < $to; $i++) {
        $cur = $ans[$i] ?? null;
        echo '<fieldset class="q"><legend>' . ($i + 1) . '. ' . h($ITEMS[$i]) . '</legend>';
        if ($yn) {
            echo '<div class="yn">';
            foreach ([1 => 'نعم', 0 => 'لا'] as $v => $lab) echo '<label><input type="radio" name="q[' . $i . ']" value="' . $v . '"' . ($cur === $v ? ' checked' : '') . ' required><span>' . $lab . '</span></label>';
            echo '</div>';
        } else {
            echo '<div class="scale s' . ($max + 1) . '">';
            for ($v = 0; $v <= $max; $v++) echo '<label><input type="radio" name="q[' . $i . ']" value="' . $v . '"' . ($cur === $v ? ' checked' : '') . ' required><span>' . $v . '</span></label>';
            echo '</div><div class="ends"><span>' . h($META['lo']) . '</span><span>' . h($META['hi']) . '</span></div>';
        }
        echo '</fieldset>';
    }
    echo '<div class="acts mt">' . ($pg > 1 ? '<button class="btn ghost" name="go" value="back" formnovalidate>السابق</button>' : '') . '<button class="btn" style="flex:1" name="go" value="next">' . ($pg < $PAGES ? 'حفظ والتالي' : 'إنهاء المقياس وعرض النتيجة') . '</button></div>';
    echo '<p class="hint mt">يُحفظ تقدّمك بعد كل صفحة، ولك أن تتوقف وتعود لاحقًا من حيث انتهيت.</p></form>';
    page_foot(); return;
}

/* ── التعريف بالمقياس ومدته ── */
page_head($T['name']);
echo '<div class="card"><h2>' . h($T['name']) . '</h2><p class="m muted">' . h($T['what']) . '</p>';
echo '<div class="tiles"><div class="tile"><b>' . $N . '</b><span>عبارة</span><small>' . ($yn ? 'إجابتها نعم أو لا' : 'تقدير من 0 إلى ' . $max) . '</small></div><div class="tile"><b>' . $mins . '</b><span>' . ($mins <= 10 && $mins > 2 ? 'دقائق تقريبًا' : 'دقيقة تقريبًا') . '</span><small>' . $PAGES . ' صفحات قصيرة</small></div></div>';
echo '<p>' . h($META['lead']) . '</p><ul class="tips"><li>اختر وقتًا هادئًا، فالمقياس قصير ولا يحتاج إلى تحضير.</li><li>يُحفظ تقدّمك بعد كل صفحة، وتستطيع التوقف والعودة.</li><li>تظهر نتيجتك فور الانتهاء، وهي استرشادية تساعد على ترشيحك للفرصة الأنسب.</li></ul>';
if ($draft) {
    $done = count($draft['answers']); $firstMissing = 0; for ($i = 0; $i < $N; $i++) if (!isset($draft['answers'][$i])) { $firstMissing = $i; break; }
    echo '<div class="prog"><i style="width:' . (int) floor($done / $N * 100) . '%"></i></div><p class="hint">أجبت عن ' . $done . ' من ' . $N . ' عبارة.</p>';
    echo '<div class="acts"><a class="btn gold" style="flex:1" href="' . $self(['pg' => intdiv($firstMissing, $PP) + 1]) . '">أكمل من حيث توقفت</a></div><form method="post" class="mt">' . csrf_field() . '<button class="btn sm ghost" name="act" value="cancel" data-confirm="إلغاء المحاولة الجارية وحذف إجاباتها؟">إلغاء المحاولة الجارية</button></form>';
} else {
    echo '<form method="post">' . csrf_field() . '<button class="btn gold block" name="act" value="start"' . ($res ? ' data-confirm="لديك نتيجة سابقة في هذا المقياس. إعادته تحفظ المحاولتين وتعتمد الأحدث. أتريد المتابعة؟"' : '') . '>' . ($res ? 'إعادة المقياس' : 'ابدأ المقياس') . '</button></form>';
    if ($res) echo '<p class="mt"><a href="' . $self(['view' => 'result']) . '">عرض نتيجتي الحالية</a></p>';
}
echo '<p class="mt"><a href="' . url('me') . '">العودة إلى طلبي</a></p></div>';
page_foot();
