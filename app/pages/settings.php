<?php
$u = need('admin');
$TEXT = ['pool_gender', 'site_name', 'owner_name', 'program_name', 'signer_name', 'signer_title', 'mail_from', 'smtp_host', 'sup_name', 'sup_title'];
$AREA = ['places', 'fields', 'criteria', 'privacy', 'partners', 'pool_places', 'pool_quals'];
$NUM = ['w_geo', 'w_qual', 'w_pref', 'w_assess', 'w_skill', 'max_noms', 'sla_screen', 'sla_org', 'sla_consent', 'box_lo', 'box_hi', 'elig_age', 'upload_mb', 'smtp_port', 'pool_cap'];
$BOOL = ['elig_saudi', 'elig_gosi', 'elig_cr', 'elig_hadaf', 'mail_on', 'admin_results', 'pool_on', 'pool_pre', 'pool_tests', 'pool_contact', 'gt_on'];
if (is_post() && post('act') === 'test_mail') {
    $to = post('test_to', 120);
    $ok = send_mail($to, 'رسالة تجربة من ' . setting('site_name'), 'وصلتك هذه الرسالة، إذن إعداد البريد في المنصة يعمل.');
    audit('mail_test', '', 0, $ok ? 'sent' : 'failed');
    flash($ok ? 'قبِل خادم الإرسال الرسالة. افتح بريد المستلم وتأكد من وصولها، وانظر في البريد غير المرغوب.' : 'لم تُرسل الرسالة. ' . ($GLOBALS['mail_error'] ?? 'تحقق من بريد المرسل وبريد المستلم.'), $ok ? 'ok' : 'err');
    go(url('settings'));
}
if (is_post()) {
    foreach ($TEXT as $k) set_setting($k, post($k, 200));
    foreach ($AREA as $k) set_setting($k, post($k, 4000));
    foreach ($NUM as $k) set_setting($k, (string) max(0, (int) ar_digits(post($k, 5))));
    foreach ($BOOL as $k) set_setting($k, post($k) === '1' ? '1' : '0');
    $dt = fn(string $k): string => preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', post($k, 16)) ? post($k, 16) : '';
    $im = in_array(post('intake'), ['open', 'closed', 'window'], true) ? post('intake') : 'open'; $i1 = $dt('intake_from'); $i2 = $dt('intake_until');
    if ($im === 'window' && $i1 === '' && $i2 === '') { $im = 'open'; flash('وضع «ضمن فترة محددة» يحتاج تاريخ بداية أو نهاية. أُبقي الاستقبال مفتوحًا.', 'err'); }
    if ($im === 'window' && $i1 !== '' && $i2 !== '' && $i2 <= $i1) { $i2 = ''; flash('تاريخ نهاية الاستقبال يسبق بدايته، فحُذف. أعد إدخاله.', 'err'); }
    set_setting('pool_name', isset(POOL_NAMES[post('pool_name')]) ? post('pool_name') : 'code');
    set_setting('link_days', (string) max(1, min(365, (int) ar_digits(post('link_days', 4)) ?: 14)));
    set_setting('anchor_email', norm_email(post('anchor_email', 150)));
    set_setting('intake', $im); set_setting('intake_from', $i1); set_setting('intake_until', $i2); set_setting('intake_msg', post('intake_msg', 300));
    if (post('smtp_pass', 200) !== '') set_setting('smtp_pass', post('smtp_pass', 200)); // الحقل الفارغ يُبقي المحفوظ
    $r = save_upload('logo', 'logo', 'setting', 1);
    foreach (setting_list('partners') as $pn) {
        $k = partner_key($pn); $fl = $_FILES['plogo_' . $k] ?? null;
        if (!$fl || ($fl['error'] ?? 4) !== UPLOAD_ERR_OK) continue;
        if (!in_array((string) (new finfo(FILEINFO_MIME_TYPE))->file($fl['tmp_name']), ['image/png', 'image/jpeg'], true)) { flash('شعار «' . $pn . '»: المقبول صورة PNG أو JPG.', 'err'); continue; }
        $pr = save_upload('plogo_' . $k, 'logo', 'partner', $k);
        if (is_string($pr)) flash('شعار «' . $pn . '»: ' . $pr, 'err');
    }
    if (post('plogo_del') !== '') q("DELETE FROM files WHERE owner='partner' AND owner_id=?", [(int) post('plogo_del')]);
    $sum = array_sum(array_map(fn($k) => (int) setting($k), ['w_geo', 'w_qual', 'w_pref', 'w_assess', 'w_skill']));
    audit('settings_save');
    flash(is_string($r) ? 'حُفظت الإعدادات، وتعذّر رفع الشعار: ' . $r : 'حُفظت الإعدادات.' . ($sum !== 100 ? ' تنبيه: مجموع أوزان المواءمة ' . $sum . ' وليس 100.' : ''), is_string($r) ? 'err' : 'ok');
    go(url('settings'));
}
$n = fn($k, $l, $hint = '') => f_input($k, $l, setting($k), ['inputmode' => 'numeric'] + ($hint ? ['hint' => $hint] : []));
$b = fn($k, $l) => '<label class="chk"><input type="checkbox" name="' . $k . '" value="1"' . (setting($k) === '1' ? ' checked' : '') . '><span>' . h($l) . '</span></label>';
page_head('الإعدادات');
echo '<form method="post" enctype="multipart/form-data">' . csrf_field();
echo '<div class="card"><h2>الهوية</h2><div class="grid g2">' . f_input('site_name', 'اسم المنصة', setting('site_name')) . f_input('program_name', 'اسم البرنامج', setting('program_name')) . f_input('owner_name', 'الجهة المشرفة', setting('owner_name')) . f_input('signer_name', 'اسم موقّع الخطابات', setting('signer_name')) . f_input('signer_title', 'صفته', setting('signer_title')) . f_input('sup_name', 'اسم موقّع تقرير المقاييس', setting('sup_name')) . f_input('sup_title', 'صفته', setting('sup_title')) . '</div>' . f_file('logo', 'شعار الجهة المشرفة: يظهر في ترويسة الوثائق المطبوعة', ['accept' => '.png,.jpg,.jpeg,image/*']) . '</div>';
echo '<div class="card"><h2>شركاء المبادرة</h2><p class="hint">يظهرون في الصفحة الرئيسية. شريك في كل سطر. من لم يُرفع شعاره يظهر اسمه مكتوبًا.</p>' . f_area('partners', 'أسماء الشركاء', setting('partners'), ['rows' => 4]);
foreach (setting_list('partners') as $pn) { $k = partner_key($pn); $has = (bool) val("SELECT COUNT(*) FROM files WHERE owner='partner' AND owner_id=?", [$k]); echo f_file('plogo_' . $k, 'شعار: ' . $pn . ($has ? ' (مرفوع، ارفع بديلًا إن شئت)' : ''), ['accept' => '.png,.jpg,.jpeg,image/png,image/jpeg']) . ($has ? '<p class="hint" style="margin-top:-8px"><img src="' . url('plogo', ['k' => $k]) . '" alt="" style="max-height:44px;vertical-align:middle"> <button class="btn sm ghost" name="plogo_del" value="' . $k . '" data-confirm="حذف شعار ' . h($pn) . '؟">حذف الشعار</button></p>' : ''); }
echo '<p class="hint">ارفع الملف الرسمي المعتمد من كل جهة، بصيغة PNG أو JPG وبخلفية بيضاء أو شفافة. بعد إضافة اسم جديد احفظ الإعدادات ليظهر حقل شعاره.</p></div>';
echo '<div class="card"><h2>القوائم</h2><p class="hint">عنصر في كل سطر.</p>' . f_area('places', 'المحافظات وأماكن السكن', setting('places'), ['rows' => 6]) . f_area('fields', 'المجالات الوظيفية', setting('fields'), ['rows' => 6, 'hint' => 'عند تغيير مجال راجع جدول الربط في صفحة المقاييس.']) . f_area('criteria', 'معايير تقييم المقابلة', setting('criteria'), ['rows' => 6]) . '</div>';
echo '<div class="card"><h2>أوزان المواءمة: مجموعها 100</h2><div class="grid g3">' . $n('w_geo', 'قرب السكن') . $n('w_qual', 'المؤهل والتخصص') . $n('w_pref', 'الرغبة في المجال') . $n('w_assess', 'توافق المقاييس') . $n('w_skill', 'المهارات والخبرات') . $n('max_noms', 'أقصى ترشيحات نشطة للمتقدم') . '</div></div>';
echo '<div class="card"><h2>المُهَل بالأيام</h2><div class="grid g3">' . $n('sla_screen', 'الفرز') . $n('sla_org', 'رد الجمعية على البطاقة', 'بعدها تنتهي البطاقة آليًا.') . $n('sla_consent', 'موافقة المتقدم على الترشيح') . '</div></div>';
echo '<div class="card"><h2>شبكة المربعات التسعة</h2><div class="grid g2">' . $n('box_lo', 'بداية المستوى المتوسط', 'ما دونه منخفض.') . $n('box_hi', 'بداية المستوى المرتفع') . '</div></div>';
$ist = intake_state();
echo '<div class="card"><h2>استقبال طلبات التسجيل</h2><p class="hint">الحالة الآن: <b>' . ($ist['open'] ? 'مفتوح' : 'متوقف') . '</b>' . ($ist['msg'] !== '' ? ' · ' . h($ist['msg']) : '') . ' · توقيت الخادم: ' . date('Y/m/d H:i') . ' (الرياض)</p>'
    . f_select('intake', 'وضع الاستقبال', ['open' => 'مفتوح دائمًا', 'closed' => 'متوقف حتى إشعار آخر', 'window' => 'ضمن فترة محددة'], setting('intake'), ['noblank' => true])
    . '<div class="grid g2">' . f_input('intake_from', 'يبدأ الاستقبال في', setting('intake_from'), ['type' => 'datetime-local', 'hint' => 'يُستخدم مع «ضمن فترة محددة». اتركه فارغًا ليبدأ فورًا.']) . f_input('intake_until', 'ينتهي الاستقبال في', setting('intake_until'), ['type' => 'datetime-local', 'hint' => 'اتركه فارغًا ليبقى مفتوحًا بلا نهاية.']) . '</div>'
    . f_input('intake_msg', 'رسالة تظهر للزائر عند التوقف', setting('intake_msg'), ['hint' => 'اختيارية. إن تُركت فارغة ظهرت رسالة المنصة الافتراضية.'])
    . '<p class="hint">الإيقاف يمنع التسجيل الجديد وإرسال الطلبات غير المكتملة. من طُلب منه استكمال بياناته يستكملها، ومن أرسل طلبه يتابع مقاييسه ومراحله. لا يشمل الوظائف الشاغرة، فلكل إعلان تاريخ إغلاقه.</p></div>';
