<?php
/**
 * Cohort · 课堂报表 → 独立 HTML
 * 一个文件、双击就能看：学生是图上的点，点进去是这名学生的完整记录。
 * 不依赖外网、不依赖 JS 库，断网也能开，投屏也能看清。
 */

function report_html_render(array $r): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $students = $r['students'] ?? [];
    $cs = $r['class_summary'] ?? [];
    $tot = $r['totals'] ?? [];

    // 按组聚合
    $groups = [];
    foreach ($students as $s) {
        $g = trim((string)($s['group'] ?? '')) ?: '未分组';
        $groups[$g][] = $s;
    }
    ksort($groups, SORT_NATURAL);

    $maxQ = 1;
    foreach ($students as $s) $maxQ = max($maxQ, (int)$s['questions']);

    $star = function (int $n): string {
        $n = max(0, min(5, $n));
        return str_repeat('●', $n) . str_repeat('○', 5 - $n);
    };
    $when = function (?string $iso): string {
        if (!$iso) return '—';
        $t = strtotime($iso);
        return $t ? date('m-d H:i', $t) : '—';
    };

    ob_start(); ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>课堂报表 · <?= $e($r['title'] ?? '') ?> · <?= $e($r['class'] ?? '') ?></title>
<style>
:root{--ink:#1b1a17;--mute:#6f6b62;--line:#e6e2d8;--bg:#fbfaf6;--accent:#2f6df6;--warm:#e8763a;--ok:#2f9e63}
*{box-sizing:border-box}
body{margin:0;font:15px/1.7 -apple-system,"Segoe UI","Microsoft YaHei",sans-serif;color:var(--ink);background:var(--bg)}
.wrap{max-width:1180px;margin:0 auto;padding:28px 22px 80px}
h1{font-size:26px;margin:0 0 6px}
.meta{color:var(--mute);font-size:13.5px}
.kpis{display:flex;gap:12px;flex-wrap:wrap;margin:20px 0 8px}
.kpi{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;min-width:120px}
.kpi b{display:block;font-size:24px;line-height:1.2}
.kpi span{color:var(--mute);font-size:12.5px}
h2{font-size:17px;margin:34px 0 12px;padding-left:10px;border-left:3px solid var(--accent)}
.panel{background:#fff;border:1px solid var(--line);border-radius:14px;padding:16px 18px}
.map{background:#fff;border:1px solid var(--line);border-radius:14px;padding:8px 6px 4px;overflow:auto}
svg text{font-family:-apple-system,"Microsoft YaHei",sans-serif}
.node{cursor:pointer}
.node circle{transition:r .15s,fill .15s}
.node:hover circle{stroke:#1b1a17;stroke-width:2}
.legend{color:var(--mute);font-size:12.5px;padding:2px 12px 10px}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(330px,1fr));gap:14px}
.stu{background:#fff;border:1px solid var(--line);border-radius:14px;padding:15px 16px;scroll-margin-top:16px}
.stu:target{border-color:var(--accent);box-shadow:0 0 0 3px #2f6df61f}
.stu h3{margin:0;font-size:16px;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.tag{font-size:11.5px;color:var(--mute);border:1px solid var(--line);border-radius:99px;padding:1px 8px;background:#faf9f5}
.tag.g{color:#1e4fb8;border-color:#c9d8ff;background:#eef3ff}
.stu .row{font-size:13.5px;color:var(--mute);margin:4px 0 10px}
.stu ul{margin:6px 0 10px;padding-left:18px}
.stu li{margin:3px 0}
.sec{font-size:12px;color:var(--mute);letter-spacing:.04em;margin:12px 0 4px;text-transform:uppercase}
.quote{background:#f7f6f1;border-left:3px solid var(--warm);border-radius:0 8px 8px 0;padding:8px 12px;font-size:13.5px;color:#3b3934;margin:4px 0}
.bar{height:6px;background:#eee9dd;border-radius:99px;overflow:hidden;margin-top:8px}
.bar i{display:block;height:100%;background:var(--accent);border-radius:99px}
.empty{color:var(--mute);font-size:13.5px}
.foot{color:var(--mute);font-size:12.5px;margin-top:40px}
@media print{.map{page-break-inside:avoid}.stu{page-break-inside:avoid}}
</style>
</head>
<body>
<div class="wrap">
  <h1><?= $e($r['title'] ?? '课堂报表') ?></h1>
  <div class="meta">
    <?= $e($r['class'] ?? '') ?><?php if (!empty($r['experiment'])): ?> · 实验：<?= $e($r['experiment']) ?><?php endif; ?>
    · <?= $e($when($r['started_at'] ?? null)) ?> ~ <?= $e($when($r['ended_at'] ?? null)) ?>
    · 生成于 <?= $e($when($r['generated_at'] ?? null)) ?>
  </div>

  <div class="kpis">
    <div class="kpi"><b><?= (int)($tot['students'] ?? 0) ?></b><span>上课人数</span></div>
    <div class="kpi"><b><?= (int)($tot['active'] ?? 0) ?></b><span>提过问的人</span></div>
    <div class="kpi"><b><?= (int)($tot['exchanges'] ?? 0) ?></b><span>提问总数</span></div>
    <div class="kpi"><b><?= count($groups) ?></b><span>分组</span></div>
  </div>

  <h2>全班星图</h2>
  <div class="map">
    <div class="legend">点任意一个点，直接跳到这名学生的记录；点越大，提问越多。</div>
    <?= report_svg_map($groups, $maxQ) ?>
  </div>

  <h2>这一节课的结论</h2>
  <div class="panel">
    <?php
      $row = function (string $label, $val, string $cls = '') use ($e) {
          $arr = is_array($val) ? array_filter($val, fn($x) => trim((string)$x) !== '') : ($val ? [$val] : []);
          echo '<div class="sec">' . $e($label) . '</div>';
          if (!$arr) { echo '<div class="empty">—</div>'; return; }
          echo '<ul>';
          foreach ($arr as $x) echo '<li class="' . $cls . '">' . $e($x) . '</li>';
          echo '</ul>';
      };
      $row('精彩的问题 / 亮点', $cs['highlights'] ?? []);
      $row('全班常见误区', $cs['common_misconceptions'] ?? []);
      $row('普遍薄弱的知识点', $cs['knowledge_gaps'] ?? []);
      $row('整节没开口的学生', $cs['silent_students'] ?? []);
      if (!empty($cs['next_step'])) $row('下一节课最该补的一件事', $cs['next_step']);
      if (!$cs) echo '<div class="empty">这一节 AI 没能汇总全班结论（只做了逐生统计），对照下面的个人记录看即可。</div>';
    ?>
  </div>

  <?php foreach ($groups as $g => $list):
      $sum = 0; foreach ($list as $s) $sum += (int)$s['questions'];
  ?>
  <h2><?= $e($g) ?> · <?= count($list) ?> 人 · <?= $sum ?> 个问题</h2>
  <div class="grid">
    <?php foreach ($list as $s):
        $sm = is_array($s['summary'] ?? null) ? $s['summary'] : null;
        $lab = $s['lab'] ?? null;
        $share = $sum > 0 ? round(100 * (int)$s['questions'] / $sum) : 0;
        // 亮点对话：取这名学生最长的一条提问
        $best = '';
        foreach ($list as $x) {}
    ?>
    <div class="stu" id="stu-<?= $e($s['no']) ?>">
      <h3><?= $e($s['name']) ?>
        <span class="tag g"><?= $e($s['group'] ?: '未分组') ?></span>
        <span class="tag"><?= (int)$s['questions'] ?> 问</span>
        <?php if ($lab): ?><span class="tag">交了 <?= (int)($lab['count'] ?? 0) ?> 行数据</span><?php endif; ?>
      </h3>
      <div class="row">首次 <?= $e($when($s['first_at'] ?? null)) ?> · 最后 <?= $e($when($s['last_at'] ?? null)) ?> · 组内提问占比 <?= $share ?>%</div>
      <div class="bar"><i style="width:<?= $share ?>%"></i></div>

      <?php if ($sm): ?>
        <?php if (!empty($sm['main_questions'])): ?>
          <div class="sec">他问的关键问题</div>
          <ul><?php foreach ((array)$sm['main_questions'] as $q) echo '<li>' . $e($q) . '</li>'; ?></ul>
        <?php endif; ?>
        <?php if (!empty($sm['stuck_points'])): ?>
          <div class="sec">卡在哪里</div>
          <ul><?php foreach ((array)$sm['stuck_points'] as $q) echo '<li>' . $e($q) . '</li>'; ?></ul>
        <?php endif; ?>
        <?php if (!empty($sm['mastered'])): ?>
          <div class="sec">已经弄明白的</div>
          <ul><?php foreach ((array)$sm['mastered'] as $q) echo '<li>' . $e($q) . '</li>'; ?></ul>
        <?php endif; ?>
        <?php if (!empty($sm['lab_problem'])): ?>
          <div class="sec">实验数据里看出的问题</div>
          <div class="quote"><?= $e($sm['lab_problem']) ?></div>
        <?php endif; ?>
        <div class="sec">评估</div>
        <div><?= $star((int)($sm['engagement'] ?? 0)) ?> 参与度<?= !empty($sm['off_topic']) ? ' · <b style="color:#c0392b">有跑题</b>' : '' ?>
          <?php if (!empty($sm['advice'])): ?><div style="margin-top:4px"><?= $e($sm['advice']) ?></div><?php endif; ?>
        </div>
      <?php elseif (!empty($s['summary']['raw'])): ?>
        <div class="sec">AI 原文（未结构化）</div>
        <div class="quote"><?= $e($s['summary']['raw']) ?></div>
      <?php else: ?>
        <div class="empty">这一节没有向 AI 提问<?= $lab ? '，但交了实验数据' : '' ?>。</div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>

  <div class="foot">
    生成方式：<?= ($r['mode'] ?? '') === 'ai' ? '逐生 AI 摘要 + 全班汇总' : '纯统计（生成时 AI 不可用）' ?>
    <?php if (!empty($r['ai_note'])): ?> · <?= $e($r['ai_note']) ?><?php endif; ?>
    <br>Cohort 课堂助教 · 本页是静态文件，可以直接发给教研组或存档。
  </div>
</div>
<script>
// 点图上的点 → 滚到对应学生卡片
document.querySelectorAll('.node').forEach(function (n) {
  n.addEventListener('click', function () {
    var t = document.getElementById('stu-' + this.getAttribute('data-no'));
    if (t) t.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
});
</script>
</body>
</html>
<?php
    return (string)ob_get_clean();
}

/** 星图：每个组一个星系，组内学生是点，点大小=提问数 */
function report_svg_map(array $groups, int $maxQ): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $cols = min(3, max(1, count($groups)));
    $rows = (int)ceil(count($groups) / max(1, $cols));
    $cellW = 380; $cellH = 340;
    $W = $cols * $cellW; $H = max(320, $rows * $cellH);
    $out = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" height="' . min(900, $H) . '" role="img" aria-label="学生星图">';
    $out .= '<defs><radialGradient id="glow"><stop offset="0%" stop-color="#2f6df6" stop-opacity=".18"/><stop offset="100%" stop-color="#2f6df6" stop-opacity="0"/></radialGradient></defs>';
    $i = 0;
    foreach ($groups as $g => $list) {
        $cx = ($i % $cols) * $cellW + $cellW / 2;
        $cy = (int)floor($i / $cols) * $cellH + $cellH / 2 - 10;
        $out .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . ($cellW * 0.42) . '" fill="url(#glow)"/>';
        $out .= '<text x="' . $cx . '" y="' . ($cy - $cellH * 0.30) . '" text-anchor="middle" font-size="14" font-weight="600" fill="#1b1a17">' . $e($g) . '</text>';
        $out .= '<text x="' . $cx . '" y="' . ($cy - $cellH * 0.30 + 18) . '" text-anchor="middle" font-size="11.5" fill="#6f6b62">' . count($list) . ' 人</text>';

        $n = count($list);
        foreach ($list as $k => $s) {
            $ang = -M_PI / 2 + 2 * M_PI * ($k / max(1, $n));
            $rad = 46 + 62 * (($k % 2) ? 1 : 0.55);
            $x = $cx + cos($ang) * $rad;
            $y = $cy + sin($ang) * $rad;
            $q = (int)$s['questions'];
            $rr = 5 + 13 * sqrt($q / max(1, $maxQ));
            $color = $q === 0 ? '#c9c4b8' : ($q >= $maxQ * 0.6 ? '#2f6df6' : '#7ea3f0');
            $out .= '<line x1="' . $cx . '" y1="' . $cy . '" x2="' . round($x) . '" y2="' . round($y) . '" stroke="#ded8ca" stroke-width="1"/>';
            $out .= '<g class="node" data-no="' . $e($s['no']) . '">'
                  . '<circle cx="' . round($x) . '" cy="' . round($y) . '" r="' . round($rr) . '" fill="' . $color . '" fill-opacity=".85" stroke="#fff" stroke-width="1.5"/>'
                  . '<text x="' . round($x) . '" y="' . round($y + $rr + 13) . '" text-anchor="middle" font-size="11" fill="#3b3934">' . $e($s['name']) . '</text>'
                  . '</g>';
        }
        $i++;
    }
    return $out . '</svg>';
}
