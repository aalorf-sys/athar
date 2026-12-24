<?php
/**
 * منصة أثر — تقرير المقاييس المهنية والتوجيه المهني: صفحة A4 واحدة بصيغة PDF.
 * يُنزَّل من المنصة ويُرسل مرفقًا إلى بريد المتقدم عند اكتمال مقاييسه الثلاثة.
 */
declare(strict_types=1);
require_once ROOT . '/app/lib/tcpdf/tcpdf.php';

function report_pdf(array $a): string {
    $res = adopted_results((int) $a['id']);
    $g = guidance($res);
    $ref = doc_ref('R05', 'applicant', (int) $a['id']);
    $GREEN = [47, 107, 90]; $GOLD = [216, 180, 108]; $INK = [34, 48, 43]; $MUT = [100, 113, 108]; $SOFT = [228, 240, 235]; $GSOFT = [248, 240, 221]; $LINE = [225, 223, 213];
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
    $box = function (float $xr, float $y, float $w, float $h, array $fill = null, array $border = null, float $r = 2.0) use ($pdf, $W) {
        $st = ($fill ? 'F' : '') . ($border ? 'D' : '');
        if ($fill) $pdf->SetFillColor($fill[0], $fill[1], $fill[2]);
        if ($border) { $pdf->SetDrawColor($border[0], $border[1], $border[2]); $pdf->SetLineWidth(0.3); }
        $pdf->RoundedRect($W - $xr - $w, $y, $w, $h, $r, '1111', $st);
    };

    // الترويسة
    $logo = ROOT . '/assets/logo.jpg';
    // تُمرَّر الصورة بياناتٍ لا مسارًا: المكتبة تحذف عند الإنهاء أي صورة يقع مسارها داخل مجلدها المؤقت
    if (is_file($logo)) $pdf->Image('@' . file_get_contents($logo), $W - $M, 8, 25, 0, 'JPG');
    $t($M + 28, 11, 100, setting('owner_name'), 11.5, true, $GREEN);
    $t($M + 28, 17.5, 100, setting('program_name') . ' · ' . setting('site_name'), 9, false, $MUT);
    $t($M + 136, 11, 50, 'الرقم: ' . $ref, 8.5, false, $MUT, 'L');
    $t($M + 136, 16, 50, 'التاريخ: ' . fmt_date(now()), 8.5, false, $MUT, 'L');
    $pdf->SetDrawColor($GREEN[0], $GREEN[1], $GREEN[2]); $pdf->SetLineWidth(0.7); $pdf->Line($M, 31, $W - $M, 31);
    $pdf->SetDrawColor($GOLD[0], $GOLD[1], $GOLD[2]); $pdf->SetLineWidth(0.5); $pdf->Line($M, 32.2, $W - $M, 32.2);
    $t($M, 35, 186, 'تقرير المقاييس المهنية والتوجيه المهني', 15, true, $GREEN, 'C');
    $box($M, 44.5, 186, 8.5, $SOFT);
    $who = 'الاسم: ' . $a['name'] . '      المؤهل: ' . $a['qual'] . ($a['major'] !== '' ? ' · ' . $a['major'] : '') . ($a['place'] !== '' ? '      السكن: ' . $a['place'] : '');
    $t($M + 3, 46.3, 180, $who, 9.5, true);

    // المقاييس الثلاثة
    $colW = 59.0; $gap = 4.5; $y0 = 56.0; $colH = 79.0; $i = 0;
    foreach (TOOLS as $tool => $T) {
        $xr = $M + $i * ($colW + $gap); $i++;
        $box($xr, $y0, $colW, $colH, null, $LINE, 2.5);
        $box($xr, $y0, $colW, 9, $GREEN, null, 2.5);
        $t($xr + 3, $y0 + 1.6, $colW - 6, $T['name'] . ' · ' . $T['what'], 9.5, true, [255, 255, 255]);
        $y = $y0 + 12;
        if (!isset($g['an'][$tool])) { $t($xr + 3, $y, $colW - 6, 'لم يكتمل هذا المقياس بعد.', 9, false, $MUT); continue; }
        $an = $g['an'][$tool]; $top = $an['rank'][0];
        foreach ($T['dims'] as $d => $lab) {
            $p = $an['pct'][$d]; $isTop = $d === $top;
            $t($xr + 3, $y - 0.3, 21, $lab, 8.8, $isTop);
            $bx = $W - ($xr + 25) - 21; // موضع الشريط المطلق: يبدأ من اليمين
            $pdf->SetFillColor($LINE[0], $LINE[1], $LINE[2]); $pdf->RoundedRect($bx, $y + 0.9, 21, 2.3, 1.1, '1111', 'F');
            $c = $isTop ? $GOLD : [84, 156, 132]; $pdf->SetFillColor($c[0], $c[1], $c[2]);
            $bw = max(1.2, 21 * $p / 100); $pdf->RoundedRect($bx + 21 - $bw, $y + 0.9, $bw, 2.3, 1.1, '1111', 'F');
            $t($xr + 46.5, $y - 0.3, 10.5, $p . '%', 8.8, $isTop, null, 'L');
            $y += 5.3;
        }
        $y += 1.2;
        $box($xr + 2.5, $y, $colW - 5, 6.6, $GSOFT, null, 1.5);
        $t($xr + 4, $y + 1, $colW - 8, 'الرمز: ' . $an['code'], 9.2, true);
        $y += 8.4;
        if ($tool === 'holland') $y = $t($xr + 3, $y, $colW - 6, 'التمايز: ' . $an['diff'] . ' · الاتساق: ' . $an['cons'], 8.4, true, $GREEN) + 0.6;
        $y = $t($xr + 3, $y, $colW - 6, $an['text'], 8.7);
        $t($xr + 3, $y + 0.8, $colW - 6, $an['note'], 8.4, false, $MUT);
    }

    // القراءة المركّبة
    $y = $y0 + $colH + 4;
    $box($M, $y, 186, 21, $GSOFT, null, 2.5);
    $t($M + 3, $y + 1.8, 180, 'القراءة المركّبة', 11, true, $GREEN);
    $or = []; foreach (array_slice($g['orient'], 0, 3, true) as $n => $v) $or[] = $n . ' ' . $v . "%\u{200E}";
    $t($M + 3, $y + 8.4, 180, $g['headline'], 10);
    if ($or) $t($M + 3, $y + 14.2, 180, 'درجات التوجّهات: ' . implode('  ·  ', $or), 8.8, false, $MUT);
    $y += 26;

    // التوجيه المهني في عمودين
    $half = 90.5; $xr1 = $M; $xr2 = $M + $half + 5;
    $list = function (float $xr, float $y, string $title, array $items) use ($t, $GREEN, $half, $pdf, $GOLD, $W): float {
        $y = $t($xr, $y, $half, $title, 11.5, true, $GREEN);
        $pdf->SetDrawColor($GOLD[0], $GOLD[1], $GOLD[2]); $pdf->SetLineWidth(0.4); $pdf->Line($W - $xr - 22, $y + 0.3, $W - $xr, $y + 0.3);
        $y += 2;
        foreach ($items as $it) $y = $t($xr, $y, $half, '•  ' . $it, 9.7) + 1.1;
        return $y;
    };
    $fields = []; foreach ($g['fields'] as $f => $fit) $fields[] = $f . ': توافق ' . (int) round($fit) . '%';
    if (!$fields) $fields[] = 'تظهر بعد اكتمال المقاييس.';
    $yA = $list($xr1, $y, 'نقاط القوة', $g['strengths'] ?: ['تظهر بعد اكتمال المقاييس.']);
    $yB = $list($xr2, $y, 'مجالات العمل المقترحة', $fields);
    $y = max($yA, $yB) + 4;
    $yA = $list($xr1, $y, 'توصيات للتطوير', $g['develop']);
    $yB = $list($xr2, $y, 'بيئة العمل المناسبة', $g['env'] ?: ['تظهر بعد اكتمال المقاييس.']);
    $y = max($yA, $yB);

    // التنبيه والتوقيع في أسفل الصفحة
    $pdf->SetDrawColor($LINE[0], $LINE[1], $LINE[2]); $pdf->SetLineWidth(0.3); $pdf->Line($M, 249, $W - $M, 249);
    $t($M, 251, 108, 'هذه النتائج استرشادية: تساعد على التوجيه المهني وترجيح الفرصة الأنسب، ولا تُستخدم وحدها للاستبعاد أو الحكم على المتقدم. وقد حُسبت آليًّا من إجاباته في ' . setting('site_name') . '، ومجالات العمل المقترحة مبنية على جدول ربط المجالات بالأنماط المعتمد لدى البرنامج.', 7.8, false, $MUT);
    $sx = $M + 116;
    $t($sx, 251, 70, setting('sup_title'), 9, false, $MUT, 'C');
    $t($sx, 256.5, 70, setting('sup_name'), 11, true, $GREEN, 'C');
    $t($sx, 266, 70, 'التوقيع', 8.5, false, $MUT, 'C');
    $pdf->SetDrawColor($MUT[0], $MUT[1], $MUT[2]); $pdf->SetLineWidth(0.25); $pdf->Line($M + 8, 278, $M + 62, 278);
    $t($M, 283, 186, setting('owner_name') . ' · ' . $ref, 7.5, false, $MUT, 'C');
    return $pdf->Output('', 'S');
}
