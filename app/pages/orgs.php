<?php
$u = need('admin', 'staff');
$st = get('st'); $q = get('q', 80); $w = ['1=1']; $p = [];
if (isset(ORG_STATUS[$st])) { $w[] = 'g.status=?'; $p[] = $st; }
if ($q !== '') { $w[] = '(g.name LIKE ? OR g.license_no LIKE ?)'; array_push($p, "%$q%", "%$q%"); }
$list = rows("SELECT g.*, (SELECT COUNT(*) FROM opportunities o WHERE o.org_id=g.id AND o.status='open') AS open_opps, (SELECT COUNT(*) FROM nominations n WHERE n.org_id=g.id AND n.status='accepted') AS accepted FROM orgs g WHERE " . implode(' AND ', $w) . " ORDER BY CASE g.status WHEN 'pending' THEN 0 ELSE 1 END, g.id DESC", $p);
page_head('الجمعيات');
echo '<form class="filters" method="get"><input type="hidden" name="p" value="orgs"><input type="search" name="q" value="' . h($q) . '" placeholder="بحث بالاسم أو رقم الترخيص" aria-label="بحث"><select name="st" aria-label="الحالة"><option value="">كل الحالات</option>';
foreach (ORG_STATUS as $k => $s) echo '<option value="' . $k . '"' . ($st === $k ? ' selected' : '') . '>' . h($s[0]) . '</option>';
echo '</select><button class="btn sm">تصفية</button><a class="btn sm ghost" href="' . url('reports', ['x' => 'orgs']) . '">تصدير</a></form>';
if (!$list) echo '<div class="empty"><h2>لا جمعيات</h2><p>تسجّل الجمعيات نفسها من رابط التسجيل في الصفحة الرئيسة.</p></div>';
echo '<ul class="list">';
foreach ($list as $g) echo '<li><a class="row" href="' . url('orgview', ['id' => $g['id']]) . '"><span class="t">' . h($g['name']) . ' ' . badge(ORG_STATUS[$g['status']][0], ORG_STATUS[$g['status']][1]) . '</span><span class="m">' . h($g['place']) . ' · ترخيص ' . h($g['license_no']) . ' · فرص منشورة ' . (int) $g['open_opps'] . ' · مقبولون ' . (int) $g['accepted'] . '</span></a></li>';
echo '</ul>';
page_foot();
