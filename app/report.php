<?php
/**
 * منصة أثر — تقرير المقاييس المهنية والتوجيه المهني: صفحة A4 واحدة بصيغة PDF.
 * يُنزَّل من المنصة ويُرسل مرفقًا إلى بريد المتقدم عند اكتمال مقاييسه الثلاثة.
 */
declare(strict_types=1);
require_once ROOT . '/app/lib/tcpdf/tcpdf.php';

/** صياغة موجزة بضمير المخاطب لما قد يعنيه كل بُعد. تفضيلات محتملة، لا أحكام. */
const REPORT_PREF = [
    'holland' => ['R' => 'قد تنجذب إلى العمل الميداني والأدوات والنتائج الملموسة.', 'I' => 'قد تنجذب إلى التحليل والبحث وحل المسائل.', 'A' => 'قد تنجذب إلى التعبير والتصميم والكتابة.', 'S' => 'قد تنجذب إلى مساعدة الناس وتعليمهم والعمل معهم.', 'E' => 'قد تنجذب إلى القيادة والإقناع وإدارة المبادرات.', 'C' => 'قد تنجذب إلى التنظيم والدقة والعمل المكتبي.'],
    'disc' => ['D' => 'قد تفضّل الحسم والتحدي والتركيز على النتائج.', 'I' => 'قد تفضّل التفاعل مع الناس وتحفيزهم وبناء العلاقات.', 'S' => 'قد تفضّل إيقاعًا مستقرًا، وإنهاء المهمة قبل الانتقال إلى غيرها.', 'C' => 'قد تفضّل الالتزام بالأنظمة والتوجيهات وتحاشي الأخطاء.'],
    'herrmann' => ['A' => 'قد تفضّل المنطق والحقائق والأرقام.', 'B' => 'قد تفضّل التخطيط والترتيب والتنفيذ خطوة بخطوة.', 'C' => 'قد تفضّل التعاون والعلاقات ومساعدة الآخرين.', 'D' => 'قد تفضّل الأفكار الجديدة والصورة الكلية.'],
];
const REPORT_ASK = ['holland' => 'ما الأعمال التي تجذبك؟', 'disc' => 'كيف تتصرف في العمل؟', 'herrmann' => 'كيف تفضّل التفكير؟'];
const REPORT_ORIENT = [
    'العمل مع الناس وخدمتهم' => 'قد تستمتع بمهمة تلتقي فيها بالناس وتساعدهم مباشرة.',
    'القيادة والتأثير والإنجاز' => 'قد تستمتع بمهمة تقود فيها مبادرة وتقنع بها غيرك.',
    'التنظيم والدقة والتفاصيل' => 'قد تستمتع بمهمة ترتّب فيها المعلومات وتضبط تفاصيلها.',
    'التحليل والبحث والمعرفة' => 'قد تستمتع بمهمة تبدأ بسؤال تبحث عن إجابته.',
    'الابتكار والتعبير والأفكار' => 'قد تستمتع بمهمة تبتكر فيها فكرة أو تصوغ محتوى.',
    'العمل الميداني والتقني' => 'قد تستمتع بمهمة ميدانية نتيجتها ملموسة.',
];
/** تجربة قصيرة يختبر بها المتقدم ميله إلى المجال قبل أن يختار مساره. للمجالات المضافة من الإعدادات تجربة عامة. */
const REPORT_TRY = [
    'إدارة وسكرتارية' => 'اكتب محضر اجتماع وجدولًا لمتابعة قراراته، وتابع تنفيذها أسبوعًا.',
    'مالية ومحاسبة' => 'سجّل مصروفات نشاط صغير في جدول، وطابقها مع إيصالاتها.',
    'تنمية موارد مالية' => 'اكتب عرضًا من صفحة واحدة لدعم مبادرة، واعرضه على شخصين ودوّن ملاحظاتهما.',
    'برامج ومشاريع' => 'خطّط لفعالية صغيرة: هدفها ومهامها وجدولها، ثم قارن الخطة بما حدث.',
    'تعليم وتدريب' => 'قدّم درسًا من عشر دقائق، وقارن إجابات المتعلمين قبله وبعده.',
    'اتصال وإعلام' => 'اكتب خبرًا قصيرًا عن نشاط واقعي وصمّم له منشورًا، واطلب رأي ثلاثة قرّاء.',
    'تقنية معلومات' => 'اختبر نموذج تسجيل إلكترونيًّا، ووثّق مواضع التعثر واقترح تحسينًا.',
    'خدمة مستفيدين' => 'صنّف عشرة استفسارات متكررة، واكتب دليلًا مختصرًا للإجابة عنها.',
    'موارد بشرية وتطوع' => 'اكتب وصفًا لفرصة تطوعية، وخطة لاستقبال المتطوع في يومه الأول.',
];
const REPORT_TRY_ANY = 'نفّذ مهمة صغيرة من هذا المجال لدى جمعية، ودوّن ما استمتعت به وما أتعبك.';

