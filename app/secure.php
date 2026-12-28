<?php
/**
 * منصة أثر — حماية النسخ المصدَّرة: معرّف لكل نسخة، وبصمتها، وختمها الظاهر والخفي،
 * وسجل تدقيق متسلسل يكشف التعديل والحذف، وطابور بريد للعمليات الجماعية.
 */
declare(strict_types=1);

const ISSUE_KINDS = ['xlsx' => 'ملف Excel', 'csv' => 'ملف CSV', 'pdf' => 'تقرير PDF', 'print' => 'وثيقة للطباعة', 'file' => 'مرفق متقدم', 'zip' => 'نسخة احتياطية'];
const ISSUE_RE = '/ATH-[0-9A-HJKMNP-TV-Z]{5}-[0-9A-HJKMNP-TV-Z]{5}/';

/* ───────────── سجل الإصدار ───────────── */
/** معرّف عشوائي لا يُخمَّن: خمسون بتًّا بأبجدية لا تلتبس حروفها. */
function issue_code(): string {
    $abc = '0123456789ABCDEFGHJKMNPQRSTVWXYZ'; $s = '';
    foreach (unpack('C*', random_bytes(10)) as $b) $s .= $abc[$b & 31];
    return 'ATH-' . substr($s, 0, 5) . '-' . substr($s, 5);
}
function issue_record(string $code, string $kind, string $entity, int $id, string $filename, ?string $bin, string $detail = ''): void {
    $u = me();
    ins('issues', ['code' => $code, 'kind' => $kind, 'user_id' => (int) ($u['id'] ?? 0), 'org_id' => (int) ($u['org_id'] ?? 0), 'entity' => $entity, 'entity_id' => $id, 'filename' => mb_substr($filename, 0, 200),
        'sha256' => $bin === null ? '' : hash('sha256', $bin), 'size' => $bin === null ? 0 : strlen($bin), 'detail' => mb_substr($detail, 0, 500), 'ip' => client_ip(), 'created_at' => now()]);
    audit('issue', $entity, $id, $code . ' ' . $kind);
}
function issue_find(string $code): ?array {
    return row('SELECT i.*, u.name AS uname, u.urole, u.mobile AS umobile, g.name AS gname FROM issues i LEFT JOIN users u ON u.id=i.user_id LEFT JOIN orgs g ON g.id=i.org_id WHERE i.code=?', [$code]) ?: null;
}
/** رابط خرج في ملف مصدَّر يحمل معرّف نسخته: ينتهي بانتهاء مدته، ويُقيَّد فتحه على النسخة. */
function link_guard(): void {
    $x = get('xl', 20); if ($x === '') return;
    $i = preg_match(ISSUE_RE, $x) ? row('SELECT * FROM issues WHERE code=?', [$x]) : null;
    $days = max(1, (int) setting('link_days'));
    if (!$i || strtotime($i['created_at']) < time() - $days * 86400) fail('انتهت صلاحية هذا الرابط. روابط الملف المصدَّر تعمل ' . $days . ' يومًا من تاريخ تصديره. صدّر نسخة جديدة أو افتح الصفحة من داخل المنصة.', 403);
    audit('link_open', 'issue', (int) $i['id'], $x . ' ' . ($GLOBALS['PAGE'] ?? ''));
}

