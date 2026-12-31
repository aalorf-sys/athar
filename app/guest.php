<?php
/**
 * منصة أثر — المقاييس برابط خاص لكل جمعية: يفتحه موظف أو متطوع أو متقدم دون حساب،
 * يكتب اسمه وبريده ويؤدي المقاييس الثلاثة، فتصله النتيجة وتظهر لمسؤول التوظيف في الجمعية.
 * المشاركون هنا خارج البرنامج: لا يدخلون في المتقدمين ولا في الفرز ولا في الإحصاءات.
 */
declare(strict_types=1);

const GT_KINDS = ['staff' => 'موظف', 'vol' => 'متطوع', 'cand' => 'متقدم لوظيفة', 'other' => 'غير ذلك'];
const GT_PER_IP = 40;    // تسجيلات في الساعة من اتصال واحد (مكتب كامل قد يشترك في اتصال)
const GT_PER_ORG = 300;  // تسجيلات في اليوم عبر رابط جمعية واحدة
const GT_STALE_DAYS = 30; // يُحذف بعدها من سجّل ولم يُتمّ أي مقياس

/** مفتاح رابط الجمعية، ويُنشأ عند أول طلب. */
function gt_key(array $org): string {
    if (($org['gt_key'] ?? '') !== '') return $org['gt_key'];
    $k = bin2hex(random_bytes(10));
    upd('orgs', ['gt_key' => $k], 'id=?', [$org['id']]);
    return $k;
}
function gt_link(array $org): string { return base_url() . url('gt', ['k' => gt_key($org)]); }
/** الجمعية صاحبة المفتاح إن كانت معتمدة ورابطها غير موقوف. */
function gt_org(string $key): ?array {
    if (!preg_match('/^[a-f0-9]{20}$/', $key)) return null;
    $g = row("SELECT * FROM orgs WHERE gt_key=? AND status='approved' AND gt_off=0", [$key]);
    return $g && hash_equals($g['gt_key'], $key) ? $g : null;
}
function gt_results(int $pid): array {
    $o = [];
    foreach (rows('SELECT * FROM gt_results WHERE person_id=? ORDER BY id', [$pid]) as $r) { $r['scores'] = json_decode((string) $r['scores'], true) ?: []; $o[$r['tool']] = $r; }
    return $o;
}
function gt_draft(int $pid, string $tool): ?array {
    $d = row('SELECT * FROM gt_drafts WHERE person_id=? AND tool=?', [$pid, $tool]);
    if ($d) $d['answers'] = json_decode((string) $d['answers'], true) ?: [];
    return $d;
}
/** حالة المقاييس الثلاثة للمشارك، بصيغة tests_state نفسها. */
function gt_state(int $pid, ?array $res = null, ?array $drafts = null): array {
    $res = $res ?? gt_results($pid); $o = ['tools' => [], 'done' => 0, 'left_min' => 0];
    foreach (TOOLS as $k => $t) {
        $n = count(TEST_ITEMS[$k]);
        if ($drafts !== null) { $started = isset($drafts[$k]); $ans = (int) ($drafts[$k] ?? 0); }
        else { $d = gt_draft($pid, $k); $started = (bool) $d; $ans = $d ? count($d['answers']) : 0; }
        $st = isset($res[$k]) ? 'done' : ($started ? 'draft' : 'new');
        $min = test_minutes($k);
        $left = $st === 'done' ? 0 : max(1, (int) ceil($min * ($n - $ans) / $n));
        $o['tools'][$k] = ['st' => $st, 'answered' => $ans, 'n' => $n, 'pct' => $st === 'done' ? 100 : (int) floor($ans / $n * 100), 'min' => $min, 'left' => $left, 'res' => $res[$k] ?? null];
        if ($st === 'done') $o['done']++;
        $o['left_min'] += $left;
    }
    $o['pct'] = (int) round(array_sum(array_column($o['tools'], 'pct')) / count(TOOLS));
    return $o;
}
/** يسجّل نتيجة مقياس للمشارك. وعند اكتمال الثلاثة: يرسل تقريره إلى بريده ويُشعر مسؤولي التوظيف في الجمعية. */
function gt_record(array $p, array $org, string $tool, array $answers, int $secs): array {
    $scores = score_answers($tool, array_map('strval', $answers));
    if ($scores === null) throw new RuntimeException('مفتاح تصحيح ' . TOOLS[$tool]['name'] . ' ناقص.');
    $pid = (int) $p['id'];
    q('DELETE FROM gt_results WHERE person_id=? AND tool=?', [$pid, $tool]);
    ins('gt_results', ['person_id' => $pid, 'tool' => $tool, 'taken_at' => now(), 'scores' => json_encode($scores), 'top' => top_code($tool, $scores), 'meta' => json_encode(['secs' => $secs, 'answers' => array_values($answers)]), 'created_at' => now()]);
    q('DELETE FROM gt_drafts WHERE person_id=? AND tool=?', [$pid, $tool]);
    audit('gt_done', 'gt_person', $pid, $tool . ' ' . $secs . 's');
    $st = gt_state($pid);
    $d = ['updated_at' => now()];
    $first = $st['done'] >= count(TOOLS) && $p['done_at'] === '';
    if ($first) $d['done_at'] = now();
    upd('gt_people', $d, 'id=?', [$pid]);
    if ($first) {
        gt_send_report($p, $org);
        foreach (rows("SELECT id FROM users WHERE org_id=? AND urole='org' AND active=1", [$org['id']]) as $u) notify((int) $u['id'], 'أتمّ ' . $p['name'] . ' المقاييس الثلاثة', 'عبر رابط المقاييس الخاص بجمعيتكم. نتيجته وتقريره في صفحة «رابط المقاييس».', url('gtests'));
    }
    return $st;
}
/** تقرير المشارك PDF بقالب تقرير المقاييس نفسه. */
function gt_report(array $p, array $org, string $code = ''): string {
    require_once ROOT . '/app/report.php';
    $kind = $p['kind'] === 'other' ? '' : (GT_KINDS[$p['kind']] ?? '');
    return report_pdf(['id' => (int) $p['id'], 'name' => $p['name'], 'qual' => $kind, 'major' => '', 'place' => $org['name'], '_res' => gt_results((int) $p['id']), '_entity' => 'gt_person', '_org' => $org['name']], $code);
}
/** يرسل التقرير مرفقًا إلى بريد المشارك إن كان بريد المنصة مفعَّلًا. يعيد true عند قبول الخادم للرسالة. */
function gt_send_report(array $p, array $org): bool {
    if (setting('mail_on') !== '1' || setting('mail_from') === '' || !filter_var((string) $p['email'], FILTER_VALIDATE_EMAIL)) return false;
    try { $pdf = gt_report($p, $org); } catch (Throwable $e) { error_log('[athar gt report] ' . $e->getMessage()); return false; }
    $body = 'السلام عليكم ' . $p['name'] . "،\n\nأتممت المقاييس المهنية الثلاثة بدعوة من " . $org['name'] . ". تجد في المرفق تقرير نتائجك وتوجيهاتك المهنية في صفحة واحدة.\n\nالنتائج تعكس تفضيلاتك كما أجبت، وهي استرشادية. ويطّلع عليها مسؤول التوظيف في الجمعية كما وافقت عند التسجيل.\n\n" . setting('site_name');
    $ok = send_mail_attach((string) $p['email'], 'تقرير مقاييسك المهنية', $body, 'athar-report.pdf', $pdf);
    if ($ok) upd('gt_people', ['mailed_at' => now()], 'id=?', [$p['id']]);
    audit('gt_mail', 'gt_person', (int) $p['id'], $ok ? 'sent' : 'failed');
    return $ok;
}
function gt_delete(int $pid): void {
    q('DELETE FROM gt_results WHERE person_id=?', [$pid]);
    q('DELETE FROM gt_drafts WHERE person_id=?', [$pid]);
    q('DELETE FROM gt_people WHERE id=?', [$pid]);
}
/** يحذف من سجّل عبر الرابط ولم يُتمّ أي مقياس بعد مدة، حتى لا تبقى بيانات بلا حاجة. */
function gt_housekeeping(): void {
    $old = date('Y-m-d H:i:s', time() - GT_STALE_DAYS * 86400);
    foreach (rows("SELECT p.id FROM gt_people p WHERE p.done_at='' AND p.updated_at<? AND NOT EXISTS (SELECT 1 FROM gt_results r WHERE r.person_id=p.id)", [$old]) as $r) gt_delete((int) $r['id']);
}
