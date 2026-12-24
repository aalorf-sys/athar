<?php
/* تحليل المواهب بشبكة المربعات التسعة، بخمس طرق. المطّلع يرى الأعداد دون الأسماء. */
$u = need('admin', 'staff', 'viewer');
$m = isset(NINE[get('m')]) ? get('m') : 'merit_fit';
[$grid, $missing, $all] = talent_dataset($m);
$staff = is_staff();
page_head('تحليل المواهب');
echo '<div class="filters">';
foreach (NINE as $k => $d) echo '<a class="btn sm ' . ($k === $m ? '' : 'ghost') . '" href="' . url('talent', ['m' => $k]) . '">' . h($d[0]) . '</a>';
echo '</div>';
$d = NINE[$m];
echo '<div class="card"><h2>' . h($d[0]) . '</h2><p>' . h($d[3]) . '</p>' . kv(['المحور الأفقي: ' . $d[1][0] => axis_desc($d[1][1]), 'المحور الرأسي: ' . $d[2][0] => axis_desc($d[2][1]), 'حدود المستويات' => 'منخفض دون ' . setting('box_lo') . '، مرتفع من ' . setting('box_hi') . ' فأعلى', 'العينة' => 'ن=' . (count($all) - count($missing)) . ' من ' . count($all) . ' مؤهَّلًا']);
echo nine_html($m, $grid, $staff);
echo '<p class="hint">المؤشرات مركّبة من بيانات الملف والمقابلة والمقاييس، وهي أداة ترتيب وتوجيه لا حكم نهائي. الأوزان والحدود تُعدَّل من الإعدادات.</p>';
if ($staff) echo '<div class="acts"><a class="btn sm ghost" target="_blank" rel="noopener" href="' . url('print', ['doc' => 'R02', 'm' => $m]) . '">تقرير A4 لهذه الطريقة</a><a class="btn sm ghost" target="_blank" rel="noopener" href="' . url('print', ['doc' => 'R02', 'm' => 'all']) . '">تقرير الطرق الخمس</a><a class="btn sm ghost" href="' . url('reports', ['x' => 'talent']) . '">تصدير المؤشرات</a></div>';
echo '</div>';
if ($staff) {
    echo '<div class="card"><h2>التوجيه المقترح لكل مربع</h2><div class="tw"><table class="tb"><tr><th>المربع</th><th>العدد</th><th>التوجيه</th></tr>';
    for ($y = 2; $y >= 0; $y--) for ($x = 2; $x >= 0; $x--) if ($grid[$y][$x]) echo '<tr><td><b>' . h(BOXES[$y][$x][0]) . '</b></td><td>' . count($grid[$y][$x]) . '</td><td class="sm">' . h(BOXES[$y][$x][1]) . '</td></tr>';
    echo '</table></div></div>';
    if ($missing) {
        echo '<div class="card"><h2>بيانات ناقصة لهذه الطريقة (' . count($missing) . ')</h2><p class="hint">ينقصهم مكوّن لازم لأحد المحورين، كدرجة المقابلة أو نتائج المقاييس.</p><ul class="list">';
        foreach (array_slice($missing, 0, 30) as $r) echo '<li><a class="row" href="' . url('applicant', ['id' => $r['a']['id']]) . '"><span class="t">' . h($r['a']['name']) . ' ' . app_badge($r['a']['status']) . '</span></a></li>';
        echo '</ul></div>';
    }
}
page_foot();
