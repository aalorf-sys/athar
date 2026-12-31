<?php
/* المقاييس برابط خاص: صفحة غير منشورة يفتحها من أرسلت له الجمعية رابطها. تسجيل بالاسم والبريد، ثم المقاييس الثلاثة مع التقدّم، ثم التقرير. */
header('X-Robots-Tag: noindex, nofollow');
if (setting('gt_on') !== '1') fail('هذه الخدمة غير متاحة حاليًّا.', 404);
$HEAD = ['bare' => true];
$gone = 'هذا الرابط غير متاح. اطلب رابطًا جديدًا من الجهة التي أرسلته إليك.';

/* استئناف برابط المتابعة الشخصي */
if (($tok = get('g', 80)) !== '') {
    if ((int) val('SELECT COUNT(*) FROM attempts WHERE ident=? AND ip=? AND created_at>?', ['gtok', client_ip(), date('Y-m-d H:i:s', time() - 3600)]) >= 20) fail('محاولات كثيرة من هذا الاتصال. حاول بعد ساعة.', 429);
    $p = preg_match('/^[a-f0-9]{32}$/', $tok) ? row('SELECT * FROM gt_people WHERE tok=?', [hash('sha256', $tok)]) : null;
    if (!$p) { ins('attempts', ['ident' => 'gtok', 'ip' => client_ip(), 'ok' => 0, 'created_at' => now()]); fail('رابط المتابعة غير صحيح. افتح رابط الجمعية وسجّل من جديد.', 404); }
    $_SESSION['gt_pid'] = (int) $p['id']; $_SESSION['gt_tok'] = $tok;
    go(url('gt'));
}

$key = get('k', 60); $org = null; $P = null;
if ($key !== '') { $org = gt_org($key); if (!$org) fail($gone, 404); }
if (!empty($_SESSION['gt_pid'])) {
    $P = row('SELECT * FROM gt_people WHERE id=?', [(int) $_SESSION['gt_pid']]);
    if (!$P || ($org && (int) $P['org_id'] !== (int) $org['id'])) { $P = null; unset($_SESSION['gt_pid'], $_SESSION['gt_tok']); }
}
if ($P && !$org) {
    $org = row("SELECT * FROM orgs WHERE id=? AND status='approved' AND gt_off=0", [$P['org_id']]);
    if (!$org) { unset($_SESSION['gt_pid'], $_SESSION['gt_tok']); fail($gone, 404); }
}
if (!$org) fail('افتح الرابط الذي أرسلته إليك الجمعية.', 404);
$pid = $P ? (int) $P['id'] : 0;

$times = function (): array { $o = []; foreach (TOOLS as $k => $t) $o[$k] = test_minutes($k); return $o; };
$notes = function (bool $withMail = true) use ($org, $times): string {
    $tm = $times(); $parts = [];
    foreach (TOOLS as $k => $t) $parts[] = str_replace('مقياس ', '', $t['name']) . ' نحو ' . ar_minutes($tm[$k]);
    return '<ul class="gt-notes">'
        . '<li><b>تفرّغ واهدأ.</b> اختر وقتًا لا يشغلك فيه شيء ومكانًا هادئًا؛ فالعبارات دقيقة وتحتاج إلى تركيز.</li>'
        . '<li><b>لا إجابة صحيحة ولا خاطئة.</b> أجب بما يصفك فعلًا، لا بما تتمنى أن تكونه ولا بما تظنه مطلوبًا. طلب الصورة المثالية في كل عبارة يُفقد النتيجة قيمتها.</li>'
        . '<li><b>الوقت.</b> ثلاثة مقاييس في نحو ' . h(ar_minutes(array_sum($tm))) . ' إجمالًا: ' . h(implode('، و', $parts)) . '.</li>'
        . '<li><b>تقدّمك محفوظ.</b> ترى نسبة إنجازك في كل خطوة، ويُحفظ ما أجبت بعد كل صفحة، ولك أن تتوقف وتعود.</li>'
        . ($withMail ? '<li><b>النتيجة.</b> تصلك على بريدك في تقرير من صفحة واحدة، ويطّلع عليها مسؤول التوظيف في ' . h($org['name']) . '.</li>' : '')
        . '</ul>';
};

