<?php
/* سجل التدقيق: قيود متسلسلة، كل قيد يحمل بصمة ما قبله، فيُكشف أي تعديل أو حذف. */
need('admin');
if (is_post() && post('act') === 'anchor') { $ok = audit_anchor(true); flash($ok ? 'أُرسلت بصمة آخر قيد إلى البريد الخارجي.' : 'لم تُرسل. حدد البريد الخارجي في الإعدادات وفعّل البريد.', $ok ? 'ok' : 'err'); go(url('audit')); }
$v = audit_verify();
$act = get('a', 60); $w = $act !== '' ? ' WHERE a.action=?' : '';
$list = rows('SELECT a.*, u.name AS uname FROM audit a LEFT JOIN users u ON u.id=a.user_id' . $w . ' ORDER BY a.id DESC LIMIT 300', $w ? [$act] : []);
page_head('سجل التدقيق');
echo '<div class="card"><h2>سلامة السجل: ' . ($v['ok'] ? badge('سليم', 'ok') : badge('فيه خلل', 'bad')) . '</h2>' . kv(['قيود متسلسلة' => (string) $v['count'], 'قيود قبل تفعيل التسلسل' => (string) $v['legacy'], 'قيود لا تطابق بصمتها' => $v['bad'] ? implode('، ', array_slice($v['bad'], 0, 20)) : 'لا شيء', 'فجوات في الترقيم (حذف محتمل)' => (string) $v['gaps'], 'بصمة آخر قيد' => $v['head'] !== '' ? substr($v['head'], 0, 32) . '…' : 'لا شيء']);
echo '<p class="hint">لا تتيح المنصة تعديل القيود ولا حذفها لأي مستخدم. من يملك الخادم يستطيع العبث بالقاعدة، لكن أي تعديل أو حذف يظهر هنا، وبصمة آخر قيد تُرسل يوميًّا إلى البريد الخارجي المحدد في الإعدادات شاهدًا خارج الخادم.</p><form method="post">' . csrf_field() . '<input type="hidden" name="act" value="anchor"><button class="btn sm ghost">أرسل بصمة السجل الآن</button></form></div>';
echo '<form class="filters" method="get"><input type="hidden" name="p" value="audit"><select name="a" aria-label="الإجراء"><option value="">كل الإجراءات</option>'; foreach (array_column(rows('SELECT DISTINCT action FROM audit ORDER BY action'), 'action') as $x) echo '<option' . ($act === $x ? ' selected' : '') . '>' . h($x) . '</option>'; echo '</select><button class="btn sm">تصفية</button></form>';
echo '<div class="tw"><table class="tb"><tr><th>الوقت</th><th>المستخدم</th><th>الإجراء</th><th>الكيان</th><th>تفصيل</th><th>العنوان الشبكي</th></tr>';
foreach ($list as $r) echo '<tr><td>' . fmt_date($r['created_at'], true) . '</td><td>' . h($r['uname'] ?? 'النظام') . '</td><td dir="ltr">' . h($r['action']) . '</td><td dir="ltr">' . h($r['entity'] . ($r['entity_id'] ? ' #' . $r['entity_id'] : '')) . '</td><td>' . h($r['detail']) . '</td><td dir="ltr">' . h($r['ip']) . '</td></tr>';
echo '</table></div>';
page_foot();
