<?php
/**
 * منصة أثر — كاتب ملفات Excel (xlsx) خفيف بلا مكتبات خارجية.
 * الخلية: قيمة عددية أو نصية، أو مصفوفة ['link' => رابط, 'text' => نص] لرابط، أو ['f' => صيغة] لصيغة، أو ['v' => قيمة, 's' => نمط].
 * الأنماط: 0 عادي، 1 ترويسة، 2 رابط، 3 نص ملتف، 4 وسط، 5 خانة للتعبئة، 6 ترويسة خانات التعبئة.
 */
declare(strict_types=1);

function xlsx_col(int $i): string { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; }
function xlsx_esc(string $s): string { return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_QUOTES | ENT_XML1, 'UTF-8'); }
function xlsx_cell(string $ref, $v, int $style = 0): string {
    if (is_array($v)) {
        if (isset($v['link'])) return $v['link'] === '' ? '' : '<c r="' . $ref . '" s="2"><f>HYPERLINK("' . xlsx_esc(str_replace('"', '""', $v['link'])) . '","' . xlsx_esc(str_replace('"', '""', (string) ($v['text'] ?? 'فتح'))) . '")</f></c>';
        if (isset($v['f'])) return '<c r="' . $ref . '" s="' . (int) ($v['s'] ?? 4) . '"><f>' . xlsx_esc($v['f']) . '</f></c>';
        $style = (int) ($v['s'] ?? $style); $v = $v['v'] ?? '';
    }
    if ($v === null || $v === '') return $style ? '<c r="' . $ref . '" s="' . $style . '"/>' : '';
    if (is_int($v) || is_float($v)) return '<c r="' . $ref . '"' . ($style ? ' s="' . $style . '"' : '') . '><v>' . $v . '</v></c>';
    $v = (string) $v;
    // نص يبدأ بعلامة صيغة يبقى نصًّا، فلا تُنفَّذ صيغة أدخلها متقدم في بياناته
    return '<c r="' . $ref . '" t="inlineStr"' . ($style ? ' s="' . $style . '"' : '') . '><is><t xml:space="preserve">' . xlsx_esc($v) . '</t></is></c>';
}
/** $sheets: قائمة من ['name' => , 'head' => [], 'rows' => iterable, 'widths' => [], 'freeze' => عدد الأعمدة المثبتة, 'fill' => [فهارس أعمدة التعبئة], 'valid' => ['من' => عمود, 'إلى' => عمود]] */
function xlsx_build(array $sheets, string $code = ''): string {
    $tmp = tempnam(sys_get_temp_dir(), 'xl'); $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
    $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    $wb = ''; $rel = '';
    foreach (array_values($sheets) as $i => $sh) {
        $n = $i + 1; $head = $sh['head']; $cols = count($head); $fill = array_flip($sh['fill'] ?? []);
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0" rightToLeft="1"' . ($i === 0 ? ' tabSelected="1"' : '') . '>';
        $fz = (int) ($sh['freeze'] ?? 0);
        $x .= '<pane ' . ($fz ? 'xSplit="' . $fz . '" ' : '') . 'ySplit="1" topLeftCell="' . xlsx_col($fz) . '2" activePane="' . ($fz ? 'bottomRight' : 'bottomLeft') . '" state="frozen"/></sheetView></sheetViews><sheetFormatPr defaultRowHeight="18"/><cols>';
        foreach ($head as $c => $_) $x .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . (float) ($sh['widths'][$c] ?? 16) . '" customWidth="1"/>';
        $x .= '</cols><sheetData><row r="1" ht="34" customHeight="1">';
        foreach ($head as $c => $h) $x .= xlsx_cell(xlsx_col($c) . '1', (string) $h . ($c === 0 && $code !== '' ? zw_mark($code) : ''), isset($fill[$c]) ? 6 : 1);
        $x .= '</row>'; $r = 1;
        foreach ($sh['rows'] as $row) {
            $r++; $x .= '<row r="' . $r . '">';
            foreach (array_values($row) as $c => $v) $x .= xlsx_cell(xlsx_col($c) . $r, $v, isset($fill[$c]) ? 5 : 0);
            $x .= '</row>';
        }
        $x .= '</sheetData>';
        if ($cols && empty($sh['nofilter'])) $x .= '<autoFilter ref="A1:' . xlsx_col($cols - 1) . max(1, $r) . '"/>';
        if (!empty($sh['valid']) && $r > 1) $x .= '<dataValidations count="1"><dataValidation type="whole" operator="between" allowBlank="1" showErrorMessage="1" errorTitle="الدرجة" error="أدخل درجة من 1 إلى 5." sqref="' . xlsx_col($sh['valid'][0]) . '2:' . xlsx_col($sh['valid'][1]) . $r . '"><formula1>1</formula1><formula2>5</formula2></dataValidation></dataValidations>';
        $x .= '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/><pageSetup paperSize="9" orientation="landscape" fitToHeight="0"/></worksheet>';
        $z->addFromString('xl/worksheets/sheet' . $n . '.xml', $x);
        $ct .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $wb .= '<sheet name="' . xlsx_esc(mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/u', ' ', (string) $sh['name']), 0, 31)) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        $rel .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
    }
    $k = count($sheets) + 1;
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' . ($code !== '' ? '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>' : '') . '</Relationships>');
    if ($code !== '') { $z->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:identifier>' . $code . '</dc:identifier><dc:description>' . $code . '</dc:description><dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\\TH:i:s\\Z') . '</dcterms:created></cp:coreProperties>'); $ct .= '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'; }
    $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView/></bookViews><sheets>' . $wb . '</sheets><calcPr fullCalcOnLoad="1"/></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rel . '<Relationship Id="rId' . $k . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $z->addFromString('[Content_Types].xml', $ct . '</Types>');
    $side = '<left style="thin"><color rgb="FFD9D5C7"/></left><right style="thin"><color rgb="FFD9D5C7"/></right><top style="thin"><color rgb="FFD9D5C7"/></top><bottom style="thin"><color rgb="FFD9D5C7"/></bottom><diagonal/>';
    $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="3"><font><sz val="11"/><name val="Arial"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Arial"/></font><font><u/><sz val="11"/><color rgb="FF1F5FA8"/><name val="Arial"/></font></fonts>'
        . '<fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF2F6B5A"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFF8DC"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFA8701A"/></patternFill></fill></fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border>' . $side . '</border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="7">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center" readingOrder="2"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1" readingOrder="2"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1" readingOrder="2"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1" readingOrder="2"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1" readingOrder="2"/></xf>'
        . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
    $z->close(); $bin = file_get_contents($tmp); unlink($tmp);
    return $bin;
}
function xlsx_out(string $filename, array $sheets, string $code = '', string $detail = ''): void {
    $bin = xlsx_build($sheets, $code);
    if ($code !== '') issue_record($code, 'xlsx', 'export', 0, $filename, $bin, $detail);
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header("Content-Disposition: attachment; filename=\"export.xlsx\"; filename*=UTF-8''" . rawurlencode($filename));
    header('Content-Length: ' . strlen($bin));
    echo $bin; exit;
}