echo '<div class="card"><h2>نتائج المقاييس قبل الفرز</h2>' . $b('admin_results', 'يرى مدير المنصة نتائج المقاييس وتقريرها قبل قرار الفرز (في الفرز المتقدم والتصدير)') . '<p class="hint">المنسق القائم بالفرز لا يراها قبل قراره في كل الأحوال، حتى لا تؤثر في الفرز.</p></div>';
$pn = count(pool_rows());
echo '<div class="card"><h2>عرض المستوفين على الجمعيات</h2><p class="hint">تظهر لكل الجمعيات المعتمدة قائمة بالمتقدمين المطابقين للشروط أدناه، ببيانات مهنية فقط: المؤهل والتخصص والسكن والجنس والعمر والخبرة والمهارات والرغبات. لا تظهر المرفقات ولا تاريخ الميلاد، ولا يظهر الجوال والبريد إلا إن فعّلت خيار التواصل أدناه. الجمعية تبدي اهتمامها، والترشيح يبقى من فريق البرنامج.' . (setting('pool_on') === '1' ? ' <b>يظهر الآن ' . $pn . ' متقدمًا.</b>' : '') . '</p>'
    . $b('pool_on', 'فعّل عرض المستوفين على الجمعيات') . $b('pool_pre', 'يشمل مَن لم يُفرز بعدُ إن طابقت إجاباته شروط الأهلية (قبل الفرز)') . $b('pool_tests', 'مَن أتمّ المقاييس الثلاثة فقط') . $b('pool_contact', 'تستطيع الجمعية إظهار الاسم ووسيلة التواصل (الجوال والبريد) لمن تختاره')
    . $n('pool_cap', 'أقصى عدد متقدمين تُظهر الجمعية وسائل تواصلهم في اليوم', 'يمنع نسخ القائمة كلها دفعة واحدة. كل إظهار يُسجَّل باسم المستخدم، ويُبلَّغ به المتقدم.')
    . f_select('pool_name', 'ما يظهر من الاسم', POOL_NAMES, setting('pool_name'), ['noblank' => true])
    . f_area('pool_places', 'حصر العرض في أماكن سكن', setting('pool_places'), ['rows' => 2, 'hint' => 'مكان في كل سطر. اتركه فارغًا لكل الأماكن.']) . f_area('pool_quals', 'حصر العرض في مؤهلات', setting('pool_quals'), ['rows' => 2, 'hint' => 'مؤهل في كل سطر كما في القائمة: ' . implode('، ', QUALS) . '. فارغ لكل المؤهلات.'])
    . f_select('pool_gender', 'حصر العرض في جنس', ['ذكر' => 'ذكر', 'أنثى' => 'أنثى'], setting('pool_gender'))
    . (function () { if (setting('pool_on') !== '1') return ''; [$o, $why] = pool_explain(); $tk = setting('task_uyun_eligible'); $h = (preg_match('/^done (\d+)/', $tk, $mm) ? '<p class="hint">نُفّذ بطلبك عند الترقية: تسجيل «مستوفٍ» لعدد <b>' . (int) $mm[1] . '</b> من متقدمي عيون الجواء الذين أتمّوا المقاييس وكانوا بانتظار الفرز.</p>' : '') . '<details class="xp-why" open><summary><b>لماذا هذا العدد؟</b></summary>' . kv(array_map('strval', array_filter($o, fn($v, $k) => $v > 0 || $k === 'يظهرون للجمعيات الآن', ARRAY_FILTER_USE_BOTH)));
        if ($why) { $h .= '<p class="hint">أسباب عدم مطابقة شروط الأهلية:</p><ul class="hint">'; foreach (array_slice($why, 0, 6, true) as $t => $c) $h .= '<li>' . h($t) . ' (' . $c . ')</li>'; $h .= '</ul>'; }
        return $h . '<p class="hint">لإظهار مَن ينتظرون الفرز: فعّل خيار «قبل الفرز» أعلاه، أو افرزهم دفعة واحدة من «الفرز المتقدم». ومن لا تطابق إجاباته شروط الأهلية يظهر بعد أن تفرزه «مستوفٍ».</p></details>'; })()
    . '<div class="flash">قبل التفعيل: إشعار الخصوصية الذي وافق عليه المتقدمون يجب أن ينص على عرض بياناتهم المهنية على الجمعيات. راجع نصه أسفل هذه الصفحة، واعرض الأمر على مختص في حماية البيانات الشخصية.</div></div>';
