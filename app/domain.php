<?php
/**
 * منصة أثر — قواعد العمل: القوائم والحالات، مخطط القاعدة، المواءمة، المقاييس، وشبكة المربعات التسعة.
 */
declare(strict_types=1);

/* ───────────── القوائم والحالات ───────────── */
const QUALS = ['ثانوية عامة', 'دبلوم', 'بكالوريوس', 'ماجستير', 'دكتوراه'];
const QUAL_SCORE = ['ثانوية عامة' => 40, 'دبلوم' => 60, 'بكالوريوس' => 80, 'ماجستير' => 92, 'دكتوراه' => 100];
const WORK_TYPES = ['دوام كامل', 'دوام جزئي', 'عن بعد', 'مرن'];
const SECTIONS = ['any' => 'غير مخصص', 'men' => 'قسم رجالي', 'women' => 'قسم نسائي'];
const APP_STATUS = [
    'draft' => ['طلب غير مكتمل', 1, 'warn'], 'pending' => ['بانتظار الفرز', 1, ''], 'incomplete' => ['مطلوب استكمال', 1, 'warn'],
    'ineligible' => ['غير مستوفٍ', 1, 'bad'], 'eligible' => ['بانتظار نتائج المقاييس', 2, ''], 'assessed' => ['نتائج معتمدة', 2, 'ok'],
    'nominated' => ['مرشَّح', 2, 'ok'], 'prelim' => ['قبول مبدئي', 3, 'ok'], 'interview' => ['مقابلة مجدولة', 3, 'ok'],
    'evaluated' => ['مقابلة مقيَّمة', 3, 'ok'], 'accepted' => ['مقبول', 3, 'ok'], 'withdrawn' => ['منسحب', 1, 'bad'],
];
const NOM_STATUS = [
    'proposed' => ['بانتظار موافقة المتقدم', ''], 'sent' => ['بانتظار رد الجمعية', ''], 'prelim' => ['قبول مبدئي', 'ok'],
    'interview' => ['مقابلة مجدولة', 'ok'], 'evaluated' => ['مقابلة مقيَّمة', 'ok'], 'accepted' => ['مقبول', 'ok'],
    'rejected' => ['معتذَر عنه', 'bad'], 'org_declined' => ['اعتذرت الجمعية', 'bad'], 'app_declined' => ['اعتذر المتقدم', 'bad'],
    'expired' => ['انتهت المهلة', 'warn'], 'closed' => ['أُغلق لقبوله في جهة أخرى', 'warn'],
];
const NOM_ACTIVE = ['proposed', 'sent', 'prelim', 'interview', 'evaluated'];
const OPP_STATUS = ['draft' => ['مسودة', 'warn'], 'pending' => ['بانتظار الاعتماد', ''], 'open' => ['منشورة', 'ok'], 'filled' => ['مكتملة العدد', 'ok'], 'closed' => ['مغلقة', 'bad']];
const ORG_STATUS = ['pending' => ['طلب تسجيل', ''], 'approved' => ['معتمدة', 'ok'], 'suspended' => ['موقوفة', 'bad']];
const STAGES = [1 => 'التسجيل والأهلية', 2 => 'التقييم المهني والمواءمة', 3 => 'المقابلة والقبول', 4 => 'الاتفاقيات', 5 => 'التدريب', 6 => 'التوظيف والاستقرار'];

const TOOLS = [
    'holland' => ['name' => 'مقياس هولاند', 'what' => 'الميول المهنية', 'dims' => ['R' => 'العملي', 'I' => 'الباحث', 'A' => 'الفني', 'S' => 'الاجتماعي', 'E' => 'المبادر', 'C' => 'الإداري'], 'items' => 30, 'max' => 10, 'top' => 3],
    'disc' => ['name' => 'مقياس دسك', 'what' => 'النمط السلوكي', 'dims' => ['D' => 'القيادة', 'I' => 'التأثير', 'S' => 'الثبات', 'C' => 'الامتثال'], 'items' => 44, 'max' => 5, 'top' => 2],
    'herrmann' => ['name' => 'مقياس هيرمان', 'what' => 'أنماط التفكير', 'dims' => ['A' => 'التحليلي', 'B' => 'التنظيمي', 'C' => 'التواصلي', 'D' => 'الإبداعي'], 'items' => 56, 'max' => 1, 'top' => 2],
];

