<?php
/**
 * Cohort · 报表导出 Word（.docx，纯 PHP 手写 OOXML + ZIP，不依赖 zip 扩展）
 *
 * 用最小的 WordprocessingML 生成：标题、段落、列表、表格。
 * 图表不带（Word 里用表格代替），保证任何一台没装插件的电脑都能打开。
 */

// ---------------------------------------------------------------- 极简 ZIP 写入

final class ReportZip
{
    private $files = [];

    public function add(string $name, string $data): void {
        $this->files[] = [$name, $data];
    }

    public function build(): string {
        $local = '';
        $central = '';
        $offset = 0;
        $time = getdate();
        $dosTime = (($time['hours'] << 11) | ($time['minutes'] << 5) | ($time['seconds'] >> 1)) & 0xFFFF;
        $dosDate = ((($time['year'] - 1980) << 9) | ($time['mon'] << 5) | $time['mday']) & 0xFFFF;

        foreach ($this->files as [$name, $data]) {
            $crc = crc32($data);
            $raw = gzdeflate($data, 9);
            $useDeflate = ($raw !== false && strlen($raw) < strlen($data));
            if (!$useDeflate) $raw = $data;
            $method = $useDeflate ? 8 : 0;
            $nameLen = strlen($name);
            $size = strlen($data);
            $csize = strlen($raw);

            $head = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, $method, $dosTime, $dosDate,
                $crc, $csize, $size, $nameLen, 0);
            $local .= $head . $name . $raw;

            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, $method, $dosTime, $dosDate,
                $crc, $csize, $size, $nameLen, 0, 0, 0, 0, 0, $offset) . $name;

            $offset += strlen($head) + $nameLen + $csize;
        }

        $centralSize = strlen($central);
        $eocd = pack('VvvvvVVv', 0x06054b50, 0, 0, count($this->files), count($this->files), $centralSize, strlen($local), 0);
        return $local . $central . $eocd;
    }
}

// ---------------------------------------------------------------- Word 构件

function docx_esc(string $s): string {
    return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $s);
}

function docx_run(string $text, bool $bold = false, int $halfPt = 24, string $color = ''): string {
    $rPr = '<w:rPr>' . ($bold ? '<w:b/>' : '') . '<w:sz w:val="' . $halfPt . '"/><w:szCs w:val="' . $halfPt . '"/>'
        . ($color !== '' ? '<w:color w:val="' . $color . '"/>' : '')
        . '<w:rFonts w:ascii="Times New Roman" w:eastAsia="宋体" w:hAnsi="Times New Roman"/></w:rPr>';
    $text = str_replace("\n", '</w:t></w:r><w:r>' . $rPr . '<w:br/><w:t xml:space="preserve">', docx_esc($text));
    return '<w:r>' . $rPr . '<w:t xml:space="preserve">' . $text . '</w:t></w:r>';
}

function docx_p(string $text, bool $bold = false, int $halfPt = 24, string $color = '', int $after = 100, int $indentTwips = 0): string {
    $pPr = '<w:pPr><w:spacing w:after="' . $after . '" w:line="320" w:lineRule="auto"/>'
        . ($indentTwips ? '<w:ind w:left="' . $indentTwips . '"/>' : '') . '</w:pPr>';
    return '<w:p>' . $pPr . docx_run($text, $bold, $halfPt, $color) . '</w:p>';
}

function docx_h(string $text, int $level = 1): string {
    $size = $level === 1 ? 36 : ($level === 2 ? 28 : 24);
    $color = $level === 1 ? '16150F' : 'AD1F26';
    return '<w:p><w:pPr><w:spacing w:before="' . ($level === 1 ? 0 : 240) . '" w:after="120"/></w:pPr>'
        . docx_run($text, true, $size, $color) . '</w:p>';
}

function docx_bullets(array $items): string {
    $out = '';
    foreach ($items as $x) {
        if (trim((string)$x) === '') continue;
        $out .= docx_p('· ' . (string)$x, false, 22, '', 60, 240);
    }
    return $out;
}

