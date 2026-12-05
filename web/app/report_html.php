<?php
/**
 * Cohort · 课堂报表（多页 HTML）
 *
 * 班级页 → 组页 → 学生页，互相跳转。
 * 视觉跟草纸实验室一致：纸色底、手绘边框、宋体标题；数据用饼图和柱状图，不堆文字。
 */

// ---------------------------------------------------------------- 数据整理

function report_exp_name(string $id): string {
    if ($id === '') return '';
    try { $x = experiment_get($id); if ($x) return (string)($x['title'] ?? $id); } catch (Throwable $e) { }
    return $id;
}

function report_person(array $s): string {
    $n = trim((string)($s['name'] ?? ''));
    return $n !== '' ? $n : ('学号 ' . $s['no']);
}

function report_student_file(array $s): string {
    return 'student-' . preg_replace('/[^0-9A-Za-z_-]/', '', (string)$s['no']) . '.html';
}

function report_groups(array $r): array {
    $g = [];
    foreach (($r['students'] ?? []) as $s) {
        $k = trim((string)($s['group'] ?? '')) ?: '未分组';
        $g[$k][] = $s;
    }
    uksort($g, fn($a, $b) => strnatcmp($a, $b));
    return $g;
}

function report_group_key(array $groups, string $name): string {
    $i = 0;
    foreach ($groups as $k => $_) { $i++; if ($k === $name) return 'group-' . $i . '.html'; }
    return 'group-1.html';
}

function report_group_name_by_key(array $groups, string $file): ?string {
    $i = 0;
    foreach ($groups as $k => $_) { $i++; if ('group-' . $i . '.html' === $file) return $k; }
    return null;
}

// ---------------------------------------------------------------- 图表（纯 SVG，不依赖外网）

function report_palette(): array {
    return ['#ad1f26', '#c8622f', '#33507d', '#2f6b45', '#b08d3e', '#7a6a5a', '#a04a6b', '#4b7d8b'];
}

/** 饼图：['标签' => 数值] */
function report_pie(array $items, int $size = 220): string {
    $items = array_filter($items, fn($v) => (float)$v > 0);
    if (!$items) return '<div class="empty">没有数据</div>';
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $total = array_sum($items);
    $cx = $size / 2; $cy = $size / 2; $r = $size / 2 - 6;
    $pal = report_palette();
    $out = '<div class="pie-wrap"><svg viewBox="0 0 ' . $size . ' ' . $size . '" width="' . $size . '" height="' . $size . '" role="img">';
    $start = -M_PI / 2; $i = 0;
    foreach ($items as $label => $v) {
        $frac = $v / $total;
        $end = $start + 2 * M_PI * $frac;
        if ($frac >= 0.9999) {
            $out .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="' . $pal[0] . '"/>';
        } else {
            $x1 = $cx + cos($start) * $r; $y1 = $cy + sin($start) * $r;
            $x2 = $cx + cos($end) * $r; $y2 = $cy + sin($end) * $r;
            $large = $frac > 0.5 ? 1 : 0;
            $out .= '<path d="M' . round($cx) . ',' . round($cy) . ' L' . round($x1, 1) . ',' . round($y1, 1)
                . ' A' . $r . ',' . $r . ' 0 ' . $large . ',1 ' . round($x2, 1) . ',' . round($y2, 1) . ' Z" fill="'
                . $pal[$i % count($pal)] . '" stroke="#fcfbf6" stroke-width="2"/>';
        }
        $start = $end; $i++;
    }
    $out .= '</svg><div class="legend">';
    $i = 0;
    foreach ($items as $label => $v) {
        $out .= '<div class="lg"><i style="background:' . $pal[$i % count($pal)] . '"></i>'
            . $e($label) . '<b>' . (int)$v . '</b><em>' . round(100 * $v / $total) . '%</em></div>';
        $i++;
    }
    return $out . '</div></div>';
}

