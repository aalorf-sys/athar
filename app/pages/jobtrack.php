<?php
/* متابعة طلب وظيفة برقم الطلب ورقم الجوال، دون حساب. */
$ref = strtoupper(get('ref', 20)); $app = null; $err = '';
if (is_post()) {
    $ref = strtoupper(post('ref', 20)); $mobile = norm_mobile(post('mobile', 20));
    if ((int) val('SELECT COUNT(*) FROM attempts WHERE ident=? AND ip=? AND created_at>?', ['jtrack', client_ip(), date('Y-m-d H:i:s', time() - 3600)]) >= 15) $err = 'محاولات كثيرة من هذا الاتصال. حاول بعد ساعة.';
    else {
        $app = $mobile !== '' ? row('SELECT a.*, j.title, g.name AS org_name FROM job_apps a JOIN jobs j ON j.id=a.job_id JOIN orgs g ON g.id=a.org_id WHERE a.ref=? AND a.mobile=?', [$ref, $mobile]) : null;
        if (!$app) { ins('attempts', ['ident' => 'jtrack', 'ip' => client_ip(), 'ok' => 1, 'created_at' => now()]); $err = 'لم نجد طلبًا بهذا الرقم وهذا الجوال. تحقق منهما.'; }
    }
}
page_head('متابعة طلب وظيفة');
if ($err !== '') echo '<div class="flash err">' . h($err) . '</div>';
if ($app) {
    $s = JAPP_STATUS[$app['status']];
    echo '<div class="card"><div class="rowflex"><h2 style="margin:0">' . h($app['title']) . '</h2><span class="right">' . badge($s[0], $s[1]) . '</span></div>';
    echo kv(['الجهة' => $app['org_name'], 'رقم الطلب' => $app['ref'], 'المتقدم' => $app['name'], 'تاريخ التقديم' => fmt_date($app['created_at'])]);
    if ($app['status'] === 'new') echo '<p class="mt">طلبك لدى الجمعية قيد الدراسة. تظهر هنا أي دعوة إلى مقابلة أو نتيجة.</p>';
    if ($app['status'] === 'interview') {
        echo '<h3 class="sec">دعوة المقابلة</h3>' . kv(['نوعها' => IV_MODES[$app['interview_mode']] ?? '', 'موعدها' => fmt_date($app['interview_at'], true), 'مدتها' => (int) $app['interview_mins'] ? (int) $app['interview_mins'] . ' دقيقة' : '', 'المكان أو الرابط' => $app['interview_place'], 'ملاحظة الجمعية' => $app['note']]);
        echo '<p class="hint mt">تُبلَّغ بنتيجة المقابلة هنا خلال ' . IV_RESULT_DAYS . ' يومًا من انعقادها.</p>';
    }
    if ($app['status'] === 'accepted') echo '<p class="mt"><strong>مبارك، قُبل طلبك.</strong> ' . h($app['note'] !== '' ? $app['note'] : 'ستتواصل معك الجمعية لاستكمال الإجراءات.') . '</p>';
    if ($app['status'] === 'rejected') echo '<p class="mt">نشكر لك تقدّمك. لم يُقبل الطلب هذه المرة، والسبب: ' . h($app['note']) . '</p>';
    echo '<div class="acts"><a class="btn ghost" href="' . url('jobs') . '">فرص أخرى</a></div></div>';
} else {
    echo '<form method="post" class="card" action="' . url('jobtrack') . '">' . csrf_field() . '<p class="hint">أدخل رقم الطلب الذي ظهر لك بعد التقديم، ورقم الجوال الذي قدّمت به.</p>';
    echo f_input('ref', 'رقم الطلب', $ref, ['required' => true, 'dir' => 'ltr', 'placeholder' => 'J26-000000', 'autocomplete' => 'off']) . f_input('mobile', 'رقم الجوال', '', ['required' => true, 'inputmode' => 'tel', 'placeholder' => '05XXXXXXXX', 'autocomplete' => 'tel']);
    echo '<button class="btn block">عرض حالة الطلب</button></form>';
    echo '<p class="hint"><a href="' . url('jobs') . '">تصفّح الفرص الوظيفية</a></p>';
}
page_foot();