/* ───────────── الختم الخفي والظاهر ───────────── */
/** ختم خفي: المعرّف مشفّرًا بمحارف عديمة العرض، يبقى مع النص إن نُسخ. يسقط بإعادة الكتابة أو التصوير. */
function zw_mark(string $code): string {
    $o = "\u{2060}";
    foreach (unpack('C*', $code) as $b) for ($i = 7; $i >= 0; $i--) $o .= ($b >> $i) & 1 ? "\u{200C}" : "\u{200B}";
    return $o . "\u{2060}";
}
function zw_read(string $text): array {
    $out = [];
    if (preg_match_all('/\x{2060}([\x{200B}\x{200C}]{8,})\x{2060}/u', $text, $m)) foreach ($m[1] as $bits) {
        $s = ''; $chars = preg_split('//u', $bits, -1, PREG_SPLIT_NO_EMPTY);
        for ($i = 0; $i + 7 < count($chars); $i += 8) { $b = 0; for ($j = 0; $j < 8; $j++) $b = ($b << 1) | ($chars[$i + $j] === "\u{200C}" ? 1 : 0); $s .= chr($b); }
        if (preg_match(ISSUE_RE, $s, $mm)) $out[] = $mm[0];
    }
    return array_values(array_unique($out));
}
/** نص الختم الظاهر: من يطّلع ومتى. */
function wm_text(string $code = ''): string {
    $u = me(); if (!$u) return '';
    $org = (int) ($u['org_id'] ?? 0) ? (string) val('SELECT name FROM orgs WHERE id=?', [(int) $u['org_id']]) : '';
    return trim(($org !== '' ? $org . ' · ' : '') . $u['name'] . ' · ' . substr((string) $u['mobile'], -4) . ' · ' . date('Y/m/d H:i') . ($code !== '' ? ' · ' . $code : ''));
}
/** ختم مرئي متكرر يغطي الصفحة على الشاشة وعند الطباعة والتصوير. */
function watermark(string $code = ''): string {
    $t = h(wm_text($code)); if ($t === '') return '';
    return '<div class="wm" aria-hidden="true">' . str_repeat('<span>' . $t . '</span>', 40) . '</div>';
}
/** يختم صورة مرفوعة بنص متكرر قبل تقديمها لغير صاحبها. يعيد null إن تعذّر، فتُقدَّم كما هي. */
function stamp_image(string $path, string $mime, string $text): ?string {
    if (!function_exists('imagecreatefromstring') || !in_array($mime, ['image/jpeg', 'image/png'], true)) return null;
    $im = @imagecreatefromstring((string) file_get_contents($path)); if (!$im) return null;
    $w = imagesx($im); $h = imagesy($im); if ($w * $h > 40000000) return null;
    imagealphablending($im, true);
    $font = ROOT . '/app/lib/tcpdf/fonts/dejavusans.ttf'; $ttf = is_file($font) && function_exists('imagettftext');
    $size = max(10, (int) round(min($w, $h) / 38)); $stepY = (int) max(60, $size * 7); $stepX = (int) max(200, $size * strlen($text) * 0.75);
    $dark = imagecolorallocatealpha($im, 0, 0, 0, 96); $light = imagecolorallocatealpha($im, 255, 255, 255, 96);
    for ($y = $stepY / 2, $r = 0; $y < $h + $stepY; $y += $stepY, $r++) for ($x = ($r % 2 ? -$stepX / 2 : 0); $x < $w; $x += $stepX) {
        if ($ttf) { imagettftext($im, $size, 18, (int) $x + 1, (int) $y + 1, $light, $font, $text); imagettftext($im, $size, 18, (int) $x, (int) $y, $dark, $font, $text); }
        else { imagestring($im, 5, (int) $x + 1, (int) $y + 1, $text, $light); imagestring($im, 5, (int) $x, (int) $y, $text, $dark); }
    }
    ob_start(); $mime === 'image/png' ? imagepng($im) : imagejpeg($im, null, 88); $bin = (string) ob_get_clean(); imagedestroy($im);
    return $bin !== '' ? $bin : null;
}
/** يستخرج معرّفات النسخ من ملف: بصمته، ثم ما ضُمّن فيه ظاهرًا أو خفيًّا. */
function issue_scan(string $bin): array {
    $codes = [];
    if (preg_match_all(ISSUE_RE, $bin, $m)) $codes = $m[0];
    if (preg_match_all(ISSUE_RE, str_replace("\0", '', $bin), $m)) $codes = array_merge($codes, $m[0]);
    $codes = array_merge($codes, zw_read($bin));
    if (substr($bin, 0, 2) === 'PK' && class_exists('ZipArchive')) {
        $tmp = tempnam(sys_get_temp_dir(), 'vf'); file_put_contents($tmp, $bin); $z = new ZipArchive();
        if ($z->open($tmp) === true) {
            for ($i = 0; $i < min($z->numFiles, 200); $i++) {
                $st = $z->statIndex($i); if (!$st || $st['size'] > 30000000 || !preg_match('/\.(xml|rels|txt|csv)$/i', $st['name'])) continue;
                $x = (string) $z->getFromIndex($i);
                if (preg_match_all(ISSUE_RE, $x, $m)) $codes = array_merge($codes, $m[0]);
                $codes = array_merge($codes, zw_read($x));
            }
            $z->close();
        }
        @unlink($tmp);
    }
    return array_values(array_unique($codes));
}