const DEFAULTS = [
    'site_name' => 'منصة أثر',
    'pool_on' => '0', 'pool_pre' => '0', 'pool_tests' => '0', 'pool_places' => '', 'pool_quals' => '', 'pool_gender' => '', 'pool_name' => 'code', 'pool_contact' => '0', 'pool_cap' => '30', 'link_days' => '14', 'anchor_email' => '', 'anchor_day' => '',
    'gt_on' => '1', 'intake' => 'open', 'intake_from' => '', 'intake_until' => '', 'intake_msg' => '', 'admin_results' => '1',
    'owner_name' => 'مؤسسة المجمع للخدمة المجتمعية بمحافظة عيون الجواء',
    'program_name' => 'برنامج التدريب المبتدئ بالتوظيف',
    'signer_name' => '', 'signer_title' => 'مدير البرنامج',
    'places' => "عيون الجواء\nبريدة\nعنيزة\nالرس\nالبكيرية\nالبدائع\nالمذنب\nرياض الخبراء\nالأسياح\nالنبهانية\nالشماسية\nعقلة الصقور\nضرية\nخارج منطقة القصيم",
    'fields' => "إدارة وسكرتارية\nمالية ومحاسبة\nتنمية موارد مالية\nبرامج ومشاريع\nتعليم وتدريب\nاتصال وإعلام\nتقنية معلومات\nخدمة مستفيدين\nموارد بشرية وتطوع",
    'criteria' => "الحضور والمظهر\nالتواصل واللغة\nالدافعية والجدية\nالمعرفة بالقطاع غير الربحي\nالمهارات المرتبطة بالوظيفة\nالالتزام والانضباط",
    'w_geo' => '25', 'w_qual' => '25', 'w_pref' => '20', 'w_assess' => '20', 'w_skill' => '10',
    'sla_screen' => '5', 'sla_org' => '5', 'sla_consent' => '3', 'max_noms' => '3',
    'box_lo' => '50', 'box_hi' => '75',
    'partners' => "المركز الوطني لتنمية القطاع غير الربحي\nصندوق تنمية الموارد البشرية (هدف)\nالأكاديمية الوطنية للقطاع غير الربحي\nمجلس الجمعيات الأهلية",
    'upload_mb' => '5', 'mail_on' => '0', 'mail_from' => '', 'smtp_host' => 'smtp.hostinger.com', 'smtp_port' => '465', 'smtp_pass' => '',
    'elig_saudi' => '1', 'elig_age' => '18', 'elig_gosi' => '1', 'elig_cr' => '1', 'elig_hadaf' => '1',
    'form_herrmann' => '', 'form_disc' => '', 'form_holland' => '',
    'src_herrmann' => '', 'src_disc' => '', 'src_holland' => '',
    'key_holland' => "R: 2,7,11,18,23\nI: 8,9,16,26,29\nA: 1,3,12,15,19\nS: 6,13,14,20,24\nE: 4,10,17,27,28\nC: 5,21,22,25,30",
    'key_disc' => "D: 1,5,9,13,17,21,25,29,33,37,41\nI: 2,6,10,14,18,22,26,30,34,38,42\nS: 3,7,11,15,19,23,27,31,35,39,43\nC: 4,8,12,16,20,24,28,32,36,40,44",
    'key_herrmann' => "A: 1,3,9,13,17,22,26,29,37,38,46,50,51,56\nB: 6,10,15,18,20,23,27,34,35,39,42,44,47,53\nC: 2,4,7,11,19,21,24,28,30,32,43,49,52,55\nD: 5,8,12,14,16,25,31,33,36,40,41,45,48,54",
    'sup_name' => 'خالد بن سليمان الوشمي', 'sup_title' => 'مشرف مؤسسة المجمع للخدمة المجتمعية',
    'fit_map' => '{"إدارة وسكرتارية":{"holland":"C","disc":"C","herrmann":"B"},"مالية ومحاسبة":{"holland":"C,I","disc":"C","herrmann":"A,B"},"تنمية موارد مالية":{"holland":"E,S","disc":"I,D","herrmann":"C,D"},"برامج ومشاريع":{"holland":"E,S","disc":"D","herrmann":"B,D"},"تعليم وتدريب":{"holland":"S","disc":"S,I","herrmann":"C"},"اتصال وإعلام":{"holland":"A,E","disc":"I","herrmann":"D,C"},"تقنية معلومات":{"holland":"I,R","disc":"C","herrmann":"A"},"خدمة مستفيدين":{"holland":"S","disc":"S","herrmann":"C"},"موارد بشرية وتطوع":{"holland":"S,E","disc":"I,S","herrmann":"C,B"}}',
    'hook_token' => '', 'privacy' => "تجمع المنصة بياناتك لغرض واحد: ترشيحك لفرص برنامج التدريب المبتدئ بالتوظيف ومتابعة رحلتك فيه.\nيطّلع على بياناتك فريق البرنامج. والجمعيات لا ترى اسمك ولا بيانات تواصلك إلا بعد موافقتك على الترشيح وقبولها المبدئي.\nلك أن تطلب تصحيح بياناتك أو حذفها من فريق البرنامج.",
];

