<?php
/**
 * Cohort · 实时学情
 * 课堂上一边上一边算：每个学生此刻的提问数、实验提交数据、归属组；
 * 每组一份 AI 点评，全班一份总评。AI 只在这个数据有变化时重算，避免刷屏。
 * 课程结束后报表用的是 report.php 的流水线，这里专供"现在"。
 */

function live_dir(): string { return DATA_DIR . '/live'; }

function live_cache_path(string $sessionId): string {
    $safe = preg_replace('/[^a-zA-Z0-9\-]/', '', $sessionId);
    return live_dir() . '/' . $safe . '.json';
}

/** 一个学生这节课的实验提交（最新一次），没有就 null */
function live_lab_latest(array $session, string $no): ?array {
    $f = DATA_DIR . '/lab/' . preg_replace('/[^a-zA-Z0-9\-]/', '', $session['id'])
       . '/' . preg_replace('/[^a-zA-Z0-9\-]/', '', $no) . '.json';
    if (!is_file($f)) return null;
    $d = json_read($f, []);
    $subs = (array)($d['submissions'] ?? []);
    if (!$subs) return null;
    // 取最近提交的那一份
    $best = null; $bestAt = '';
    foreach ($subs as $slug => $s) {
        $latest = $s['latest'] ?? null;
        if (!$latest) continue;
        $at = (string)($latest['at'] ?? '');
        if ($best === null || $at > $bestAt) { $best = $latest; $best['slug'] = $slug; $bestAt = $at; }
    }
    return $best;
}

/**
 * 采集当前场次的学情快照。
 * 返回：session 基本信息 + groups（含每生提问数/提交/参与度）+ signature。
 */
function live_collect(?array $session): array {
    if (!$session) {
        return ['ok' => false, 'session' => null, 'groups' => [], 'signature' => '', 'ai' => ai_models()['ok']];
    }
    $attendees = (array)($session['attendees'] ?? []);
    $statOf = function (string $no) use ($session, $attendees): array {
        $msgs = chat_messages($session['id'], $no);
        $q = 0; $lastAt = null;
        foreach ($msgs as $m) {
            if (($m['role'] ?? '') === 'user') { $q++; $lastAt = $m['at'] ?? $lastAt; }
        }
        $seen = strtotime((string)($attendees[$no]['last_seen'] ?? '')) ?: 0;
        $lab = live_lab_latest($session, $no);
        return [
            'no'          => $no,
            'name'        => (string)($attendees[$no]['name'] ?? ''),
            'joined'      => isset($attendees[$no]),
            'online'      => (time() - $seen) < 120,
            'questions'   => $q,
            'last_at'     => $lastAt,
            'lab_count'   => $lab ? (int)($lab['count'] ?? 0) : 0,
            'lab_slug'    => $lab['slug'] ?? '',
            'lab_at'      => $lab['at'] ?? null,
            'lab'         => $lab,
        ];
    };

    $groups = [];
    foreach (session_groups_resolved($session) as $g) {
        $rows = [];
        foreach ($g['members'] as $m) $rows[] = $statOf($m['no']);
        $groups[] = [
            'id'      => $g['id'],
            'name'    => $g['name'],
            'students'=> $rows,
            'questions' => array_sum(array_map(fn($r) => $r['questions'], $rows)),
            'lab_subs'  => count(array_filter($rows, fn($r) => $r['lab_count'] > 0)),
            'headcount' => count($rows),
            'joined'    => count(array_filter($rows, fn($r) => $r['joined'])),
        ];
    }

    // 签名：只跟统计数据有关，数据变了才重算点评
    $sigSrc = [];
    foreach ($groups as $g) {
        $sigSrc[] = $g['id'] . ':' . $g['questions'] . ':' . $g['lab_subs'] . ':' . $g['joined'];
        foreach ($g['students'] as $s) $sigSrc[] = $s['no'] . '=' . $s['questions'] . '/' . $s['lab_count'];
    }
    $signature = md5(implode('|', $sigSrc));

    return [
        'ok'        => true,
        'session'   => [
            'id' => $session['id'], 'title' => $session['title'],
            'class' => $session['class'], 'status' => $session['status'],
        ],
        'groups'    => $groups,
        'signature' => $signature,
        'ai'        => ai_models()['ok'],
        'at'        => now_iso(),
    ];
}

/** 把一组学生的数据压成给 AI 看的文字（含实验提交的表） */
function live_group_context(array $session, array $group): string {
    $lines = [];
    $lines[] = '分组：' . $group['name'] . '（' . $group['headcount'] . ' 人，已进课堂 ' . $group['joined'] . ' 人）';
    foreach ($group['students'] as $s) {
        $one = '- ' . ($s['name'] ?: ('#' . $s['no'])) . '：提问 ' . $s['questions'] . ' 条';
        if ($s['lab_count'] > 0 && !empty($s['lab'])) {
            $lab = $s['lab'];
            $one .= '；实验提交 ' . $s['lab_count'] . ' 行';
            $cols = array_slice((array)($lab['columns'] ?? []), 0, 6);
            if ($cols) $one .= '（' . implode(' / ', $cols) . '）';
            $rows = array_slice((array)($lab['rows'] ?? []), 0, 6);
            $rs = [];
            foreach ($rows as $r) $rs[] = implode(',', array_slice((array)$r, 0, 6));
            if ($rs) $one .= ' 数据：' . implode(' ; ', $rs);
        } elseif ($s['joined']) {
            $one .= '；还没提交实验数据';
        } else {
            $one .= '；未进课堂';
        }
        $lines[] = $one;
    }
    return implode("\n", $lines);
}

