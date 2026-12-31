<?php
/* رابط المقاييس الخاص بالجمعية: الرابط ومشاركته، ومن أدّى المقاييس عبره ونتائجهم وتقاريرهم. */
$u = need('org');
$g = row('SELECT * FROM orgs WHERE id=?', [$u['org_id']]);
if (!$g) fail('لا توجد جمعية مرتبطة بحسابك.');
if (setting('gt_on') !== '1') fail('خدمة رابط المقاييس الخاص موقوفة من إدارة المنصة.', 404);
if ($g['status'] !== 'approved') fail('تُتاح الخدمة بعد اعتماد جمعيتكم.', 403);
$oid = (int) $g['id'];
$mine = fn(int $id): ?array => row('SELECT * FROM gt_people WHERE id=? AND org_id=?', [$id, $oid]);
$keep = array_filter(['q' => get('q', 80), 'only' => get('only', 10)], 'strlen');

if (is_post()) {
    $act = post('act');
    if ($act === 'rekey') { upd('orgs', ['gt_key' => bin2hex(random_bytes(10))], 'id=?', [$oid]); audit('gt_rekey', 'org', $oid); flash('صدر رابط جديد، وتوقف الرابط السابق. من سجّل قبل ذلك يكمل من رابط متابعته.'); }
    elseif ($act === 'off' || $act === 'on') { upd('orgs', ['gt_off' => $act === 'off' ? 1 : 0], 'id=?', [$oid]); audit('gt_' . $act, 'org', $oid); flash($act === 'off' ? 'أُوقف الرابط. لا يستطيع أحد التسجيل أو الإكمال حتى تعيد تشغيله.' : 'عاد الرابط إلى العمل.'); }
    elseif ($act === 'del' && ($p = $mine((int) post('id')))) { gt_delete((int) $p['id']); audit('gt_delete', 'gt_person', (int) $p['id'], $p['name']); flash('حُذف ' . $p['name'] . ' ونتائجه.'); }
    elseif ($act === 'mail' && ($p = $mine((int) post('id')))) { $ok = gt_send_report($p, $g); flash($ok ? 'أُرسل التقرير إلى بريد ' . $p['name'] . '.' : 'تعذّر الإرسال: بريد المنصة غير مفعّل. نزّل التقرير وأرسله إليه.', $ok ? 'ok' : 'err'); }
    go(url('gtests', $keep));
}