/* ───────────── مخطط القاعدة ───────────── */
function schema(): array {
    return [
        'users' => 'id PK, urole S20, name S150, mobile S15, email S150, pass S255, org_id INT, applicant_id INT, active INT, last_login S19, created_at S19',
        'orgs' => 'id PK, name S200, specialty S150, place S80, scope S200, license_no S50, license_end S10, chair_name S150, chair_mobile S15, ceo_name S150, ceo_mobile S15, rec_name S150, rec_email S150, rec_mobile S15, seats INT, academy_seats INT, academy_agreement S20, notes TEXT, ref_code S20, status S20, created_at S19, approved_at S19, gt_key S40, gt_off INT',
        'applicants' => 'id PK, user_id INT, name S150, name_norm S150, gender S10, birth S10, nationality S30, mobile S15, email S150, place S80, qual S30, major S150, school S150, grad_year INT, gpa REAL, gpa_scale INT, exp_years INT, exp_text TEXT, skills TEXT, prefs TEXT, gosi INT, cr INT, hadaf INT, jadarat INT, track S10, source_org_id INT, cohort S40, status S20, screen_note TEXT, screened_by INT, screened_at S19, consent_at S19, submitted_at S19, created_at S19, updated_at S19',
        'files' => 'id PK, owner S20, owner_id INT, kind S20, orig_name S150, disk_name S120, mime S60, size INT, user_id INT, created_at S19',
        'opportunities' => 'id PK, org_id INT, title S150, field S80, seats INT, min_qual S30, majors S255, skills TEXT, tasks TEXT, work_type S40, salary S60, terms TEXT, place S80, section S20, supervisor S150, closes_at S10, status S20, created_at S19',
        'nominations' => 'id PK, applicant_id INT, opp_id INT, org_id INT, score REAL, detail TEXT, status S20, note TEXT, decline_reason S255, created_by INT, created_at S19, consent_at S19, sent_at S19, org_at S19, interview_at S16, interview_place S200, decided_at S19, updated_at S19',
        'interviews' => 'id PK, nomination_id INT, scores TEXT, total REAL, recommend S20, notes TEXT, evaluator S150, user_id INT, created_at S19',
        'assess_results' => 'id PK, applicant_id INT, tool S20, taken_at S19, scores TEXT, top S20, source S20, raw_hash S64, adopted INT, pinned INT, ident_email S150, ident_name S150, ident_mobile S15, match_how S20, review INT, created_at S19, meta TEXT',
        'assess_drafts' => 'id PK, applicant_id INT, tool S20, answers TEXT, secs INT, started_at S19, updated_at S19',
        'notifications' => 'id PK, user_id INT, title S200, body TEXT, link S255, is_read INT, created_at S19',
        'audit' => 'id PK, user_id INT, action S60, entity S40, entity_id INT, detail TEXT, ip S45, created_at S19, prev S64, hash S64',
        'issues' => 'id PK, code S20, kind S20, user_id INT, org_id INT, entity S40, entity_id INT, filename S200, sha256 S64, size INT, detail TEXT, ip S45, created_at S19',
        'interests' => 'id PK, org_id INT, applicant_id INT, opp_id INT, note TEXT, user_id INT, created_at S19',
        'reveals' => 'id PK, org_id INT, applicant_id INT, user_id INT, created_at S19',
        'mailq' => 'id PK, mto S150, subject S200, body TEXT, batch_id INT, tries INT, send_after S19, sent_at S19, created_at S19',
        'batches' => 'id PK, user_id INT, action S20, note TEXT, items TEXT, n INT, undone_at S19, created_at S19',
        'settings' => 'id PK, k S80, v TEXT',
        'attempts' => 'id PK, ident S150, ip S45, ok INT, created_at S19',
        'jobs' => 'id PK, org_id INT, title S150, occupation S150, ctype S20, field S80, place S80, work_mode S40, hours S150, duration S100, seats INT, min_qual S30, exp_years INT, skills TEXT, tasks TEXT, benefits TEXT, pay S100, terms TEXT, closes_at S10, nodisc_at S19, status S20, created_at S19, published_at S19',
        'job_apps' => 'id PK, job_id INT, org_id INT, ref S20, name S150, mobile S15, email S150, place S80, qual S30, major S150, exp_years INT, about TEXT, status S20, note TEXT, interview_at S16, interview_mode S20, interview_mins INT, interview_place S200, invited_at S19, decided_at S19, user_id INT, consent_at S19, created_at S19, updated_at S19',
        'gt_people' => 'id PK, org_id INT, name S150, name_norm S150, email S150, kind S20, tok S64, consent_at S19, done_at S19, mailed_at S19, ip S45, created_at S19, updated_at S19',
        'gt_results' => 'id PK, person_id INT, tool S20, taken_at S19, scores TEXT, top S20, meta TEXT, created_at S19',
        'gt_drafts' => 'id PK, person_id INT, tool S20, answers TEXT, secs INT, started_at S19, updated_at S19',
        'docs' => 'id PK, kind S40, yr INT, seq INT, ref S60, entity S40, entity_id INT, user_id INT, created_at S19',
    ];
}
const INDEXES = [
    'users' => ['mobile', 'email'], 'applicants' => ['user_id', 'status', 'email', 'mobile', 'name_norm'], 'files' => ['owner_id'], 'issues' => ['code', 'sha256'], 'interests' => ['org_id', 'applicant_id'], 'reveals' => ['org_id', 'applicant_id'], 'mailq' => ['sent_at'],
    'opportunities' => ['org_id', 'status'], 'nominations' => ['applicant_id', 'opp_id', 'org_id', 'status'], 'interviews' => ['nomination_id'],
    'assess_results' => ['applicant_id', 'raw_hash'], 'assess_drafts' => ['applicant_id'], 'notifications' => ['user_id'], 'settings' => ['k'], 'attempts' => ['ident'], 'docs' => ['entity_id'], 'jobs' => ['org_id', 'status'], 'job_apps' => ['job_id', 'org_id', 'ref'],
    'gt_people' => ['org_id', 'tok', 'email'], 'gt_results' => ['person_id'], 'gt_drafts' => ['person_id'], 'orgs' => ['gt_key'],
];
function col_ddl(string $def, bool $mysql): string {
    [$name, $type] = explode(' ', trim($def), 2);
    if ($type === 'PK') return $name . ($mysql ? ' INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : ' INTEGER PRIMARY KEY AUTOINCREMENT');
    if ($type === 'INT') return $name . ($mysql ? ' INT NOT NULL DEFAULT 0' : ' INTEGER NOT NULL DEFAULT 0');
    if ($type === 'REAL') return $name . ($mysql ? ' DOUBLE NULL' : ' REAL NULL');
    if ($type === 'TEXT') return $name . ($mysql ? ' MEDIUMTEXT NULL' : ' TEXT NULL');
    $n = (int) substr($type, 1);
    return $name . ($mysql ? " VARCHAR($n) NOT NULL DEFAULT ''" : " TEXT NOT NULL DEFAULT ''");
}
/** ينشئ الجداول الناقصة ويضيف الأعمدة الجديدة. آمن عند التكرار. */
function migrate(PDO $pdo, bool $mysql): void {
    foreach (schema() as $t => $cols) {
        $defs = array_map(fn($c) => col_ddl($c, $mysql), explode(',', $cols));
        $pdo->exec('CREATE TABLE IF NOT EXISTS ' . $t . ' (' . implode(', ', $defs) . ')' . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
        $have = $mysql ? array_column($pdo->query('SHOW COLUMNS FROM ' . $t)->fetchAll(PDO::FETCH_ASSOC), 'Field')
                       : array_column($pdo->query('PRAGMA table_info(' . $t . ')')->fetchAll(PDO::FETCH_ASSOC), 'name');
        foreach (explode(',', $cols) as $i => $c) {
            $name = explode(' ', trim($c))[0];
            if (!in_array($name, $have, true)) $pdo->exec('ALTER TABLE ' . $t . ' ADD COLUMN ' . $defs[$i]);
        }
        foreach (INDEXES[$t] ?? [] as $col) {
            $ix = 'ix_' . $t . '_' . $col;
            try {
                if ($mysql) {
                    $ex = $pdo->query("SHOW INDEX FROM $t WHERE Key_name=" . $pdo->quote($ix))->fetch();
                    if (!$ex) $pdo->exec("CREATE INDEX $ix ON $t ($col)");
                } else $pdo->exec("CREATE INDEX IF NOT EXISTS $ix ON $t ($col)");
            } catch (Throwable $e) { /* الفهرس تحسين لا شرط */ }
        }
    }
}

/* ───────────── المتقدم ───────────── */
function app_status_label(string $s): string { return APP_STATUS[$s][0] ?? $s; }
function app_badge(string $s): string { return badge(APP_STATUS[$s][0] ?? $s, APP_STATUS[$s][2] ?? ''); }
function age_of(string $birth): int { $t = strtotime($birth); return $t ? (int) floor((time() - $t) / 31557600) : 0; }
function prefs_of(array $a): array { return array_values(array_filter(array_map('trim', explode('،', (string) $a['prefs'])), 'strlen')); }
/** يتحقق من شروط الأهلية. يعيد قائمة الأسباب المانعة، وفارغة إن استوفى. */
function eligibility_issues(array $d): array {
    $r = [];
    if (setting('elig_saudi') === '1' && ($d['nationality'] ?? '') !== 'سعودي') $r[] = 'البرنامج للسعوديين.';
    $min = (int) setting('elig_age');
    if ($min > 0 && age_of((string) ($d['birth'] ?? '')) < $min) $r[] = 'يشترط أن يكون العمر ' . $min . ' سنة فأكثر.';
    if (!in_array($d['qual'] ?? '', QUALS, true)) $r[] = 'يشترط الحصول على الثانوية العامة أو أعلى.';
    if (setting('elig_gosi') === '1' && (int) ($d['gosi'] ?? 0) === 1) $r[] = 'يشترط ألا تكون مسجلًا في التأمينات الاجتماعية.';
    if (setting('elig_cr') === '1' && (int) ($d['cr'] ?? 0) === 1) $r[] = 'يشترط ألا تملك سجلًا تجاريًا.';
    if (setting('elig_hadaf') === '1' && (int) ($d['hadaf'] ?? 0) === 1) $r[] = 'يشترط ألا يكون قد سبق دعمك من صندوق تنمية الموارد البشرية (هدف) في التدريب أو الدراسة. والاستفادة من «تمهير» لا تمنع التقديم.';
    return $r;
}
/** الحالات التي تُفتح فيها المقاييس للمتقدم: من إرسال الطلب فصاعدًا، بالتوازي مع الفرز. */
const TEST_OPEN = ['pending', 'incomplete', 'eligible', 'assessed', 'nominated', 'prelim', 'interview', 'evaluated', 'accepted'];
/** تُحجب نتائج المقاييس عن فريق البرنامج حتى يصدر قرار الفرز، كي لا تؤثر فيه. */
function results_hidden(string $status): bool { return in_array($status, ['pending', 'incomplete'], true); }
function tests_done(int $aid): int { return (int) val('SELECT COUNT(DISTINCT tool) FROM assess_results WHERE applicant_id=? AND adopted=1', [$aid]); }
/** المرحلة الفعلية للحالة: القبول يفتح مرحلة الاتفاقيات. */
function stage_of(string $status): int { return $status === 'draft' ? 0 : ($status === 'accepted' ? 4 : (APP_STATUS[$status][1] ?? 1)); }
/** إشعار موحد عند تغير حالة المتقدم: نهاية كل مرحلة وبداية التالية. */
function stage_notify(int $aid, string $old, string $new): void {
    if ($old === $new || in_array($new, ['withdrawn', 'ineligible', 'incomplete'], true)) return;
    $a = row('SELECT user_id, name FROM applicants WHERE id=?', [$aid]);
    if (!$a) return;
    $link = url('applicant', ['id' => $aid]);
    $full = tests_done($aid) >= count(TOOLS);
    if ($new === 'assessed' && stage_of($old) === 2) {
        notify((int) $a['user_id'], 'اكتملت مقاييسك المهنية الثلاثة', 'التالي: ترشيحك للفرصة المناسبة.', url('me'));
        notify_staff('اكتملت مقاييس: ' . $a['name'], 'جاهز للمواءمة والترشيح.', $link);
    }
    $s0 = stage_of($old); $s1 = stage_of($new);
    if ($s1 <= $s0) return;
    $done = $s0 > 0 ? 'اكتملت مرحلة «' . STAGES[$s0] . '» وبدأت ' : 'بدأت ';
    $msg = $done . 'مرحلة «' . STAGES[$s1] . '»';
    $todo = [1 => 'طلبك لدى فريق البرنامج للفرز. لا تنتظر النتيجة: ابدأ الآن مقاييسك المهنية الثلاثة.', 2 => $full ? 'مقاييسك مكتملة. التالي: ترشيحك للفرصة المناسبة.' : 'المطلوب الآن: إكمال المقاييس المهنية الثلاثة.', 3 => 'تابع موعد المقابلة في ترشيحاتك.', 4 => 'سيتواصل معك فريق البرنامج لاستكمال الاتفاقية.'];
    notify((int) $a['user_id'], $msg, $todo[$s1] ?? '', url('me'));
    notify_staff($a['name'] . ': ' . $msg, '', $link);
}
/** يعيد حساب حالة المتقدم من ترشيحاته ونتائجه. لا يمس حالات المرحلة الأولى ولا الانسحاب. */
function refresh_applicant(int $id, bool $quiet = false): void {
    $a = row('SELECT id, status FROM applicants WHERE id=?', [$id]);
    if (!$a || in_array($a['status'], ['draft', 'pending', 'incomplete', 'ineligible', 'withdrawn'], true)) return;
    $st = array_column(rows('SELECT DISTINCT status FROM nominations WHERE applicant_id=?', [$id]), 'status');
    $new = 'eligible';
    foreach (['accepted', 'evaluated', 'interview', 'prelim'] as $s) if (in_array($s, $st, true)) { $new = $s; break; }
    if ($new === 'eligible') {
        if (array_intersect(['proposed', 'sent'], $st)) $new = 'nominated';
        elseif (tests_done($id) >= count(TOOLS)) $new = 'assessed';
    }
    if ($new !== $a['status']) {
        upd('applicants', ['status' => $new, 'updated_at' => now()], 'id=?', [$id]);
        if (!$quiet) stage_notify($id, $a['status'], $new);
    }
}

/* ───────────── المقاييس ───────────── */
function parse_key(string $text): array {
    $k = [];
    foreach (preg_split('/\R/u', ar_digits($text)) ?: [] as $line) {
        if (!preg_match('/^\s*([A-Za-z])\s*[:：]\s*(.+)$/u', $line, $m)) continue;
        $items = [];
        foreach (preg_split('/[\s,،]+/u', trim($m[2])) ?: [] as $part) {
            if (preg_match('/^(\d+)-(\d+)$/', $part, $r)) { for ($i = (int) $r[1]; $i <= (int) $r[2]; $i++) $items[] = $i; }
            elseif (ctype_digit($part)) $items[] = (int) $part;
        }
        $k[strtoupper($m[1])] = $items;
    }
    return $k;
}
function answer_value(string $v, int $max): float {
    $v = trim(ar_digits($v));
    if ($v === 'نعم' || mb_strtolower($v) === 'yes') return 1.0;
    if ($v === 'لا' || mb_strtolower($v) === 'no' || $v === '') return 0.0;
    return max(0.0, min((float) $max, (float) $v));
}
/** يحسب مجموع كل نمط من الإجابات الخام بحسب مفتاح التصحيح. */
function score_answers(string $tool, array $answers): ?array {
    $key = parse_key(setting('key_' . $tool));
    $dims = array_keys(TOOLS[$tool]['dims']);
    if (array_diff($dims, array_keys($key))) return null;
    $s = [];
    foreach ($dims as $d) { $s[$d] = 0.0; foreach ($key[$d] as $i) $s[$d] += answer_value((string) ($answers[$i - 1] ?? ''), TOOLS[$tool]['max']); }
    return $s;
}
function top_code(string $tool, array $scores): string { arsort($scores); return implode('', array_slice(array_keys($scores), 0, TOOLS[$tool]['top'])); }
function dim_max(string $tool): array {
    $key = parse_key(setting('key_' . $tool)); $m = [];
    foreach (array_keys(TOOLS[$tool]['dims']) as $d) $m[$d] = max(1, count($key[$d] ?? []) * TOOLS[$tool]['max']);
    return $m;
}
/** يطابق صاحب النتيجة بمتقدم: بالبريد، ثم الجوال، ثم الاسم المطابق، ثم الاسم المقارب. */
function match_applicant(string $email, string $mobile, string $name): array {
    if ($email !== '' && ($id = val('SELECT id FROM applicants WHERE email=? ORDER BY id DESC', [$email]))) return [(int) $id, 'email', 0];
    if ($mobile !== '' && ($id = val('SELECT id FROM applicants WHERE mobile=? ORDER BY id DESC', [$mobile]))) return [(int) $id, 'mobile', 0];
    $n = norm_name($name);
    if ($n !== '' && count(explode(' ', $n)) >= 2) {
        $ex = rows('SELECT id FROM applicants WHERE name_norm=?', [$n]);
        if (count($ex) === 1) return [(int) $ex[0]['id'], 'name', 0];
        $first = explode(' ', $n)[0];
        $best = 0.0; $bid = 0; $ties = 0;
        foreach (rows('SELECT id, name_norm FROM applicants WHERE name_norm LIKE ?', [$first . '%']) as $c) {
            $s = name_sim($n, $c['name_norm']);
            if ($s > $best) { $best = $s; $bid = (int) $c['id']; $ties = 1; } elseif ($s === $best) $ties++;
        }
        if ($best >= 0.66 && $ties === 1) return [$bid, 'fuzzy', 1];
    }
    return [0, '', 0];
}
const MATCH_HOW = ['email' => 'البريد', 'mobile' => 'الجوال', 'name' => 'الاسم مطابق', 'fuzzy' => 'اسم مقارب', 'manual' => 'ربط يدوي', 'account' => 'داخل المنصة', '' => 'غير مطابق'];
/** يعتمد أحدث محاولة لكل مقياس ما لم يثبّت المنسق محاولة بعينها. */
function readopt(int $applicant_id, string $tool): void {
    if (!$applicant_id) return;
    if (!val('SELECT COUNT(*) FROM assess_results WHERE applicant_id=? AND tool=? AND adopted=1 AND pinned=1', [$applicant_id, $tool])) {
        upd('assess_results', ['adopted' => 0], 'applicant_id=? AND tool=?', [$applicant_id, $tool]);
        $last = val('SELECT id FROM assess_results WHERE applicant_id=? AND tool=? ORDER BY taken_at DESC, id DESC', [$applicant_id, $tool]);
        if ($last) upd('assess_results', ['adopted' => 1], 'id=?', [(int) $last]);
    }
    refresh_applicant($applicant_id);
}
/** يسجّل نتيجة واردة. يعيد: new أو dup أو bad. */
function ingest_result(string $tool, array $ident, string $taken_at, array $payload, string $source): string {
    if (!isset(TOOLS[$tool])) return 'bad';
    $dims = array_keys(TOOLS[$tool]['dims']);
    if (isset($payload['scores'])) {
        $scores = [];
        foreach ($dims as $d) { if (!isset($payload['scores'][$d])) return 'bad'; $scores[$d] = (float) ar_digits((string) $payload['scores'][$d]); }
    } else {
        $ans = array_values($payload['answers'] ?? []);
        if (count($ans) < TOOLS[$tool]['items']) return 'bad';
        $scores = score_answers($tool, $ans);
        if ($scores === null) return 'bad';
    }
    $email = norm_email((string) ($ident['email'] ?? '')); $mobile = norm_mobile((string) ($ident['mobile'] ?? '')); $name = clean((string) ($ident['name'] ?? ''), 150);
    if ($email === '' && $mobile === '' && $name === '') return 'bad';
    $t = strtotime($taken_at); $taken = $t ? date('Y-m-d H:i:s', $t) : now();
    $hash = hash('sha256', $tool . '|' . $email . '|' . $mobile . '|' . norm_name($name) . '|' . ($t ? $taken : '') . '|' . json_encode($scores));
    if (val('SELECT COUNT(*) FROM assess_results WHERE tool=? AND raw_hash=?', [$tool, $hash])) return 'dup';
    [$aid, $how, $review] = match_applicant($email, $mobile, $name);
    ins('assess_results', ['applicant_id' => $aid, 'tool' => $tool, 'taken_at' => $taken, 'scores' => json_encode($scores), 'top' => top_code($tool, $scores), 'source' => $source, 'raw_hash' => $hash, 'adopted' => 0, 'pinned' => 0, 'ident_email' => $email, 'ident_name' => $name, 'ident_mobile' => $mobile, 'match_how' => $how, 'review' => $review, 'created_at' => now()]);
    if ($aid) {
        readopt($aid, $tool);
        $uid = (int) val('SELECT user_id FROM applicants WHERE id=?', [$aid]);
        notify($uid, 'وصلت نتيجتك في ' . TOOLS[$tool]['name'], '', 'index.php?p=me');
    }
    return 'new';
}
/** سكربت جاهز يلصقه مالك النموذج في محرر Apps Script ليصل كل رد إلى المنصة فور إرساله. */
function form_script(string $tool, string $hook): string {
    return str_replace('__HOOK__', $hook, <<<'JS'
const HOOK = '__HOOK__';
function setup() {
  const form = FormApp.getActiveForm();
  ScriptApp.getProjectTriggers().forEach(t => ScriptApp.deleteTrigger(t));
  ScriptApp.newTrigger('send').forForm(form).onFormSubmit().create();
}
function send(e) {
  const data = { email: e.response.getRespondentEmail() || '', name: '', mobile: '', time: '', answers: [] };
  const skip = [FormApp.ItemType.PAGE_BREAK, FormApp.ItemType.SECTION_HEADER, FormApp.ItemType.IMAGE, FormApp.ItemType.VIDEO];
  FormApp.getActiveForm().getItems().forEach(item => {
    if (skip.indexOf(item.getType()) > -1) return;
    const r = e.response.getResponseForItem(item);
    const v = r ? r.getResponse() : '';
    const title = item.getTitle();
    if (/mail|بريد|ايميل|إيميل/i.test(title)) data.email = String(v);
    else if (/جوال|هاتف|mobile|phone/i.test(title)) data.mobile = String(v);
    else if (/اسم|name/i.test(title)) data.name = String(v);
    else if (/هوي|سجل مدني|العمر|الجنس|المؤهل|التخصص|المدينة/.test(title)) return;
    else if (item.getType() === FormApp.ItemType.GRID) item.asGridItem().getRows().forEach((x, i) => data.answers.push(String((v && v[i]) || '')));
    else data.answers.push(String(v));
  });
  UrlFetchApp.fetch(HOOK, { method: 'post', contentType: 'application/json', payload: JSON.stringify(data) });
}
JS);
}
function parse_time(string $s): string {
    $s = trim(ar_digits($s));
    $pm = (bool) preg_match('/(م|PM)\b/iu', $s); $am = (bool) preg_match('/(ص|AM)\b/iu', $s);
    $s2 = trim(preg_replace('/(GMT.*|ص|م|AM|PM)/iu', '', $s) ?? $s);
    $t = strtotime($s2);
    if (!$t && preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})\s+(\d{1,2}):(\d{2})(?::(\d{2}))?~', $s2, $m)) $t = mktime((int) $m[4], (int) $m[5], (int) ($m[6] ?? 0), (int) $m[2], (int) $m[1], (int) $m[3]);
    if (!$t) return '';
    $h = (int) date('G', $t);
    if ($pm && $h < 12) $t += 43200; elseif ($am && $h === 12) $t -= 43200;
    return date('Y-m-d H:i:s', $t);
}
/** يستورد نتائج مقياس من نص CSV: يتعرّف أعمدة التعريف من عناوينها، وما بقي إجابات أو مجاميع. */
function import_csv(string $tool, string $csv, string $source): array {
    $out = ['new' => 0, 'dup' => 0, 'bad' => 0, 'rows' => 0];
    $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
    $fh = fopen('php://temp', 'r+'); fwrite($fh, $csv); rewind($fh);
    $head = fgetcsv($fh, null, ',', '"', '');
    if (!$head) return $out;
    $idc = ['email' => -1, 'name' => -1, 'mobile' => -1, 'time' => -1]; $skip = [];
    foreach ($head as $i => $hname) {
        $x = mb_strtolower(trim((string) $hname));
        if ($idc['time'] < 0 && preg_match('/timestamp|طابع|وقت|التاريخ/u', $x)) { $idc['time'] = $i; $skip[] = $i; }
        elseif ($idc['email'] < 0 && preg_match('/mail|بريد|ايميل|إيميل/u', $x)) { $idc['email'] = $i; $skip[] = $i; }
        elseif ($idc['mobile'] < 0 && preg_match('/mobile|phone|جوال|هاتف/u', $x)) { $idc['mobile'] = $i; $skip[] = $i; }
        elseif ($idc['name'] < 0 && preg_match('/name|الاسم|اسم/u', $x)) { $idc['name'] = $i; $skip[] = $i; }
        elseif (preg_match('/هوي|سجل مدني|score|النتيجة|الدرجة/u', $x)) $skip[] = $i;
    }
    $dims = array_keys(TOOLS[$tool]['dims']);
    while (($r = fgetcsv($fh, null, ',', '"', '')) !== false) {
        if (!array_filter($r, fn($v) => trim((string) $v) !== '')) continue;
        $out['rows']++;
        $vals = [];
        foreach ($r as $i => $v) if (!in_array($i, $skip, true)) $vals[] = (string) $v;
        $payload = count($vals) === count($dims) ? ['scores' => array_combine($dims, $vals)] : ['answers' => $vals];
        $ident = ['email' => $idc['email'] >= 0 ? ($r[$idc['email']] ?? '') : '', 'name' => $idc['name'] >= 0 ? ($r[$idc['name']] ?? '') : '', 'mobile' => $idc['mobile'] >= 0 ? ($r[$idc['mobile']] ?? '') : ''];
        $out[ingest_result($tool, $ident, $idc['time'] >= 0 ? parse_time((string) ($r[$idc['time']] ?? '')) : '', $payload, $source)]++;
    }
    return $out;
}
/** يجلب رابط نتائج عبر https فقط. يعيد النص أو null. */
function fetch_https(string $url): ?string {
    $p = parse_url($url);
    if (($p['scheme'] ?? '') !== 'https' || empty($p['host']) || filter_var($p['host'], FILTER_VALIDATE_IP) || $p['host'] === 'localhost') return null;
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 25, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Athar/' . ATHAR_VERSION]);
        $body = curl_exec($c); $code = (int) curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
        return is_string($body) && $code === 200 ? $body : null;
    }
    $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 25, 'follow_location' => 1, 'max_redirects' => 5]]));
    return is_string($body) ? $body : null;
}
function adopted_results(int $aid): array {
    $o = [];
    foreach (rows('SELECT * FROM assess_results WHERE applicant_id=? AND adopted=1', [$aid]) as $r) { $r['scores'] = json_decode((string) $r['scores'], true) ?: []; $o[$r['tool']] = $r; }
    return $o;
}
/** توافق نتائج المتقدم مع مجال وظيفي، من 0 إلى 100، أو null إن تعذّر حسابه. */
function assess_fit(array $results, string $field): ?float {
    $map = setting_json('fit_map')[$field] ?? null;
    if (!$map) return null;
    $parts = [];
    foreach (TOOLS as $tool => $_) {
        $want = array_filter(array_map('trim', explode(',', strtoupper((string) ($map[$tool] ?? '')))), 'strlen');
        if (!$want || empty($results[$tool]['scores'])) continue;
        $sc = $results[$tool]['scores']; $mx = max($sc) ?: 1; $sum = 0;
        foreach ($want as $d) $sum += ($sc[$d] ?? 0) / $mx;
        $parts[] = $sum / count($want);
    }
    return $parts ? round(array_sum($parts) / count($parts) * 100, 1) : null;
}

