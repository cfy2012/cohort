<?php
/**
 * Cohort · 课堂报表（多页 HTML）
 *
 * 结构：class 页 → 各组页 → 每个学生一页，互相用链接跳转。
 * 生成的是真正的网页文件，能投屏、能存档、能发给教研组，不依赖任何外部资源。
 *
 *   /report/<节次>/                 班级页
 *   /report/<节次>/group-1.html     第 1 组
 *   /report/<节次>/student-<学号>.html
 */

// ---------------------------------------------------------------- 数据整理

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

// ---------------------------------------------------------------- 公共外壳

function report_css(): string {
    return <<<CSS
:root{--ink:#1b1a17;--soft:#5d584e;--dim:#8b867b;--line:#e4dfd2;--bg:#fbfaf6;--card:#fff;--accent:#b4552d;--blue:#2f6df6;--ok:#2f8e5b;--warn:#c0392b}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.75 -apple-system,"Segoe UI","Microsoft YaHei",sans-serif}
a{color:inherit;text-decoration:none}
.wrap{max-width:1120px;margin:0 auto;padding:26px 22px 70px}
.crumb{font-size:12.5px;color:var(--dim);margin-bottom:10px}
.crumb a{border-bottom:1px dotted #c9c3b4}
.crumb a:hover{color:var(--accent)}
h1{font-size:25px;margin:0 0 6px;letter-spacing:.2px}
h2{font-size:16px;margin:30px 0 12px;display:flex;align-items:center;gap:8px}
h2::before{content:"";width:3px;height:15px;background:var(--accent);border-radius:2px;display:inline-block}
.meta{color:var(--soft);font-size:13px}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(118px,1fr));gap:10px;margin:18px 0 6px}
.kpi{background:var(--card);border:1px solid var(--line);border-radius:8px;padding:12px 14px}
.kpi b{display:block;font-size:23px;line-height:1.25}
.kpi span{font-size:12px;color:var(--dim)}
.card{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:16px 18px}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:12px}
.gcard{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:14px 16px;transition:.15s;display:block}
.gcard:hover{border-color:var(--accent);box-shadow:0 4px 14px rgba(180,85,45,.10);transform:translateY(-1px)}
.gcard .gt{display:flex;align-items:baseline;justify-content:space-between;gap:8px}
.gcard .gt b{font-size:15.5px}
.gcard .gt em{font-style:normal;font-size:12px;color:var(--dim)}
.names{color:var(--soft);font-size:12.5px;margin-top:6px;line-height:1.7}
table{width:100%;border-collapse:collapse;font-size:13.5px}
th,td{text-align:left;padding:9px 10px;border-bottom:1px solid #efeade}
th{font-size:11.5px;color:var(--dim);font-weight:600;letter-spacing:.03em}
tr:last-child td{border-bottom:0}
td a{color:var(--blue)}
td a:hover{text-decoration:underline}
.bar{height:7px;background:#efe9dc;border-radius:99px;overflow:hidden;min-width:60px}
.bar i{display:block;height:100%;background:var(--accent);border-radius:99px}
.bar.blue i{background:var(--blue)}
.rank{display:flex;align-items:center;gap:10px;padding:5px 0}
.rank .nm{width:88px;flex:0 0 88px;font-size:13px}
.rank .bar{flex:1}
.rank .vv{width:52px;text-align:right;font-size:12px;color:var(--dim)}
ul.plain{margin:6px 0 0;padding-left:18px}
ul.plain li{margin:3px 0}
.empty{color:var(--dim);font-size:13.5px}
.tag{display:inline-block;font-size:11.5px;color:var(--soft);border:1px solid var(--line);border-radius:99px;padding:1px 8px;background:#faf8f2}
.tag.g{color:#2453a8;border-color:#cfdcff;background:#eef3ff}
.chip{display:inline-block;font-size:11.5px;color:var(--dim);margin-right:10px}
.chat{margin-top:8px}
.turn{display:grid;grid-template-columns:44px 1fr;gap:10px;padding:10px 0;border-bottom:1px dashed #eee7d8}
.turn:last-child{border-bottom:0}
.turn .who{font-size:12px;color:var(--dim);text-align:right}
.turn .txt{white-space:pre-wrap;word-break:break-word}
.turn.me .txt{color:#2b2a24}
.turn.ai .txt{color:#33312a}
.quote{background:#f8f6ef;border-left:3px solid var(--accent);border-radius:0 6px 6px 0;padding:8px 12px;font-size:13.5px}
.stars{letter-spacing:3px;color:var(--accent);font-size:13px}
.foot{color:var(--dim);font-size:12px;margin-top:34px;border-top:1px solid var(--line);padding-top:10px}
.two{display:grid;grid-template-columns:1fr 1fr;gap:14px}
@media (max-width:820px){.two{grid-template-columns:1fr}.wrap{padding:18px 14px 60px}}
CSS;
}

function report_shell(string $title, string $sid, string $crumb, string $body): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    return '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
        . '<base href="/report/' . $e($sid) . '/">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . $e($title) . ' · Cohort</title><style>' . report_css() . '</style></head><body><div class="wrap">'
        . '<div class="crumb"><a href="./">班级报表</a>' . ($crumb !== '' ? ' / ' . $crumb : '') . '</div>'
        . $body
        . '<div class="foot">Cohort 课堂助教 · 这一页是静态文件，可以直接投屏、存档或发给教研组。</div>'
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
        return $t ? date('Y-m-d H:i', $t) : '—';
    };

    // 排序：组按提问数、学生按提问数
    $gq = [];
    foreach ($groups as $g => $list) { $q = 0; foreach ($list as $s) $q += (int)$s['questions']; $gq[$g] = $q; }
    arsort($gq);
    $maxG = max(1, $gq ? max($gq) : 1);

    $ranked = $students;
    usort($ranked, fn($a, $b) => (int)$b['questions'] <=> (int)$a['questions']);
    $maxQ = max(1, $ranked ? (int)$ranked[0]['questions'] : 1);

    $body = '<h1>' . $e($r['title'] ?? '课堂报表') . '</h1>'
        . '<div class="meta">' . $e($r['class'] ?? '') . (!empty($r['experiment']) ? ' · 实验：' . $e(report_exp_name((string)$r['experiment'])) : '')
        . ' · ' . $e($when($r['started_at'] ?? null)) . ' ~ ' . $e($when($r['ended_at'] ?? null))
        . ' · 生成于 ' . $e($when($r['generated_at'] ?? null)) . '</div>'
        . '<div class="kpis">'
        . '<div class="kpi"><b>' . (int)($tot['students'] ?? 0) . '</b><span>上课人数</span></div>'
        . '<div class="kpi"><b>' . (int)($tot['active'] ?? 0) . '</b><span>提过问的人</span></div>'
        . '<div class="kpi"><b>' . (int)($tot['exchanges'] ?? 0) . '</b><span>提问总数</span></div>'
        . '<div class="kpi"><b>' . count($groups) . '</b><span>分组</span></div>'
        . '</div>';

    // 小组卡片
    $body .= '<h2>分组（点进组页）</h2><div class="grid">';
    foreach ($gq as $g => $q) {
        $list = $groups[$g];
        $names = array_map('report_person', $list);
        $body .= '<a class="gcard" href="' . $e(report_group_key($groups, (string)$g)) . '">'
            . '<div class="gt"><b>' . $e($g) . '</b><em>' . count($list) . ' 人 · ' . $q . ' 问</em></div>'
            . '<div class="names">' . $e(implode('、', array_slice($names, 0, 8))) . (count($names) > 8 ? '…' : '') . '</div>'
            . '</a>';
    }
    $body .= '</div>';

    // 组别排名 + 学生贡献度
    $body .= '<div class="two"><div><h2>组别排名</h2><div class="card">';
    if ($gq) {
        foreach ($gq as $g => $q) {
            $body .= '<div class="rank"><span class="nm"><a href="' . $e(report_group_key($groups, (string)$g)) . '">' . $e($g) . '</a></span>'
                . '<span class="bar"><i style="width:' . round(100 * $q / $maxG) . '%"></i></span>'
                . '<span class="vv">' . $q . ' 问</span></div>';
        }
    } else $body .= '<div class="empty">没有分组数据</div>';
    $body .= '</div></div><div><h2>学生贡献度 · 积极度</h2><div class="card">';
    if ($ranked) {
        foreach (array_slice($ranked, 0, 10) as $s) {
            $body .= '<div class="rank"><span class="nm"><a href="' . $e(report_student_file($s)) . '">' . $e(report_person($s)) . '</a></span>'
                . '<span class="bar blue"><i style="width:' . round(100 * (int)$s['questions'] / $maxQ) . '%"></i></span>'
                . '<span class="vv">' . (int)$s['questions'] . ' 问</span></div>';
        }
    } else $body .= '<div class="empty">这一节没人提问</div>';
    $body .= '</div></div></div>';

    // 课程总结
    $body .= '<h2>课程总结</h2><div class="card">';
    $sec = function (string $label, $val) use ($e) {
        $arr = is_array($val) ? array_values(array_filter($val, fn($x) => trim((string)$x) !== '')) : ($val ? [$val] : []);
        echo '<div class="chip">' . $e($label) . '</div>';
        if (!$arr) { echo '<div class="empty">—</div>'; return; }
        echo '<ul class="plain">';
        foreach ($arr as $x) echo '<li>' . $e($x) . '</li>';
        echo '</ul>';
    };
    ob_start();
    $sec('亮点', $cs['highlights'] ?? []);
    $sec('常见误区', $cs['common_misconceptions'] ?? []);
    $sec('薄弱知识点', $cs['knowledge_gaps'] ?? []);
    $sec('整节没开口', $cs['silent_students'] ?? []);
    $sec('下节课该补', $cs['next_step'] ?? '');
    $sum = ob_get_clean();
    $body .= $sum ?: '<div class="empty">这一节 AI 没能汇总全班结论，先看各组页。</div>';
    $body .= '</div>';

    // 各维度图表分析
    $body .= '<h2>各维度分析</h2><div class="card two"><div><div class="chip">提问分布</div>';
    $buckets = ['0 问' => 0, '1–2 问' => 0, '3–5 问' => 0, '6 问以上' => 0];
    foreach ($students as $s) {
        $q = (int)$s['questions'];
        if ($q === 0) $buckets['0 问']++;
        elseif ($q <= 2) $buckets['1–2 问']++;
        elseif ($q <= 5) $buckets['3–5 问']++;
        else $buckets['6 问以上']++;
    }
    $maxB = max(1, max($buckets));
    foreach ($buckets as $k => $v) {
        $body .= '<div class="rank"><span class="nm">' . $e($k) . '</span><span class="bar"><i style="width:' . round(100 * $v / $maxB) . '%"></i></span><span class="vv">' . $v . ' 人</span></div>';
    }
    $body .= '</div><div><div class="chip">实验数据提交</div>';
    $sub = 0; $nosub = 0;
    foreach ($students as $s) { if (!empty($s['lab']['count'])) $sub++; else $nosub++; }
    $body .= '<div class="rank"><span class="nm">交了的</span><span class="bar blue"><i style="width:' . round(100 * $sub / max(1, $sub + $nosub)) . '%"></i></span><span class="vv">' . $sub . ' 人</span></div>'
        . '<div class="rank"><span class="nm">没交的</span><span class="bar"><i style="width:' . round(100 * $nosub / max(1, $sub + $nosub)) . '%"></i></span><span class="vv">' . $nosub . ' 人</span></div>'
        . '<div class="empty" style="margin-top:8px">点组名进组页，点学生名进个人页，能看到每个人的原始对话。</div>'
        . '</div></div>';

    return report_shell((string)($r['title'] ?? '课堂报表'), $sid, '', $body);
}

// ---------------------------------------------------------------- 组页

function report_group_page(array $r, string $groupName, string $sid): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $groups = report_groups($r);
    $list = $groups[$groupName] ?? [];
    $total = 0;
    foreach ($list as $s) $total += (int)$s['questions'];
    $maxQ = 1;
    foreach ($list as $s) $maxQ = max($maxQ, (int)$s['questions']);

    $stuck = []; $mastered = []; $advice = [];
    foreach ($list as $s) {
        $sm = is_array($s['summary'] ?? null) ? $s['summary'] : [];
        foreach ((array)($sm['stuck_points'] ?? []) as $x) if (trim((string)$x) !== '') $stuck[] = $s['name'] . '：' . $x;
        foreach ((array)($sm['mastered'] ?? []) as $x) if (trim((string)$x) !== '') $mastered[] = $s['name'] . '：' . $x;
        if (!empty($sm['advice'])) $advice[] = $s['name'] . '：' . $sm['advice'];
    }

    $body = '<h1>' . $e($groupName) . '</h1>'
        . '<div class="meta">' . $e($r['title'] ?? '') . ' · ' . count($list) . ' 人 · 共 ' . $total . ' 个提问</div>';

    $body .= '<h2>组员</h2><div class="card"><table><thead><tr><th>学生</th><th>提问</th><th>组内贡献</th><th>实验数据</th><th>参与度</th></tr></thead><tbody>';
    $shareMax = max(1, $total);
    foreach ($list as $s) {
        $sm = is_array($s['summary'] ?? null) ? $s['summary'] : [];
        $eng = (int)($sm['engagement'] ?? 0);
        $body .= '<tr><td><a href="' . $e(report_student_file($s)) . '">' . $e(report_person($s)) . '</a></td>'
            . '<td>' . (int)$s['questions'] . '</td>'
            . '<td><div class="bar" style="min-width:90px"><i style="width:' . round(100 * (int)$s['questions'] / $shareMax) . '%"></i></div></td>'
            . '<td>' . (!empty($s['lab']['count']) ? (int)$s['lab']['count'] . ' 行' : '—') . '</td>'
            . '<td>' . ($eng ? str_repeat('●', $eng) . str_repeat('○', 5 - $eng) : '—') . '</td></tr>';
    }
    $body .= '</tbody></table></div>';

    $body .= '<h2>组内排名</h2><div class="card">';
    $sorted = $list;
    usort($sorted, fn($a, $b) => (int)$b['questions'] <=> (int)$a['questions']);
    foreach ($sorted as $s) {
        $body .= '<div class="rank"><span class="nm"><a href="' . $e(report_student_file($s)) . '">' . $e(report_person($s)) . '</a></span>'
            . '<span class="bar"><i style="width:' . round(100 * (int)$s['questions'] / $maxQ) . '%"></i></span>'
            . '<span class="vv">' . (int)$s['questions'] . ' 问</span></div>';
    }
    $body .= '</div>';

    $body .= '<h2>整组情况分析</h2><div class="card">';
    $block = function (string $label, array $arr) use ($e) {
        echo '<div class="chip">' . $e($label) . '</div>';
        if (!$arr) { echo '<div class="empty">—</div>'; return; }
        echo '<ul class="plain">';
        foreach ($arr as $x) echo '<li>' . $e($x) . '</li>';
        echo '</ul>';
    };
    ob_start();
    $block('卡在哪里', array_slice($stuck, 0, 8));
    $block('已经弄明白', array_slice($mastered, 0, 8));
    $block('给这一组的建议', array_slice($advice, 0, 6));
    $body .= ob_get_clean();
    if (!$stuck && !$mastered) $body .= '<div class="empty">这一组没有提问记录，看看实验数据提交情况。</div>';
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
        . '<span class="chip">首次 ' . $e($when($s['first_at'] ?? null)) . ' · 最后 ' . $e($when($s['last_at'] ?? null)) . '</span></div>';

    // 对话
    $body .= '<h2>对话</h2><div class="card chat">';
    if (!$msgs) {
        $body .= '<div class="empty">这一节没有向 AI 提问。</div>';
    } else {
        foreach ($msgs as $m) {
            $isUser = (($m['role'] ?? 'user') === 'user');
            $body .= '<div class="turn ' . ($isUser ? 'me' : 'ai') . '">'
                . '<div class="who">' . ($isUser ? '他' : '小柯') . '</div>'
                . '<div class="txt">' . $e($m['content'] ?? '') . '</div></div>';
        }
    }
    $body .= '</div>';

    // 贡献
    $body .= '<div class="two"><div><h2>贡献</h2><div class="card">'
        . '<div class="rank"><span class="nm">提问</span><span class="bar"><i style="width:' . $share . '%"></i></span><span class="vv">' . $share . '%</span></div>'
        . '<div class="chip">组内共 ' . $gTotal . ' 个提问</div>'
        . '<div class="chip">实验数据 ' . (!empty($s['lab']['count']) ? (int)$s['lab']['count'] . ' 行' : '没交') . '</div>'
        . '</div></div><div><h2>回顾</h2><div class="card">';
    if (!empty($sm['main_questions'])) {
        $body .= '<div class="chip">他问过的关键问题</div><ul class="plain">';
        foreach ((array)$sm['main_questions'] as $q) $body .= '<li>' . $e($q) . '</li>';
        $body .= '</ul>';
    } else {
        $body .= '<div class="empty">没有可归纳的问题。</div>';
    }
    $body .= '</div></div></div>';

    // 亮点 / 评估 / 建议
    $body .= '<h2>亮点</h2><div class="card">';
    if (!empty($sm['mastered'])) {
        $body .= '<ul class="plain">';
        foreach ((array)$sm['mastered'] as $x) $body .= '<li>' . $e($x) . '</li>';
        $body .= '</ul>';
    } elseif (!empty($sm['raw'])) {
        $body .= '<div class="quote">' . $e(mb_substr((string)$sm['raw'], 0, 400)) . '</div>';
    } else $body .= '<div class="empty">—</div>';
    $body .= '</div>';

    $eng = (int)($sm['engagement'] ?? 0);
    $body .= '<h2>学习评估</h2><div class="card">'
        . '<div class="stars">' . str_repeat('●', max(0, min(5, $eng))) . str_repeat('○', 5 - max(0, min(5, $eng))) . '</div>'
        . '<div class="chip" style="margin-top:4px">参与度 ' . $eng . ' / 5'
        . (!empty($sm['off_topic']) ? ' · <b style="color:#c0392b">有跑题</b>' : '') . '</div>';
    if (!empty($sm['lab_problem'])) {
        $body .= '<div class="chip">实验数据里看出的问题</div><div class="quote">' . $e($sm['lab_problem']) . '</div>';
    }
    $body .= '</div>';

    $body .= '<h2>建议</h2><div class="card">';
    $body .= !empty($sm['advice']) ? '<div>' . $e($sm['advice']) . '</div>' : '<div class="empty">—</div>';
    if (!empty($sm['stuck_points'])) {
        $body .= '<div class="chip" style="margin-top:10px">还卡着的地方</div><ul class="plain">';
        foreach ((array)$sm['stuck_points'] as $x) $body .= '<li>' . $e($x) . '</li>';
        $body .= '</ul>';
    }
    $body .= '</div>';

    return report_shell(report_person($s), $sid, $crumb, $body);
}
