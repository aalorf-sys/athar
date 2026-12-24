<?php
$u = need();
$list = rows('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 60', [$u['id']]);
upd('notifications', ['is_read' => 1], 'user_id=? AND is_read=0', [$u['id']]);
page_head('الإشعارات');
if (!$list) echo '<div class="empty"><h2>لا إشعارات بعد</h2><p>يصلك هنا كل جديد في طلبك.</p></div>';
echo '<ul class="list">';
foreach ($list as $n) {
    $in = '<span class="t">' . h($n['title']) . (!$n['is_read'] ? ' ' . badge('جديد', 'warn') : '') . '</span>' . ($n['body'] !== '' && $n['body'] !== null ? '<span class="m">' . h($n['body']) . '</span><br>' : '') . '<span class="m">' . fmt_date($n['created_at'], true) . '</span>';
    echo '<li>' . ($n['link'] !== '' ? '<a class="row" href="' . h($n['link']) . '">' . $in . '</a>' : '<div class="row">' . $in . '</div>') . '</li>';
}
echo '</ul>';
page_foot();