/* ───────────── سجل التدقيق المتسلسل ───────────── */
/** بصمة القيد: تشمل محتواه وبصمة القيد السابق، بمفتاح محفوظ في ملف الإعداد لا في القاعدة. */
function audit_hash(string $prev, array $r): string {
    return hash_hmac('sha256', implode("\x1f", [$prev, (int) $r['user_id'], $r['action'], $r['entity'], (int) $r['entity_id'], (string) $r['detail'], $r['ip'], $r['created_at']]), (string) cfg('key', 'athar'));
}
function audit_verify(): array {
    $bad = []; $gaps = 0; $n = 0; $legacy = 0; $seen = ['' => true]; $last = 0; $head = '';
    $st = q('SELECT * FROM audit ORDER BY id');
    while ($r = $st->fetch()) {
        $id = (int) $r['id'];
        if ($r['hash'] === '') { $legacy++; $last = $id; continue; }
        $n++;
        if ($last && $id !== $last + 1) $gaps++;
        if (!hash_equals(audit_hash((string) $r['prev'], $r), (string) $r['hash'])) $bad[] = $id;
        elseif (!isset($seen[$r['prev']])) $bad[] = $id;
        $seen[$r['hash']] = true; $last = $id; $head = (string) $r['hash'];
    }
    return ['ok' => !$bad && !$gaps, 'bad' => $bad, 'gaps' => $gaps, 'count' => $n, 'legacy' => $legacy, 'head' => $head];
}
/** يرسل بصمة آخر قيد إلى بريد خارجي مرة في اليوم، فيبقى شاهد خارج الخادم. */
function audit_anchor(bool $force = false): bool {
    $to = setting('anchor_email'); if ($to === '') return false;
    if (!$force && setting('anchor_day') === date('Y-m-d')) return false;
    set_setting('anchor_day', date('Y-m-d'));
    $r = row('SELECT id, hash, created_at FROM audit WHERE hash<>? ORDER BY id DESC', ['']); if (!$r) return false;
    return send_mail($to, 'بصمة سجل التدقيق ' . date('Y-m-d') . ' · ' . setting('site_name'), "آخر قيد في سجل التدقيق: رقم " . $r['id'] . " بتاريخ " . $r['created_at'] . "\nبصمته: " . $r['hash'] . "\n\nاحفظ هذه الرسالة. إن اختلفت بصمة هذا القيد لاحقًا في صفحة سجل التدقيق فقد عُدّل السجل.");
}

/* ───────────── طابور البريد ───────────── */
function mail_queue(string $to, string $subject, string $body, int $batch = 0, int $delay = 0): void {
    ins('mailq', ['mto' => $to, 'subject' => mb_substr($subject, 0, 200), 'body' => $body, 'batch_id' => $batch, 'tries' => 0, 'send_after' => date('Y-m-d H:i:s', time() + $delay), 'sent_at' => '', 'created_at' => now()]);
}
/** يرسل دفعة من الرسائل المستحقة. يعيد عدد ما بقي مستحقًّا. */
function mail_drain(int $max = 5): int {
    $due = rows("SELECT * FROM mailq WHERE sent_at='' AND tries<3 AND send_after<=? ORDER BY id LIMIT " . (int) $max, [now()]);
    foreach ($due as $m) {
        $ok = send_mail($m['mto'], $m['subject'], (string) $m['body']);
        upd('mailq', $ok ? ['sent_at' => now()] : ['tries' => (int) $m['tries'] + 1], 'id=?', [$m['id']]);
    }
    return (int) val("SELECT COUNT(*) FROM mailq WHERE sent_at='' AND tries<3 AND send_after<=?", [now()]);
}