/* ───────────── التسجيل ───────────── */
if (!$P) {
    $err = []; $d = ['name' => '', 'email' => '', 'kind' => ''];
    if (is_post() && post('act') === 'reg') {
        $d = ['name' => preg_replace('/\s+/u', ' ', post('name', 150)), 'email' => norm_email(post('email', 150)), 'kind' => post('kind', 20)];
        if (post('website') !== '') go(url('gt', ['k' => $key]));
        if (mb_strlen($d['name']) < 5 || count(explode(' ', $d['name'])) < 2) $err[] = 'اكتب اسمك الثنائي على الأقل.';
        if ($d['email'] === '') $err[] = 'اكتب بريدًا إلكترونيًّا صحيحًا، فعليه تصلك النتيجة.';
        if (!isset(GT_KINDS[$d['kind']])) $err[] = 'اختر صفتك.';
        if (post('ready') !== '1') $err[] = 'أكّد أنك قرأت التنبيهات.';
        if (post('consent') !== '1') $err[] = 'الموافقة على اطلاع مسؤول التوظيف على النتيجة شرط للمتابعة.';
        if (!$err && (int) val('SELECT COUNT(*) FROM attempts WHERE ident=? AND ip=? AND created_at>?', ['gt', client_ip(), date('Y-m-d H:i:s', time() - 3600)]) >= GT_PER_IP) $err[] = 'تسجيلات كثيرة من هذا الاتصال. حاول بعد ساعة.';
        if (!$err && (int) val('SELECT COUNT(*) FROM gt_people WHERE org_id=? AND created_at>?', [$org['id'], date('Y-m-d H:i:s', time() - 86400)]) >= GT_PER_ORG) $err[] = 'بلغ الرابط حدّه اليومي من التسجيلات. حاول غدًا.';
        if (!$err) {
            // تسجيل سابق بالبريد نفسه لم يُتمّ فيه أي مقياس يُستبدل به هذا التسجيل
            foreach (rows("SELECT p.id FROM gt_people p WHERE p.org_id=? AND p.email=? AND NOT EXISTS (SELECT 1 FROM gt_results r WHERE r.person_id=p.id)", [$org['id'], $d['email']]) as $old) gt_delete((int) $old['id']);
            $tok = bin2hex(random_bytes(16));
            $pid = ins('gt_people', ['org_id' => (int) $org['id'], 'name' => $d['name'], 'name_norm' => norm_name($d['name']), 'email' => $d['email'], 'kind' => $d['kind'], 'tok' => hash('sha256', $tok), 'consent_at' => now(), 'done_at' => '', 'mailed_at' => '', 'ip' => client_ip(), 'created_at' => now(), 'updated_at' => now()]);
            ins('attempts', ['ident' => 'gt', 'ip' => client_ip(), 'ok' => 1, 'created_at' => now()]);
            audit('gt_reg', 'gt_person', $pid, 'org ' . (int) $org['id']);
            session_regenerate_id(true);
            $_SESSION['gt_pid'] = $pid; $_SESSION['gt_tok'] = $tok;
            if (setting('mail_on') === '1') send_mail($d['email'], 'رابط متابعة مقاييسك المهنية', 'السلام عليكم ' . $d['name'] . "،\n\nسجّلت لأداء المقاييس المهنية الثلاثة بدعوة من " . $org['name'] . ". إن توقفت قبل إتمامها فارجع من هذا الرابط الخاص بك لتكمل من حيث انتهيت:\n\n" . base_url() . url('gt', ['g' => $tok]) . "\n\nلا تشارك الرابط مع غيرك.\n\n" . setting('site_name'));
            go(url('gt'));
        }
    }
    $tm = $times();
    page_head('المقاييس المهنية', $HEAD + ['notitle' => true]);
    echo '<div class="card gt-hero"><p class="gt-by">دعوة من ' . h($org['name']) . '</p><h1>المقاييس المهنية الثلاثة</h1><p>ثلاثة مقاييس قصيرة تكشف ميولك المهنية ونمط سلوكك في العمل وطريقة تفكيرك. تؤديها هنا، وتصلك نتيجتها على بريدك.</p><div class="tiles gt-tiles">';
    foreach (TOOLS as $k => $t) echo '<div class="tile"><b>' . $tm[$k] . '</b><span>' . ($tm[$k] <= 10 && $tm[$k] > 2 ? 'دقائق' : 'دقيقة') . ' تقريبًا</span><small>' . h(str_replace('مقياس ', '', $t['name'])) . ' · ' . count(TEST_ITEMS[$k]) . ' عبارة</small></div>';
    echo '</div></div>';
    echo '<div class="card gt-warn"><h2>اقرأ قبل أن تبدأ</h2>' . $notes() . '</div>';
    foreach ($err as $e) echo '<div class="flash err" role="alert">' . h($e) . '</div>';
    echo '<form method="post" class="card" action="' . url('gt', ['k' => $key]) . '">' . csrf_field() . '<input type="hidden" name="act" value="reg"><h2>بياناتك</h2>';
    echo f_input('name', 'الاسم', $d['name'], ['required' => true, 'maxlength' => 150, 'autocomplete' => 'name', 'hint' => 'كما تريد أن يظهر في تقريرك.']);
    echo f_input('email', 'البريد الإلكتروني', $d['email'], ['type' => 'email', 'required' => true, 'maxlength' => 150, 'autocomplete' => 'email', 'dir' => 'ltr', 'hint' => 'تأكد منه، فعليه يصلك التقرير.']);
    echo f_select('kind', 'صفتك', GT_KINDS, $d['kind'], ['required' => true]);
    echo '<input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;width:1px;height:1px;opacity:0;pointer-events:none" aria-hidden="true">';
    echo '<label class="chk"><input type="checkbox" name="ready" value="1" required><span>قرأت التنبيهات، وسأجيب بما يصفني فعلًا في وقت أكون فيه متفرغًا.</span></label>';
    echo '<label class="chk"><input type="checkbox" name="consent" value="1" required><span>أوافق على أن تُرسل نتيجتي إلى بريدي، وأن يطّلع عليها مسؤول التوظيف في ' . h($org['name']) . '.</span></label>';
    echo '<button class="btn gold block mt">سجّل وانتقل إلى المقاييس</button></form>';
    page_foot(); return;
}

