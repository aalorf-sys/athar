<?php
need('admin');
$list = rows('SELECT a.*, u.name AS uname FROM audit a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 300');
page_head('سجل التدقيق');
echo '<div class="tw"><table class="tb"><tr><th>الوقت</th><th>المستخدم</th><th>الإجراء</th><th>الكيان</th><th>تفصيل</th></tr>';
foreach ($list as $r) echo '<tr><td>' . fmt_date($r['created_at'], true) . '</td><td>' . h($r['uname'] ?? 'النظام') . '</td><td dir="ltr">' . h($r['action']) . '</td><td dir="ltr">' . h($r['entity'] . ($r['entity_id'] ? ' #' . $r['entity_id'] : '')) . '</td><td>' . h($r['detail']) . '</td></tr>';
echo '</table></div>';
page_foot();