/* ───────────── الفرز: فردي وجماعي ───────────── */
const SCREEN_TO = ['eligible' => 'مستوفٍ', 'incomplete' => 'مطلوب استكمال', 'ineligible' => 'غير مستوفٍ'];
const BULK_HOLD = 600;   // ثوانٍ يُحجز فيها بريد الفرز الجماعي ليُتاح التراجع
const BULK_UNDO = 1800;  // مهلة التراجع عن دفعة
/** يسجّل نتيجة فرز متقدم ويبلّغه. في الدفعات يُحجز البريد في الطابور ولا يُبلَّغ الفريق عن كل فرد. */
function screen_apply(array $a, string $to, string $note, array $u, int $batch = 0): void {
    $aid = (int) $a['id'];
    upd('applicants', ['status' => $to, 'screen_note' => $note, 'screened_by' => $u['id'], 'screened_at' => now(), 'updated_at' => now()], 'id=?', [$aid]);
    $full = tests_done($aid) >= count(TOOLS);
    $msg = ['eligible' => $full ? 'تأهّل طلبك، ومقاييسك مكتملة. التالي: ترشيحك للفرصة المناسبة.' : 'تأهّل طلبك. أكمل المقاييس الثلاثة لتُرشَّح.', 'incomplete' => 'مطلوب استكمال طلبك: ' . $note, 'ineligible' => 'لم يستوفِ طلبك الشروط: ' . $note][$to];
    if ($batch) $GLOBALS['mail_defer'] = [$batch, BULK_HOLD];
    notify((int) $a['user_id'], 'نتيجة فرز طلبك', $msg, url('me'));
    if (!$batch) stage_notify($aid, (string) $a['status'], $to);
    if ($to === 'eligible') { refresh_applicant($aid, true); if ($full && !$batch) notify_staff('جاهز للمواءمة والترشيح: ' . $a['name'], 'تأهّل ومقاييسه مكتملة.', url('applicant', ['id' => $aid])); }
    $GLOBALS['mail_defer'] = null;
    audit('screen', 'applicant', $aid, $to . ($batch ? ' دفعة ' . $batch : ''));
}
/** يفرز مجموعة دفعة واحدة داخل معاملة واحدة. يعيد [رقم الدفعة، عدد المنفَّذ، عدد المتخطَّى]. */
function screen_bulk(array $ids, string $to, string $note, array $u): array {
    @set_time_limit(300);
    $ids = array_values(array_unique(array_map('intval', $ids))); $done = []; $skip = 0;
    $batch = ins('batches', ['user_id' => $u['id'], 'action' => $to, 'note' => $note, 'items' => '[]', 'n' => 0, 'undone_at' => '', 'created_at' => now()]);
    $pdo = db(); $pdo->beginTransaction();
    try {
        foreach (array_chunk($ids, 400) as $part) foreach (rows('SELECT * FROM applicants WHERE id IN (' . implode(',', $part) . ')') as $a) {
            if (!in_array($a['status'], ['pending', 'incomplete'], true)) { $skip++; continue; }
            $done[] = [(int) $a['id'], $a['status'], (string) $a['screen_note']];
            screen_apply($a, $to, $note, $u, $batch);
        }
        upd('batches', ['items' => json_encode($done), 'n' => count($done)], 'id=?', [$batch]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); q('DELETE FROM batches WHERE id=?', [$batch]); throw $e; }
    audit('screen_bulk', 'batch', $batch, $to . ' ' . count($done));
    if ($to === 'eligible' && $done) notify_staff('فرز جماعي: تأهّل ' . count($done) . ' متقدمًا', 'راجع المؤهَّلين المكتملة مقاييسهم للمواءمة والترشيح.', url('xport', ['st' => ['assessed']]));
    return [$batch, count($done), $skip + count($ids) - count($done) - $skip];
}
/** يتراجع عن دفعة فرز خلال مهلتها: يعيد من لم يتحرك طلبه بعدها، ويحذف بريدها المحجوز. */
function screen_undo(int $batch, array $u): array {
    $b = row('SELECT * FROM batches WHERE id=?', [$batch]);
    if (!$b || $b['undone_at'] !== '') return [0, 0, 'هذه الدفعة غير موجودة أو تُراجِع عنها من قبل.'];
    if (strtotime($b['created_at']) < time() - BULK_UNDO) return [0, 0, 'انقضت مهلة التراجع (' . (int) (BULK_UNDO / 60) . ' دقيقة).'];
    $back = 0; $kept = 0; $pdo = db(); $pdo->beginTransaction();
    foreach (json_decode((string) $b['items'], true) ?: [] as [$id, $old, $oldNote]) {
        $a = row('SELECT id, user_id, status FROM applicants WHERE id=?', [$id]);
        $moved = !$a || !in_array($a['status'], [$b['action'], 'assessed'], true) || (int) val('SELECT COUNT(*) FROM nominations WHERE applicant_id=?', [$id]) > 0;
        if ($moved) { $kept++; continue; }
        upd('applicants', ['status' => $old, 'screen_note' => $oldNote, 'screened_by' => 0, 'screened_at' => '', 'updated_at' => now()], 'id=?', [$id]);
        ins('notifications', ['user_id' => (int) $a['user_id'], 'title' => 'تصحيح: طلبك ما زال قيد الفرز', 'body' => 'أُرسل إليك إشعار بنتيجة الفرز خطأً. تجاهله، وسنبلّغك بالنتيجة حين تصدر.', 'link' => url('me'), 'is_read' => 0, 'created_at' => now()]);
        $back++;
    }
    $del = (int) val("SELECT COUNT(*) FROM mailq WHERE batch_id=? AND sent_at=''", [$batch]); q("DELETE FROM mailq WHERE batch_id=? AND sent_at=''", [$batch]);
    upd('batches', ['undone_at' => now()], 'id=?', [$batch]); $pdo->commit();
    audit('screen_undo', 'batch', $batch, $back . ' أُعيد، ' . $kept . ' بقي');
    return [$back, $kept, 'حُذف من البريد المحجوز ' . $del . ' رسالة.'];
}