/* ───────────── المشارك المسجَّل ───────────── */
$tool = get('t', 20); $view = get('view');
$hub = url('gt');
if (is_post() && post('act') === 'leave') { unset($_SESSION['gt_pid'], $_SESSION['gt_tok']); go(url('gt', ['k' => gt_key($org)])); }

/* التقرير PDF لصاحبه */
if ($view === 'report') {
    if (!gt_results($pid)) fail('يظهر التقرير بعد إتمام مقياس واحد على الأقل.', 404);
    $pdf = gt_report($P, $org);
    audit('gt_print', 'gt_person', $pid, 'R05 self');
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="athar-report.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

if ($tool !== '') {
    if (!isset(TOOLS[$tool])) fail('المقياس غير معروف.', 404);
    $T = TOOLS[$tool]; $META = TEST_META[$tool]; $ITEMS = TEST_ITEMS[$tool]; $N = count($ITEMS); $PP = $META['per_page']; $PAGES = (int) ceil($N / $PP);
    $yn = $tool === 'herrmann'; $max = $T['max'];
    $draft = gt_draft($pid, $tool);
    $res = gt_results($pid)[$tool] ?? null;
    $self = fn(array $x = []) => url('gt', ['t' => $tool] + $x);

    if (is_post()) {
        $act = post('act');
        if ($act === 'start' && !$res) {
            q('DELETE FROM gt_drafts WHERE person_id=? AND tool=?', [$pid, $tool]);
            ins('gt_drafts', ['person_id' => $pid, 'tool' => $tool, 'answers' => '{}', 'secs' => 0, 'started_at' => now(), 'updated_at' => now()]);
            upd('gt_people', ['updated_at' => now()], 'id=?', [$pid]);
            $_SESSION['tpage'] = time();
            go($self(['pg' => 1]));
        }
        if ($act === 'save' && $draft && !$res) {
            $pg = max(1, min($PAGES, (int) post('pg')));
            $ans = $draft['answers'];
            for ($i = ($pg - 1) * $PP; $i < min($N, $pg * $PP); $i++) {
                $v = $_POST['q'][$i] ?? null;
                if (is_string($v) && ctype_digit($v) && (int) $v <= $max) $ans[$i] = (int) $v;
            }
            $spent = min(600, max(0, time() - (int) ($_SESSION['tpage'] ?? time()))); $_SESSION['tpage'] = time();
            upd('gt_drafts', ['answers' => json_encode($ans), 'secs' => (int) $draft['secs'] + $spent, 'updated_at' => now()], 'id=?', [$draft['id']]);
            upd('gt_people', ['updated_at' => now()], 'id=?', [$pid]);
            if (post('go') === 'back') go($self(['pg' => max(1, $pg - 1)]));
            $missing = array_values(array_diff(range(($pg - 1) * $PP, min($N, $pg * $PP) - 1), array_keys($ans)));
            if ($missing) { flash('بقيت عبارات لم تجب عنها في هذه الصفحة.', 'err'); go($self(['pg' => $pg])); }
            if ($pg < $PAGES) go($self(['pg' => $pg + 1]));
            $first = null; for ($i = 0; $i < $N; $i++) if (!isset($ans[$i])) { $first = $i; break; }
            if ($first !== null) { flash('بقيت عبارات لم تجب عنها.', 'err'); go($self(['pg' => intdiv($first, $PP) + 1])); }
            ksort($ans);
            if (answers_flat($ans)) { flash('اخترت الإجابة نفسها في كل العبارات، فلا تظهر لك نتيجة معبّرة. راجع إجاباتك ثم أرسل.', 'err'); go($self(['pg' => 1])); }
            $st = gt_record($P, $org, $tool, array_values($ans), (int) $draft['secs'] + $spent);
            flash($st['done'] >= count(TOOLS) ? 'أحسنت! أتممت المقاييس الثلاثة.' : 'أحسنت! أتممت ' . $T['name'] . '.');
            go($self(['view' => 'result']));
        }
        go($self());
    }

    $state = gt_state($pid); $mins = test_minutes($tool);

    /* النتيجة */
    if ($view === 'result' && $res) {
        $an = analyze($tool, $res['scores']); $total = count(TOOLS);
        page_head('نتيجة ' . $T['name'], $HEAD);
        echo '<div class="card"><div class="rowflex"><h2 style="margin:0">' . h($T['name']) . '</h2><span class="right">' . badge('مكتمل', 'ok') . '</span></div><p class="m muted">' . h($T['what']) . ' · ' . fmt_date($res['taken_at']) . '</p><div class="scores">';
        foreach ($T['dims'] as $dk => $lab) echo '<div class="' . ($dk === $an['rank'][0] ? 'top' : '') . '"><span>' . h($lab) . ' (' . $dk . ')</span><span class="bar"><i style="width:' . $an['pct'][$dk] . '%"></i></span><span>' . $an['pct'][$dk] . '%</span></div>';
        echo '</div><p style="margin:12px 0 4px"><strong>الرمز: <span dir="ltr">' . h($an['code']) . '</span></strong></p><p style="margin:0 0 6px">' . h($an['text']) . '</p><p class="hint" style="margin:0">' . h($an['note']) . '</p></div>';
        echo '<div class="card"><h2>تقدّمك في المقاييس</h2><div class="prog" role="progressbar" aria-valuenow="' . $state['pct'] . '" aria-valuemin="0" aria-valuemax="100"><i style="width:' . $state['pct'] . '%"></i></div><p style="margin:0 0 10px">أنجزت <b>' . $state['done'] . ' من ' . $total . '</b>' . ($state['done'] < $total ? '، وبقي نحو ' . h(ar_minutes($state['left_min'])) . '.' : '. اكتملت مقاييسك.') . '</p>';
        $next = null; foreach ($state['tools'] as $k => $x) if (!$x['res']) { $next = $k; break; }
        if ($next) echo '<div class="acts"><a class="btn gold" style="flex:1" href="' . url('gt', ['t' => $next]) . '">' . ($state['tools'][$next]['st'] === 'draft' ? 'أكمل ' : 'التالي: ') . h(TOOLS[$next]['name']) . ' · نحو ' . h(ar_minutes($state['tools'][$next]['left'])) . '</a></div><p class="hint mt">إن شعرت بتعب فتوقف هنا وأكمل في وقت آخر؛ فالإجابة المتأنية أصدق.</p>';
        else echo '<div class="acts"><a class="btn gold" style="flex:1" href="' . url('gt', ['view' => 'report']) . '" target="_blank" rel="noopener">تقريري المهني PDF</a></div>';
        echo '<p class="mt"><a href="' . $hub . '">العودة إلى صفحتي</a></p></div>';
        page_foot(); return;
    }
    if ($res) go($self(['view' => 'result']));

    /* صفحة أسئلة */
    if ($draft && get('pg') !== '') {
        $pg = max(1, min($PAGES, (int) get('pg')));
        $ans = $draft['answers']; $done = count($ans); $from = ($pg - 1) * $PP; $to = min($N, $pg * $PP);
        $pct = (int) floor($done / $N * 100);
        $leftMin = max(1, (int) ceil($mins * ($N - $done) / $N));
        $_SESSION['tpage'] = time();
        $cheer = $pg === 1 ? 'بداية موفقة.' : ($pg === $PAGES ? 'الصفحة الأخيرة.' : ($pct >= 50 ? 'تجاوزت نصف الطريق.' : 'أنت تتقدم جيدًا.'));
        $order = array_search($tool, array_keys(TOOLS), true) + 1;
        page_head($T['name'], $HEAD);
        echo '<div class="tbar"><div class="rowflex"><b>المقياس ' . $order . ' من ' . count(TOOLS) . ' · الصفحة ' . $pg . ' من ' . $PAGES . '</b><span class="right muted sm">' . ($done < $N ? 'بقي نحو ' . h(ar_minutes($leftMin)) : 'اكتملت الإجابات') . '</span></div><div class="prog" role="progressbar" aria-valuenow="' . $pct . '" aria-valuemin="0" aria-valuemax="100"><i style="width:' . $pct . '%"></i></div><span class="muted sm">' . $done . ' من ' . $N . ' عبارة · ' . h($cheer) . '</span></div>';
        echo '<form method="post" class="card" action="' . $self() . '">' . csrf_field() . '<input type="hidden" name="act" value="save"><input type="hidden" name="pg" value="' . $pg . '">';
        echo '<p class="hint">' . ($pg === 1 ? h($META['lead']) : 'تذكّر: لا إجابة صحيحة ولا خاطئة. أجب بما يصفك فعلًا.') . '</p>';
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

    /* التعريف بالمقياس ومدته */
    page_head($T['name'], $HEAD);
    echo '<div class="card"><h2>' . h($T['name']) . '</h2><p class="m muted">' . h($T['what']) . '</p>';
    echo '<div class="tiles"><div class="tile"><b>' . $N . '</b><span>عبارة</span><small>' . ($yn ? 'إجابتها نعم أو لا' : 'تقدير من 0 إلى ' . $max) . '</small></div><div class="tile"><b>' . $mins . '</b><span>' . ($mins <= 10 && $mins > 2 ? 'دقائق تقريبًا' : 'دقيقة تقريبًا') . '</span><small>' . $PAGES . ' صفحات قصيرة</small></div></div>';
    echo '<p>' . h($META['lead']) . '</p><ul class="tips"><li>ابدأ حين تكون متفرغًا لنحو ' . h(ar_minutes($mins)) . ' في مكان هادئ؛ فالعبارات دقيقة.</li><li>لا إجابة صحيحة ولا خاطئة. صِف نفسك كما أنت، لا كما تتمنى.</li><li>يُحفظ تقدّمك بعد كل صفحة، وتظهر نتيجتك فور الانتهاء.</li></ul>';
    if ($draft) {
        $done = count($draft['answers']); $firstMissing = 0; for ($i = 0; $i < $N; $i++) if (!isset($draft['answers'][$i])) { $firstMissing = $i; break; }
        echo '<div class="prog"><i style="width:' . (int) floor($done / $N * 100) . '%"></i></div><p class="hint">أجبت عن ' . $done . ' من ' . $N . ' عبارة.</p>';
        echo '<div class="acts"><a class="btn gold" style="flex:1" href="' . $self(['pg' => intdiv($firstMissing, $PP) + 1]) . '">أكمل من حيث توقفت</a></div>';
    } else {
        echo '<form method="post" action="' . $self() . '">' . csrf_field() . '<button class="btn gold block" name="act" value="start">أنا متفرغ الآن، ابدأ المقياس</button></form>';
    }
    echo '<p class="mt"><a href="' . $hub . '">العودة إلى صفحتي</a></p></div>';
    page_foot(); return;
}

/* ───────────── صفحة المشارك: التقدّم والمقاييس ───────────── */
$ts = gt_state($pid); $total = count(TOOLS); $all = $ts['done'] >= $total;
$firstName = explode(' ', $P['name'])[0];
page_head('المقاييس المهنية', $HEAD + ['notitle' => true]);
echo '<div class="card gt-hero"><p class="gt-by">دعوة من ' . h($org['name']) . '</p><h1>مرحبًا ' . h($firstName) . '</h1>';
echo '<div class="rowflex"><b>تقدّمك</b><span class="right">' . badge($ts['done'] . ' من ' . $total, $all ? 'ok' : 'warn') . '</span></div>';
echo '<div class="prog" role="progressbar" aria-valuenow="' . $ts['pct'] . '" aria-valuemin="0" aria-valuemax="100"><i style="width:' . $ts['pct'] . '%"></i></div>';
echo '<p class="hint">' . ($all ? 'اكتملت مقاييسك الثلاثة.' : ($ts['pct'] === 0 ? 'لم تبدأ بعد. أمامك نحو ' . h(ar_minutes($ts['left_min'])) . ' إجمالًا، ولك أن تقسمها على أكثر من جلسة.' : 'أنجزت ' . $ts['pct'] . '%. بقي نحو ' . h(ar_minutes($ts['left_min'])) . '.')) . '</p></div>';
if ($all) {
    $P = row('SELECT * FROM gt_people WHERE id=?', [$pid]);
    echo '<div class="card okbox"><h2>تقريرك المهني جاهز</h2><p>' . ($P['mailed_at'] !== '' ? 'أرسلنا نسخة منه إلى بريدك <span dir="ltr">' . h($P['email']) . '</span>. إن لم تجدها فانظر في البريد غير المرغوب.' : 'نزّله من الزر أدناه واحتفظ به.') . ' ووصلت نتيجتك إلى مسؤول التوظيف في ' . h($org['name']) . '.</p><div class="acts"><a class="btn gold" style="flex:1" href="' . url('gt', ['view' => 'report']) . '" target="_blank" rel="noopener">تقريري المهني PDF</a></div></div>';
} else echo '<div class="card gt-warn"><h2>قبل كل مقياس</h2>' . $notes(false) . '</div>';
echo '<ul class="list">';
$nextShown = false;
foreach (TOOLS as $k => $t) {
    $x = $ts['tools'][$k]; $r = $x['res'];
    $bd = $x['st'] === 'draft' ? badge('جارٍ: ' . $x['pct'] . '%', 'warn') : ($r ? badge('مكتمل', 'ok') : badge('لم يبدأ'));
    echo '<li><div class="row"><span class="t">' . h($t['name']) . ' ' . $bd . '</span><span class="m">' . h($t['what']) . ' · ' . ($r ? 'النمط الأعلى: <b dir="ltr">' . h($r['top']) . '</b>' : $x['n'] . ' عبارة · نحو ' . h(ar_minutes($x['st'] === 'draft' ? $x['left'] : $x['min']))) . '</span>';
    if ($x['st'] === 'draft') echo '<div class="prog"><i style="width:' . $x['pct'] . '%"></i></div>';
    echo '<div class="acts" style="margin-top:8px">';
    if ($r) echo '<a class="btn sm ghost" href="' . url('gt', ['t' => $k, 'view' => 'result']) . '">عرض النتيجة</a>';
    else { echo '<a class="btn sm' . ($nextShown ? ' ghost' : '') . '" href="' . url('gt', ['t' => $k]) . '">' . ($x['st'] === 'draft' ? 'أكمل المقياس' : 'ابدأ المقياس') . '</a>'; $nextShown = true; }
    echo '</div></div></li>';
}
echo '</ul>';
if (!$all && !empty($_SESSION['gt_tok'])) {
    $mine = base_url() . url('gt', ['g' => $_SESSION['gt_tok']]);
    echo '<div class="card"><h2>رابط المتابعة الخاص بك</h2><p class="hint">احفظه لتعود من حيث توقفت إن أغلقت الصفحة' . (setting('mail_on') === '1' ? '، وقد أرسلناه إلى بريدك' : '') . '. لا تشاركه مع غيرك.</p><input readonly value="' . h($mine) . '" dir="ltr"><div class="acts"><button type="button" class="btn sm ghost" data-copy="' . h($mine) . '">نسخ الرابط</button></div></div>';
}
echo '<form method="post" action="' . $hub . '" class="gt-leave">' . csrf_field() . '<button class="lnk" name="act" value="leave" data-confirm="الخروج من صفحة ' . h($P['name']) . '؟ احفظ رابط المتابعة أولًا إن لم تكمل المقاييس.">لستُ ' . h($firstName) . '؟ سجّل باسم آخر</button></form>';
page_foot();
