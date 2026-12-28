<?php
/* تقرير المقاييس المهنية والتوجيه المهني: صفحة PDF واحدة. للمتقدم تقريره، ولفريق البرنامج تقرير أي متقدم. */
$u = need('applicant', 'admin', 'staff', 'org');
$aid = $u['urole'] === 'applicant' ? (int) $u['applicant_id'] : (int) get('id');
$a = row('SELECT * FROM applicants WHERE id=?', [$aid]);
if (!$a) fail('المتقدم غير موجود.', 404);
if ($u['urole'] === 'org') {
    if (!(setting('pool_on') === '1' && setting('pool_contact') === '1' && val('SELECT COUNT(*) FROM reveals WHERE org_id=? AND applicant_id=?', [(int) $u['org_id'], $aid]))) fail('يُتاح التقرير بعد إظهار بيانات المتقدم من قائمة المستوفين.', 403);
} elseif ($u['urole'] !== 'applicant' && !can_see_results($a['status'])) fail('يُتاح تقرير المقاييس لفريق البرنامج بعد قرار الفرز.', 403);
if (!adopted_results($aid)) fail('لا توجد نتائج مقاييس معتمدة لهذا المتقدم بعد.', 404);
if (is_staff() && is_post() && post('act') === 'mail') {
    $ok = send_report_email($a);
    flash($ok ? 'أُرسل التقرير إلى بريد المتقدم.' : 'تعذّر الإرسال. فعّل البريد وحدد بريد المرسل من الإعدادات.', $ok ? 'ok' : 'err');
    go(url('applicant', ['id' => $aid]));
}
require_once ROOT . '/app/report.php';
$code = $u['urole'] === 'applicant' ? '' : issue_code();
$pdf = report_pdf($a, $code);
if ($code !== '') issue_record($code, 'pdf', 'applicant', $aid, 'athar-report-' . $aid . '.pdf', $pdf, 'R05');
audit('print', 'applicant', $aid, 'R05' . ($code !== '' ? ' ' . $code : ''));
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="athar-report-' . $aid . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