/* ───────────── قائمة المستوفين المعروضة للجمعيات ───────────── */
const POOL_NAMES = ['code' => 'رقم مرجعي فقط', 'first' => 'الاسم الأول فقط', 'full' => 'الاسم كاملًا'];
function pool_statuses(): array { return array_merge(['eligible', 'assessed', 'nominated'], setting('pool_pre') === '1' ? ['pending'] : []); }
function pool_label(array $a): string {
    $m = setting('pool_name');
    return $m === 'full' ? $a['name'] : ($m === 'first' ? (explode(' ', trim($a['name']))[0] ?? '') . ' · م-' . (int) $a['id'] : 'متقدم رقم م-' . (int) $a['id']);
}
/** المتقدمون الذين تراهم الجمعيات وفق قواعد مدير المنصة. */
function pool_rows(): array {
    if (setting('pool_on') !== '1') return [];
    $st = pool_statuses(); $w = ['status IN (' . implode(',', array_fill(0, count($st), '?')) . ')']; $p = $st;
    foreach (['pool_places' => 'place', 'pool_quals' => 'qual'] as $k => $col) { $l = setting_list($k); if ($l) { $w[] = $col . ' IN (' . implode(',', array_fill(0, count($l), '?')) . ')'; array_push($p, ...$l); } }
    if (in_array(setting('pool_gender'), ['ذكر', 'أنثى'], true)) { $w[] = 'gender=?'; $p[] = setting('pool_gender'); }
    $out = [];
    foreach (rows('SELECT * FROM applicants WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC', $p) as $a) {
        if ($a['status'] === 'pending' && eligibility_issues($a)) continue;
        if (setting('pool_tests') === '1' && tests_done((int) $a['id']) < count(TOOLS)) continue;
        $out[] = $a;
    }
    return $out;
}

