<?php
/* لوحة المؤشرات ومهام اليوم. كل نسبة تُعرض مع عددها. */
$u = need('admin', 'staff', 'viewer');
$cnt = []; foreach (rows('SELECT status, COUNT(*) c FROM applicants GROUP BY status') as $r) $cnt[$r['status']] = (int) $r['c'];
$all = array_sum($cnt); $completed = $all - ($cnt['draft'] ?? 0);
$elig = $completed - ($cnt['pending'] ?? 0) - ($cnt['incomplete'] ?? 0) - ($cnt['ineligible'] ?? 0) - ($cnt['withdrawn'] ?? 0);
$acc = $cnt['accepted'] ?? 0;
$sent = (int) val("SELECT COUNT(*) FROM nominations WHERE sent_at<>''");
$nacc = (int) val("SELECT COUNT(*) FROM nominations WHERE status='accepted'");
$sla = (int) setting('sla_org'); $answered = 0; $due = 0;
foreach (rows("SELECT sent_at, org_at, status FROM nominations WHERE sent_at<>''") as $n) {
    if ($n['org_at'] !== '') { $due++; if (strtotime($n['org_at']) - strtotime($n['sent_at']) <= $sla * 86400) $answered++; }
    elseif ($n['status'] === 'expired' || days_since($n['sent_at']) > $sla) $due++;
}
$seats = (int) val("SELECT COALESCE(SUM(seats),0) FROM opportunities WHERE status IN ('open','filled')");
$days = array_map(fn($r) => max(0, (strtotime($r['decided_at']) - strtotime($r['submitted_at'])) / 86400), rows("SELECT a.submitted_at, n.decided_at FROM nominations n JOIN applicants a ON a.id=n.applicant_id WHERE n.status='accepted' AND a.submitted_at<>'' AND n.decided_at<>''"));
sort($days); $median = $days ? round($days[intdiv(count($days), 2)], 1) : null;
$pct = fn($a, $b) => $b ? round($a / $b * 100) . '%' : 'لا بيانات';

page_head($u['urole'] === 'staff' ? 'مهام اليوم والمؤشرات' : 'المؤشرات');
if (is_staff()) {
    $tasks = [
        ['طلبات بانتظار الفرز', (int) ($cnt['pending'] ?? 0), url('applicants', ['st' => 'pending'])],
        ['نتائج مقاييس تحتاج إلى ربط أو مراجعة', (int) val('SELECT COUNT(*) FROM assess_results WHERE applicant_id=0 OR review=1'), url('assess')],
        ['مؤهَّلون بنتائج معتمدة بلا ترشيح', (int) ($cnt['assessed'] ?? 0), url('match')],
        ['بطاقات تنتظر رد الجمعيات', (int) val("SELECT COUNT(*) FROM nominations WHERE status='sent'"), url('applicants', ['st' => 'nominated'])],
        ['فرص بانتظار الاعتماد', (int) val("SELECT COUNT(*) FROM opportunities WHERE status='pending'"), url('opps', ['st' => 'pending'])],
        ['جمعيات بانتظار الاعتماد', (int) val("SELECT COUNT(*) FROM orgs WHERE status='pending'"), url('orgs', ['st' => 'pending'])],
    ];
    echo '<h2 class="sec">ما ينتظر إجراءك</h2><ul class="list">';
    $any = false;
    foreach ($tasks as [$t, $n, $link]) if ($n) { $any = true; echo '<li><a class="row" href="' . $link . '"><span class="t">' . h($t) . ' ' . badge((string) $n, 'warn') . '</span></a></li>'; }
    if (!$any) echo '<li><div class="row"><span class="m">لا مهام معلّقة الآن.</span></div></li>';
    echo '</ul>';
}
echo '<h2 class="sec">المؤشرات</h2><div class="tiles">';
$tiles = [
    [$completed, 'طلبات مكتملة', 'من ' . $all . ' حسابًا'],
    [$pct($elig, $completed), 'نسبة الأهلية', 'ن=' . $completed],
    [$pct($acc, $elig), 'نسبة القبول', 'ن=' . $elig . ' مؤهَّلًا'],
    [$pct($nacc, $sent), 'نجاح الترشيح', 'ن=' . $sent . ' بطاقة'],
    [$pct($answered, $due), 'استجابة الجمعيات في المهلة', 'ن=' . $due],
    [$pct($nacc, $seats), 'إشغال الفرص', $nacc . ' من ' . $seats . ' مقعدًا'],
    [$median === null ? 'لا بيانات' : $median . ' يوم', 'وسيط زمن الرحلة إلى القبول', 'ن=' . count($days)],
    [(int) val("SELECT COUNT(*) FROM orgs WHERE status='approved'"), 'جمعيات معتمدة', (int) val("SELECT COUNT(*) FROM opportunities WHERE status='open'") . ' فرصة منشورة'],
];
foreach ($tiles as [$v, $l, $s]) echo '<div class="tile"><b>' . h((string) $v) . '</b><span>' . h($l) . '</span><small>' . h($s) . '</small></div>';
echo '</div><div class="card"><h2>المتقدمون بحسب الحالة</h2>';
$max = max(1, max($cnt ?: [1]));
foreach (APP_STATUS as $k => $s) { $c = $cnt[$k] ?? 0; if (!$c && $k === 'withdrawn') continue;
    $label = is_staff() ? '<a href="' . url('applicants', ['st' => $k]) . '">' . h($s[0]) . '</a>' : h($s[0]);
    echo '<div class="scores"><div><span>' . $label . '</span><span class="bar"><i style="width:' . round($c / $max * 100) . '%"></i></span><span>' . $c . '</span></div></div>'; }
echo '</div>';
if ($u['urole'] !== 'staff') echo '<div class="acts"><a class="btn ghost" href="' . url('talent') . '">تحليل المواهب</a>' . (is_staff() ? '<a class="btn ghost" href="' . url('reports') . '">التقارير والتصدير</a>' : '') . '</div>';
page_foot();
