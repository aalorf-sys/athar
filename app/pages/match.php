<?php
/* المواءمة: لكل فرصة منشورة قائمة المؤهَّلين مرتبين بالنقاط، مع تفصيل كل معيار. */
$u = need('admin', 'staff');
$opps = rows("SELECT o.*, g.name AS org_name FROM opportunities o JOIN orgs g ON g.id=o.org_id WHERE o.status='open' ORDER BY o.id DESC");
$oid = (int) get('opp');
$o = null; foreach ($opps as $x) if ((int) $x['id'] === $oid) $o = $x;
if (is_post() && $o) {
    $a = row('SELECT * FROM applicants WHERE id=?', [(int) post('aid')]);
    if ($a && in_array($a['status'], ['eligible', 'assessed', 'nominated'], true) && active_noms((int) $a['id']) < (int) setting('max_noms') && !val("SELECT COUNT(*) FROM nominations WHERE applicant_id=? AND opp_id=? AND status IN ('" . implode("','", NOM_ACTIVE) . "','accepted')", [$a['id'], $o['id']])) {
        $ms = match_score($a, $o, adopted_results((int) $a['id']));
        if ($ms) { $nid = nominate($a, $o, $ms); audit('nominate', 'nomination', $nid); flash('رُشِّح ' . $a['name'] . '.'); }
    } else flash('تعذّر الترشيح: راجع حالة المتقدم وعدد ترشيحاته.', 'err');
    go(url('match', ['opp' => $o['id']]));
}
page_head('المواءمة');
if (!$opps) { echo '<div class="empty"><h2>لا فرص منشورة</h2><p>اعتمد فرص الجمعيات أولًا من صفحة الفرص.</p><p><a class="btn" href="' . url('opps', ['st' => 'pending']) . '">الفرص بانتظار الاعتماد</a></p></div>'; page_foot(); return; }
echo '<form class="filters" method="get"><input type="hidden" name="p" value="match"><select name="opp" aria-label="الفرصة"><option value="">اختر فرصة منشورة</option>';
foreach ($opps as $x) echo '<option value="' . $x['id'] . '"' . ($oid === (int) $x['id'] ? ' selected' : '') . '>' . h($x['title'] . ' · ' . $x['org_name']) . '</option>';
echo '</select><button class="btn sm">عرض</button></form>';
if (!$o) { echo '<p class="hint">اختر فرصة لتظهر قائمة المؤهَّلين مرتبين بنقاط المواءمة. الأوزان تُعدَّل من الإعدادات.</p>'; page_foot(); return; }
$taken = (int) val("SELECT COUNT(*) FROM nominations WHERE opp_id=? AND status='accepted'", [$o['id']]);
echo '<div class="card"><h2>' . h($o['title']) . '</h2>' . kv(['الجمعية' => $o['org_name'], 'المجال' => $o['field'], 'المقر' => $o['place'], 'المؤهل الأدنى' => $o['min_qual'], 'قسم العمل' => SECTIONS[$o['section']] ?? '', 'المقاعد' => $taken . ' من ' . (int) $o['seats']]) . '</div>';
$cands = [];
foreach (rows("SELECT * FROM applicants WHERE status IN ('eligible','assessed','nominated')") as $a) {
    $ms = match_score($a, $o, adopted_results((int) $a['id']));
    if ($ms) $cands[] = [$a, $ms];
}
usort($cands, fn($x, $y) => $y[1]['total'] <=> $x[1]['total']);
echo '<p class="hint">المستوفون للشروط الحاجبة: ' . count($cands) . '</p>';
if (!$cands) echo '<div class="empty"><h2>لا مرشحين مناسبين الآن</h2><p>لا مؤهَّل يستوفي المؤهل الأدنى وقسم العمل لهذه الفرصة.</p></div>';
echo '<ul class="list">';
foreach (array_slice($cands, 0, 40) as [$a, $ms]) {
    $has = (int) val("SELECT COUNT(*) FROM nominations WHERE applicant_id=? AND opp_id=? AND status IN ('" . implode("','", NOM_ACTIVE) . "','accepted')", [$a['id'], $o['id']]);
    $act = active_noms((int) $a['id']);
    $parts = []; foreach (MATCH_LABELS as $k => $lab) $parts[] = $lab . ' ' . $ms['detail'][$k];
    echo '<li><div class="row"><span class="t"><a href="' . url('applicant', ['id' => $a['id']]) . '">' . h($a['name']) . '</a> ' . badge($ms['total'] . ' نقطة', $ms['total'] >= 60 ? 'ok' : '') . ' ' . app_badge($a['status']) . ((int) $a['source_org_id'] === (int) $o['org_id'] ? ' ' . badge('مرشح الجمعية', 'warn') : '') . '</span><span class="m">' . h($a['qual']) . ' · ' . h($a['major']) . ' · ' . h($a['place']) . '</span><br><span class="m">' . h(implode(' · ', $parts)) . '</span>';
    if ($has) echo '<p class="hint">له ترشيح قائم على هذه الفرصة.</p>';
    elseif ($act >= (int) setting('max_noms')) echo '<p class="hint">بلغ الحد الأعلى من الترشيحات النشطة.</p>';
    else echo '<form method="post" class="acts" style="margin-top:8px">' . csrf_field() . '<input type="hidden" name="aid" value="' . $a['id'] . '"><button class="btn sm">ترشيح</button></form>';
    echo '</div></li>';
}
echo '</ul>';
page_foot();