/** لماذا يظهر هذا العدد؟ يوزّع المطابقين لحصر السكن والمؤهل والجنس على أسباب ظهورهم أو غيابهم. */
function pool_explain(): array {
    $w = ["status<>'draft'"]; $p = [];
    foreach (['pool_places' => 'place', 'pool_quals' => 'qual'] as $k => $col) { $l = setting_list($k); if ($l) { $w[] = $col . ' IN (' . implode(',', array_fill(0, count($l), '?')) . ')'; array_push($p, ...$l); } }
    if (in_array(setting('pool_gender'), ['ذكر', 'أنثى'], true)) { $w[] = 'gender=?'; $p[] = setting('pool_gender'); }
    $done = []; foreach (rows('SELECT applicant_id, COUNT(*) AS c FROM assess_results WHERE adopted=1 GROUP BY applicant_id') as $r) $done[(int) $r['applicant_id']] = (int) $r['c'];
    $o = ['المطابقون لحصر السكن والمؤهل والجنس' => 0, 'يظهرون للجمعيات الآن' => 0, 'لم يتمّوا المقاييس الثلاثة' => 0, 'بانتظار الفرز، وخيار «قبل الفرز» مطفأ' => 0, 'بانتظار الفرز، وإجاباتهم لا تطابق شروط الأهلية الحالية' => 0, 'مطلوب منهم استكمال' => 0, 'غير مستوفين بقرار الفرز' => 0, 'في مرحلة القبول المبدئي أو المقابلة أو القبول' => 0, 'منسحبون' => 0];
    $pre = setting('pool_pre') === '1'; $tests = setting('pool_tests') === '1'; $why = [];
    foreach (rows('SELECT * FROM applicants WHERE ' . implode(' AND ', $w), $p) as $a) {
        $o['المطابقون لحصر السكن والمؤهل والجنس']++; $st = $a['status'];
        if ($tests && ($done[(int) $a['id']] ?? 0) < count(TOOLS)) { $o['لم يتمّوا المقاييس الثلاثة']++; continue; }
        if ($st === 'pending') {
            if (!$pre) { $o['بانتظار الفرز، وخيار «قبل الفرز» مطفأ']++; continue; }
            $iss = eligibility_issues($a); if ($iss) { $o['بانتظار الفرز، وإجاباتهم لا تطابق شروط الأهلية الحالية']++; foreach ($iss as $i) $why[$i] = ($why[$i] ?? 0) + 1; continue; }
            $o['يظهرون للجمعيات الآن']++;
        } elseif (in_array($st, ['eligible', 'assessed', 'nominated'], true)) $o['يظهرون للجمعيات الآن']++;
        elseif ($st === 'incomplete') $o['مطلوب منهم استكمال']++;
        elseif ($st === 'ineligible') $o['غير مستوفين بقرار الفرز']++;
        elseif ($st === 'withdrawn') $o['منسحبون']++;
        else $o['في مرحلة القبول المبدئي أو المقابلة أو القبول']++;
    }
    arsort($why);
    return [$o, $why];
}

/**
 * مهام تُنفَّذ مرة واحدة بعد الترقية، بطلب مدير المنصة.
 * 1.4.1: متقدمو عيون الجواء الذين أتمّوا المقاييس الثلاثة وحالتهم «بانتظار الفرز» يُسجَّلون «مستوفٍ» دفعة واحدة.
 * تُسجَّل دفعةَ فرز عادية: يُبلَّغ بها المتقدمون، وتظهر في سجل التدقيق، ويُتاح التراجع عنها في مهلته.
 */
function upgrade_tasks(): void {
    if (setting('task_uyun_eligible') !== '') return;
    set_setting('task_uyun_eligible', 'started ' . now());
    $admin = row("SELECT * FROM users WHERE urole='admin' AND active=1 ORDER BY id"); if (!$admin) return;
    $ids = array_column(rows("SELECT a.id FROM applicants a WHERE a.status='pending' AND a.place='عيون الجواء' AND (SELECT COUNT(*) FROM assess_results r WHERE r.applicant_id=a.id AND r.adopted=1)>=" . count(TOOLS)), 'id');
    if (!$ids) { set_setting('task_uyun_eligible', 'done 0 ' . now()); return; }
    [$batch, $done] = screen_bulk($ids, 'eligible', '', $admin);
    set_setting('task_uyun_eligible', 'done ' . $done . ' batch ' . $batch . ' ' . now());
}