/** 取缓存 */
function live_notes_read(string $sessionId): array {
    $d = json_read(live_cache_path($sessionId), []);
    return [
        'groups'  => (array)($d['groups'] ?? []),
        'overall' => $d['overall'] ?? null,
    ];
}

function live_notes_write(string $sessionId, array $notes): void {
    json_atomic_write(live_cache_path($sessionId), $notes);
}

/** 生成一组点评（force=true 时忽略缓存）。返回 {text, at, sig} */
function live_analyze_group(array $session, array $group, bool $force = false): array {
    $sig = md5(live_group_context($session, $group));
    $notes = live_notes_read($session['id']);
    $cached = $notes['groups'][$group['id']] ?? null;
    if (!$force && $cached && ($cached['sig'] ?? '') === $sig && !empty($cached['text'])) {
        return $cached;
    }

    $sys = '你是一名随堂听课的教研员，正在看一个小组的实时学情。'
         . '用简洁、具体的中文写 3～5 句点评：这组整体在干什么、卡在哪、谁需要老师过去看一眼、下一步建议。'
         . '不要复述数据，不要空话套话，不要 Markdown，不要分条编号。只写一段话。';
    $user = "课程《{$session['title']}》，当前是实时数据：\n\n" . live_group_context($session, $group);

    $r = ai_chat([
        ['role' => 'system', 'content' => $sys],
        ['role' => 'user',   'content' => $user],
    ], ['temperature' => 0.3, 'max_tokens' => 360]);

    $text = $r['ok'] ? trim($r['content']) : '';
    $note = [
        'text' => $text,
        'at'   => now_iso(),
        'sig'  => $sig,
        'ok'   => $r['ok'],
        'error'=> $r['ok'] ? null : ($r['error'] ?? 'AI 未响应'),
    ];
    $notes['groups'][$group['id']] = $note;
    live_notes_write($session['id'], $notes);
    return $note;
}

/** 全班总评 */
function live_analyze_overall(array $session, array $groups, bool $force = false): array {
    $notes = live_notes_read($session['id']);
    $sig = md5(implode('|', array_map(fn($g) => $g['id'] . $g['questions'] . $g['lab_subs'] . $g['joined'], $groups)));
    $cached = $notes['overall'] ?? null;
    if (!$force && $cached && ($cached['sig'] ?? '') === $sig && !empty($cached['text'])) return $cached;

    $parts = [];
    foreach ($groups as $g) {
        $note = $notes['groups'][$g['id']] ?? null;
        $parts[] = $g['name'] . '：提问' . $g['questions'] . '，提交' . $g['lab_subs'] . '/' . $g['headcount']
                 . ($note && !empty($note['text']) ? '。点评：' . $note['text'] : '');
    }
    $sys = '你是教研组长，在一节实验课的进行中做整体把控。'
         . '用 4～6 句中文给出全班总评：各组进度差异、共性卡点、最该马上处理的一件事、下一步怎么推进。'
         . '具体，不空谈，不分条，不用 Markdown。';
    $user = "课程《{$session['title']}》，共 " . count($groups) . " 组。\n" . implode("\n", $parts);

    $r = ai_chat([
        ['role' => 'system', 'content' => $sys],
        ['role' => 'user',   'content' => $user],
    ], ['temperature' => 0.25, 'max_tokens' => 480]);

    $note = [
        'text' => $r['ok'] ? trim($r['content']) : '',
        'at'   => now_iso(),
        'sig'  => $sig,
        'ok'   => $r['ok'],
        'error'=> $r['ok'] ? null : ($r['error'] ?? 'AI 未响应'),
    ];
    $notes['overall'] = $note;
    live_notes_write($session['id'], $notes);
    return $note;
}

/** 老师对某组追问（AI 对话）；$group 为空时按全班答 */
function live_ask(array $session, ?array $group, string $question, array $groups = []): array {
    if ($group) {
        $ctx = live_group_context($session, $group);
    } else {
        $lines = [];
        foreach ($groups as $g) {
            $lines[] = $g['name'] . '：' . $g['headcount'] . ' 人，到课 ' . $g['joined']
                     . '，提问 ' . $g['questions'] . ' 条，交实验 ' . $g['lab_subs'] . '/' . $g['headcount'];
            foreach ($g['students'] as $s) {
                $lines[] = '  - ' . ($s['name'] ?: ('#' . $s['no'])) . '：提问 ' . $s['questions']
                         . ($s['lab_count'] > 0 ? '，实验 ' . $s['lab_count'] . ' 行' : '，未交实验')
                         . ($s['online'] ? '' : '（离线）');
            }
        }
        $ctx = $lines ? implode("\n", $lines) : '（还没有学生进课堂）';
    }
    $sys = '你是随堂 AI 助教，正在回答老师关于课堂实时数据的追问。'
         . '只输出你对老师的回答本身：短、直接、可执行，数据不足就直说。不用 Markdown。'
         . '不要复述老师的问题，不要在回答里写「老师问：」「老师：」这类对话标签，'
         . '不要自问自答，不要替老师接着往下说。';
    $user = "课程《{$session['title']}》\n以下实时学情：\n{$ctx}\n\n老师的追问：{$question}";
    $r = ai_chat([
        ['role' => 'system', 'content' => $sys],
        ['role' => 'user',   'content' => $user],
    ], [
        'temperature' => 0.3, 'max_tokens' => 500,
        'question'    => $question,
        'stop'        => ["\n老师问", "\n老师：", "\n老师:", "\n\n老师"],
    ]);
    return ['ok' => $r['ok'], 'reply' => $r['ok'] ? trim($r['content']) : '', 'error' => $r['error'] ?? null];
}