/* تقرير مشارك PDF: نسخة مرقّمة مختومة باسم مستخدم الجمعية */
if (($rid = (int) get('rep')) > 0) {
    $p = $mine($rid);
    if (!$p || !gt_results($rid)) fail('لا توجد نتائج لهذا المشارك بعد.', 404);
    $code = issue_code();
    $pdf = gt_report($p, $g, $code);
    issue_record($code, 'pdf', 'gt_person', $rid, 'athar-report-g' . $rid . '.pdf', $pdf, 'R05');
    audit('print', 'gt_person', $rid, 'R05 ' . $code);
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="athar-report-g' . $rid . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

$link = gt_link($g); $g = row('SELECT * FROM orgs WHERE id=?', [$oid]);
$mins = 0; foreach (TOOLS as $k => $t) $mins += test_minutes($k);
$msg = "السلام عليكم ورحمة الله،\nندعوك إلى أداء المقاييس المهنية الثلاثة (هولاند، دسك، هيرمان) عبر " . setting('site_name') . ".\nاختر وقتًا تكون فيه متفرغًا وفي مكان هادئ، فهي تحتاج إلى نحو " . ar_minutes($mins) . ". ولا توجد فيها إجابة صحيحة وأخرى خاطئة، فأجب بما يصفك فعلًا.\nتصلك النتيجة على بريدك فور الانتهاء.\n\n" . $link . "\n\n" . $g['name'];

$people = rows('SELECT * FROM gt_people WHERE org_id=? ORDER BY id DESC', [$oid]);
$resBy = []; foreach (rows('SELECT r.* FROM gt_results r JOIN gt_people p ON p.id=r.person_id WHERE p.org_id=? ORDER BY r.id', [$oid]) as $r) { $r['scores'] = json_decode((string) $r['scores'], true) ?: []; $resBy[(int) $r['person_id']][$r['tool']] = $r; }
$drBy = []; foreach (rows('SELECT d.person_id, d.tool, d.answers FROM gt_drafts d JOIN gt_people p ON p.id=d.person_id WHERE p.org_id=?', [$oid]) as $d) $drBy[(int) $d['person_id']][$d['tool']] = count(json_decode((string) $d['answers'], true) ?: []);
$total = count(TOOLS); $nAll = count($people); $nDone = 0; $nRun = 0;
foreach ($people as $p) { $c = count($resBy[(int) $p['id']] ?? []); if ($c >= $total) $nDone++; elseif ($c > 0 || !empty($drBy[(int) $p['id']])) $nRun++; }

$q = get('q', 80); $only = get('only', 10);
$list = array_values(array_filter($people, function ($p) use ($q, $only, $resBy, $total) {
    $c = count($resBy[(int) $p['id']] ?? []);
    if ($only === 'done' && $c < $total) return false;
    if ($only === 'open' && $c >= $total) return false;
    if ($q !== '') {
        if (str_contains(mb_strtolower($p['email']), mb_strtolower($q))) return true;
        foreach (array_filter(explode(' ', norm_name($q)), 'strlen') as $w) if (!str_contains($p['name_norm'], $w)) return false;
    }
    return true;
}));
$per = 30; $pg = max(1, (int) get('pg')); $shown = array_slice($list, ($pg - 1) * $per, $per);

page_head('رابط المقاييس الخاص');
echo '<div class="card"><div class="rowflex"><h2 style="margin:0">رابط جمعيتكم</h2><span class="right">' . ($g['gt_off'] ? badge('موقوف', 'bad') : badge('يعمل', 'ok')) . '</span></div>';
echo '<p class="hint">أرسلوه إلى من تريدون قياسه: موظف حالي، متطوع، أو متقدم لوظيفة. يكتب اسمه وبريده ويؤدي المقاييس الثلاثة دون حساب، فيصله تقريره على بريده وتظهر نتيجته هنا. الرابط غير منشور في المنصة، ولا يفتحه إلا من وصله.</p>';
echo '<input readonly value="' . h($link) . '" dir="ltr" aria-label="رابط المقاييس الخاص">';
echo '<div class="acts"><button type="button" class="btn sm" data-copy="' . h($link) . '">نسخ الرابط</button><a class="btn sm ghost" href="https://wa.me/?text=' . rawurlencode($msg) . '" target="_blank" rel="noopener">إرسال بواتساب</a><button type="button" class="btn sm ghost" data-copy="' . h($msg) . '">نسخ رسالة الدعوة</button></div>';
echo '<details class="gt-msg"><summary>نص رسالة الدعوة</summary><pre>' . h($msg) . '</pre></details>';
if (setting('mail_on') !== '1') echo '<p class="hint">بريد المنصة غير مفعّل الآن، فالمشارك ينزّل تقريره من صفحته بعد الانتهاء ولا يصله بالبريد.</p>';
echo '<form method="post" class="acts">' . csrf_field() . ($g['gt_off'] ? '<button class="btn sm" name="act" value="on">تشغيل الرابط</button>' : '<button class="btn sm ghost" name="act" value="off" data-confirm="إيقاف الرابط يمنع التسجيل والإكمال حتى تعيد تشغيله. أتريد المتابعة؟">إيقاف الرابط مؤقتًا</button>') . '<button class="btn sm ghost" name="act" value="rekey" data-confirm="يصدر رابط جديد ويتوقف الرابط الحالي عند كل من وصله. أتريد المتابعة؟">إصدار رابط جديد</button></form></div>';

echo '<div class="tiles"><div class="tile"><b>' . $nAll . '</b><span>سجّلوا</span></div><div class="tile"><b>' . $nDone . '</b><span>أتمّوا الثلاثة</span></div><div class="tile"><b>' . $nRun . '</b><span>في أثناء الأداء</span></div><div class="tile"><b>' . ($nAll - $nDone - $nRun) . '</b><span>لم يبدؤوا</span></div></div>';

if ($nAll) {
    echo '<form method="get" action="index.php" class="pool-find"><input type="hidden" name="p" value="gtests"><label for="gq">ابحث بالاسم أو البريد</label><div><input id="gq" name="q" value="' . h($q) . '" placeholder="اسم أو جزء منه"><select name="only" aria-label="الحالة"><option value="">الكل</option><option value="done"' . ($only === 'done' ? ' selected' : '') . '>أتمّوا</option><option value="open"' . ($only === 'open' ? ' selected' : '') . '>لم يتمّوا</option></select><button class="btn">بحث</button></div></form>';
    if ($q !== '' || $only !== '') echo '<p class="hint">النتائج: ' . count($list) . ' · <a href="' . url('gtests') . '">إلغاء التصفية</a></p>';
}
if (!$nAll) echo '<div class="empty"><h2>لم يسجّل أحد بعد</h2><p>انسخوا الرابط أعلاه وأرسلوه إلى من تريدون قياسه.</p></div>';
elseif (!$list) echo '<div class="empty"><h2>لا نتائج مطابقة</h2></div>';
echo '<ul class="list">';
foreach ($shown as $p) {
    $id = (int) $p['id']; $res = $resBy[$id] ?? []; $st = gt_state($id, $res, $drBy[$id] ?? []); $all = $st['done'] >= $total;
    $bd = $all ? badge('أتمّ الثلاثة', 'ok') : ($st['pct'] > 0 || !empty($drBy[$id]) ? badge('أنجز ' . $st['pct'] . '%', 'warn') : badge('لم يبدأ'));
    echo '<li id="g' . $id . '"><div class="row"><span class="t">' . h($p['name']) . ' ' . $bd . ' ' . badge(GT_KINDS[$p['kind']] ?? '') . '</span>';
    echo '<span class="m"><span dir="ltr">' . h($p['email']) . '</span> · سجّل ' . fmt_date($p['created_at']) . ($p['done_at'] !== '' ? ' · أتمّ ' . fmt_date($p['done_at']) : '') . ($p['mailed_at'] !== '' ? ' · أُرسل تقريره إلى بريده' : '') . '</span>';
    if ($res) {
        echo '<div class="chips gt-codes">';
        foreach (TOOLS as $k => $t) echo '<span class="bdg' . (isset($res[$k]) ? ' ok' : '') . '">' . h(str_replace('مقياس ', '', $t['name'])) . ': ' . (isset($res[$k]) ? '<b dir="ltr">' . h($res[$k]['top']) . '</b>' : 'لم يكتمل') . '</span>';
        echo '</div>';
        if ($all) { $gd = guidance($res); if ($gd['fields']) echo '<p class="hint" style="margin:6px 0 0">أقرب المجالات إلى تفضيلاته: ' . h(implode('، ثم ', array_keys($gd['fields']))) . '.</p>'; }
    }
    echo '<form method="post" class="acts" style="margin-top:8px" action="' . url('gtests', $keep) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '">';
    if ($res) echo '<a class="btn sm" href="' . url('gtests', ['rep' => $id]) . '" target="_blank" rel="noopener">' . ($all ? 'التقرير PDF' : 'تقرير جزئي PDF') . '</a>';
    if ($all && setting('mail_on') === '1') echo '<button class="btn sm ghost" name="act" value="mail">إعادة إرسال التقرير إلى بريده</button>';
    echo '<button class="btn sm ghost" name="act" value="del" data-confirm="حذف ' . h($p['name']) . ' ونتائجه نهائيًّا؟">حذف</button></form></div></li>';
}
echo '</ul>' . pager(count($list), $per, $pg, $keep);
if ($nAll) echo '<p class="hint">النتائج تعكس تفضيلات صاحبها كما أجاب، وهي استرشادية: تعين على التوجيه وتوزيع المهام، ولا تُستخدم وحدها في قبول أحد أو استبعاده. من سجّل ولم يُتمّ أي مقياس يُحذف تلقائيًّا بعد ' . GT_STALE_DAYS . ' يومًا.</p>';
page_foot();