/* ───────────── المواءمة ───────────── */
/** نقاط مواءمة متقدم مع فرصة. يعيد null إن لم يستوفِ الشروط الحاجبة. */
function match_score(array $a, array $o, array $results): ?array {
    $qi = array_search($a['qual'], QUALS, true); $mi = array_search($o['min_qual'], QUALS, true);
    if ($mi !== false && ($qi === false || $qi < $mi)) return null;
    if ($o['section'] === 'men' && $a['gender'] !== 'ذكر') return null;
    if ($o['section'] === 'women' && $a['gender'] !== 'أنثى') return null;
    $w = ['geo' => (float) setting('w_geo'), 'qual' => (float) setting('w_qual'), 'pref' => (float) setting('w_pref'), 'assess' => (float) setting('w_assess'), 'skill' => (float) setting('w_skill')];
    $d = [];
    $d['geo'] = ($a['place'] !== '' && $a['place'] === $o['place']) ? $w['geo'] : 0;
    $majors = array_filter(array_map('trim', preg_split('/[،,]+/u', (string) $o['majors']) ?: []), 'strlen');
    $mm = !$majors ? 0.5 : 0.0;
    foreach ($majors as $m) if ($a['major'] !== '' && (mb_stripos($a['major'], $m) !== false || mb_stripos($m, $a['major']) !== false)) { $mm = 1.0; break; }
    $d['qual'] = round($w['qual'] * (0.6 + 0.4 * $mm), 1);
    $d['pref'] = in_array($o['field'], prefs_of($a), true) ? $w['pref'] : 0;
    $fit = assess_fit($results, (string) $o['field']);
    $d['assess'] = $fit === null ? 0 : round($w['assess'] * $fit / 100, 1);
    $sk = 0.0;
    if ((int) $a['exp_years'] >= 1) $sk += 0.5;
    $need = array_filter(preg_split('/[\s،,.]+/u', mb_strtolower((string) $o['skills'])) ?: [], fn($t) => mb_strlen($t) >= 3);
    $hay = mb_strtolower($a['skills'] . ' ' . $a['exp_text']);
    foreach ($need as $t) if (mb_strpos($hay, $t) !== false) { $sk += 0.5; break; }
    $d['skill'] = round($w['skill'] * $sk, 1);
    return ['total' => round(array_sum($d), 1), 'detail' => $d, 'fit' => $fit];
}
const MATCH_LABELS = ['geo' => 'قرب السكن', 'qual' => 'المؤهل والتخصص', 'pref' => 'الرغبة في المجال', 'assess' => 'توافق المقاييس', 'skill' => 'المهارات والخبرات'];
function active_noms(int $aid): int { return (int) val("SELECT COUNT(*) FROM nominations WHERE applicant_id=? AND status IN ('" . implode("','", NOM_ACTIVE) . "')", [$aid]); }
/** ينشئ ترشيحًا. المتقدم الذي رشّحته الجمعية نفسها يبدأ من القبول المبدئي دون بث. */
function nominate(array $a, array $o, array $ms): int {
    $direct = (int) $a['source_org_id'] === (int) $o['org_id'] && (int) $a['source_org_id'] > 0;
    $id = ins('nominations', ['applicant_id' => $a['id'], 'opp_id' => $o['id'], 'org_id' => $o['org_id'], 'score' => $ms['total'], 'detail' => json_encode($ms['detail']), 'status' => $direct ? 'prelim' : 'proposed', 'note' => '', 'decline_reason' => '', 'created_by' => (int) (me()['id'] ?? 0), 'created_at' => now(), 'consent_at' => $direct ? now() : '', 'sent_at' => $direct ? now() : '', 'org_at' => $direct ? now() : '', 'interview_at' => '', 'interview_place' => '', 'decided_at' => '', 'updated_at' => now()]);
    if ($direct) foreach (rows("SELECT id FROM users WHERE org_id=? AND active=1", [$o['org_id']]) as $u) notify((int) $u['id'], 'مرشحكم جاهز للمقابلة: ' . $a['name'], 'الفرصة: ' . $o['title'], url('nom', ['id' => $id]));
    notify((int) $a['user_id'], $direct ? 'تمت إحالتك إلى مقابلة الجمعية' : 'رُشِّحت لفرصة: ' . $o['title'], $direct ? 'الفرصة: ' . $o['title'] : 'افتح الترشيح لتوافق أو تعتذر.', url('mynoms'));
    refresh_applicant((int) $a['id']);
    return $id;
}
/** مهام دورية خفيفة تُنفَّذ مرة كل ساعة على الأكثر: إنهاء الترشيحات التي تجاوزت مهلتها. */
function housekeeping(): void {
    if (time() - (int) setting('hk_at') < 3600) return;
    set_setting('hk_at', (string) time());
    jobs_housekeeping();
    gt_housekeeping();
    $lim = [['sent', 'sent_at', (int) setting('sla_org')], ['proposed', 'created_at', (int) setting('sla_consent')]];
    foreach ($lim as [$st, $col, $days]) {
        if ($days <= 0) continue;
        foreach (rows("SELECT id, applicant_id FROM nominations WHERE status=? AND $col<>'' AND $col<?", [$st, date('Y-m-d H:i:s', time() - $days * 86400)]) as $n) {
            upd('nominations', ['status' => 'expired', 'updated_at' => now()], 'id=?', [$n['id']]);
            refresh_applicant((int) $n['applicant_id']);
        }
    }
}