echo '<div class="card"><h2>رابط المقاييس الخاص بالجمعيات</h2>' . $b('gt_on', 'لكل جمعية معتمدة رابط غير منشور يؤدي منه موظفوها ومتطوعوها والمتقدمون إليها المقاييس الثلاثة دون حساب') . '<p class="hint">المشارك يكتب اسمه وبريده، فيصله تقريره وتظهر نتيجته لمسؤول التوظيف في جمعيته وحدها. هؤلاء خارج البرنامج: لا يدخلون في المتقدمين ولا الفرز ولا المؤشرات. سجّل عبره حتى الآن: <b>' . (int) val('SELECT COUNT(*) FROM gt_people') . '</b>، أتمّ منهم <b>' . (int) val("SELECT COUNT(*) FROM gt_people WHERE done_at<>''") . '</b>. وصول التقرير بالبريد يحتاج تفعيل البريد أدناه.</p></div>';
echo '<div class="card"><h2>حماية النسخ المصدَّرة</h2>' . $n('link_days', 'مدة صلاحية روابط ملف التصدير بالأيام') . f_input('anchor_email', 'بريد خارجي يستقبل بصمة سجل التدقيق يوميًّا', setting('anchor_email'), ['type' => 'email', 'hint' => 'بريد لا يملكه من يدير الخادم. يحتاج تفعيل البريد.']) . '<p class="hint">سجل النسخ وأداة التحقق من ملف متداول في: المزيد ← سجل النسخ والتحقق.</p></div>';
echo '<div class="card"><h2>شروط الأهلية</h2>' . $b('elig_saudi', 'سعودي الجنسية') . $b('elig_gosi', 'غير مسجل في التأمينات الاجتماعية') . $b('elig_cr', 'لا يملك سجلًا تجاريًا') . $b('elig_hadaf', 'لم يسبق دعمه من هدف في تدريب أو دراسة (تمهير لا يمنع)') . $n('elig_age', 'أدنى عمر', '0 لإلغاء الشرط.') . '</div>';
echo '<div class="card"><h2>المرفقات والبريد</h2>' . $n('upload_mb', 'أقصى حجم للمرفق بالميغابايت') . $b('mail_on', 'إرسال الإشعارات بالبريد أيضًا') . f_input('mail_from', 'بريد المرسل', setting('mail_from'), ['type' => 'email', 'hint' => 'صندوق على نطاق المنصة، مع ضبط سجلي SPF و DKIM.']) . f_input('smtp_pass', 'كلمة مرور صندوق البريد', '', ['type' => 'password', 'autocomplete' => 'new-password', 'hint' => setting('smtp_pass') !== '' ? 'محفوظة. اتركها فارغة للإبقاء عليها.' : 'تُستخدم للإرسال الموثَّق. بدونها يُرسل الخادم دون توثيق وقد تُصنَّف الرسائل غير مرغوبة.']) . '<div class="grid g2">' . f_input('smtp_host', 'خادم الإرسال SMTP', setting('smtp_host'), ['dir' => 'ltr']) . $n('smtp_port', 'المنفذ') . '</div></div>';
echo '<div class="card"><h2>إشعار الخصوصية</h2>' . f_area('privacy', 'النص الذي يوافق عليه المتقدم', setting('privacy'), ['rows' => 6]) . '</div>';
echo '<div class="sticky-acts"><button class="btn">حفظ الإعدادات</button></div></form>';
echo '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="act" value="test_mail"><h2>تجربة البريد</h2>' . f_input('test_to', 'أرسل رسالة تجربة إلى', '', ['type' => 'email', 'required' => true, 'hint' => 'احفظ الإعدادات أولًا.']) . '<button class="btn">أرسل رسالة تجربة</button></form>';
page_foot();
