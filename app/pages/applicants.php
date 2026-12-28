<?php
$u = need('admin', 'staff');
$w = ['1=1']; $p = [];
$q = get('q', 80); $st = get('st'); $pl = get('pl', 80); $tr = get('tr');
if ($q !== '') { $w[] = '(name_norm LIKE ? OR name LIKE ? OR mobile LIKE ? OR email LIKE ?)'; array_push($p, '%' . norm_name($q) . '%', '%' . $q . '%', '%' . ar_digits($q) . '%', '%' . mb_strtolower($q) . '%'); }
if (isset(APP_STATUS[$st])) { $w[] = 'status=?'; $p[] = $st; }
if ($pl !== '') { $w[] = 'place=?'; $p[] = $pl; }
if (in_array($tr, ['direct', 'open'], true)) { $w[] = 'track=?'; $p[] = $tr; }
$where = implode(' AND ', $w);
$total = (int) val("SELECT COUNT(*) FROM applicants WHERE $where", $p);
$per = 30; $pg = max(1, (int) get('pg')); $off = ($pg - 1) * $per;
$list = rows("SELECT * FROM applicants WHERE $where ORDER BY CASE status WHEN 'pending' THEN 0 ELSE 1 END, id DESC LIMIT $per OFFSET $off", $p);
$keep = array_filter(['q' => $q, 'st' => $st, 'pl' => $pl, 'tr' => $tr], 'strlen');
page_head('المتقدمون');
echo '<form class="filters" method="get"><input type="hidden" name="p" value="applicants"><input type="search" name="q" value="' . h($q) . '" placeholder="بحث بالاسم أو الجوال أو البريد" aria-label="بحث">';
echo '<select name="st" aria-label="الحالة"><option value="">كل الحالات</option>'; foreach (APP_STATUS as $k => $s) echo '<option value="' . $k . '"' . ($st === $k ? ' selected' : '') . '>' . h($s[0]) . '</option>'; echo '</select>';
echo '<select name="pl" aria-label="المحافظة"><option value="">كل المحافظات</option>'; foreach (setting_list('places') as $x) echo '<option' . ($pl === $x ? ' selected' : '') . '>' . h($x) . '</option>'; echo '</select>';
echo '<select name="tr" aria-label="المسار"><option value="">كل المسارات</option><option value="open"' . ($tr === 'open' ? ' selected' : '') . '>ترشح فردي</option><option value="direct"' . ($tr === 'direct' ? ' selected' : '') . '>ترشيح الجمعية مباشرة</option></select>';
echo '<button class="btn sm">تصفية</button><a class="btn sm ghost" href="' . url('reports', ['x' => 'applicants'] + $keep) . '">تصدير</a></form>';
echo '<p><a class="btn sm ghost" href="' . url('xport') . '">الفرز المتقدم والتصدير إلى Excel</a></p>';
echo '<p class="hint">العدد: ' . $total . '</p>';
if (!$list) echo '<div class="empty"><h2>لا نتائج</h2><p>غيّر التصفية أو البحث.</p></div>';
echo '<ul class="list">';
foreach ($list as $a) {
    $wait = $a['status'] === 'pending' ? ' · ينتظر منذ ' . days_since($a['submitted_at']) . ' يوم' : '';
    echo '<li><a class="row" href="' . url('applicant', ['id' => $a['id']]) . '"><span class="t">' . h($a['name']) . ' ' . app_badge($a['status']) . ($a['track'] === 'direct' ? ' ' . badge('مباشر') : '') . '</span><span class="m">' . h($a['qual']) . ' · ' . h($a['major'] ?: 'بلا تخصص') . ' · ' . h($a['place'] ?: 'بلا سكن') . $wait . '</span></a></li>';
}
echo '</ul>' . pager($total, $per, $pg, $keep);
page_foot();