/* ───────────── شبكة المربعات التسعة ───────────── */
const IDX_LABELS = ['Q' => 'المؤهل والمعدل', 'X' => 'الخبرة والمهارات', 'I' => 'المقابلة', 'F' => 'التوافق المهني', 'M' => 'المواءمة مع الفرص', 'E' => 'الجدية واكتمال الملف'];
/* كل طريقة: الاسم، ثم محور أفقي ومحور رأسي، ولكل محور عنوانه ومكوناته، والمكوّن المتبوع بعلامة ! لازم. */
const NINE = [
    'perf_pot' => ['الأداء والإمكانات', ['الأداء', ['I!']], ['الإمكانات', ['Q', 'F!']], 'الطريقة المعتادة: درجة المقابلة أداءً، والمؤهل مع التوافق المهني إمكاناتٍ.'],
    'merit_fit' => ['الجدارة والتوافق المهني', ['الجدارة', ['Q', 'X']], ['التوافق المهني', ['F!']], 'تصلح قبل المقابلات: ما يملكه المتقدم من مؤهل وخبرة، مقابل توافق مقاييسه مع المجال الذي يرغب فيه.'],
    'iv_match' => ['المقابلة والمواءمة', ['المقابلة', ['I!']], ['المواءمة مع الفرص', ['M!']], 'تجمع رأي الجمعية في المقابلة ونقاط المواءمة المحسوبة مع الفرص.'],
    'ready_commit' => ['الجاهزية والجدية', ['الجاهزية', ['Q', 'X', 'I']], ['الجدية', ['E!']], 'تُظهر من اكتملت ملفاتهم ومقاييسهم من أصحاب الجاهزية العالية.'],
    'qual_exp' => ['المؤهل والخبرة', ['المؤهل والمعدل', ['Q!']], ['الخبرة والمهارات', ['X!']], 'قراءة أولية لمن لم تصل نتائج مقاييسهم بعد.'],
];
/* أسماء المربعات: الصف من الأعلى (رأسي مرتفع) إلى الأدنى، والعمود من المنخفض إلى المرتفع أفقيًا. */
const BOXES = [
    2 => [['جوهرة خام', 'إمكانات لم تظهر بعد في الأداء. تحتاج إلى توجيه قريب وفرصة مناسبة.'], ['إمكانات عالية', 'مرشح قوي للتطوير. يُرشَّح لفرصة تتحدى قدراته.'], ['نجم', 'أولوية في الترشيح. يُبَث لأنسب فرصة دون تأخير.']],
    1 => [['أداء متذبذب', 'يحتاج إلى استكمال بيانات أو مقابلة ثانية قبل الحكم.'], ['لاعب أساسي', 'مناسب لأغلب الفرص. يُرشَّح بحسب المجال والسكن.'], ['أداء عالٍ', 'جاهز للترشيح. تُراجع رغباته لرفع التوافق.']],
    0 => [['يحتاج إلى مراجعة', 'تُراجع أهليته ورغباته، ويُوجَّه مهنيًا قبل الترشيح.'], ['أداء مقبول', 'يُرشَّح لفرص المبتدئين مع خطة تطوير.'], ['محترف موثوق', 'قوي في المحور الأفقي. يناسبه مجال قريب من نقاط قوته.']],
];
/** مؤشرات المتقدم الستة من 0 إلى 100. المؤشر غير المتاح قيمته null. */
function talent_indices(array $a, ?array $opps = null): array {
    $res = adopted_results((int) $a['id']);
    $q = QUAL_SCORE[$a['qual']] ?? null;
    if ($q !== null && (float) $a['gpa'] > 0 && (int) $a['gpa_scale'] > 0) $q = round(0.6 * $q + 0.4 * min(100, (float) $a['gpa'] / (int) $a['gpa_scale'] * 100), 1);
    $skills = count(array_filter(preg_split('/[،,\n]+/u', (string) $a['skills']) ?: [], fn($s) => trim($s) !== ''));
    $x = round(min((int) $a['exp_years'], 5) / 5 * 60 + min($skills, 5) / 5 * 40, 1);
    $i = val('SELECT i.total FROM interviews i JOIN nominations n ON n.id=i.nomination_id WHERE n.applicant_id=? ORDER BY i.id DESC', [$a['id']]);
    $f = null;
    foreach (prefs_of($a) as $fld) { $v = assess_fit($res, $fld); if ($v !== null && ($f === null || $v > $f)) $f = $v; }
    $m = val('SELECT MAX(score) FROM nominations WHERE applicant_id=?', [$a['id']]);
    if ($m === null && $opps) foreach ($opps as $o) { $ms = match_score($a, $o, $res); if ($ms && ($m === null || $ms['total'] > $m)) $m = $ms['total']; }
    $kinds = array_column(rows("SELECT DISTINCT kind FROM files WHERE owner='applicant' AND owner_id=?", [$a['id']]), 'kind');
    $filled = 0; $fieldsReq = ['place', 'major', 'school', 'grad_year', 'skills', 'prefs', 'email'];
    foreach ($fieldsReq as $k) if ((string) $a[$k] !== '' && (string) $a[$k] !== '0') $filled++;
    $e = round((in_array('cv', $kinds, true) ? 15 : 0) + (in_array('cert', $kinds, true) ? 15 : 0) + count($res) * 15 + $filled / count($fieldsReq) * 25, 1);
    return ['Q' => $q === null ? null : (float) $q, 'X' => (float) $x, 'I' => $i === null ? null : (float) $i, 'F' => $f, 'M' => $m === null ? null : (float) $m, 'E' => (float) $e, 'res' => $res];
}
function axis_value(array $idx, array $parts): ?float {
    $v = [];
    foreach ($parts as $p) { $req = str_ends_with($p, '!'); $k = rtrim($p, '!'); if ($idx[$k] === null) { if ($req) return null; continue; } $v[] = $idx[$k]; }
    return $v ? round(array_sum($v) / count($v), 1) : null;
}
function box_level(float $v): int { return $v >= (float) setting('box_hi') ? 2 : ($v >= (float) setting('box_lo') ? 1 : 0); }
/** موضع المتقدم في طريقة: [أفقي، رأسي، مستوى أفقي، مستوى رأسي] أو null إن نقصت بياناته. */
function nine_place(array $idx, string $method): ?array {
    $m = NINE[$method]; $x = axis_value($idx, $m[1][1]); $y = axis_value($idx, $m[2][1]);
    return ($x === null || $y === null) ? null : [$x, $y, box_level($x), box_level($y)];
}
function axis_desc(array $parts): string { return implode(' + ', array_map(fn($p) => IDX_LABELS[rtrim($p, '!')], $parts)); }

