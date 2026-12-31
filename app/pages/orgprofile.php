<?php
$u = need('org');
$g = row('SELECT * FROM orgs WHERE id=?', [$u['org_id']]);
if (!$g) fail('لا توجد جمعية مرتبطة بحسابك.');
if (is_post()) {
    $d = [];
    foreach (['specialty', 'scope', 'chair_name', 'ceo_name', 'rec_name'] as $k) $d[$k] = post($k, 200);
    foreach (['chair_mobile', 'ceo_mobile'] as $k) $d[$k] = norm_mobile(post($k, 20));
    $d['rec_email'] = norm_email(post('rec_email', 150)) ?: $g['rec_email'];
    $d['seats'] = max(0, (int) ar_digits(post('seats', 4)));
    upd('orgs', $d, 'id=?', [$g['id']]);
    $r = save_upload('license', 'license', 'org', (int) $g['id']);
    flash(is_string($r) ? $r : 'تم حفظ بيانات الجمعية.', is_string($r) ? 'err' : 'ok');
    go(url('orgprofile'));
}
page_head('جمعيتي');
echo '<div class="card"><div class="rowflex"><h2 style="margin:0">' . h($g['name']) . '</h2><span class="right">' . badge(ORG_STATUS[$g['status']][0], ORG_STATUS[$g['status']][1]) . '</span></div>';
echo kv(['رقم الترخيص' => $g['license_no'], 'المقر' => $g['place'], 'المقاعد المعتمدة من الأكاديمية' => $g['academy_seats'] ? (string) $g['academy_seats'] : '']);
if ($g['status'] === 'pending') echo '<p class="hint mt">جمعيتكم بانتظار اعتماد مدير المنصة. تُنشر فرصكم بعد الاعتماد.</p>';
if ($g['status'] === 'approved') {
    $link = base_url() . url('apply', ['ref' => $g['ref_code']]);
    if (setting('gt_on') === '1') echo '<div class="mt"><b>رابط المقاييس الخاص</b><p class="hint">رابط غير منشور ترسلونه إلى موظف أو متطوع أو متقدم ليؤدي المقاييس الثلاثة دون حساب، وتظهر نتيجته لكم.</p><a class="btn sm ghost" href="' . url('gtests') . '">فتح رابط المقاييس ونتائجه</a></div>';
    echo '<div class="mt"><b>رابط التسجيل الخاص بجمعيتكم</b><p class="hint">من يسجّل منه يُحسب مرشحًا مباشرًا لكم، ويُحال إلى مقابلتكم بعد الفرز دون بث.</p><input readonly value="' . h($link) . '" dir="ltr"></div>';
}
echo '</div><form method="post" class="card" enctype="multipart/form-data">' . csrf_field() . '<h2>تحديث البيانات</h2><div class="grid g2">';
echo f_input('specialty', 'التخصص', $g['specialty']) . f_input('scope', 'النطاق الجغرافي', $g['scope']) . f_input('seats', 'المقاعد التدريبية المتاحة', $g['seats'], ['inputmode' => 'numeric']) . f_input('chair_name', 'رئيس مجلس الإدارة', $g['chair_name']) . f_input('chair_mobile', 'جواله', $g['chair_mobile'], ['inputmode' => 'tel']) . f_input('ceo_name', 'المدير التنفيذي', $g['ceo_name']) . f_input('ceo_mobile', 'جواله', $g['ceo_mobile'], ['inputmode' => 'tel']) . f_input('rec_name', 'مسؤول التوظيف', $g['rec_name']) . f_input('rec_email', 'بريده', $g['rec_email'], ['type' => 'email']);
echo '</div>' . f_file('license', 'صورة ترخيص محدَّثة') . '<button class="btn">حفظ</button></form>';
echo '<div class="acts"><a class="btn ghost" href="' . url('print', ['doc' => 'F01', 'id' => $g['id']]) . '" target="_blank" rel="noopener">طباعة نموذج تسجيل الجمعية</a></div>';
page_foot();