function docx_table(array $head, array $rows): string {
    $cellW = (int)floor(9000 / max(1, count($head)));
    $border = '<w:tblBorders>'
        . '<w:top w:val="single" w:sz="6" w:color="201F19"/><w:left w:val="single" w:sz="6" w:color="201F19"/>'
        . '<w:bottom w:val="single" w:sz="6" w:color="201F19"/><w:right w:val="single" w:sz="6" w:color="201F19"/>'
        . '<w:insideH w:val="single" w:sz="4" w:color="CFC9B8"/><w:insideV w:val="single" w:sz="4" w:color="CFC9B8"/>'
        . '</w:tblBorders>';
    $out = '<w:tbl><w:tblPr><w:tblW w:w="9000" w:type="dxa"/>' . $border . '</w:tblPr><w:tblGrid>';
    foreach ($head as $_) $out .= '<w:gridCol w:w="' . $cellW . '"/>';
    $out .= '</w:tblGrid><w:tr>';
    foreach ($head as $h) {
        $out .= '<w:tc><w:tcPr><w:tcW w:w="' . $cellW . '" w:type="dxa"/><w:shd w:val="clear" w:fill="F5F3EC"/></w:tcPr>'
            . docx_p((string)$h, true, 20, '', 20) . '</w:tc>';
    }
    $out .= '</w:tr>';
    foreach ($rows as $row) {
        $out .= '<w:tr>';
        foreach ($row as $c) {
            $out .= '<w:tc><w:tcPr><w:tcW w:w="' . $cellW . '" w:type="dxa"/>' . '</w:tcPr>'
                . docx_p((string)$c, false, 20, '', 20) . '</w:tc>';
        }
        $out .= '</w:tr>';
    }
    return $out . '</w:tbl>' . docx_p('', false, 8, '', 40);
}

// ---------------------------------------------------------------- 文档输出

function docx_build(string $body): string {
    $sect = '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/>'
        . '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="720" w:footer="720" w:gutter="0"/>'
        . '</w:sectPr>';
    $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:body>' . $body . $sect . '</w:body></w:document>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
        . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
        . '</Types>';

    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
        . '</Relationships>';

    $docRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Times New Roman" w:eastAsia="宋体" w:hAnsi="Times New Roman"/>'
        . '<w:sz w:val="24"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:line="320" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
        . '</w:styles>';

    $zip = new ReportZip();
    $zip->add('[Content_Types].xml', $contentTypes);
    $zip->add('_rels/.rels', $rels);
    $zip->add('word/document.xml', $document);
    $zip->add('word/_rels/document.xml.rels', $docRels);
    $zip->add('word/styles.xml', $styles);
    return $zip->build();
}

/** 发一个 docx 下载 */
function report_send_docx(array $r, string $title, string $body): void {
    $bin = docx_build($body);
    $name = preg_replace('/[\\\\\/:*?"<>|\s]+/u', '-', $title) . '.docx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header("Content-Disposition: attachment; filename=\"report.docx\"; filename*=UTF-8''" . rawurlencode($name));
    header('Content-Length: ' . strlen($bin));
    echo $bin;
    exit;
}

// ---------------------------------------------------------------- 三层内容