/** 柱状图：['标签' => 数值] */
function report_bars(array $items, string $unit = '', int $w = 560, int $h = 200): string {
    if (!$items) return '<div class="empty">没有数据</div>';
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $max = max(1, max(array_map('floatval', $items)));
    $n = count($items);
    $padL = 26; $padB = 34; $padT = 14;
    $bw = ($w - $padL - 10) / $n;
    $out = '<div class="bars"><svg viewBox="0 0 ' . $w . ' ' . $h . '" width="100%" height="' . $h . '" role="img">';
    $out .= '<line x1="' . $padL . '" y1="' . ($h - $padB) . '" x2="' . ($w - 4) . '" y2="' . ($h - $padB) . '" stroke="#c9c3b4" stroke-width="1"/>';
    $i = 0;
    foreach ($items as $label => $v) {
        $bh = ($h - $padB - $padT) * ($v / $max);
        $x = $padL + $i * $bw + $bw * 0.18;
        $barW = $bw * 0.64;
        $y = $h - $padB - $bh;
        $out .= '<rect x="' . round($x) . '" y="' . round($y) . '" width="' . round($barW) . '" height="' . round(max(1, $bh))
            . '" rx="3" fill="' . ($i % 2 ? '#c8622f' : '#33507d') . '" fill-opacity=".88"/>';
        $out .= '<text x="' . round($x + $barW / 2) . '" y="' . round($y - 5) . '" text-anchor="middle" font-size="11" fill="#4b4a41">'
            . $e((string)(int)$v) . $e($unit) . '</text>';
        $out .= '<text x="' . round($x + $barW / 2) . '" y="' . ($h - $padB + 15) . '" text-anchor="middle" font-size="10.5" fill="#8b8880">'
            . $e(mb_substr((string)$label, 0, 6)) . '</text>';
        $i++;
    }
    return $out . '</svg></div>';
}

// ---------------------------------------------------------------- 公共外壳

