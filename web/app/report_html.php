<?php
/**
 * Cohort · 课堂报表（多页 HTML）
 *
 * 三层页面：班级页 → 组页 → 学生页，互相跳转，各自独立成文件。
 * 视觉跟草纸实验室一致：纸色底、手绘边框、宋体标题；数据用饼图/柱状图/大表，不堆废话。
 * 每页右上角可导出 Word（?word=1，见 report_docx.php）。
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

/** 学生页对外地址：/student/<节次>/<学号>.html */
function report_student_url(string $sid, array $s): string {
    $no = preg_replace('/[^0-9A-Za-z_-]/', '', (string)$s['no']);
    return '/student/' . rawurlencode($sid) . '/' . rawurlencode($no) . '.html';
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

/** 积极度：提问数 + 有没有真提交实验数据，折算 0–5 */
function report_activity(array $s): int {
    $q = (int)($s['questions'] ?? 0);
    $score = $q <= 0 ? 0 : min(4, (int)ceil($q / 2));
    if (!empty($s['lab']['count'])) $score++;
    return max(0, min(5, $score));
}

function report_lab_rows(array $s): int {
    return (int)($s['lab']['count'] ?? 0);
}

function report_pct(int $v, int $total): int {
    return $total > 0 ? (int)round(100 * $v / $total) : 0;
}

/** mm-dd HH:MM */
function report_when(?string $iso): string {
    $t = $iso ? strtotime($iso) : 0;
    return $t ? date('m-d H:i', $t) : '—';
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
        $d = 'animation-delay:' . (0.06 * $i) . 's';
        if ($frac >= 0.9999) {
            $out .= '<circle class="pop" style="' . $d . '" cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="' . $pal[0] . '"/>';
        } else {
            $x1 = $cx + cos($start) * $r; $y1 = $cy + sin($start) * $r;
            $x2 = $cx + cos($end) * $r; $y2 = $cy + sin($end) * $r;
            $large = $frac > 0.5 ? 1 : 0;
            $out .= '<path class="pop" style="' . $d . '" d="M' . round($cx) . ',' . round($cy) . ' L' . round($x1, 1) . ',' . round($y1, 1)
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
    $padL = 26; $padB = 34; $padT = 18;
    $bw = ($w - $padL - 10) / max(1, $n);
    $out = '<div class="bars"><svg viewBox="0 0 ' . $w . ' ' . $h . '" width="100%" height="' . $h . '" role="img">';
    $out .= '<line x1="' . $padL . '" y1="' . ($h - $padB) . '" x2="' . ($w - 4) . '" y2="' . ($h - $padB) . '" stroke="#c9c3b4" stroke-width="1"/>';
    $i = 0;
    foreach ($items as $label => $v) {
        $bh = ($h - $padB - $padT) * ($v / $max);
        $x = $padL + $i * $bw + $bw * 0.18;
        $barW = $bw * 0.64;
        $y = $h - $padB - $bh;
        $out .= '<rect class="grow" style="animation-delay:' . (0.07 * $i) . 's" x="' . round($x) . '" y="' . round($y)
            . '" width="' . round($barW) . '" height="' . round(max(1, $bh))
            . '" rx="3" fill="' . ($i % 2 ? '#c8622f' : '#33507d') . '" fill-opacity=".9"/>';
        $out .= '<text class="fade" style="animation-delay:' . (0.07 * $i + 0.25) . 's" x="' . round($x + $barW / 2) . '" y="' . round($y - 6)
            . '" text-anchor="middle" font-size="11" fill="#4b4a41">' . $e((string)(int)$v) . $e($unit) . '</text>';
        $out .= '<text x="' . round($x + $barW / 2) . '" y="' . ($h - $padB + 15) . '" text-anchor="middle" font-size="10.5" fill="#8b8880">'
            . $e(mb_substr((string)$label, 0, 6)) . '</text>';
        $i++;
    }
    return $out . '</svg></div>';
}

/** 环形图（中心显示总数），比饼图更适合看整体 */
function report_donut(array $items, int $size = 200, string $center = ''): string {
    $items = array_filter($items, fn($v) => (float)$v > 0);
    if (!$items) return '<div class="empty">没有数据</div>';
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $total = array_sum($items);
    $cx = $size / 2; $cy = $size / 2; $r = $size / 2 - 8; $w = 16;
    $c = 2 * M_PI * $r;
    $pal = report_palette();
    $out = '<div class="pie-wrap"><svg viewBox="0 0 ' . $size . ' ' . $size . '" width="' . $size . '" height="' . $size . '">';
    $out .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="none" stroke="#e8e3d4" stroke-width="' . $w . '"/>';
    $off = 0; $i = 0;
    foreach ($items as $label => $v) {
        $len = $c * ($v / $total);
        $out .= '<circle class="ring" style="animation-delay:' . (0.08 * $i) . 's;stroke-dasharray:' . round($len, 2) . ' ' . round($c - $len, 2)
            . ';stroke-dashoffset:' . round(-$off, 2) . '" cx="' . $cx . '" cy="' . $cy . '" r="' . $r
            . '" fill="none" stroke="' . $pal[$i % count($pal)] . '" stroke-width="' . $w . '" transform="rotate(-90 ' . $cx . ' ' . $cy . ')"/>';
        $off += $len; $i++;
    }
    if ($center !== '') {
        $out .= '<text x="' . $cx . '" y="' . ($cy + 2) . '" text-anchor="middle" font-size="22" fill="#16150f" font-family="Georgia,serif">' . $e($center) . '</text>';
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

// ---------------------------------------------------------------- 公共外壳

function report_css(): string {
    return <<<CSS
:root{--paper:#fcfbf6;--paper2:#f5f3ec;--ink:#16150f;--soft:#4b4a41;--dim:#8b8880;--line:#d6d2c6;--inkline:#201f19;--red:#ad1f26;--blue:#33507d;--green:#2f6b45;--orange:#c8622f;
--sketch:18px 26px 16px 28px / 26px 16px 28px 18px;--sketch-sm:12px 18px 12px 20px / 18px 12px 20px 12px;
--font:"Source Han Serif SC","Noto Serif SC","Songti SC","STSong","SimSun",Georgia,serif}
*{box-sizing:border-box}
body{margin:0;background:var(--paper);color:var(--ink);font:15px/1.7 var(--font);
background-image:radial-gradient(#ded9ca 1px,transparent 1px);background-size:18px 18px;animation:paper .5s ease both}
@keyframes paper{from{opacity:0}to{opacity:1}}
a{color:inherit;text-decoration:none}
.wrap{max-width:1120px;margin:0 auto;padding:26px 22px 64px}
.crumb{font-size:12.5px;color:var(--dim);margin-bottom:12px}
.crumb a{border-bottom:1px dotted #bdb7a6}
.crumb a:hover{color:var(--red)}
.top{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap}
h1{font-size:26px;margin:0 0 6px;letter-spacing:.5px;animation:rise .45s ease both}
h2{font-size:16px;margin:28px 0 12px;letter-spacing:.3px}
h2::before{content:"";display:inline-block;width:7px;height:7px;border:1.6px solid var(--red);border-radius:50%;margin-right:8px;vertical-align:2px}
.meta{color:var(--soft);font-size:13px}
.btn{display:inline-block;font-size:12.5px;padding:5px 12px;border:1.5px solid var(--inkline);border-radius:var(--sketch-sm);background:#fff;transition:.15s;white-space:nowrap}
.btn:hover{background:var(--ink);color:var(--paper);transform:translateY(-1px)}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(112px,1fr));gap:10px;margin:16px 0 4px}
.kpi{background:var(--paper2);border:1.5px solid var(--inkline);border-radius:var(--sketch-sm);padding:12px 14px;text-align:center;animation:rise .5s ease both}
.kpi:nth-child(2){animation-delay:.06s}.kpi:nth-child(3){animation-delay:.12s}.kpi:nth-child(4){animation-delay:.18s}.kpi:nth-child(5){animation-delay:.24s}
.kpi b{display:block;font-size:24px;line-height:1.2;font-family:Georgia,serif}
.kpi span{font-size:12px;color:var(--dim)}
.card{background:var(--paper2);border:1.5px solid var(--inkline);border-radius:var(--sketch);padding:16px 18px}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:12px}
.gcard{background:var(--paper2);border:1.5px solid var(--inkline);border-radius:var(--sketch-sm);padding:14px 16px;display:block;transition:.16s;animation:rise .45s ease both}
.gcard:hover{background:#fff;transform:translateY(-2px) rotate(-.2deg);box-shadow:4px 5px 0 rgba(32,31,25,.12)}
.gcard .gt{display:flex;align-items:baseline;justify-content:space-between;gap:8px}
.gcard .gt b{font-size:15.5px}
.gcard .gt em{font-style:normal;font-size:12px;color:var(--dim)}
.names{color:var(--soft);font-size:12.5px;margin-top:6px;line-height:1.7}
.chips{display:flex;flex-wrap:wrap;gap:8px}
.pchip{display:inline-block;font-size:13px;padding:4px 11px;border:1.5px solid var(--inkline);border-radius:var(--sketch-sm);background:#fff;transition:.15s}
.pchip:hover{background:var(--ink);color:var(--paper);transform:translateY(-1px)}
table{width:100%;border-collapse:collapse;font-size:13.5px}
th,td{text-align:left;padding:8px 10px;border-bottom:1px dashed #cfc9b8}
th{font-size:11.5px;color:var(--dim);font-weight:600;white-space:nowrap}
tr:last-child td{border-bottom:0}
tbody tr{transition:background .15s}
tbody tr:hover{background:#fff8e8}
td a{border-bottom:1px dotted var(--blue);color:var(--blue)}
.tbl-wrap{overflow-x:auto}
.bar{height:7px;background:#e8e3d4;border-radius:99px;overflow:hidden;min-width:60px;border:1px solid #d6d2c6}
.bar i{display:block;height:100%;background:var(--orange);animation:fill .7s ease both}
.rank{display:flex;align-items:center;gap:10px;padding:5px 0;animation:rise .4s ease both}
.rank .nm{width:92px;flex:0 0 92px;font-size:13px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.rank .bar{flex:1}
.rank .vv{width:54px;text-align:right;font-size:12px;color:var(--dim)}
.medal{display:inline-block;width:20px;text-align:center;font-size:12px;color:var(--dim)}
ul.plain{margin:4px 0 0;padding-left:18px}
ul.plain li{margin:3px 0}
.empty{color:var(--dim);font-size:13px}
.tag{display:inline-block;font-size:11.5px;color:var(--soft);border:1px solid var(--line);border-radius:99px;padding:1px 8px;background:#fff}
.tag.g{color:var(--blue);border-color:#b9c6de}
.chip{display:inline-block;font-size:11.5px;color:var(--dim);margin-right:10px}
.chat .turn{display:grid;grid-template-columns:40px 1fr;gap:10px;padding:9px 0;border-bottom:1px dashed #e0dac9;animation:rise .35s ease both}
.chat .turn:last-child{border-bottom:0}
.turn .who{font-size:12px;color:var(--dim);text-align:right}
.turn .txt{white-space:pre-wrap;word-break:break-word}
.turn.ai .txt{color:var(--soft)}
.quote{background:#fff;border-left:3px solid var(--orange);padding:8px 12px;font-size:13.5px;border-radius:0 6px 6px 0}
.stars{letter-spacing:3px;color:var(--red);font-size:16px}
.two{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.three{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
.pie-wrap{display:flex;align-items:center;gap:16px;flex-wrap:wrap}
.legend{font-size:12.5px;color:var(--soft);min-width:150px}
.legend .lg{display:flex;align-items:center;gap:6px;padding:2px 0}
.legend .lg i{width:9px;height:9px;border-radius:2px;display:inline-block}
.legend .lg b{margin-left:auto;font-weight:600}
.legend .lg em{font-style:normal;color:var(--dim);width:34px;text-align:right}
.bars{margin-top:4px}
svg .grow{transform-box:fill-box;transform-origin:50% 100%;animation:grow .6s cubic-bezier(.2,.8,.3,1) both}
svg .pop{transform-box:fill-box;transform-origin:50% 50%;animation:pop .5s ease both}
svg .ring{animation:ring .9s ease both}
svg .fade{animation:fade .4s ease both}
@keyframes rise{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}
@keyframes grow{from{transform:scaleY(.02)}to{transform:scaleY(1)}}
@keyframes pop{from{opacity:0;transform:scale(.75)}to{opacity:1;transform:scale(1)}}
@keyframes ring{from{opacity:0}to{opacity:1}}
@keyframes fade{from{opacity:0}to{opacity:1}}
@keyframes fill{from{width:0}}
.mem{display:flex;align-items:center;gap:10px;padding:6px 0;border-bottom:1px dashed #e0dac9}
.mem:last-child{border-bottom:0}
.mem .av{width:26px;height:26px;border-radius:50%;border:1.5px solid var(--inkline);display:flex;align-items:center;justify-content:center;font-size:12px;background:#fff}
.mem .mn{flex:1}
.mem .mx{font-size:12px;color:var(--dim)}
.sec-note{font-size:12.5px;color:var(--dim);margin:-6px 0 10px}
.print-foot{display:none}
@media (max-width:820px){.two,.three{grid-template-columns:1fr}.wrap{padding:16px 14px 48px}}
@media print{body{background:#fff;animation:none}.card,.gcard,.kpi{break-inside:avoid;animation:none}.btn{display:none}}
@media (prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}
CSS;
}

function report_shell(string $title, string $sid, string $crumb, string $body): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $js = <<<'JS'
(function(){
  var els=[].slice.call(document.querySelectorAll('.kpi b[data-n]'));
  els.forEach(function(el){
    var to=parseInt(el.getAttribute('data-n'),10)||0, t0=null;
    function step(ts){ if(!t0)t0=ts; var p=Math.min(1,(ts-t0)/600); el.textContent=Math.round(to*(0.2+0.8*p)*(p<1?p:1)/1); if(p<1)requestAnimationFrame(step); else el.textContent=to; }
    el.textContent='0'; requestAnimationFrame(step);
  });
})();
JS;
    return '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
        . '<base href="/report/' . $e($sid) . '/">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . $e($title) . '</title><style>' . report_css() . '</style></head><body><div class="wrap">'
        . '<div class="crumb"><a href="./">班级报表</a>' . ($crumb !== '' ? ' / ' . $crumb : '') . '</div>'
        . $body
        . '</div><script>' . $js . '</script></body></html>';
}

/** 页面右上角的导出按钮（用绝对路径，避免 <base> 把 ?word=1 带到班级页） */
function report_export_btn(string $selfPath, string $label = '导出 Word'): string {
    return '<a class="btn" href="' . htmlspecialchars($selfPath, ENT_QUOTES, 'UTF-8') . '?word=1">' . $label . '</a>';
}

// ---------------------------------------------------------------- 班级页

function report_class_page(array $r, string $sid): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $students = $r['students'] ?? [];
    $groups = report_groups($r);
    $cs = is_array($r['class_summary'] ?? null) ? $r['class_summary'] : [];
    $gs = is_array($r['group_summaries'] ?? null) ? $r['group_summaries'] : [];
    $tot = $r['totals'] ?? [];

    $gq = [];
    foreach ($groups as $g => $list) {
        $q = 0; $sub = 0;
        foreach ($list as $s) { $q += (int)$s['questions']; if (!empty($s['lab']['count'])) $sub++; }
        $gq[$g] = ['q' => $q, 'sub' => $sub, 'n' => count($list)];
    }
    uasort($gq, fn($a, $b) => $b['q'] <=> $a['q']);

    $ranked = $students;
    usort($ranked, fn($a, $b) => [(int)$b['questions'], report_lab_rows($b)] <=> [(int)$a['questions'], report_lab_rows($a)]);
    $totalQ = 0;
    foreach ($students as $s) $totalQ += (int)$s['questions'];

    $body = '<div class="top"><div><h1>' . $e($r['title'] ?? '课堂报表') . '</h1>'
        . '<div class="meta">' . $e($r['class'] ?? '') . (!empty($r['experiment']) ? ' · ' . $e(report_exp_name((string)$r['experiment'])) : '')
        . ' · ' . $e(report_when($r['started_at'] ?? null)) . ' ~ ' . $e(report_when($r['ended_at'] ?? null)) . '</div></div>'
        . '<div>' . report_export_btn('/report/' . $sid . '/', '导出整份 Word') . '</div></div>'
        . '<div class="kpis">'
        . '<div class="kpi"><b data-n="' . (int)($tot['students'] ?? 0) . '">0</b><span>上课人数</span></div>'
        . '<div class="kpi"><b data-n="' . (int)($tot['active'] ?? 0) . '">0</b><span>提过问</span></div>'
        . '<div class="kpi"><b data-n="' . (int)($tot['exchanges'] ?? 0) . '">0</b><span>提问总数</span></div>'
        . '<div class="kpi"><b data-n="' . count($groups) . '">0</b><span>分组</span></div>'
        . '<div class="kpi"><b data-n="' . (int)round($totalQ / max(1, (int)($tot['students'] ?? 1))) . '">0</b><span>人均提问</span></div>'
        . '</div>';

    // 1 分组（组卡片里直接看到人）
    $body .= '<h2>分组</h2><div class="grid">';
    $i = 0;
    foreach ($gq as $g => $info) {
        $list = $groups[$g];
        $names = array_map('report_person', $list);
        $gsum = $gs[$g] ?? null;
        $body .= '<a class="gcard" style="animation-delay:' . (0.04 * $i) . 's" href="' . $e(report_group_key($groups, (string)$g)) . '">'
            . '<div class="gt"><b>' . $e($g) . '</b><em>' . $info['n'] . ' 人 · ' . $info['q'] . ' 问 · 交数据 ' . $info['sub'] . ' 人</em></div>'
            . '<div class="names">' . $e(implode('、', $names)) . '</div>'
            . ($gsum && !empty($gsum['overview']) ? '<div class="names" style="color:var(--soft);border-top:1px dotted #cfc9b8;margin-top:6px;padding-top:5px">' . $e(mb_substr((string)$gsum['overview'], 0, 46)) . '…</div>' : '')
            . '</a>';
        $i++;
    }
    $body .= '</div>';

    // 2 组别排名
    $gbars = [];
    foreach ($gq as $g => $info) $gbars[(string)$g] = $info['q'];
    $body .= '<h2>组别排名</h2><div class="card">' . report_bars($gbars, ' 问', 640, 200) . '</div>';

    // 3 学生贡献度 / 积极度排名
    $body .= '<h2>学生贡献度 / 积极度排名</h2><div class="card tbl-wrap"><table><thead><tr>'
        . '<th>#</th><th>学生</th><th>组</th><th>提问</th><th>贡献度</th><th>积极度</th><th>数据</th></tr></thead><tbody>';
    $i = 0;
    foreach ($ranked as $s) {
        $i++;
        $q = (int)$s['questions'];
        $pct = report_pct($q, $totalQ);
        $act = report_activity($s);
        $body .= '<tr><td>' . $i . '</td>'
            . '<td><a href="' . $e(report_student_url($sid, $s)) . '">' . $e(report_person($s)) . '</a></td>'
            . '<td>' . $e(($s['group'] ?? '') !== '' ? $s['group'] : '—') . '</td>'
            . '<td>' . $q . '</td>'
            . '<td><div style="display:flex;align-items:center;gap:8px"><div class="bar" style="width:80px"><i style="width:' . max(2, $pct) . '%"></i></div><span class="chip" style="margin:0">' . $pct . '%</span></div></td>'
            . '<td class="stars">' . str_repeat('●', $act) . '<span style="color:#cfc9b8">' . str_repeat('●', 5 - $act) . '</span></td>'
            . '<td>' . (report_lab_rows($s) ? report_lab_rows($s) . ' 行' : '—') . '</td></tr>';
    }
    $body .= '</tbody></table></div>';

    // 4 课程总结 / 评估 / 问题
    $body .= '<h2>课程总结</h2><div class="three">';
    $sumCard = '<div class="card"><div class="chip">这一节学了什么</div>';
    $hl = array_values(array_filter((array)($cs['highlights'] ?? []), fn($x) => trim((string)$x) !== ''));
    if ($hl) { $sumCard .= '<ul class="plain">'; foreach (array_slice($hl, 0, 3) as $x) $sumCard .= '<li>' . $e($x) . '</li>'; $sumCard .= '</ul>'; }
    else $sumCard .= '<div class="empty">没有 AI 汇总</div>';
    $sumCard .= '</div>';

    $evalCard = '<div class="card"><div class="chip">评估</div>';
    if (!empty($cs['next_step'])) $evalCard .= '<div class="quote">' . $e($cs['next_step']) . '</div>';
    $silent = array_values(array_filter((array)($cs['silent_students'] ?? []), fn($x) => trim((string)$x) !== ''));
    if ($silent) $evalCard .= '<div class="chip" style="margin-top:8px">全程没提问</div><div>' . $e(implode('、', $silent)) . '</div>';
    if (empty($cs['next_step']) && !$silent) $evalCard .= '<div class="empty">—</div>';
    $evalCard .= '</div>';

    $probCard = '<div class="card"><div class="chip">问题</div>';
    $gaps = array_values(array_filter((array)($cs['knowledge_gaps'] ?? []), fn($x) => trim((string)$x) !== ''));
    $mis = array_values(array_filter((array)($cs['common_misconceptions'] ?? []), fn($x) => trim((string)$x) !== ''));
    if ($mis) { $probCard .= '<div class="chip">共性误区</div><ul class="plain">'; foreach (array_slice($mis, 0, 3) as $x) $probCard .= '<li>' . $e($x) . '</li>'; $probCard .= '</ul>'; }
    if ($gaps) { $probCard .= '<div class="chip">知识薄弱</div><ul class="plain">'; foreach (array_slice($gaps, 0, 3) as $x) $probCard .= '<li>' . $e($x) . '</li>'; $probCard .= '</ul>'; }
    if (!$mis && !$gaps) $probCard .= '<div class="empty">—</div>';
    $probCard .= '</div>';
    $body .= $sumCard . $evalCard . $probCard . '</div>';

    // 5 各种维度的图表分析
    $buckets = ['0 问' => 0, '1–2 问' => 0, '3–5 问' => 0, '6 问以上' => 0];
    foreach ($students as $s) {
        $q = (int)$s['questions'];
        if ($q === 0) $buckets['0 问']++;
        elseif ($q <= 2) $buckets['1–2 问']++;
        elseif ($q <= 5) $buckets['3–5 问']++;
        else $buckets['6 问以上']++;
    }
    $sub = 0;
    foreach ($students as $s) if (report_lab_rows($s)) $sub++;
    $noSub = count($students) - $sub;

    $topBars = [];
    foreach (array_slice($ranked, 0, 10) as $s) $topBars[report_person($s)] = (int)$s['questions'];

    $body .= '<h2>图表分析</h2><div class="two" style="margin-bottom:14px">'
        . '<div class="card"><div class="chip">提问分布</div>' . report_donut($buckets, 180, (string)array_sum($buckets)) . '</div>'
        . '<div class="card"><div class="chip">实验数据提交</div>' . report_donut(['交了' => $sub, '没交' => $noSub], 180, (string)count($students)) . '</div>'
        . '</div><div class="two">'
        . '<div class="card"><div class="chip">各组提问量</div>' . report_bars($gbars, ' 问', 480, 200) . '</div>'
        . '<div class="card"><div class="chip">提问最多的学生（前 10）</div>' . report_bars($topBars, ' 问', 480, 200) . '</div>'
        . '</div>';

    // 6 学情大表
    $body .= '<h2>学情大表</h2><div class="sec-note">按贡献度排序，点姓名进单页。</div>'
        . '<div class="card tbl-wrap"><table><thead><tr>'
        . '<th>学生</th><th>组</th><th>提问</th><th>聊天条数</th><th>实验数据</th><th>参与度</th><th>首次</th><th>最后</th><th>单页</th>'
        . '</tr></thead><tbody>';
    foreach ($ranked as $s) {
        $sm = is_array($s['summary'] ?? null) ? $s['summary'] : [];
        $eng = (int)($sm['engagement'] ?? 0);
        $body .= '<tr><td><a href="' . $e(report_student_url($sid, $s)) . '">' . $e(report_person($s)) . '</a></td>'
            . '<td>' . $e(($s['group'] ?? '') !== '' ? $s['group'] : '—') . '</td>'
            . '<td>' . (int)$s['questions'] . '</td>'
            . '<td>' . (int)($s['messages'] ?? 0) . '</td>'
            . '<td>' . (report_lab_rows($s) ? report_lab_rows($s) . ' 行' : '—') . '</td>'
            . '<td class="stars">' . ($eng ? str_repeat('●', $eng) : '—') . '</td>'
            . '<td>' . $e(report_when($s['first_at'] ?? null)) . '</td>'
            . '<td>' . $e(report_when($s['last_at'] ?? null)) . '</td>'
            . '<td><a href="' . $e(report_student_url($sid, $s)) . '">看</a></td></tr>';
    }
    $body .= '</tbody></table></div>';

    return report_shell((string)($r['title'] ?? '课堂报表'), $sid, '', $body);
}

// ---------------------------------------------------------------- 组页

function report_group_page(array $r, string $groupName, string $sid): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $groups = report_groups($r);
    $list = $groups[$groupName] ?? [];
    $gs = is_array($r['group_summaries'][$groupName] ?? null) ? $r['group_summaries'][$groupName] : [];

    $total = 0; $subN = 0;
    foreach ($list as $s) { $total += (int)$s['questions']; if (report_lab_rows($s)) $subN++; }

    $ranked = $list;
    usort($ranked, fn($a, $b) => [(int)$b['questions'], report_lab_rows($b)] <=> [(int)$a['questions'], report_lab_rows($a)]);

    $body = '<div class="top"><div><h1>' . $e($groupName) . '</h1>'
        . '<div class="meta">' . $e($r['title'] ?? '') . ' · ' . count($list) . ' 人 · ' . $total . ' 个提问 · '
        . $subN . ' 人交了实验数据</div></div><div>' . report_export_btn('/report/' . $sid . '/' . report_group_key($groups, $groupName), '导出本组 Word') . '</div></div>';

    // 1 成员
    $body .= '<h2>成员</h2><div class="card"><div class="chips">';
    foreach ($list as $s) {
        $body .= '<a class="pchip" href="' . $e(report_student_url($sid, $s)) . '">' . $e(report_person($s)) . '</a>';
    }
    $body .= '</div></div>';

    // 2 组内排名
    $bars = [];
    foreach ($ranked as $s) $bars[report_person($s)] = (int)$s['questions'];
    $body .= '<h2>组内排名</h2><div class="two">'
        . '<div class="card"><div class="chip">提问数</div>' . report_bars($bars, ' 问', 460, 200) . '</div>'
        . '<div class="card"><div class="chip">提问占比</div>' . report_donut($bars, 170, (string)$total) . '</div>'
        . '</div>';

    // 3 组记录单（同组学生共享这一张）
    $body .= '<h2>组记录单</h2><div class="sec-note">这一张是整组共用的，谁的记录都在上面。</div>'
        . '<div class="card tbl-wrap"><table><thead><tr>'
        . '<th>#</th><th>学生</th><th>提问</th><th>贡献</th><th>实验数据</th><th>参与度</th><th>开始</th><th>结束</th>'
        . '</tr></thead><tbody>';
    $i = 0;
    foreach ($ranked as $s) {
        $i++;
        $sm = is_array($s['summary'] ?? null) ? $s['summary'] : [];
        $eng = (int)($sm['engagement'] ?? 0);
        $body .= '<tr><td>' . $i . '</td>'
            . '<td><a href="' . $e(report_student_url($sid, $s)) . '">' . $e(report_person($s)) . '</a></td>'
            . '<td>' . (int)$s['questions'] . '</td>'
            . '<td>' . report_pct((int)$s['questions'], $total) . '%</td>'
            . '<td>' . (report_lab_rows($s) ? report_lab_rows($s) . ' 行' : '—') . '</td>'
            . '<td class="stars">' . ($eng ? str_repeat('●', $eng) : '—') . '</td>'
            . '<td>' . $e(report_when($s['first_at'] ?? null)) . '</td>'
            . '<td>' . $e(report_when($s['last_at'] ?? null)) . '</td></tr>';
    }
    $body .= '</tbody></table></div>';

    // 4 整组情况分析（AI）
    $body .= '<h2>整组情况分析</h2><div class="card">';
    $hasAI = false;
    if (!empty($gs['overview'])) { $hasAI = true; $body .= '<div class="quote">' . $e($gs['overview']) . '</div>'; }
    if (!empty($gs['strengths'])) {
        $hasAI = true;
        $body .= '<div class="chip" style="margin-top:10px">这组强在</div><ul class="plain">';
        foreach (array_slice((array)$gs['strengths'], 0, 3) as $x) $body .= '<li>' . $e($x) . '</li>';
        $body .= '</ul>';
    }
    if (!empty($gs['issues'])) {
        $hasAI = true;
        $body .= '<div class="chip">共性卡点</div><ul class="plain">';
        foreach (array_slice((array)$gs['issues'], 0, 3) as $x) $body .= '<li>' . $e($x) . '</li>';
        $body .= '</ul>';
    }
    if (!empty($gs['advice'])) { $hasAI = true; $body .= '<div class="chip" style="margin-top:8px">下一步</div><div>' . $e($gs['advice']) . '</div>'; }

    // AI 没跑出来就退回到逐生摘要的聚合
    if (!$hasAI) {
        $stuck = []; $mastered = []; $advice = [];
        foreach ($list as $s) {
            $sm = is_array($s['summary'] ?? null) ? $s['summary'] : [];
            foreach ((array)($sm['stuck_points'] ?? []) as $x) if (trim((string)$x) !== '') $stuck[] = report_person($s) . '：' . $x;
            foreach ((array)($sm['mastered'] ?? []) as $x) if (trim((string)$x) !== '') $mastered[] = report_person($s) . '：' . $x;
            if (!empty($sm['advice'])) $advice[] = report_person($s) . '：' . $sm['advice'];
        }
        if ($stuck) { $body .= '<div class="chip">卡在哪里</div><ul class="plain">'; foreach (array_slice($stuck, 0, 5) as $x) $body .= '<li>' . $e($x) . '</li>'; $body .= '</ul>'; }
        if ($mastered) { $body .= '<div class="chip">已经弄明白</div><ul class="plain">'; foreach (array_slice($mastered, 0, 5) as $x) $body .= '<li>' . $e($x) . '</li>'; $body .= '</ul>'; }
        if ($advice) { $body .= '<div class="chip">建议</div><ul class="plain">'; foreach (array_slice($advice, 0, 5) as $x) $body .= '<li>' . $e($x) . '</li>'; $body .= '</ul>'; }
        if (!$stuck && !$mastered && !$advice) $body .= '<div class="empty">这组没有对话记录。</div>';
    }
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
    $mine = (int)$s['questions'];
    $share = report_pct($mine, $gTotal);

    $msgs = [];
    try { $msgs = chat_messages($sid, (string)$s['no']); } catch (Throwable $ex) { }

    $crumb = '<a href="' . $e(report_group_key($groups, $gname)) . '">' . $e($gname) . '</a> / <span>' . $e(report_person($s)) . '</span>';

    $body = '<div class="top"><div><h1>' . $e(report_person($s)) . '</h1>'
        . '<div class="meta"><span class="tag g">' . $e($gname) . '</span> '
        . '<span class="chip">' . $mine . ' 个提问</span>'
        . '<span class="chip">组内贡献 ' . $share . '%</span>'
        . '<span class="chip">' . $e(report_when($s['first_at'] ?? null)) . ' ~ ' . $e(report_when($s['last_at'] ?? null)) . '</span></div></div>'
        . '<div>' . report_export_btn(report_student_url($sid, $s), '导出本页 Word') . '</div></div>';

    // 1 对话
    $body .= '<h2>对话</h2><div class="card chat">';
    if (!$msgs) {
        $body .= '<div class="empty">这一节没有提问。</div>';
    } else {
        $i = 0;
        foreach ($msgs as $m) {
            $isUser = (($m['role'] ?? 'user') === 'user');
            $body .= '<div class="turn ' . ($isUser ? 'me' : 'ai') . '" style="animation-delay:' . (0.02 * $i) . 's">'
                . '<div class="who">' . ($isUser ? '他' : '小柯') . '</div>'
                . '<div class="txt">' . $e($m['content'] ?? '') . '</div></div>';
            $i++;
        }
    }
    $body .= '</div>';

    // 2 贡献
    $body .= '<h2>贡献</h2><div class="card">'
        . report_pie(['自己' => max(1, $mine), '组内其他人' => max(1, $gTotal - $mine)], 170)
        . '<div class="chip" style="margin-top:10px">组内提问 ' . $gTotal . ' 个，他占 ' . $share . '%</div>'
        . '</div>';

    // 3 回顾
    $body .= '<h2>回顾</h2><div class="card">';
    if (!empty($sm['review'])) $body .= '<div>' . $e($sm['review']) . '</div>';
    elseif (!empty($sm['main_questions'])) {
        $body .= '<div class="chip">这一节问过</div><ul class="plain">';
        foreach (array_slice((array)$sm['main_questions'], 0, 5) as $q) $body .= '<li>' . $e($q) . '</li>';
        $body .= '</ul>';
    } elseif (!empty($sm['raw'])) {
        $body .= '<div class="quote">' . $e(mb_substr((string)$sm['raw'], 0, 300)) . '</div>';
    } else $body .= '<div class="empty">这一节没有留下记录。</div>';
    $body .= '</div>';

    // 4 亮点
    $body .= '<h2>亮点</h2><div class="card">';
    if (!empty($sm['mastered'])) {
        $body .= '<ul class="plain">';
        foreach ((array)$sm['mastered'] as $x) $body .= '<li>' . $e($x) . '</li>';
        $body .= '</ul>';
    } elseif (!empty($sm['main_questions'])) {
        $body .= '<div class="quote">主动问了 ' . count((array)$sm['main_questions']) . ' 个关键问题，敢开口就是进步。</div>';
    } else $body .= '<div class="empty">—</div>';
    $body .= '</div>';

    // 5 学习评估
    $eng = max(0, min(5, (int)($sm['engagement'] ?? 0)));
    $body .= '<h2>学习评估</h2><div class="card">'
        . '<div class="stars">' . str_repeat('●', $eng) . '<span style="color:#cfc9b8">' . str_repeat('●', 5 - $eng) . '</span></div>'
        . '<div class="chip">参与度 ' . $eng . ' / 5</div>'
        . '<div class="chip">实验数据 ' . (report_lab_rows($s) ? report_lab_rows($s) . ' 行' : '没交') . '</div>'
        . '<div class="chip">聊天 ' . (int)($s['messages'] ?? 0) . ' 条</div>'
        . (!empty($sm['off_topic']) ? '<div class="chip" style="color:var(--red)">有跑题</div>' : '')
        . '</div>';

    // 6 建议
    $body .= '<h2>建议</h2><div class="card">';
    $body .= !empty($sm['advice']) ? '<div>' . $e($sm['advice']) . '</div>' : '<div class="empty">—</div>';
    if (!empty($sm['stuck_points'])) {
        $body .= '<div class="chip" style="margin-top:8px">还卡着</div><ul class="plain">';
        foreach ((array)$sm['stuck_points'] as $x) $body .= '<li>' . $e($x) . '</li>';
        $body .= '</ul>';
    }
    if (!empty($sm['lab_problem'])) {
        $body .= '<div class="chip" style="margin-top:8px">实验数据问题</div><div class="quote">' . $e($sm['lab_problem']) . '</div>';
    }
    $body .= '</div>';

    return report_shell(report_person($s), $sid, $crumb, $body);
}