/** صلة المجال بنتائج المتقدم: ما يطلبه جدول ربط المجالات بالأنماط مما هو من أعلى أبعاده. */
function report_link(string $field, array $an): string {
    $map = setting_json('fit_map')[$field] ?? []; $pre = ['holland' => 'الميل ', 'disc' => 'نمط ', 'herrmann' => 'التفكير ']; $hit = [];
    foreach (TOOLS as $tool => $T) {
        if (!isset($an[$tool])) continue;
        $top = $tool === 'herrmann' ? $an[$tool]['strong'] : array_slice($an[$tool]['rank'], 0, 2);
        foreach (array_filter(array_map('trim', explode(',', strtoupper((string) ($map[$tool] ?? ''))))) as $d) if (in_array($d, $top, true)) { $hit[] = $pre[$tool] . $T['dims'][$d]; break; }
    }
    return $hit ? implode('، و', $hit) : 'قريب من مجموع نتائجك';
}

function report_pdf(array $a, string $code = ''): string {
    $res = $a['_res'] ?? adopted_results((int) $a['id']);  // _res و _entity و _org: تقرير مشارك برابط الجمعية الخاص لا متقدم للبرنامج
    $g = guidance($res); $an = $g['an'];
    if (isset($a['_org'])) $g['develop'] = array_map(fn($x) => str_starts_with($x, 'ناقش هذه النتائج مع فريق البرنامج') ? 'ناقش هذه النتائج مع مسؤولك في الجمعية، واستثمرها في اختيار المهام التي تناسبك.' : $x, $g['develop']);
    $ref = doc_ref('R05', $a['_entity'] ?? 'applicant', (int) $a['id']);
    $GREEN = [47, 107, 90]; $DEEP = [30, 72, 61]; $GOLD = [216, 180, 108]; $INK = [34, 48, 43]; $MUT = [100, 113, 108]; $SOFT = [228, 240, 235]; $GSOFT = [250, 242, 222]; $LINE = [221, 218, 206]; $PAPER = [247, 246, 240];
    $TONE = ['D' => [201, 86, 78], 'I' => [217, 160, 52], 'S' => [47, 140, 112], 'C' => [70, 124, 190]];
    $QUAD = ['A' => [[54, 104, 168], [231, 238, 247]], 'D' => [[168, 112, 20], [248, 240, 224]], 'B' => [[36, 122, 98], [226, 240, 235]], 'C' => [[178, 70, 70], [248, 232, 232]]];
    $F = ROOT . '/app/lib/tcpdf/fonts/';
    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator(setting('site_name')); $pdf->SetAuthor(setting('owner_name')); $pdf->SetTitle('تقرير المقاييس المهنية والتوجيه المهني');
    $pdf->setPrintHeader(false); $pdf->setPrintFooter(false); $pdf->SetMargins(12, 10, 12); $pdf->SetAutoPageBreak(false);
    $pdf->AddFont('plexar', '', $F . 'plexar.php'); $pdf->AddFont('plexarb', '', $F . 'plexarb.php');
    $pdf->AddPage(); $pdf->setRTL(true); $pdf->setCellPaddings(0, 0, 0, 0); $pdf->setCellHeightRatio(1.45);
    $W = 210.0; $M = 12.0;
    // نص من اليمين: $xr المسافة من حافة الصفحة اليمنى. يعيد موضع السطر التالي.
    $t = function (float $xr, float $y, float $w, string $txt, float $size, bool $bold = false, array $c = null, string $al = 'R') use ($pdf, $INK): float {
        $c = $c ?? $INK; $pdf->SetTextColor($c[0], $c[1], $c[2]); $pdf->SetFont($bold ? 'plexarb' : 'plexar', '', $size);
        $pdf->MultiCell($w, 0, $txt, 0, $al, false, 1, $xr, $y, true, 0, false, true, 0, 'T', false);
        return $pdf->GetY();
    };
    // نص متمركز حول نقطة بإحداثي مطلق من اليسار، كإحداثيات الرسم
    $tc = function (float $cx, float $y, float $w, string $txt, float $size, bool $bold = false, array $c = null) use ($t, $W): float { return $t($W - $cx - $w / 2, $y, $w, $txt, $size, $bold, $c, 'C'); };
    $box = function (float $xr, float $y, float $w, float $h, array $fill = null, array $border = null, float $r = 2.0) use ($pdf, $W) {
        $st = ($fill ? 'F' : '') . ($border ? 'D' : '');
        if ($fill) $pdf->SetFillColor($fill[0], $fill[1], $fill[2]);
        if ($border) { $pdf->SetDrawColor($border[0], $border[1], $border[2]); $pdf->SetLineWidth(0.3); }
        $pdf->RoundedRect($W - $xr - $w, $y, $w, $h, $r, '1111', $st);
    };
    $pct = fn(int $v): string => $v . '%';

    // أرضية الصفحة والترويسة
    $pdf->SetFillColor($PAPER[0], $PAPER[1], $PAPER[2]); $pdf->Rect(0, 0, $W, 297, 'F');
    $pdf->SetFillColor($DEEP[0], $DEEP[1], $DEEP[2]); $pdf->Rect(0, 0, $W, 39, 'F');
    $pdf->SetFillColor($GOLD[0], $GOLD[1], $GOLD[2]); $pdf->Rect(0, 39, $W, 1, 'F');
    $logo = ROOT . '/assets/logo.jpg';
    $pdf->SetFillColor(255, 255, 255); $pdf->RoundedRect($M, 7, 36, 25, 2.5, '1111', 'F');
    // تُمرَّر الصورة بياناتٍ لا مسارًا: المكتبة تحذف عند الإنهاء أي صورة يقع مسارها داخل مجلدها المؤقت
    if (is_file($logo)) $pdf->Image('@' . file_get_contents($logo), $M + 34, 9, 32, 0, 'JPG'); // في وضع الكتابة من اليمين يُحدَّد موضع الصورة بحافتها اليمنى
    $t($M, 6.5, 140, 'تقرير المقاييس المهنية والتوجيه المهني', 9.5, false, $GOLD);
    $t($M, 11.5, 140, 'بصمتك المهنية', 25, true, [255, 255, 255]);
    $who = array_filter([$a['name'], trim($a['qual'] . ($a['major'] !== '' ? ' في ' . $a['major'] : '')), $a['place']], 'strlen');
    $t($M, 28.5, 140, implode('   /   ', $who), 10.5, false, [255, 255, 255]);

    // بطاقات المقاييس الثلاثة برسومها
    $colW = 59.0; $gap = 4.5; $y0 = 45.0; $colH = 85.0; $i = 0;
    foreach (TOOLS as $tool => $T) {
        $xr = $M + $i * ($colW + $gap); $i++;
        $cx = $W - $xr - $colW / 2; // منتصف البطاقة بإحداثي مطلق
        $box($xr, $y0, $colW, $colH, [255, 255, 255], $LINE, 3);
        $tc($cx, $y0 + 3, $colW - 6, str_replace('مقياس ', '', $T['name']), 13.5, true, $GREEN);
        $tc($cx, $y0 + 10.3, $colW - 6, REPORT_ASK[$tool], 8.6, false, $MUT);
        if (!isset($an[$tool])) { $tc($cx, $y0 + 36, $colW - 10, 'لم يكتمل هذا المقياس بعد.', 9.5, false, $MUT); continue; }
        $A = $an[$tool]; $p = $A['pct']; $r = $A['rank']; $names = $T['dims']; $cy = $y0 + 39.5;
        if ($tool === 'holland') {
            $R = 15.0; $dims = array_keys($names); $pt = fn(int $k, float $rad): array => [$cx + $rad * sin(deg2rad(60 * $k)), $cy - $rad * cos(deg2rad(60 * $k))];
            $pdf->SetLineStyle(['width' => 0.15, 'color' => [200, 214, 208]]);
            foreach ([0.25, 0.5, 0.75, 1] as $f) { $ring = []; for ($k = 0; $k < 6; $k++) { [$x, $y] = $pt($k, $R * $f); $ring[] = $x; $ring[] = $y; } $pdf->Polygon($ring, 'D'); }
            for ($k = 0; $k < 6; $k++) { [$x, $y] = $pt($k, $R); $pdf->Line($cx, $cy, $x, $y); }
            $shape = []; foreach ($dims as $k => $d) { [$x, $y] = $pt($k, max(0.6, $R * $p[$d] / 100)); $shape[] = $x; $shape[] = $y; }
            $pdf->SetAlpha(0.28); $pdf->Polygon($shape, 'F', [], [47, 140, 112]); $pdf->SetAlpha(1);
            $pdf->Polygon($shape, 'D', ['all' => ['width' => 0.6, 'color' => $GREEN]]);
            $pdf->SetFillColor($GREEN[0], $GREEN[1], $GREEN[2]); $pdf->setRTL(false); for ($k = 0; $k < 6; $k++) $pdf->Circle($shape[2 * $k], $shape[2 * $k + 1], 0.7, 0, 360, 'F'); $pdf->setRTL(true); // الدوائر والقطاعات تُعكس أفقيًّا في وضع الكتابة من اليمين
            foreach ($dims as $k => $d) {
                [$x, $y] = $pt($k, $R + ($k === 0 ? 5.2 : ($k === 3 ? 6.8 : 9.5))); $top = $d === $r[0];
                $tc($x, $y - 3.6, 19, $names[$d], 7.8, true, $top ? $GREEN : $INK);
                $tc($x, $y - 0.2, 19, $d . ' ' . $pct($p[$d]), 7.6, $top, $top ? $GREEN : $MUT);
            }
        } elseif ($tool === 'disc') {
            $bw = 8.0; $bg = 4.2; $hmax = 30.0; $base = $cy + 15.5; $left = $cx - (4 * $bw + 3 * $bg) / 2; $k = 0;
            $pdf->SetLineStyle(['width' => 0.15, 'color' => [222, 226, 222]]);
            foreach ([0, 0.5, 1] as $f) $pdf->Line($left - 2, $base - $hmax * $f, $left + 4 * $bw + 3 * $bg + 2, $base - $hmax * $f);
            foreach (array_reverse(array_keys($names)) as $d) { // القيادة في أقصى اليمين
                $x = $left + $k * ($bw + $bg); $k++; $h = max(0.8, $hmax * $p[$d] / 100); $c = $TONE[$d];
                $pdf->SetFillColor($c[0], $c[1], $c[2]); $pdf->RoundedRect($x, $base - $h, $bw, $h, 1.1, '1001', 'F');
                $tc($x + $bw / 2, $base - $h - 5, 13, $pct($p[$d]), 8.4, true);
                $tc($x + $bw / 2, $base + 1.2, 13, $d, 8.8, true, $c);
                $tc($x + $bw / 2, $base + 5.6, 14, $names[$d], 7.6, $d === $r[0]);
            }
        } else {
            $R = 20.0; $o = 0.7; $cyq = $cy + 1.5;
            foreach (['D' => [0, 90, 1, -1], 'C' => [90, 180, 1, 1], 'B' => [180, 270, -1, 1], 'A' => [270, 360, -1, -1]] as $d => [$a1, $a2, $sx, $sy]) {
                [$bd, $bgc] = $QUAD[$d]; $qx = $cx + $sx * $o; $qy = $cyq + $sy * $o;
                $pdf->SetFillColor($bgc[0], $bgc[1], $bgc[2]); $pdf->SetLineStyle(['width' => $d === $r[0] ? 0.7 : 0.3, 'color' => $bd]);
                $pdf->setRTL(false); $pdf->PieSector($qx, $qy, $R, $a1, $a2, 'FD', true, 90); $pdf->setRTL(true);
                $tx = $qx + $sx * 8.2; $ty = $qy + $sy * 8.6;
                $tc($tx, $ty - 6.4, 16, $d, 7.6, true, $bd); $tc($tx, $ty - 3.4, 16, $pct($p[$d]), 11, true, $bd); $tc($tx, $ty + 1.8, 16, $names[$d], 7.4, true, $bd);
            }
        }
        $pdf->SetDrawColor($LINE[0], $LINE[1], $LINE[2]); $pdf->SetLineWidth(0.25); $pdf->Line($W - $xr - $colW + 4, $y0 + 64.5, $W - $xr - 4, $y0 + 64.5);
        $tie = $p[$r[0]] === $p[$r[1]];
        if ($tool === 'holland') { $hl = $names[$r[0]] . ($tie ? ' و' : ' ثم ') . $names[$r[1]]; $tx = REPORT_PREF[$tool][$r[0]] . ' ' . ($A['flat'] ? 'وميولك متقاربة، فجرّب أعمالًا متنوعة.' : 'والتمايز بين ميولك ' . ($A['diff'] === 'واضحة' ? 'واضح' : 'متوسط') . '.'); }
        elseif ($tool === 'disc') { $hl = $tie ? $names[$r[0]] . ' و' . $names[$r[1]] : $names[$r[0]] . ' هو الأبرز'; $tx = REPORT_PREF[$tool][$r[0]] . ($tie ? '' : ' ويليه ' . $names[$r[1]] . '.'); }
        else { $st = $A['strong']; $hl = count($st) === 4 ? 'تفضيل شامل للأرباع' : implode(' ثم ', array_map(fn($d) => $names[$d], array_slice($st, 0, 2))) . (count($st) === 3 ? ' ثم ' . $names[$st[2]] : ''); $tx = REPORT_PREF[$tool][$st[0]] . (isset($st[1]) ? ' ' . str_replace('قد تفضّل', 'ثم', REPORT_PREF[$tool][$st[1]]) : ''); }
        $tc($cx, $y0 + 66.5, $colW - 6, $hl, count($an[$tool]['rank']) && mb_strlen($hl) > 22 ? 10 : 11.5, true);
        $tc($cx, $y0 + 73.6, $colW - 7, $tx, 8.5, false, [60, 74, 68]);
    }

    // مفتاح قراءة الرسوم
    $y = $y0 + $colH + 2.2;
    $y = $t($M, $y, 186, 'كيف تقرأ الرسوم؟ النسبة هي ما حققته من الدرجة القصوى لكل بُعد، والرسوم الثلاثة على مقياس واحد من 0 إلى 100. هي تفضيلات تصف ما تميل إليه، وليست قياسًا لقدرتك.', 7.8, false, $MUT) + 2.4;

    // القراءة المركّبة
    $top = $g['top_orient']; $comb = '';
    if ($top) { $comb = REPORT_ORIENT[$top[0]] ?? ''; if (isset($top[1])) $comb .= ' ويقاربها عندك: ' . $top[1] . '.'; if (!empty($g['env'][1])) $comb .= ' ' . $g['env'][1]; }
    $box($M, $y, 186, 21.5, $SOFT, null, 2.5);
    $pdf->SetFillColor($GREEN[0], $GREEN[1], $GREEN[2]); $pdf->RoundedRect($W - $M - 1.3, $y, 1.3, 21.5, 0.6, '1111', 'F');
    $t($M + 5, $y + 2.2, 176, 'كيف تجتمع هذه التفضيلات في عملك؟', 12.5, true, $GREEN);
    $t($M + 5, $y + 9.6, 176, $comb !== '' ? $comb : 'تظهر القراءة المركّبة بعد اكتمال المقاييس.', 9.6);
    $y += 25.5;

    // ثلاثة مجالات وتجربة قصيرة لكل منها
    $y = $t($M, $y, 186, [1 => 'مجال يمكنك تجربته', 2 => 'مجالان يمكنك تجربتهما', 3 => 'ثلاثة مجالات يمكنك تجربتها'][count($g['fields'])] ?? 'مجالات يمكنك تجربتها', 12.5, true, $GREEN) + 1.2;
    $c1 = 40.0; $c2 = 58.0; $c3 = 82.0; // المجال، الصلة، التجربة
    $box($M, $y, 186, 6.6, [232, 236, 230], null, 1.2);
    $t($M + 3, $y + 1.1, $c1 - 4, 'المجال المقترح', 8.8, true, $GREEN); $t($M + $c1 + 2, $y + 1.1, $c2 - 4, 'صلته بتفضيلاتك', 8.8, true, $GREEN); $t($M + $c1 + $c2 + 2, $y + 1.1, $c3 - 4, 'تجربة قصيرة', 8.8, true, $GREEN);
    $y += 6.6;
    if (!$g['fields']) { $t($M + 3, $y + 2, 180, 'تظهر المجالات بعد اكتمال المقاييس.', 9, false, $MUT); $y += 9; }
    foreach (array_keys($g['fields']) as $f) {
        $ya = $t($M + 3, $y + 1.8, $c1 - 5, $f, 10, true, $GREEN);
        $yb = $t($M + $c1 + 2, $y + 2, $c2 - 4, report_link($f, $an), 9);
        $yc = $t($M + $c1 + $c2 + 2, $y + 2, $c3 - 4, REPORT_TRY[$f] ?? REPORT_TRY_ANY, 9);
        $y = max($ya, $yb, $yc) + 1.8;
        $pdf->SetDrawColor($LINE[0], $LINE[1], $LINE[2]); $pdf->SetLineWidth(0.25); $pdf->Line($M, $y, $W - $M, $y);
    }
    $y += 3;

    // بعد كل تجربة
    $box($M, $y, 186, 14.2, $GSOFT, null, 2.5);
    $t($M + 4, $y + 2, 26, 'بعد كل تجربة', 10, true, [138, 96, 20]);
    $t($M + 31, $y + 2.1, 151, 'قيّم من 1 إلى 5 مدى استمتاعك بالمهمة ورغبتك في تكرارها، ثم اطلب من مختص تقييم جودة ما أنجزته. قارن بين رغبتك في العمل ومستوى أدائك فيه قبل اختيار المسار.', 9);
    $y += 17.5;

    // نقاط القوة وما يُطوَّر، إن بقي في الصفحة متسع
    $half = 90.5;
    $list = function (float $xr, float $y, string $title, array $items) use ($t, $GREEN, $half): float {
        $y = $t($xr, $y, $half, $title, 10.5, true, $GREEN) + 0.6;
        foreach ($items as $it) $y = $t($xr, $y, $half, '•  ' . $it, 8.6) + 0.5;
        return $y;
    };
    $str = array_map(fn($x) => preg_replace('/^يميل إلى/u', 'تميل إلى', $x), array_slice($g['strengths'], 0, 3));
    $dev = array_slice($g['develop'], 0, 2);
    $need = function (array $items) use ($pdf, $half): float { $pdf->SetFont('plexar', '', 8.6); $h = 6.6; foreach ($items as $it) $h += $pdf->getStringHeight($half, '•  ' . $it) + 0.5; return $h; };
    if ($str && $y + max($need($str), $need($dev)) <= 263.6) { $list($M, $y, 'ما قد يميّزك', $str); $list($M + $half + 5, $y, 'ما يحسن أن تطوّره', $dev); }

    // التنبيه والتوقيع في أسفل الصفحة
    $pdf->SetDrawColor($LINE[0], $LINE[1], $LINE[2]); $pdf->SetLineWidth(0.3); $pdf->Line($M, 264.5, $W - $M, 264.5);
    $t($M, 266.5, 108, 'تعكس النتائج تفضيلاتك كما أجبت، وتحتاج الكفاءة إلى تقييم عملي مستقل. وهي استرشادية: تساعد على التوجيه المهني وترجيح الفرصة الأنسب، ولا تُستخدم وحدها لاستبعاد أحد. حُسبت آليًّا من إجاباتك في ' . setting('site_name') . '، والمجالات المقترحة مبنية على جدول ربط المجالات بالأنماط المعتمد لدى البرنامج.', 7.6, false, $MUT);
    $sx = $M + 116;
    $t($sx, 266.5, 70, setting('sup_title'), 8.8, false, $MUT, 'C');
    $t($sx, 271.3, 70, setting('sup_name'), 11, true, $GREEN, 'C');
    $t($sx, 278.3, 70, 'التوقيع', 8.2, false, $MUT, 'C');
    $pdf->SetDrawColor($MUT[0], $MUT[1], $MUT[2]); $pdf->SetLineWidth(0.25); $pdf->Line($M + 8, 287.5, $M + 62, 287.5);
    $t($M, 290.3, 186, setting('owner_name') . ' · ' . ($a['_org'] ?? setting('program_name')) . ' · الرقم ' . $ref . ' · ' . fmt_date(now()), 7.2, false, $MUT, 'C');
    if ($code !== '') {  // نسخة لغير صاحبها: ختم ظاهر متكرر ومعرّف في خصائص الملف
        $pdf->SetKeywords($code); $pdf->SetSubject($code);
        $stamp = $code . '  ' . date('Y/m/d H:i') . '  U' . (int) (me()['id'] ?? 0);
        $pdf->setRTL(false); $pdf->SetFont('helvetica', '', 9); $pdf->SetTextColor(60, 60, 60); $pdf->setAlpha(0.13);
        for ($y = 30; $y < 290; $y += 42) for ($x = 8; $x < 200; $x += 98) { $pdf->StartTransform(); $pdf->Rotate(24, $x, $y); $pdf->Text($x, $y, $stamp); $pdf->StopTransform(); }
        $pdf->setAlpha(1); $pdf->setRTL(true);
    }
    return $pdf->Output('', 'S');
}