/* ───────────── الوثائق ───────────── */
const DOC_KINDS = ['F01' => 'نموذج تسجيل الجمعية', 'F02' => 'نموذج تسجيل المتقدم', 'F03' => 'نموذج تحديد الاحتياج الوظيفي', 'F04' => 'نموذج تقييم المقابلة الشخصية', 'F05' => 'نموذج الترشيح والقبول', 'F06' => 'استمارة المقابلة الشخصية', 'L01' => 'خطاب ترشيح', 'L02' => 'خطاب إحالة', 'L03' => 'خطاب قبول', 'R01' => 'تقرير الملف المهني', 'R02' => 'تقرير تحليل المواهب', 'R03' => 'تقرير المتقدمين', 'R04' => 'تقرير الفرص الوظيفية', 'R05' => 'تقرير المقاييس والتوجيه المهني'];
/** رقم مرجعي ثابت لكل وثيقة: الرمز/السنة/التسلسل. */
function doc_ref(string $kind, string $entity, int $id): string {
    $ex = row('SELECT ref FROM docs WHERE kind=? AND entity=? AND entity_id=?', [$kind, $entity, $id]);
    if ($ex) return $ex['ref'];
    $yr = (int) date('Y'); $seq = (int) val('SELECT COALESCE(MAX(seq),0) FROM docs WHERE kind=? AND yr=?', [$kind, $yr]) + 1;
    $ref = $kind . '/' . $yr . '/' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    ins('docs', ['kind' => $kind, 'yr' => $yr, 'seq' => $seq, 'ref' => $ref, 'entity' => $entity, 'entity_id' => $id, 'user_id' => (int) (me()['id'] ?? 0), 'created_at' => now()]);
    return $ref;
}