function report_docx_class(array $r): string {
    $students = $r['students'] ?? [];
    $groups = report_groups($r);
    $cs = is_array($r['class_summary'] ?? null) ? $r['class_summary'] : [];
    $gs = is_array($r['group_summaries'] ?? null) ? $r['group_summaries'] : [];
    $tot = $r['totals'] ?? [];
    $totalQ = 0;
    foreach ($students as $s) $totalQ += (int)$s['questions'];

    $b = docx_h((string)($r['title'] ?? '课堂报表'), 1);
    $b .= docx_p(trim(($r['class'] ?? '') . ' · ' . report_when($r['started_at'] ?? null) . ' ~ ' . report_when($r['ended_at'] ?? null)), false, 20, '8B8880');
    $b .= docx_p('上课 ' . (int)($tot['students'] ?? 0) . ' 人，提问 ' . (int)($tot['active'] ?? 0) . ' 人，共 '
        . (int)($tot['exchanges'] ?? 0) . ' 个问题，人均 ' . round($totalQ / max(1, (int)($tot['students'] ?? 1)), 1) . ' 个。', false, 22);

    $b .= docx_h('一、分组', 2);
    $rows = [];
    foreach ($groups as $g => $list) {
        $q = 0; $sub = 0; $names = [];
        foreach ($list as $s) { $q += (int)$s['questions']; if (report_lab_rows($s)) $sub++; $names[] = report_person($s); }
        $rows[] = [$g, implode('、', $names), count($list) . ' 人', $q . ' 问', $sub . ' 人'];
    }
    $b .= docx_table(['组', '成员', '人数', '提问', '交数据'], $rows);

    $b .= docx_h('二、组别排名与学生贡献', 2);
    $rank = $students;
    usort($rank, fn($a, $bb) => (int)$bb['questions'] <=> (int)$a['questions']);
    $rows = [];
    $i = 0;
    foreach ($rank as $s) {
        $i++;
        $rows[] = [$i, report_person($s), (string)($s['group'] ?? '—'), (int)$s['questions'],
            report_pct((int)$s['questions'], $totalQ) . '%', report_activity($s) . '/5',
            report_lab_rows($s) ? report_lab_rows($s) . ' 行' : '—'];
    }
    $b .= docx_table(['#', '学生', '组', '提问', '贡献', '积极度', '数据'], $rows);

    $b .= docx_h('三、课程总结', 2);
    $hl = array_values(array_filter((array)($cs['highlights'] ?? []), fn($x) => trim((string)$x) !== ''));
    $mis = array_values(array_filter((array)($cs['common_misconceptions'] ?? []), fn($x) => trim((string)$x) !== ''));
    $gaps = array_values(array_filter((array)($cs['knowledge_gaps'] ?? []), fn($x) => trim((string)$x) !== ''));
    if ($hl) { $b .= docx_p('亮点', true, 22); $b .= docx_bullets($hl); }
    if ($mis) { $b .= docx_p('共性误区', true, 22); $b .= docx_bullets($mis); }
    if ($gaps) { $b .= docx_p('知识薄弱', true, 22); $b .= docx_bullets($gaps); }
    if (!empty($cs['next_step'])) { $b .= docx_p('下节课补', true, 22); $b .= docx_p((string)$cs['next_step'], false, 22); }
    if (!$hl && !$mis && !$gaps && empty($cs['next_step'])) $b .= docx_p('（这一节没有 AI 汇总）', false, 20, '8B8880');

    $b .= docx_h('四、各组明细', 2);
    foreach ($groups as $g => $list) {
        $b .= docx_p((string)$g, true, 24, '33507D');
        $rows = [];
        foreach ($list as $s) {
            $sm = is_array($s['summary'] ?? null) ? $s['summary'] : [];
            $rows[] = [report_person($s), (int)$s['questions'] . ' 问', report_lab_rows($s) ? report_lab_rows($s) . ' 行' : '—',
                (int)($sm['engagement'] ?? 0) . '/5', report_when($s['last_at'] ?? null)];
        }
        $b .= docx_table(['学生', '提问', '数据', '参与度', '最后提问'], $rows);
        $g1 = $gs[$g] ?? null;
        if ($g1) {
            if (!empty($g1['overview'])) $b .= docx_p((string)$g1['overview'], false, 22);
            if (!empty($g1['issues'])) { $b .= docx_p('共性卡点', true, 20, 'AD1F26'); $b .= docx_bullets((array)$g1['issues']); }
            if (!empty($g1['advice'])) $b .= docx_p('建议：' . (string)$g1['advice'], false, 22);
        }
    }

    $b .= docx_h('五、逐生记录', 2);
    foreach ($groups as $g => $list) {
        foreach ($list as $s) {
            $sm = is_array($s['summary'] ?? null) ? $s['summary'] : [];
            $b .= docx_p(report_person($s) . '（' . $g . '）', true, 24);
            if (!empty($sm['review'])) $b .= docx_p('回顾：' . $sm['review'], false, 22);
            if (!empty($sm['mastered'])) { $b .= docx_p('亮点', true, 20); $b .= docx_bullets((array)$sm['mastered']); }
            if (!empty($sm['stuck_points'])) { $b .= docx_p('还卡着', true, 20); $b .= docx_bullets((array)$sm['stuck_points']); }
            if (!empty($sm['advice'])) $b .= docx_p('建议：' . $sm['advice'], false, 22);
            try {
                $msgs = chat_messages((string)($r['session_id'] ?? ''), (string)$s['no']);
            } catch (Throwable $ex) { $msgs = []; }
            foreach ($msgs as $m) {
                $isUser = (($m['role'] ?? 'user') === 'user');
                $b .= docx_p(($isUser ? '学生：' : '小柯：') . (string)($m['content'] ?? ''), false, 20, $isUser ? '' : '4B4A41', 40);
            }
        }
    }
    return $b;
}