function report_css(): string {
    return <<<CSS
:root{--paper:#fcfbf6;--paper2:#f5f3ec;--ink:#16150f;--soft:#4b4a41;--dim:#8b8880;--line:#d6d2c6;--inkline:#201f19;--red:#ad1f26;--blue:#33507d;--green:#2f6b45;--orange:#c8622f;
--sketch:18px 26px 16px 28px / 26px 16px 28px 18px;--sketch-sm:12px 18px 12px 20px / 18px 12px 20px 12px;
--font:"Source Han Serif SC","Noto Serif SC","Songti SC","STSong","SimSun",Georgia,serif}
*{box-sizing:border-box}
body{margin:0;background:var(--paper);color:var(--ink);font:15px/1.7 var(--font);
background-image:radial-gradient(#ded9ca 1px,transparent 1px);background-size:18px 18px}
a{color:inherit;text-decoration:none}
.wrap{max-width:1120px;margin:0 auto;padding:26px 22px 64px}
.crumb{font-size:12.5px;color:var(--dim);margin-bottom:12px}
.crumb a{border-bottom:1px dotted #bdb7a6}
.crumb a:hover{color:var(--red)}
h1{font-size:26px;margin:0 0 6px;letter-spacing:.5px}
h2{font-size:16px;margin:28px 0 12px;letter-spacing:.3px}
h2::before{content:"";display:inline-block;width:7px;height:7px;border:1.6px solid var(--red);border-radius:50%;margin-right:8px;vertical-align:2px}
.meta{color:var(--soft);font-size:13px}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(112px,1fr));gap:10px;margin:16px 0 4px}
.kpi{background:var(--paper2);border:1.5px solid var(--inkline);border-radius:var(--sketch-sm);padding:12px 14px;text-align:center}
.kpi b{display:block;font-size:24px;line-height:1.2}
.kpi span{font-size:12px;color:var(--dim)}
.card{background:var(--paper2);border:1.5px solid var(--inkline);border-radius:var(--sketch);padding:16px 18px}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:12px}
.gcard{background:var(--paper2);border:1.5px solid var(--inkline);border-radius:var(--sketch-sm);padding:14px 16px;display:block;transition:.15s}
.gcard:hover{background:#fff;transform:translateY(-1px);box-shadow:3px 4px 0 rgba(32,31,25,.10)}
.gcard .gt{display:flex;align-items:baseline;justify-content:space-between;gap:8px}
.gcard .gt b{font-size:15.5px}
.gcard .gt em{font-style:normal;font-size:12px;color:var(--dim)}
.names{color:var(--soft);font-size:12.5px;margin-top:6px;line-height:1.7}
table{width:100%;border-collapse:collapse;font-size:13.5px}
th,td{text-align:left;padding:9px 10px;border-bottom:1px dashed #cfc9b8}
th{font-size:11.5px;color:var(--dim);font-weight:600}
tr:last-child td{border-bottom:0}
td a{border-bottom:1px dotted var(--blue);color:var(--blue)}
.bar{height:7px;background:#e8e3d4;border-radius:99px;overflow:hidden;min-width:60px;border:1px solid #d6d2c6}
.bar i{display:block;height:100%;background:var(--orange)}
.rank{display:flex;align-items:center;gap:10px;padding:5px 0}
.rank .nm{width:92px;flex:0 0 92px;font-size:13px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.rank .bar{flex:1}
.rank .vv{width:54px;text-align:right;font-size:12px;color:var(--dim)}
ul.plain{margin:4px 0 0;padding-left:18px}
ul.plain li{margin:3px 0}
.empty{color:var(--dim);font-size:13px}
.tag{display:inline-block;font-size:11.5px;color:var(--soft);border:1px solid var(--line);border-radius:99px;padding:1px 8px;background:#fff}
.tag.g{color:var(--blue);border-color:#b9c6de}
.chip{display:inline-block;font-size:11.5px;color:var(--dim);margin-right:10px}
.chat .turn{display:grid;grid-template-columns:40px 1fr;gap:10px;padding:9px 0;border-bottom:1px dashed #e0dac9}
.chat .turn:last-child{border-bottom:0}
.turn .who{font-size:12px;color:var(--dim);text-align:right}
.turn .txt{white-space:pre-wrap;word-break:break-word}
.quote{background:#fff;border-left:3px solid var(--orange);padding:8px 12px;font-size:13.5px;border-radius:0 6px 6px 0}
.stars{letter-spacing:3px;color:var(--red);font-size:14px}
.two{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.pie-wrap{display:flex;align-items:center;gap:16px;flex-wrap:wrap}
.legend{font-size:12.5px;color:var(--soft);min-width:150px}
.legend .lg{display:flex;align-items:center;gap:6px;padding:2px 0}
.legend .lg i{width:9px;height:9px;border-radius:2px;display:inline-block}
.legend .lg b{margin-left:auto;font-weight:600}
.legend .lg em{font-style:normal;color:var(--dim);width:34px;text-align:right}
.bars{margin-top:4px}
@media (max-width:820px){.two{grid-template-columns:1fr}.wrap{padding:16px 14px 48px}}
@media print{body{background:#fff}.card,.gcard,.kpi{break-inside:avoid}}
CSS;
}

function report_shell(string $title, string $sid, string $crumb, string $body): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    return '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
        . '<base href="/report/' . $e($sid) . '/">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . $e($title) . '</title><style>' . report_css() . '</style></head><body><div class="wrap">'
        . '<div class="crumb"><a href="./">班级报表</a>' . ($crumb !== '' ? ' / ' . $crumb : '') . '</div>'
        . $body
        . '</div></body></html>';
}

// ---------------------------------------------------------------- 班级页

function report_class_page(array $r, string $sid): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $students = $r['students'] ?? [];
    $groups = report_groups($r);
    $cs = is_array($r['class_summary'] ?? null) ? $r['class_summary'] : [];
    $tot = $r['totals'] ?? [];
    $when = function (?string $iso) {
        $t = $iso ? strtotime($iso) : 0;
        return $t ? date('m-d H:i', $t) : '—';
    };

    $gq = [];
    foreach ($groups as $g => $list) { $q = 0; foreach ($list as $s) $q += (int)$s['questions']; $gq[$g] = $q; }
    arsort($gq);

    $ranked = $students;
    usort($ranked, fn($a, $b) => (int)$b['questions'] <=> (int)$a['questions']);
    $topBars = [];
    foreach (array_slice($ranked, 0, 8) as $s) $topBars[report_person($s)] = (int)$s['questions'];

    $body = '<h1>' . $e($r['title'] ?? '课堂报表') . '</h1>'
        . '<div class="meta">' . $e($r['class'] ?? '') . (!empty($r['experiment']) ? ' · ' . $e(report_exp_name((string)$r['experiment'])) : '')
        . ' · ' . $e($when($r['started_at'] ?? null)) . ' ~ ' . $e($when($r['ended_at'] ?? null)) . '</div>'
        . '<div class="kpis">'
        . '<div class="kpi"><b>' . (int)($tot['students'] ?? 0) . '</b><span>上课人数</span></div>'
        . '<div class="kpi"><b>' . (int)($tot['active'] ?? 0) . '</b><span>提过问</span></div>'
        . '<div class="kpi"><b>' . (int)($tot['exchanges'] ?? 0) . '</b><span>提问总数</span></div>'
        . '<div class="kpi"><b>' . count($groups) . '</b><span>分组</span></div>'
        . '</div>';

    $body .= '<h2>分组</h2><div class="grid">';
    foreach ($gq as $g => $q) {
        $list = $groups[$g];
        $names = array_map('report_person', $list);
        $body .= '<a class="gcard" href="' . $e(report_group_key($groups, (string)$g)) . '">'
            . '<div class="gt"><b>' . $e($g) . '</b><em>' . count($list) . ' 人 · ' . $q . ' 问</em></div>'
            . '<div class="names">' . $e(implode('、', array_slice($names, 0, 6))) . (count($names) > 6 ? '…' : '') . '</div>'
            . '</a>';
    }
    $body .= '</div>';

    $body .= '<div class="two"><div><h2>各组提问量</h2><div class="card">' . report_bars($gq, ' 问', 480, 190) . '</div></div>'
        . '<div><h2>提问最多的学生</h2><div class="card">' . report_bars($topBars, ' 问', 480, 190) . '</div></div></div>';

    $body .= '<h2>课程总结</h2><div class="card">';
    $any = false;
    foreach ([
        '亮点' => $cs['highlights'] ?? [],
        '误区' => $cs['common_misconceptions'] ?? [],
        '薄弱点' => $cs['knowledge_gaps'] ?? [],
    ] as $label => $arr) {
        $arr = array_values(array_filter((array)$arr, fn($x) => trim((string)$x) !== ''));
        if (!$arr) continue;
        $any = true;
        $body .= '<div class="chip">' . $e($label) . '</div><ul class="plain">';
        foreach (array_slice($arr, 0, 3) as $x) $body .= '<li>' . $e($x) . '</li>';
        $body .= '</ul>';
    }
    if (!empty($cs['next_step'])) {
        $any = true;
        $body .= '<div class="chip" style="margin-top:8px">下节课补</div><div>' . $e($cs['next_step']) . '</div>';
    }
    if (!$any) $body .= '<div class="empty">这一节没有 AI 汇总，看下面的数据分布。</div>';
    $body .= '</div>';

    $buckets = ['0 问' => 0, '1–2 问' => 0, '3–5 问' => 0, '6 问以上' => 0];
    foreach ($students as $s) {
        $q = (int)$s['questions'];
        if ($q === 0) $buckets['0 问']++;
        elseif ($q <= 2) $buckets['1–2 问']++;
        elseif ($q <= 5) $buckets['3–5 问']++;
        else $buckets['6 问以上']++;
    }
    $sub = 0;
    foreach ($students as $s) if (!empty($s['lab']['count'])) $sub++;
    $noSub = count($students) - $sub;

    $body .= '<div class="two"><div><h2>提问分布</h2><div class="card">' . report_pie($buckets, 200) . '</div></div>'
        . '<div><h2>实验数据提交</h2><div class="card">' . report_pie(['交了' => $sub, '没交' => $noSub], 200) . '</div></div></div>';

    $body .= '<h2>名单</h2><div class="card"><table><thead><tr><th>学生</th><th>组</th><th>提问</th><th>数据</th></tr></thead><tbody>';
    foreach ($ranked as $s) {
        $body .= '<tr><td><a href="' . $e(report_student_file($s)) . '">' . $e(report_person($s)) . '</a></td>'
            . '<td>' . $e($s['group'] ?: '—') . '</td><td>' . (int)$s['questions'] . '</td>'
            . '<td>' . (!empty($s['lab']['count']) ? (int)$s['lab']['count'] . ' 行' : '—') . '</td></tr>';
    }
    $body .= '</tbody></table></div>';

    return report_shell((string)($r['title'] ?? '课堂报表'), $sid, '', $body);
}

// ---------------------------------------------------------------- 组页

function report_group_page(array $r, string $groupName, string $sid): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $groups = report_groups($r);
    $list = $groups[$groupName] ?? [];
    $total = 0;
    foreach ($list as $s) $total += (int)$s['questions'];

    $share = [];
    foreach ($list as $s) $share[report_person($s)] = (int)$s['questions'];

    $stuck = []; $mastered = []; $advice = [];
    foreach ($list as $s) {
        $sm = is_array($s['summary'] ?? null) ? $s['summary'] : [];
        foreach ((array)($sm['stuck_points'] ?? []) as $x) if (trim((string)$x) !== '') $stuck[] = report_person($s) . '：' . $x;
        foreach ((array)($sm['mastered'] ?? []) as $x) if (trim((string)$x) !== '') $mastered[] = report_person($s) . '：' . $x;
        if (!empty($sm['advice'])) $advice[] = report_person($s) . '：' . $sm['advice'];
    }

    $body = '<h1>' . $e($groupName) . '</h1>'
        . '<div class="meta">' . $e($r['title'] ?? '') . ' · ' . count($list) . ' 人 · ' . $total . ' 个提问</div>';

    $body .= '<div class="two" style="margin-top:14px"><div><h2>组内提问</h2><div class="card">'
        . report_pie($share, 200) . '</div></div><div><h2>组员</h2><div class="card"><table><thead><tr><th>学生</th><th>提问</th><th>数据</th><th>参与度</th></tr></thead><tbody>';
    foreach ($list as $s) {
        $sm = is_array($s['summary'] ?? null) ? $s['summary'] : [];
        $eng = (int)($sm['engagement'] ?? 0);
        $body .= '<tr><td><a href="' . $e(report_student_file($s)) . '">' . $e(report_person($s)) . '</a></td>'
            . '<td>' . (int)$s['questions'] . '</td>'
            . '<td>' . (!empty($s['lab']['count']) ? (int)$s['lab']['count'] . ' 行' : '—') . '</td>'
            . '<td>' . ($eng ? str_repeat('●', $eng) . str_repeat('○', 5 - $eng) : '—') . '</td></tr>';
    }
    $body .= '</tbody></table></div></div></div>';

    $body .= '<h2>整组情况</h2><div class="card">';
    $block = function (string $label, array $arr) use ($e) {
        if (!$arr) return;
        echo '<div class="chip">' . $e($label) . '</div><ul class="plain">';
        foreach (array_slice($arr, 0, 5) as $x) echo '<li>' . $e($x) . '</li>';
        echo '</ul>';
    };
    ob_start();
    $block('卡在哪里', $stuck);
    $block('已经弄明白', $mastered);
    $block('建议', $advice);
    $inner = ob_get_clean();
    $body .= $inner !== '' ? $inner : '<div class="empty">这组没有对话记录。</div>';
    $body .= '</div>';

    return report_shell($groupName, $sid, '<span>' . $e($groupName) . '</span>', $body);
}

// ---------------------------------------------------------------- 学生页

function report_student_page(array $r, array $s, string $sid): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $sm = is_array($s['summary'] ?? null) ? $s['summary'] : [];
    $groups = report_groups($r);
    $gname = trim((string)($s['group'] ?? '')) ?: '未分组';
    $gTotal = 0;
    foreach ($groups[$gname] ?? [] as $x) $gTotal += (int)$x['questions'];
    $share = $gTotal > 0 ? round(100 * (int)$s['questions'] / $gTotal) : 0;

    $msgs = [];
    try { $msgs = chat_messages($sid, (string)$s['no']); } catch (Throwable $ex) { }

    $when = function (?string $iso) {
        $t = $iso ? strtotime($iso) : 0;
        return $t ? date('m-d H:i', $t) : '—';
    };

    $crumb = '<a href="' . $e(report_group_key($groups, $gname)) . '">' . $e($gname) . '</a> / <span>' . $e(report_person($s)) . '</span>';

    $body = '<h1>' . $e(report_person($s)) . '</h1>'
        . '<div class="meta"><span class="tag g">' . $e($gname) . '</span> '
        . '<span class="chip">' . (int)$s['questions'] . ' 个提问</span>'
        . '<span class="chip">组内贡献 ' . $share . '%</span>'
        . '<span class="chip">' . $e($when($s['first_at'] ?? null)) . ' ~ ' . $e($when($s['last_at'] ?? null)) . '</span></div>';

    $body .= '<div class="two" style="margin-top:14px"><div><h2>贡献</h2><div class="card">'
        . report_pie(['他' => max(1, (int)$s['questions']), '组内其他人' => max(1, $gTotal - (int)$s['questions'])], 180)
        . '</div></div><div><h2>评估</h2><div class="card">'
        . '<div class="stars">' . str_repeat('●', max(0, min(5, (int)($sm['engagement'] ?? 0)))) . str_repeat('○', 5 - max(0, min(5, (int)($sm['engagement'] ?? 0)))) . '</div>'
        . '<div class="chip">参与度 ' . (int)($sm['engagement'] ?? 0) . ' / 5' . (!empty($sm['off_topic']) ? ' · 有跑题' : '') . '</div>'
        . '<div class="chip">实验数据 ' . (!empty($s['lab']['count']) ? (int)$s['lab']['count'] . ' 行' : '没交') . '</div>'
        . '</div></div></div>';

    $body .= '<h2>对话</h2><div class="card chat">';
    if (!$msgs) {
        $body .= '<div class="empty">这一节没有提问。</div>';
    } else {
        foreach ($msgs as $m) {
            $isUser = (($m['role'] ?? 'user') === 'user');
            $body .= '<div class="turn ' . ($isUser ? 'me' : 'ai') . '">'
                . '<div class="who">' . ($isUser ? '他' : '小柯') . '</div>'
                . '<div class="txt">' . $e($m['content'] ?? '') . '</div></div>';
        }
    }
    $body .= '</div>';

    if (!empty($sm['main_questions'])) {
        $body .= '<h2>关键问题</h2><div class="card"><ul class="plain">';
        foreach ((array)$sm['main_questions'] as $q) $body .= '<li>' . $e($q) . '</li>';
        $body .= '</ul></div>';
    }

    $body .= '<div class="two">';
    $body .= '<div><h2>亮点</h2><div class="card">';
    if (!empty($sm['mastered'])) {
        $body .= '<ul class="plain">';
        foreach ((array)$sm['mastered'] as $x) $body .= '<li>' . $e($x) . '</li>';
        $body .= '</ul>';
    } elseif (!empty($sm['raw'])) {
        $body .= '<div class="quote">' . $e(mb_substr((string)$sm['raw'], 0, 300)) . '</div>';
    } else $body .= '<div class="empty">—</div>';
    $body .= '</div></div>';

    $body .= '<div><h2>建议</h2><div class="card">';
    $body .= !empty($sm['advice']) ? '<div>' . $e($sm['advice']) . '</div>' : '<div class="empty">—</div>';
    if (!empty($sm['stuck_points'])) {
        $body .= '<div class="chip" style="margin-top:8px">还卡着</div><ul class="plain">';
        foreach ((array)$sm['stuck_points'] as $x) $body .= '<li>' . $e($x) . '</li>';
        $body .= '</ul>';
    }
    if (!empty($sm['lab_problem'])) {
        $body .= '<div class="chip" style="margin-top:8px">实验数据问题</div><div class="quote">' . $e($sm['lab_problem']) . '</div>';
    }
    $body .= '</div></div></div>';

    return report_shell(report_person($s), $sid, $crumb, $body);
}