/** يجمع مواضع كل المؤهَّلين في شبكة طريقة واحدة: [الشبكة، ناقصو البيانات، كل الصفوف]. */
function talent_dataset(string $method): array {
    $opps = rows("SELECT * FROM opportunities WHERE status='open'");
    $grid = [0 => [[], [], []], 1 => [[], [], []], 2 => [[], [], []]]; $missing = []; $all = [];
    foreach (rows("SELECT * FROM applicants WHERE status IN ('eligible','assessed','nominated','prelim','interview','evaluated','accepted') ORDER BY name") as $a) {
        $idx = talent_indices($a, $opps); $pl = nine_place($idx, $method);
        $rowd = ['a' => $a, 'idx' => $idx, 'pl' => $pl];
        if ($pl) $grid[$pl[3]][$pl[2]][] = $rowd; else $missing[] = $rowd;
        $all[] = $rowd;
    }
    return [$grid, $missing, $all];
}
function box_tone(int $x, int $y): string { $s = $x + $y; return $s === 4 ? 'h3' : ($s === 3 ? 'h2' : ($s === 2 ? 'h1' : 'h0')); }
/** يرسم شبكة المربعات التسعة. تظهر الأسماء لفريق البرنامج فقط. */
function nine_html(string $method, array $grid, bool $names, int $maxNames = 6): string {
    $m = NINE[$method]; $lv = ['منخفض', 'متوسط', 'مرتفع'];
    $o = '<p class="nine-cap">رأسيًا: <b>' . h($m[2][0]) . '</b> · أفقيًا: <b>' . h($m[1][0]) . '</b></p><div class="nine" role="img" aria-label="شبكة المربعات التسعة: ' . h($m[0]) . '">';
    for ($y = 2; $y >= 0; $y--) {
        $o .= '<div class="yl">' . h($lv[$y]) . '</div>';
        for ($x = 0; $x <= 2; $x++) {
            $list = $grid[$y][$x];
            $o .= '<div class="box ' . box_tone($x, $y) . '"><b>' . h(BOXES[$y][$x][0]) . '</b><span class="n">' . count($list) . '</span>';
            if ($names && $list) {
                $o .= '<small class="names">';
                foreach (array_slice($list, 0, $maxNames) as $r) $o .= ($maxNames > 20 ? h($r['a']['name']) : '<a href="' . url('applicant', ['id' => $r['a']['id']]) . '">' . h($r['a']['name']) . '</a>') . '<br>';
                if (count($list) > $maxNames) $o .= '+' . (count($list) - $maxNames) . ' آخرون';
                $o .= '</small>';
            }
            $o .= '</div>';
        }
    }
    $o .= '<div></div>';
    foreach ($lv as $l) $o .= '<div class="xl">' . h($l) . '</div>';
    return $o . '</div>';
}

require __DIR__ . '/tests.php';
require __DIR__ . '/jobs.php';
require __DIR__ . '/xlsx.php';
require __DIR__ . '/xport.php';
require __DIR__ . '/secure.php';
require __DIR__ . '/guest.php';