function report_docx_group(array $r, string $groupName): string {
    $groups = report_groups($r);
    $list = $groups[$groupName] ?? [];
    $gs = is_array($r['group_summaries'][$groupName] ?? null) ? $r['group_summaries'][$groupName] : [];
    $total = 0; $sub = 0;
    foreach ($list as $s) { $total += (int)$s['questions']; if (report_lab_rows($s)) $sub++; }

    $b = docx_h($groupName, 1);
    $b .= docx_p(count($list) . ' 人 · ' . $total . ' 个提问 · ' . $sub . ' 人交了实验数据', false, 20, '8B8880');

    $rows = [];
    foreach ($list as $s) {
        $sm = is_array($s['summary'] ?? null) ? $s['summary'] : [];
        $rows[] = [report_person($s), (int)$s['questions'] . ' 问', report_pct((int)$s['questions'], $total) . '%',
            report_lab_rows($s) ? report_lab_rows($s) . ' 行' : '—', (int)($sm['engagement'] ?? 0) . '/5'];
    }
    $b .= docx_table(['学生', '提问', '贡献', '数据', '参与度'], $rows);

    if ($gs) {
        $b .= docx_h('整组情况', 2);
        if (!empty($gs['overview'])) $b .= docx_p((string)$gs['overview'], false, 22);
        if (!empty($gs['strengths'])) { $b .= docx_p('这组强在', true, 20); $b .= docx_bullets((array)$gs['strengths']); }
        if (!empty($gs['issues'])) { $b .= docx_p('共性卡点', true, 20); $b .= docx_bullets((array)$gs['issues']); }
        if (!empty($gs['advice'])) $b .= docx_p('下一步：' . (string)$gs['advice'], false, 22);
    }
    return $b;
}

function report_docx_student(array $r, array $s): string {
    $sm = is_array($s['summary'] ?? null) ? $s['summary'] : [];
    $groups = report_groups($r);
    $gname = trim((string)($s['group'] ?? '')) ?: '未分组';
    $gTotal = 0;
    foreach ($groups[$gname] ?? [] as $x) $gTotal += (int)$x['questions'];
    $mine = (int)$s['questions'];

    $b = docx_h(report_person($s) . '  ·  ' . $gname, 1);
    $b .= docx_p($mine . ' 个提问 · 组内贡献 ' . report_pct($mine, $gTotal) . '% · 实验数据 '
        . (report_lab_rows($s) ? report_lab_rows($s) . ' 行' : '没交'), false, 20, '8B8880');

    $b .= docx_h('对话', 2);
    try { $msgs = chat_messages((string)($r['session_id'] ?? ''), (string)$s['no']); } catch (Throwable $ex) { $msgs = []; }
    if (!$msgs) $b .= docx_p('这一节没有提问。', false, 20, '8B8880');
    foreach ($msgs as $m) {
        $isUser = (($m['role'] ?? 'user') === 'user');
        $b .= docx_p(($isUser ? '学生：' : '小柯：') . (string)($m['content'] ?? ''), false, 20, $isUser ? '' : '4B4A41', 40);
    }

    $b .= docx_h('回顾', 2);
    if (!empty($sm['review'])) $b .= docx_p((string)$sm['review'], false, 22);
    elseif (!empty($sm['main_questions'])) $b .= docx_bullets((array)$sm['main_questions']);
    else $b .= docx_p('—', false, 20, '8B8880');

    $b .= docx_h('亮点', 2);
    $b .= !empty($sm['mastered']) ? docx_bullets((array)$sm['mastered']) : docx_p('—', false, 20, '8B8880');

    $b .= docx_h('学习评估', 2);
    $eng = (int)($sm['engagement'] ?? 0);
    $b .= docx_p('参与度 ' . $eng . '/5' . (!empty($sm['off_topic']) ? ' · 有跑题' : ''), false, 22);

    $b .= docx_h('建议', 2);
    $b .= !empty($sm['advice']) ? docx_p((string)$sm['advice'], false, 22) : docx_p('—', false, 20, '8B8880');
    if (!empty($sm['stuck_points'])) { $b .= docx_p('还卡着', true, 20); $b .= docx_bullets((array)$sm['stuck_points']); }
    if (!empty($sm['lab_problem'])) $b .= docx_p('实验数据问题：' . (string)$sm['lab_problem'], false, 22);
    return $b;
}
