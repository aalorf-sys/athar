<?php
/**
 * منصة أثر — النموذج الثاني: الفرص الوظيفية الشاغرة.
 * تنشر الجمعيات إعلاناتها بعد اعتماد المنسق، ويطّلع عليها الجميع، ويتقدم الراغب بنموذج إلكتروني بلا حساب.
 * حقول الإعلان وإجراءات المقابلة مبنية على ضوابط الإعلان عن الشواغر الوظيفية وإجراء المقابلات (وزارة الموارد البشرية والتنمية الاجتماعية، 2025).
 */
declare(strict_types=1);

const JOB_TYPES = [
    'volunteer' => ['تطوع بمكافأة', 'عمل تطوعي تُصرف عنه مكافأة، وليس عقد عمل.'],
    'part' => ['عقد عمل جزئي محدد المدة', 'ساعات عمل جزئية لمدة محددة في العقد.'],
    'seasonal' => ['عقد موسمي لمشروع', 'ينتهي بانتهاء الموسم أو المشروع.'],
    'gosi' => ['عقد توظيف مسجل في التأمينات', 'وظيفة بعقد عمل يُسجَّل في التأمينات الاجتماعية.'],
];
const JOB_MODES = ['حضوري', 'عن بُعد', 'مرن: حضوري وعن بُعد'];
const JOB_STATUS = ['draft' => ['مسودة', 'warn'], 'pending' => ['بانتظار الاعتماد', ''], 'open' => ['منشور', 'ok'], 'closed' => ['مغلق', 'bad']];
const JAPP_STATUS = ['new' => ['مستلم وقيد الدراسة', ''], 'interview' => ['مدعو إلى مقابلة', 'ok'], 'accepted' => ['مقبول', 'ok'], 'rejected' => ['لم يُقبل', 'bad']];
const IV_MODES = ['onsite' => 'حضورية', 'remote' => 'عن بُعد', 'phone' => 'هاتفية'];
/** مهلة إشعار المتقدم بنتيجة المقابلة، وأقل مدة بين الدعوة وموعد المقابلة بأيام العمل. */
const IV_RESULT_DAYS = 30;
const IV_NOTICE_WORKDAYS = 3;

/** مفتاح ثابت لشعار الشريك مشتق من اسمه، فلا يختل الربط عند إعادة ترتيب القائمة. */
function partner_key(string $name): int { return (int) (crc32(trim($name)) & 0x7fffffff); }
function job_type(string $k): string { return JOB_TYPES[$k][0] ?? $k; }
function job_live(array $j): bool { return $j['status'] === 'open' && ($j['closes_at'] === '' || $j['closes_at'] >= today()); }
/** الإعلانات المنشورة التي لم ينتهِ موعدها، مع بيانات الجمعية المعلِنة. */
function live_jobs(array $f = [], int $limit = 0): array {
    $w = ["j.status='open'", "(j.closes_at='' OR j.closes_at>=?)"]; $p = [today()];
    if (isset(JOB_TYPES[$f['type'] ?? ''])) { $w[] = 'j.ctype=?'; $p[] = $f['type']; }
    if (($f['place'] ?? '') !== '') { $w[] = 'j.place=?'; $p[] = $f['place']; }
    return rows('SELECT j.*, g.name AS org_name, g.specialty AS org_specialty, g.place AS org_place FROM jobs j JOIN orgs g ON g.id=j.org_id WHERE ' . implode(' AND ', $w) . ' ORDER BY j.published_at DESC, j.id DESC' . ($limit ? ' LIMIT ' . $limit : ''), $p);
}
/** عدد أيام العمل (الأحد إلى الخميس) بين اليوم وتاريخٍ قادم، دون احتساب اليوم نفسه. */
function workdays_until(string $date): int {
    $t = strtotime(today()); $end = strtotime(substr($date, 0, 10)); $n = 0;
    if (!$end) return 0;
    while (($t += 86400) <= $end) if (!in_array((int) date('w', $t), [5, 6], true)) $n++;
    return $n;
}
/** عبارات قد تدل على شرط تمييزي في نص الإعلان. تنبيه للمراجع، وليست حكمًا. */
function job_flags(array $j): array {
    $text = implode(' ', [$j['title'], $j['tasks'], $j['skills'], $j['terms'], $j['benefits']]);
    $hits = [];
    foreach (['للذكور', 'ذكور فقط', 'للرجال فقط', 'رجال فقط', 'للإناث', 'إناث فقط', 'للنساء فقط', 'نساء فقط', 'أعزب', 'عزباء', 'غير متزوج', 'متزوج', 'ألا يتجاوز عمر', 'لا يتجاوز عمر', 'لا يزيد عمر', 'ألا يزيد عمر', 'العمر أقل من', 'سليم من الإعاقة', 'خالٍ من الإعاقة'] as $w) if (mb_strpos($text, $w) !== false) $hits[] = $w;
    return array_values(array_unique($hits));
}
function japp_ref(): string {
    do { $ref = 'J' . date('y') . '-' . random_int(100000, 999999); } while (val('SELECT COUNT(*) FROM job_apps WHERE ref=?', [$ref]));
    return $ref;
}
/** يبلّغ المتقدم على وظيفة بالبريد إن كان مفعَّلًا. الحالة تظهر له دائمًا في صفحة متابعة الطلب. */
function japp_mail(array $app, string $subject, string $body): bool {
    if (setting('mail_on') !== '1' || $app['email'] === '') return false;
    return send_mail($app['email'], $subject, 'السلام عليكم ' . $app['name'] . "،\n\n" . $body . "\n\nلمتابعة طلبك: " . base_url() . url('jobtrack', ['ref' => $app['ref']]) . "\n\n" . setting('site_name'));
}
/** ما بقي من مهلة إشعار المتقدم بنتيجة مقابلته. سالب إذا تجاوزت الجهة المهلة، وnull إن لم تنعقد المقابلة بعد. */
function iv_days_left(array $app): ?int {
    if ($app['status'] !== 'interview' || $app['interview_at'] === '' || strtotime($app['interview_at']) > time()) return null;
    return IV_RESULT_DAYS - days_since($app['interview_at']);
}
/** يغلق الإعلانات التي انتهى موعد التقديم عليها. */
function jobs_housekeeping(): void {
    foreach (rows("SELECT id FROM jobs WHERE status='open' AND closes_at<>'' AND closes_at<?", [today()]) as $j) upd('jobs', ['status' => 'closed'], 'id=?', [$j['id']]);
}
/** بطاقة إعلان في القوائم العامة. */
function job_card(array $j): string {
    $left = $j['closes_at'] !== '' ? max(0, (int) ceil((strtotime($j['closes_at']) - strtotime(today())) / 86400)) : null;
    return '<a class="jobc" href="' . url('job', ['id' => $j['id']]) . '"><span class="jt">' . badge(job_type($j['ctype']), $j['ctype'] === 'gosi' ? 'ok' : ($j['ctype'] === 'volunteer' ? 'warn' : '')) . '</span><b>' . h($j['title']) . '</b><span class="jo">' . h($j['org_name']) . '</span>'
        . '<span class="jm">' . h($j['place']) . ' · ' . h($j['work_mode']) . ($j['seats'] > 1 ? ' · ' . (int) $j['seats'] . ' مقاعد' : '') . '</span>'
        . '<span class="jd">' . ($left === null ? 'التقديم مفتوح' : ($left === 0 ? 'آخر يوم للتقديم' : 'باقٍ ' . ar_count($left, 'يوم واحد', 'يومان', 'أيام') . ' للتقديم')) . '</span></a>';
}
