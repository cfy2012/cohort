/* Cohort 单页控制台：页签切换 + 各区块交互（不跳页） */
(function () {
  'use strict';

  var C = window.COHORT_CONSOLE || { courses: [], sessionId: null, ctx: 6 };

  // ---------------- 页签 ----------------
  document.querySelectorAll('.c-tab').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = b.getAttribute('data-tab');
      document.querySelectorAll('.c-tab').forEach(function (x) { x.classList.toggle('is-on', x === b); });
      document.querySelectorAll('.c-panel').forEach(function (p) {
        p.classList.toggle('is-on', p.getAttribute('data-panel') === t);
      });
      location.hash = t;
    });
  });
  var h = (location.hash || '').replace('#', '');
  if (h) {
    var tab = document.querySelector('.c-tab[data-tab="' + h + '"]');
    if (tab) tab.click();
  }

  // ---------------- 顶部：复制地址 ----------------
  var copyBtn = document.getElementById('btn-copy');
  if (copyBtn) copyBtn.addEventListener('click', function () {
    var txt = (document.getElementById('lan-url') || {}).textContent || '';
    navigator.clipboard.writeText(txt.trim()).then(function () { toast('地址已复制：' + txt.trim(), 'ok'); });
  });

  // ---------------- 开课 / 停课 ----------------
  function startSession(courseId) {
    api('/api/admin/session/start', { course_id: courseId }).then(function (r) {
      if (!r.ok) return toast(r.error || '开启失败', 'bad');
      toast('已开课', 'ok');
      setTimeout(function () { location.reload(); }, 400);
    });
  }

  document.querySelectorAll('[data-start]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!confirm('开启这节课？学生端会立刻出现实验入口。')) return;
      startSession(b.getAttribute('data-start'));
    });
  });

  var stopBtn = document.querySelector('[data-stop]');
  if (stopBtn) stopBtn.addEventListener('click', function () {
    if (!confirm('结束本次课程？结束后学生端会回到等待状态。')) return;
    stopBtn.disabled = true;
    api('/api/admin/session/stop', {}).then(function (r) {
      if (!r.ok) { stopBtn.disabled = false; return toast(r.error || '结束失败', 'bad'); }
      toast('已下课，报表在后台生成中，稍后进「报表」页看', 'ok');
      setTimeout(function () { location.reload(); }, 1200);
    });
  });

  var repBtn = document.getElementById('btn-report-now');
  if (repBtn) repBtn.addEventListener('click', function () {
    repBtn.disabled = true;
    repBtn.textContent = '生成中…';
    api('/api/admin/report/build', { session_id: repBtn.getAttribute('data-session') }).then(function (r) {
      repBtn.disabled = false;
      repBtn.textContent = '立即生成报表';
      if (!r.ok) return toast(r.error || '生成失败', 'bad');
      var sid = repBtn.getAttribute('data-session');
      toast('报表已生成，正在打开', 'ok');
      // 报表是一份独立 HTML：新标签页打开，能投屏、能存档、能发给教研组
      window.open('/report/' + sid + '/', '_blank');
      setTimeout(function () { location.reload(); }, 800);
    });
  });

  // ---------------- 实时状态 ----------------
  function refreshLive() {
    api('/api/admin/console', null, 'GET').then(function (r) {
      if (!r.ok) return;
      var el = document.getElementById('st-count');
      if (el) el.textContent = r.attendees.length;
      var q = document.getElementById('st-q');
      if (q) q.textContent = r.attendees.reduce(function (s, a) { return s + (a.questions || 0); }, 0);
      var list = document.getElementById('att-list');
      if (list && r.attendees.length) {
        var rows = r.attendees.map(function (a) {
          return '<tr><td><div style="font-weight:600">' + esc(a.name) + '</div><div class="small mono dim">#' + esc(a.no) + '</div></td>'
            + '<td class="mono small">' + esc(a.ip) + '</td><td class="num">' + a.questions + '</td>'
            + '<td>' + (a.online ? '<span class="badge ok"><span class="dot"></span>在线</span>' : '<span class="badge warn">离线</span>') + '</td></tr>';
        }).join('');
        list.innerHTML = '<table><thead><tr><th>学生</th><th style="width:130px">IP</th><th style="width:70px">提问</th><th style="width:90px">状态</th></tr></thead><tbody>' + rows + '</tbody></table>';
      }
    });
  }
  if (C.sessionId) setInterval(refreshLive, 15000);

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  // ---------------- 排课 ----------------
  var modal = document.getElementById('course-modal');
  function openModal(c) {
    c = c || {};
    document.getElementById('cm-title').textContent = c.id ? '编辑课程' : '新建课程';
    document.getElementById('cm-id').value = c.id || '';
    document.getElementById('cm-name').value = c.title || '';
    document.getElementById('cm-date').value = c.date || new Date().toISOString().slice(0, 10);
    document.getElementById('cm-period').value = c.period || '';
    var defClass = (document.getElementById('cfg-class') || {}).value || '';
    document.getElementById('cm-class').value = c ? (c.class || '') : defClass;
    document.getElementById('cm-exp').value = c.experiment || '';
    // 本节开放的实验室：支持勾多间，存成 module:states,module:circuit
    var labRaw = c.lab != null ? String(c.lab) : (c.experiment ? 'sandbox' : '');
    var parts = labRaw.split(/[,，+\s]+/).filter(Boolean);
    document.querySelectorAll('[data-cm-lab]').forEach(function (x) {
      var v = x.getAttribute('value');
      var hit = parts.indexOf(v) >= 0;
      if (!hit && v && parts.indexOf('custom:' + v) >= 0) hit = true;
      x.checked = hit;
    });
    document.getElementById('cm-note').value = c.note || '';
    document.getElementById('cm-msg').textContent = '';
    renderGroupEditor(c.groups || []);
    modal.hidden = false;
  }

  // ---- 分组编辑器：给每个学生选「第几组」，每组就是一个实验台 ----
  var groupState = [];   // [{no,name,group}]
  function membersOfClass(className) {
    var list = (clData && clData.classes) || [];
    var hit = null;
    for (var i = 0; i < list.length; i++) { if (list[i].name === className) { hit = list[i]; break; } }
    var nos = hit ? (hit.members || []) : ((clData && clData.students) || []).map(function (s) { return s.no; });
    var byNo = {};
    ((clData && clData.students) || []).forEach(function (s) { byNo[String(s.no)] = s; });
    return nos.map(function (no) {
      var s = byNo[String(no)] || {};
      return { no: String(no), name: s.name || '' };
    });
  }
  function gmCount() {
    var n = parseInt((document.getElementById('cm-group-n') || {}).value, 10) || 1;
    return Math.max(1, Math.min(20, n));
  }
  function renderGroupEditor(groups) {
    var className = document.getElementById('cm-class').value.trim();
    var mem = membersOfClass(className);
    // 已有分组 → 学号到组序号
    var map = {};
    (groups || []).forEach(function (g, gi) {
      (g.members || []).forEach(function (no) { map[String(no)] = gi + 1; });
    });
    var maxG = (groups || []).length;
    groupState = mem.map(function (m) {
      return { no: m.no, name: m.name, group: map[m.no] || 1 };
    });
    if (maxG) document.getElementById('cm-group-n').value = maxG;
    paintGroups();
  }
  function paintGroups() {
    var n = gmCount();
    var box = document.getElementById('cm-group-list');
    if (!groupState.length) { box.innerHTML = '<div class="empty">这个班还没有名单，先到「班级 / 名单」导入学生</div>'; return; }
    var counts = {};
    groupState.forEach(function (s) { if (s.group > n) s.group = n; counts[s.group] = (counts[s.group] || 0) + 1; });
    box.innerHTML = groupState.map(function (s, i) {
      var opts = '';
      for (var g = 1; g <= n; g++) opts += '<option value="' + g + '"' + (s.group === g ? ' selected' : '') + '>第' + g + '组</option>';
      return '<div class="list-item" style="padding:7px 10px"><div><div style="font-weight:600">' + esc(s.name || ('#' + s.no))
        + '</div><div class="small mono dim">#' + esc(s.no) + '</div></div>'
        + '<select data-gsel="' + i + '" style="width:104px">' + opts + '</select></div>';
    }).join('');
    box.querySelectorAll('[data-gsel]').forEach(function (sel) {
      sel.addEventListener('change', function () {
        groupState[parseInt(sel.getAttribute('data-gsel'), 10)].group = parseInt(sel.value, 10) || 1;
        updateGroupMsg();
      });
    });
    updateGroupMsg();
  }
  function updateGroupMsg() {
    var n = gmCount(), counts = {};
    groupState.forEach(function (s) { counts[s.group] = (counts[s.group] || 0) + 1; });
    var parts = [];
    for (var g = 1; g <= n; g++) parts.push('第' + g + '组 ' + (counts[g] || 0) + ' 人');
    var m = document.getElementById('cm-group-msg');
    if (m) m.textContent = parts.join(' · ');
  }
  function autoGroups() {
    var n = gmCount();
    groupState.forEach(function (s, i) { s.group = (i % n) + 1; });
    paintGroups();
  }
  function collectGroups() {
    var n = gmCount(), buckets = [];
    for (var g = 1; g <= n; g++) buckets.push({ id: 'g' + g, name: '第' + g + '组', members: [] });
    groupState.forEach(function (s) { if (buckets[s.group - 1]) buckets[s.group - 1].members.push(s.no); });
    return buckets.filter(function (b) { return b.members.length; });
  }

  var gAuto = document.getElementById('cm-group-auto');
  if (gAuto) gAuto.addEventListener('click', autoGroups);
  var gN = document.getElementById('cm-group-n');
  if (gN) gN.addEventListener('change', paintGroups);
  var cmClass = document.getElementById('cm-class');
  if (cmClass) cmClass.addEventListener('change', function () { renderGroupEditor([]); });
  var newBtn = document.getElementById('btn-new-course');
  if (newBtn) newBtn.addEventListener('click', function () { readClasses().then(function () { openModal(null); }); });
  var closeBtn = document.getElementById('cm-close');
  if (closeBtn) closeBtn.addEventListener('click', function () { modal.hidden = true; });

  document.querySelectorAll('[data-edit]').forEach(function (b) {
    b.addEventListener('click', function () {
      var id = b.getAttribute('data-edit');
      var c = C.courses.filter(function (x) { return x.id === id; })[0];
      readClasses().then(function () { openModal(c); });
    });
  });

  document.querySelectorAll('[data-del]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!confirm('删除这节课？历史记录不受影响。')) return;
      api('/api/admin/course/delete', { id: b.getAttribute('data-del') }).then(function (r) {
        if (!r.ok) return toast(r.error || '删除失败', 'bad');
        toast('已删除', 'ok');
        setTimeout(function () { location.reload(); }, 400);
      });
    });
  });

  var saveBtn = document.getElementById('cm-save');
  if (saveBtn) saveBtn.addEventListener('click', function () {
    var p = {
      id: document.getElementById('cm-id').value,
      title: document.getElementById('cm-name').value.trim(),
      date: document.getElementById('cm-date').value,
      period: document.getElementById('cm-period').value.trim(),
      class: document.getElementById('cm-class').value.trim(),
      experiment: document.getElementById('cm-exp').value,
      lab: (function () {
        var on = [];
        document.querySelectorAll('[data-cm-lab]').forEach(function (x) { if (x.checked && x.value) on.push(x.value); });
        return on.join(',');
      })(),
      note: document.getElementById('cm-note').value.trim(),
      groups: collectGroups()
    };
    if (!p.title) { document.getElementById('cm-msg').textContent = '课程名称不能空'; return; }
    api('/api/admin/course/save', p).then(function (r) {
      if (!r.ok) { document.getElementById('cm-msg').textContent = r.error || '保存失败'; return; }
      toast('已保存', 'ok');
      setTimeout(function () { location.reload(); }, 400);
    });
  });

  // ---------------- 网络 ----------------
  var rescan = document.getElementById('btn-rescan');
  if (rescan) rescan.addEventListener('click', function () {
    rescan.disabled = true;
    api('/api/admin/network/scan', null, 'GET').then(function (r) {
      rescan.disabled = false;
      if (!r.ok) return toast(r.error || '扫描失败', 'bad');
      document.getElementById('ip-grid').innerHTML = gridHtml(r.hosts);
      document.getElementById('net-prefix').textContent = r.prefix + '.0/24';
      document.getElementById('net-time').textContent = '扫描于 ' + (r.scanned_at || '').slice(11, 19);
      toast('已刷新', 'ok');
    });
  });

  // ---------------- 停止本机服务 ----------------
  var stopSvc = document.getElementById('btn-stop-svc');
  if (stopSvc) stopSvc.addEventListener('click', function () {
    if (!confirm('停止后学生就连不上了，要重新双击 Cohort 才能再开。确定停止？')) return;
    var msg = document.getElementById('stop-svc-msg');
    if (msg) msg.textContent = '正在停止…';
    api('/api/admin/shutdown', {}).then(function (r) {
      if (msg) msg.textContent = r.ok ? (r.message || '已停止') : (r.error || '停止失败');
      toast(r.ok ? '服务已停止，可以关掉这个页面了' : (r.error || '停止失败'), r.ok ? 'ok' : 'bad');
    }).catch(function () {
      if (msg) msg.textContent = '服务已停止';
    });
  });

  function gridHtml(hosts) {
    return (hosts || []).map(function (h) {
      var who = h.who ? esc(h.who) : '空闲';
      var flag = ['student', 'student-idle', 'teacher'].indexOf(h.role) >= 0 ? '<span class="flag"></span>' : '';
      return '<div class="ip-cell ' + h.role + '" title="' + esc(h.ip) + '">' + flag
        + '<div class="who">' + who + '</div><div class="addr">' + esc(h.ip) + '</div></div>';
    }).join('');
  }

  // ---------------- 报表（内联查看） ----------------
  document.querySelectorAll('[data-report]').forEach(function (el) {
    el.addEventListener('click', function () {
      loadReport(el.getAttribute('data-report'));
    });
  });
  // ---------------- 报表：整份是独立 HTML，点开就新开一个页面 ----------------
  document.querySelectorAll('[data-report]').forEach(function (el) {
    el.addEventListener('click', function () {
      window.open('/report/' + el.getAttribute('data-report') + '/', '_blank');
    });
  });

  // ---------------- AI ----------------
  var pollTimer = null;

  function renderAi(env) {
    var srv = document.getElementById('bd-srv');
    var dl = document.getElementById('bd-dl');
    var ld = document.getElementById('bd-ld');
    if (!env.lms_ok) {
      srv.className = 'badge warn'; srv.textContent = '需先装 LM Studio';
      dl.className = 'badge'; dl.textContent = '—';
      ld.className = 'badge'; ld.textContent = '—';
      return;
    }
    srv.className = 'badge ' + (env.server.running ? 'ok' : 'warn');
    srv.textContent = env.server.running ? ('运行中 :' + env.server.port) : '未启动';
    dl.className = 'badge ' + (env.models.length ? 'ok' : 'warn');
    dl.textContent = env.models.length ? ('已下载 ' + env.models.length) : '未下载';
    ld.className = 'badge ' + (env.loaded.length ? 'ok' : '');
    ld.textContent = env.loaded.length ? env.loaded[0] : '未加载';

    var tb = document.querySelector('#model-table tbody');
    var loadedLine = document.getElementById('loaded-line');
    if (loadedLine) {
      var n = (env.instances || []).length;
      loadedLine.textContent = n ? ('已加载 ' + n + ' 个实例，占 ' + (env.loaded_h || '—')) : '未占用显存';
    }
    if (!tb) return;
    tb.innerHTML = env.models.length ? env.models.map(function (m) {
      var btn = m.loaded
        ? '<button class="btn btn-sm btn-ghost" data-unload="' + esc(m.key) + '">卸载</button>'
        : '<button class="btn btn-sm" data-load="' + esc(m.key) + '">加载</button>';
      return '<tr><td><div style="font-weight:600">' + esc(m.name) + '</div><div class="small mono muted">' + esc(m.key) + '</div></td>'
        + '<td class="num small">' + esc(m.size_h) + '</td><td class="small mono">' + (m.context || '—') + '</td>'
        + '<td>' + (m.loaded ? '<span class="badge ok"><span class="dot"></span>已加载</span>' : '<span class="badge">未加载</span>') + '</td>'
        + '<td style="text-align:right">' + btn + '</td></tr>';
    }).join('') : '<tr><td class="empty">还没有模型，点上面的「一键启动」</td></tr>';
    tb.querySelectorAll('[data-load]').forEach(function (b) {
      b.addEventListener('click', function () { loadModel(b.getAttribute('data-load')); });
    });
    tb.querySelectorAll('[data-unload]').forEach(function (b) {
      b.addEventListener('click', function () { unloadModel(b.getAttribute('data-unload')); });
    });
  }

  function refreshAi() { api('/api/admin/ai/env', null, 'GET').then(renderAi); }

  function pollTask(after) {
    clearTimeout(pollTimer);
    api('/api/admin/ai/task', null, 'GET').then(function (r) {
      var t = r.task;
      if (!t) return;
      var box = document.getElementById('task-log');
      box.textContent = '[' + t.kind + '] ' + t.label + '\n' + (t.log || '（等待输出…）');
      box.scrollTop = box.scrollHeight;
      if (t.running) pollTimer = setTimeout(function () { pollTask(after); }, 2000);
      else { refreshAi(); if (after) after(t); }
    });
  }

  function loadModel(key) {
    api('/api/admin/ai/model/load', { key: key }).then(function (r) {
      if (!r.ok) return toast(r.error || '加载失败', 'bad');
      toast(r.unloaded_first ? ('先卸下 ' + r.unloaded_first + ' 个旧实例，正在加载 ' + key) : ('正在加载 ' + key), 'ok');
      pollTask(function () { toast('加载完成，可以上课了', 'ok'); });
    });
  }

  function unloadModel(key) {
    api('/api/admin/ai/model/unload', { key: key }).then(function (r) {
      if (!r.ok) return toast(r.error || '卸载失败', 'bad');
      toast(r.already ? '本来就没加载' : ('已卸载，释放 ' + (r.freed_h || '—')), 'ok');
      refreshAi();
    });
  }

  var quick = document.getElementById('btn-quick');
  if (quick) quick.addEventListener('click', function () {
    api('/api/admin/ai/quick', {}).then(function (r) {
      if (!r.ok) return toast(r.error || '启动失败', 'bad');
      toast('开始启动，进度看下面的日志', 'ok');
      pollTask(function () { refreshAi(); });
    });
  });

  var mBtn = document.getElementById('btn-models');
  if (mBtn) mBtn.addEventListener('click', refreshAi);
  var uAll = document.getElementById('btn-unload-all');
  if (uAll) uAll.addEventListener('click', function () {
    api('/api/admin/ai/model/unload', { all: true }).then(function (r) {
      if (!r.ok) return toast(r.error || '卸载失败', 'bad');
      toast(r.already ? '本来就是空的' : ('全部卸载完成，释放 ' + (r.freed_h || '—')), 'ok');
      refreshAi();
    });
  });
  refreshAi();

  // ---------------- 名单 / 设置 ----------------
  function doImport(mode) {
    var txt = document.getElementById('roster-text').value;
    api('/api/admin/students/import', { text: txt, mode: mode }).then(function (r) {
      var m = document.getElementById('roster-msg');
      if (!r.ok) { m.textContent = r.error || '导入失败'; return; }
      m.textContent = '已导入 ' + r.count + ' 条';
      toast('名单已更新', 'ok');
    });
  }
  var bi = document.getElementById('btn-import');
  if (bi) bi.addEventListener('click', function () { doImport('replace'); });
  var bm = document.getElementById('btn-import-merge');
  if (bm) bm.addEventListener('click', function () { doImport('merge'); });

  // ---------------- 班级 / 学生 ----------------
  var clData = { classes: [], students: [], default: '' };
  var clModal = document.getElementById('class-modal');
  var stModal = document.getElementById('student-modal');

  function failLists(msg) {
    ['class-list', 'stu-list'].forEach(function (id) {
      var el = document.getElementById(id);
      if (!el) return;
      el.innerHTML = '<div class="empty">名单没读到：' + esc(msg || '服务端没响应')
        + '<div style="margin-top:8px"><button class="btn btn-sm" id="retry-' + id + '">重新加载</button></div></div>';
      var b = document.getElementById('retry-' + id);
      if (b) b.addEventListener('click', function () { b.disabled = true; b.textContent = '重试中…'; readClasses(); });
    });
  }

  function readClasses() {
    return api('/api/admin/classes', null, 'GET').then(function (r) {
      if (!r.ok) { failLists(r.error); return toast(r.error || '读取班级失败', 'bad'); }
      clData.classes = r.classes || [];
      clData.students = r.students || [];
      clData.default = r.default || '';
      renderClasses();
      renderStudents();
      fillClassFilter();
      fillDefaultSelect();
    });
  }

  // 系统设置里的「默认班级」下拉：跟着班级列表走
  function fillDefaultSelect() {
    var sel = document.getElementById('cfg-class');
    if (!sel) return;
    var cur = clData.default || sel.value || '';
    var names = clData.classes.map(function (c) { return c.name; });
    if (cur && names.indexOf(cur) < 0) names.unshift(cur);
    sel.innerHTML = names.map(function (n) {
      return '<option value="' + esc(n) + '">' + esc(n) + (n === clData.default ? '（默认）' : '') + '</option>';
    }).join('') || '<option value="">（还没有班级）</option>';
    sel.value = cur;
  }

  function stuName(no) {
    var s = clData.students.filter(function (x) { return String(x.no) === String(no); })[0];
    return s ? s.name : '';
  }

  // ---------------- 班级批量操作 ----------------
  var clSel = {};
  function clBulkInit(box) {
    if (!box || !box.parentNode || document.getElementById('cl-bulk')) return;
    var bar = document.createElement('div');
    bar.id = 'cl-bulk';
    bar.className = 'flex';
    bar.style.cssText = 'gap:8px;align-items:center;margin:0 0 10px;flex-wrap:wrap';
    bar.innerHTML = '<span class="small dim" id="cl-bulk-n">没选班</span>'
      + '<button class="btn btn-sm btn-ghost" id="cl-bulk-all">全选</button>'
      + '<button class="btn btn-sm btn-ghost" id="cl-bulk-clr">清空</button>'
      + '<button class="btn btn-sm" id="cl-bulk-del" style="color:#ad1f26;border-color:#ad1f26">删除选中的班</button>';
    box.parentNode.insertBefore(bar, box);
    bar.querySelector('#cl-bulk-all').addEventListener('click', function () {
      var all = [].slice.call(box.querySelectorAll('[data-cl-pick]'));
      var every = all.length > 0 && all.every(function (c) { return c.checked; });
      all.forEach(function (c) { c.checked = !every; clSel[c.getAttribute('data-cl-pick')] = c.checked; });
      clBulkSync();
    });
    bar.querySelector('#cl-bulk-clr').addEventListener('click', function () {
      clSel = {};
      [].slice.call(box.querySelectorAll('[data-cl-pick]')).forEach(function (c) { c.checked = false; });
      clBulkSync();
    });
    bar.querySelector('#cl-bulk-del').addEventListener('click', function () {
      var ids = Object.keys(clSel).filter(function (k) { return clSel[k]; });
      if (!ids.length) { toast('先勾班', 'bad'); return; }
      var names = ids.slice(0, 6).map(function (id) {
        var c = clData.classes.filter(function (x) { return x.id === id; })[0];
        return c ? c.name : id;
      }).join('、');
      if (!confirm('删除 ' + ids.length + ' 个班？\n' + names + (ids.length > 6 ? ' 等' : '') + '\n\n班里的学生不会从名单里删掉，只是这个班没了。')) return;
      api('/api/admin/classes/bulk-delete', { ids: ids }).then(function (r) {
        if (!r.ok) return toast(r.error || '删除失败', 'bad');
        toast('删了 ' + ids.length + ' 个班', 'ok');
        clSel = {};
        clData.classes = r.classes || [];
        if (r.default !== undefined) clData.default = r.default || '';
        renderClasses();
        renderStudents();
      });
    });
  }
  function clBulkSync() {
    var n = Object.keys(clSel).filter(function (k) { return clSel[k]; }).length;
    var el = document.getElementById('cl-bulk-n');
    if (el) el.textContent = n ? ('已选 ' + n + ' 个班') : '没选班';
  }

  function renderClasses() {
    var box = document.getElementById('class-list');
    if (!box) return;
    clBulkInit(box);
    var cnt = document.getElementById('class-count');
    if (cnt) cnt.textContent = clData.classes.length + ' 个班 · ' + clData.students.length + ' 人';
    if (!clData.classes.length) { box.innerHTML = '<div class="empty">还没班级，点右上角新建一个</div>'; return; }
    box.innerHTML = clData.classes.map(function (c) {
      var mem = (c.members || []);
      var isDef = (c.name === clData.default);
      var who = mem.length ? mem.slice(0, 24).map(function (no) {
        var n = stuName(no);
        return '<span class="badge">' + esc(n || no) + '</span>';
      }).join(' ') + (mem.length > 24 ? ' <span class="small dim">…共 ' + mem.length + ' 人</span>' : '') : '<span class="dim">暂无成员</span>';
      var made = (c.created_at || '').slice(0, 10);
      return '<div class="list-item" style="flex-direction:column;align-items:stretch;gap:8px">'
        + '<div class="flex" style="justify-content:space-between;align-items:flex-start">'
        + '<div><div class="ttl">' + esc(c.name) + (isDef ? ' <span class="badge">默认</span>' : '') + '</div>'
        + '<div class="sub">' + mem.length + ' 人' + (made ? ' · 建于 ' + esc(made) : '') + '</div></div>'
        + '<div class="flex" style="gap:6px;align-items:center">'
        + '<input type="checkbox" data-cl-pick="' + esc(c.id) + '"' + (clSel[c.id] ? ' checked' : '') + ' title="选中这个班">'
        + (isDef ? '' : '<button class="btn btn-sm btn-ghost" data-cl-def="' + esc(c.id) + '">设为默认</button>')
        + '<button class="btn btn-sm btn-ghost" data-cl-edit="' + esc(c.id) + '">编辑</button>'
        + '<button class="btn btn-sm btn-ghost" data-cl-del="' + esc(c.id) + '">删除</button>'
        + '</div></div>'
        + '<div class="small" style="line-height:2">' + who + '</div>'
        + '</div>';
    }).join('');
    clBulkSync();
    box.querySelectorAll('[data-cl-pick]').forEach(function (c) {
      c.addEventListener('change', function () {
        clSel[c.getAttribute('data-cl-pick')] = c.checked;
        clBulkSync();
      });
    });
    box.querySelectorAll('[data-cl-def]').forEach(function (b) {
      b.addEventListener('click', function () {
        api('/api/admin/class/default', { id: b.getAttribute('data-cl-def') }).then(function (r) {
          if (!r.ok) return toast(r.error || '设置失败', 'bad');
          toast('默认班级：' + r.default, 'ok');
          readClasses();
        });
      });
    });
    box.querySelectorAll('[data-cl-edit]').forEach(function (b) {
      b.addEventListener('click', function () { openClass(b.getAttribute('data-cl-edit')); });
    });
    box.querySelectorAll('[data-cl-del]').forEach(function (b) {
      b.addEventListener('click', function () {
        var id = b.getAttribute('data-cl-del');
        var c = clData.classes.filter(function (x) { return x.id === id; })[0] || {};
        if (!confirm('删除班级「' + (c.name || '') + '」？学生本身不会被删。')) return;
        api('/api/admin/class/delete', { id: id }).then(function (r) {
          if (!r.ok) return toast(r.error || '删除失败', 'bad');
          toast('班级已删除', 'ok');
          readClasses();
        });
      });
    });
  }

  function fillClassFilter() {
    var sel = document.getElementById('stu-filter');
    if (!sel) return;
    var cur = sel.value;
    sel.innerHTML = '<option value="">全部</option>' + clData.classes.map(function (c) {
      return '<option value="' + esc(c.id) + '">' + esc(c.name) + '</option>';
    }).join('');
    sel.value = cur;
  }

  function classesOf(no) {
    return clData.classes.filter(function (c) {
      return (c.members || []).some(function (m) { return String(m) === String(no); });
    });
  }

  // ---------------- 学生批量操作 ----------------
  var stSel = {};
  function stuBulkInit() {
    var list = document.getElementById('stu-list');
    if (!list || !list.parentNode) return;
    var bar = document.getElementById('stu-bulk');
    if (bar) return;
    bar = document.createElement('div');
    bar.id = 'stu-bulk';
    bar.className = 'flex';
    bar.style.cssText = 'gap:8px;align-items:center;margin:10px 0;flex-wrap:wrap';
    bar.innerHTML = '<span class="small dim" id="stu-bulk-n">没选人</span>'
      + '<button class="btn btn-sm btn-ghost" id="stu-bulk-all">全选本页</button>'
      + '<button class="btn btn-sm btn-ghost" id="stu-bulk-clr">清空</button>'
      + '<button class="btn btn-sm" id="stu-bulk-del" style="color:#ad1f26;border-color:#ad1f26">删除选中</button>';
    list.parentNode.insertBefore(bar, list);

    bar.querySelector('#stu-bulk-all').addEventListener('click', function () {
      var all = [].slice.call(document.querySelectorAll('#stu-list [data-st-pick]'));
      var every = all.length > 0 && all.every(function (c) { return c.checked; });
      all.forEach(function (c) { c.checked = !every; stSel[c.getAttribute('data-st-pick')] = c.checked; });
      stuBulkSync();
    });
    bar.querySelector('#stu-bulk-clr').addEventListener('click', function () {
      stSel = {};
      [].slice.call(document.querySelectorAll('#stu-list [data-st-pick]')).forEach(function (c) { c.checked = false; });
      stuBulkSync();
    });
    bar.querySelector('#stu-bulk-del').addEventListener('click', function () {
      var nos = Object.keys(stSel).filter(function (k) { return stSel[k]; });
      if (!nos.length) { toast('先勾人', 'bad'); return; }
      var names = nos.slice(0, 6).map(function (no) { return stuName(no) || no; }).join('、');
      if (!confirm('删除 ' + nos.length + ' 个学生？\n' + names + (nos.length > 6 ? ' 等' : '') + '\n\n这会从名单里移除，也会从所有班级里移出，不可撤销。')) return;
      api('/api/admin/students/bulk-delete', { nos: nos }).then(function (r) {
        if (!r.ok) return toast(r.error || '删除失败', 'bad');
        toast('删了 ' + (r.removed || nos.length) + ' 个学生', 'ok');
        stSel = {};
        clData.students = r.students || [];
        if (r.classes) clData.classes = r.classes;
        renderStudents();
        renderClasses();
      });
    });
  }
  function stuBulkSync() {
    var n = Object.keys(stSel).filter(function (k) { return stSel[k]; }).length;
    var el = document.getElementById('stu-bulk-n');
    if (el) el.textContent = n ? ('已选 ' + n + ' 人') : '没选人';
  }

  function renderStudents() {
    var box = document.getElementById('stu-list');
    if (!box) return;
    stuBulkInit();
    var f = (document.getElementById('stu-filter') || {}).value || '';
    var q = ((document.getElementById('stu-search') || {}).value || '').trim().toLowerCase();
    var rows = clData.students.filter(function (s) {
      if (f && !classesOf(s.no).some(function (c) { return c.id === f; })) return false;
      if (q && (String(s.no) + s.name).toLowerCase().indexOf(q) < 0) return false;
      return true;
    });
    if (!rows.length) { box.innerHTML = '<div class="empty">没有符合条件的学生</div>'; stuBulkSync(); return; }
    box.innerHTML = '<table><thead><tr><th style="width:34px"></th><th style="width:96px">学号</th><th>姓名</th><th>班级</th><th style="width:56px"></th></tr></thead><tbody>'
      + rows.map(function (s) {
        var cs = classesOf(s.no);
        return '<tr><td><input type="checkbox" data-st-pick="' + esc(s.no) + '"' + (stSel[s.no] ? ' checked' : '') + '></td>'
          + '<td class="mono small">' + esc(s.no) + '</td>'
          + '<td style="font-weight:600">' + esc(s.name) + '</td>'
          + '<td class="small">' + (cs.length ? cs.map(function (c) { return esc(c.name); }).join('、') : '<span class="dim">未分班</span>') + '</td>'
          + '<td style="text-align:right"><button class="btn btn-sm btn-ghost" data-st-edit="' + esc(s.no) + '">改</button></td></tr>';
      }).join('') + '</tbody></table>';
    box.querySelectorAll('[data-st-edit]').forEach(function (b) {
      b.addEventListener('click', function () { openStudent(b.getAttribute('data-st-edit')); });
    });
    box.querySelectorAll('[data-st-pick]').forEach(function (c) {
      c.addEventListener('change', function () {
        stSel[c.getAttribute('data-st-pick')] = c.checked;
        stuBulkSync();
      });
    });
    stuBulkSync();
  }
  var classLoaded = false;
  function openClass(id) {
    if (!clModal) return;
    if (id && !clData.classes.length && !classLoaded) {
      classLoaded = true;
      readClasses().then(function () { openClass(id); });
      return;
    }
    var c = id ? clData.classes.filter(function (x) { return x.id === id; })[0] : null;
    document.getElementById('clm-id').value = id || '';
    document.getElementById('clm-msg').textContent = '';
    document.getElementById('clm-title').textContent = id ? '编辑班级 · ' + (c ? c.name : '') : '新建班级';
    document.getElementById('clm-name').value = c ? c.name : '';
    document.getElementById('clm-default').checked = !!(c && c.name === clData.default);
    // 班级成员：直接勾学生，勾完就是属性里的名单
    var mem = c ? (c.members || []).map(String) : [];
    var CHK = 'display:flex;flex-direction:row;align-items:center;gap:8px;padding:5px 0;font-size:13px;color:var(--ink)';
    document.getElementById('clm-members').innerHTML = clData.students.map(function (s) {
      var no = String(s.no);
      var other = classesOf(no).map(function (x) { return x.name; });
      return '<label style="' + CHK + '">'
        + '<input type="checkbox" data-clm-mem value="' + esc(no) + '"' + (mem.indexOf(no) >= 0 ? ' checked' : '') + '> '
        + '<span class="mono small">' + esc(no) + '</span> ' + esc(s.name)
        + (other.length ? ' <span class="small dim">' + esc(other.join('、')) + '</span>' : '')
        + '</label>';
    }).join('') || '<div class="empty">名单还是空的，先在右边注册学生</div>';
    var wrap = document.getElementById('clm-copy-wrap');
    wrap.hidden = !!id;
    document.getElementById('clm-copy').innerHTML = clData.classes.filter(function (x) { return x.id !== id; }).map(function (x) {
      return '<label style="' + CHK + '">'
        + '<input type="checkbox" value="' + esc(x.id) + '"> ' + esc(x.name)
        + ' <span class="small dim">' + (x.members || []).length + ' 人</span></label>';
    }).join('') || '<div class="empty">还没有别的班</div>';
    clModal.hidden = false;
  }

  var stuLoaded = false;
  function openStudent(no) {
    if (!stModal) return;
    if (!stuLoaded && !clData.students.length && !no) {
      stuLoaded = true;
      readClasses().then(function () { openStudent(no); });
      return;
    }
    document.getElementById('sm-orig').value = no || '';
    document.getElementById('sm-msg').textContent = '';
    document.getElementById('sm-title').textContent = no ? '编辑学生' : '注册学生';
    var s = no ? clData.students.filter(function (x) { return String(x.no) === String(no); })[0] : null;
    var noInput = document.getElementById('sm-no');
    noInput.value = s ? s.no : '';
    noInput.disabled = !!no;
    document.getElementById('sm-name').value = s ? s.name : '';
    var mine = s ? classesOf(s.no).map(function (c) { return c.id; }) : [];
    var CHK = 'display:flex;flex-direction:row;align-items:center;gap:8px;padding:5px 0;font-size:13px;color:var(--ink)';
    document.getElementById('sm-classes').innerHTML = clData.classes.map(function (c) {
      return '<label style="' + CHK + '">'
        + '<input type="checkbox" value="' + esc(c.id) + '"' + (mine.indexOf(c.id) >= 0 ? ' checked' : '') + '> '
        + esc(c.name) + ' <span class="small dim">' + (c.members || []).length + ' 人</span></label>';
    }).join('') || '<div class="empty">先去「班级」里建一个班</div>';
    document.getElementById('sm-del').hidden = !no;
    stModal.hidden = false;
  }

  var bnC = document.getElementById('btn-new-class');
  if (bnC) bnC.addEventListener('click', function () { openClass(null); });
  var clClose = document.getElementById('clm-close');
  if (clClose) clClose.addEventListener('click', function () { clModal.hidden = true; });
  var clSave = document.getElementById('clm-save');
  if (clSave) clSave.addEventListener('click', function () {
    var id = document.getElementById('clm-id').value;
    var name = document.getElementById('clm-name').value.trim();
    if (!name) { document.getElementById('clm-msg').textContent = '班级名不能空'; return; }
    var copy = [];
    document.querySelectorAll('#clm-copy input:checked').forEach(function (x) { copy.push(x.value); });
    var mem = [];
    document.querySelectorAll('[data-clm-mem]').forEach(function (x) { if (x.checked) mem.push(x.value); });
    clSave.disabled = true;
    api('/api/admin/class/save', {
      id: id, name: name, copy_from: copy, members: mem,
      'default': document.getElementById('clm-default').checked
    }).then(function (r) {
      clSave.disabled = false;
      if (!r.ok) { document.getElementById('clm-msg').textContent = r.error || '保存失败'; return; }
      clModal.hidden = true;
      toast('班级已保存', 'ok');
      readClasses();
    });
  });

  var bnS = document.getElementById('btn-new-student');
  if (bnS) bnS.addEventListener('click', function () { openStudent(null); });
  var stClose = document.getElementById('sm-close');
  if (stClose) stClose.addEventListener('click', function () { stModal.hidden = true; });
  var stSave = document.getElementById('sm-save');
  if (stSave) stSave.addEventListener('click', function () {
    var no = document.getElementById('sm-no').value.trim();
    var name = document.getElementById('sm-name').value.trim();
    var m = document.getElementById('sm-msg');
    if (!no || !name) { m.textContent = '学号和姓名都要填'; return; }
    var cls = [];
    document.querySelectorAll('#sm-classes input:checked').forEach(function (x) { cls.push(x.value); });
    stSave.disabled = true;
    api('/api/admin/student/save', { no: no, name: name, classes: cls }).then(function (r) {
      stSave.disabled = false;
      if (!r.ok) { m.textContent = r.error || '保存失败'; return; }
      stModal.hidden = true;
      toast('学生已保存', 'ok');
      readClasses();
    });
  });
  var stDel = document.getElementById('sm-del');
  if (stDel) stDel.addEventListener('click', function () {
    var no = document.getElementById('sm-orig').value;
    if (!no) return;
    if (!confirm('把学号 ' + no + ' 从名单里删掉？')) return;
    api('/api/admin/student/delete', { no: no }).then(function (r) {
      if (!r.ok) return toast(r.error || '删除失败', 'bad');
      stModal.hidden = true;
      toast('已删除', 'ok');
      readClasses();
    });
  });

  var sf = document.getElementById('stu-filter');
  if (sf) sf.addEventListener('change', renderStudents);
  var sq = document.getElementById('stu-search');
  if (sq) sq.addEventListener('input', renderStudents);

  // Excel 上传
  var bFile = document.getElementById('btn-import-file');
  var fInput = document.getElementById('import-file');
  if (bFile && fInput) {
    bFile.addEventListener('click', function () { fInput.click(); });
    fInput.addEventListener('change', function () {
      var file = fInput.files[0];
      if (!file) return;
      var m = document.getElementById('stu-msg');
      m.textContent = '正在导入 ' + file.name + ' …';
      var fd = new FormData();
      fd.append('file', file);
      fd.append('mode', 'merge');
      fetch('/api/admin/students/import-file', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (x) { return x.json(); })
        .then(function (r) {
          fInput.value = '';
          if (!r || !r.ok) { m.textContent = (r && r.error) || '导入失败'; return; }
          m.textContent = '已导入 ' + r.count + ' 条（同学号自动覆盖）';
          toast('名单已导入', 'ok');
          readClasses();
        })
        .catch(function () { m.textContent = '上传失败，检查网络或文件大小'; });
    });
  }

  // ---------------- 实验室后台 ----------------
  var labCfg = null;
  function readLabCfg() {
    api('/api/admin/lab/config', null, 'GET').then(function (r) {
      if (!r.ok) return toast(r.error || '读取实验室设置失败', 'bad');
      labCfg = r.config || { enabled: [], default: '', free: true };
      var mods = r.modules || [];
      var box = document.getElementById('lab-mod-list');
      if (box) {
        var html = '', lastG = '';
        mods.forEach(function (m) {
          if (m.group && m.group !== lastG) {
            html += '<div class="mod-group"><span>' + esc(m.group) + '</span><em>' + mods.filter(function (x) { return x.group === m.group; }).length + '</em></div>';
            lastG = m.group;
          }
          var on = (labCfg.enabled || []).indexOf(m.id) >= 0;
          html += '<div class="list-item"><div><div class="ttl">' + esc(m.name)
            + '</div><div class="sub">' + esc(m.note || '') + '</div></div>'
            + '<div class="flex" style="gap:14px;align-items:center">'
            + '<label class="small flex" style="gap:6px;align-items:center"><input type="checkbox" data-mod-on="' + esc(m.id) + '"' + (on ? ' checked' : '') + '> 开放</label>'
            + '<label class="small flex" style="gap:6px;align-items:center"><input type="radio" name="lab-def" value="' + esc(m.id) + '"' + (labCfg.default === m.id ? ' checked' : '') + '> 默认</label>'
            + '</div></div>';
        });
        box.innerHTML = html || '<div class="empty">没有实验模块</div>';
      }
      var free = document.getElementById('lab-free');
      if (free) free.checked = !!labCfg.free;
    });
  }
  var labSave = document.getElementById('btn-lab-cfg-save');
  if (labSave) labSave.addEventListener('click', function () {
    var on = [];
    document.querySelectorAll('[data-mod-on]').forEach(function (x) { if (x.checked) on.push(x.getAttribute('data-mod-on')); });
    var def = (document.querySelector('input[name="lab-def"]:checked') || {}).value || '';
    var msg = document.getElementById('lab-cfg-msg');
    if (!on.length) { msg.textContent = '至少开放一个实验'; return; }
    if (on.indexOf(def) < 0) def = on[0];
    labSave.disabled = true;
    api('/api/admin/lab/config', {
      enabled: on, default: def,
      free: (document.getElementById('lab-free') || {}).checked ? true : false
    }).then(function (r) {
      labSave.disabled = false;
      if (!r.ok) { msg.textContent = r.error || '保存失败'; return; }
      msg.textContent = '已保存，学生下次进实验室生效';
      toast('实验室设置已保存', 'ok');
      readLabCfg();
    });
  });

  // 自定义实验室列表
  function readLabs(msg) {
    var box = document.getElementById('lab-labs');
    if (!box) return;
    fetch('/api/lab/labs', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      var labs = (d && d.labs) || [];
      box.innerHTML = labs.map(function (l) {
        return '<div class="list-item"><div><div class="ttl">' + esc(l.name) + '</div>'
          + '<div class="sub">' + (l.count || 0) + ' 件器材' + (l.updated_at ? ' · ' + esc(l.updated_at.slice(0, 16).replace('T', ' ')) : '') + '</div></div>'
          + '<div class="flex"><button class="btn btn-sm" data-lab-link="' + esc(l.id) + '">复制链接</button>'
          + '<button class="btn btn-sm" data-lab-del="' + esc(l.id) + '">删除</button></div></div>';
      }).join('') || '<div class="empty">还没有自定义实验室。通用台里点「存为实验室」，或在下面导入一份 JSON。</div>';
      if (msg) {
        var m = document.getElementById('lab-labs-msg');
        if (m) m.textContent = msg;
      }
    }).catch(function () {
      box.innerHTML = '<div class="empty">读取失败</div>';
    });
  }

  document.addEventListener('click', function (e) {
    var ln = e.target.closest && e.target.closest('[data-lab-link]');
    if (ln) {
      var link = location.origin + '/exp/lab?lab=' + ln.getAttribute('data-lab-link');
      var ok = function () { toast('链接已复制，发给学生就能直接进这间', 'ok'); };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(link).then(ok).catch(function () { prompt('复制这个链接发给学生', link); });
      } else {
        prompt('复制这个链接发给学生', link);
      }
      return;
    }
    var b = e.target.closest && e.target.closest('[data-lab-del]');
    if (!b) return;
    var id = b.getAttribute('data-lab-del');
    if (confirm('删除这个实验室？学生端就看不到了。')) {
      api('/api/admin/lab/lab/delete', { id: id }).then(function (r) {
        if (!r.ok) return toast(r.error || '删除失败', 'bad');
        readLabs('已删除');
        toast('实验室已删除', 'ok');
      });
    }
  });

  var labImport = document.getElementById('btn-lab-import');
  var labFile = document.getElementById('lab-import-file');
  if (labImport && labFile) {
    labImport.addEventListener('click', function () { labFile.click(); });
    labFile.addEventListener('change', function () {
      var f = labFile.files[0];
      if (!f) return;
      var fr = new FileReader();
      fr.onload = function () {
        var lab;
        try { lab = JSON.parse(fr.result); } catch (e) { toast('JSON 读不懂：' + e.message, 'bad'); labFile.value = ''; return; }
        api('/api/admin/lab/lab', lab).then(function (r) {
          labFile.value = '';
          if (!r.ok) return toast(r.error || '导入失败', 'bad');
          readLabs('已导入：' + (r.name || ''));
          toast('实验室已导入', 'ok');
        });
      };
      fr.readAsText(f);
    });
  }

  document.querySelectorAll('.c-tab').forEach(function (b) {
    b.addEventListener('click', function () {
      if (b.getAttribute('data-tab') === 'lab') { readLabCfg(); readLabs(); }
      if (b.getAttribute('data-tab') === 'data') readClasses();
      if (b.getAttribute('data-tab') === 'live') startLive();
    });
  });

  readClasses();
  readLabCfg();
  readLabs();

  // ---------------- 实时学情 ----------------
  var liveTimer = null, liveSnap = null, liveNotes = { groups: {}, overall: null };
  var liveSig = {}, liveAnalyzing = {}, liveQueueRunning = false, liveOverallSig = '';

  function liveGroupHTML(g) {
    var note = (liveNotes.groups || {})[g.id];
    var noteHtml;
    if (note && note.text) {
      noteHtml = '<div class="live-note"><span class="who">AI 点评</span>' + esc(note.text) + '</div>';
    } else if (note && note.ok === false) {
      noteHtml = '<div class="live-note pending"><span class="who">AI</span>还没连上（' + esc(note.error || '未响应') + '）</div>';
    } else {
      noteHtml = '<div class="live-note pending"><span class="who">AI 点评</span>分析中…</div>';
    }
    var rows = '';
    (g.students || []).forEach(function (s) {
      var st = !s.joined ? '<span class="badge">未进课堂</span>'
        : (s.online ? '<span class="badge ok"><span class="dot"></span>在线</span>' : '<span class="badge warn">离线</span>');
      var lab = s.lab_count > 0 ? ('<b>' + s.lab_count + '</b> 行') : '<span class="dim">未交</span>';
      rows += '<tr><td><div style="font-weight:600">' + esc(s.name || ('#' + s.no)) + '</div><div class="small mono dim">#' + esc(s.no) + '</div></td>'
        + '<td class="num">' + (s.questions || 0) + '</td>'
        + '<td class="small">' + lab + '</td>'
        + '<td>' + st + '</td></tr>';
    });
    return '<div class="live-group">'
      + '<div class="live-group-head"><b>' + esc(g.name) + '</b>'
      + '<div class="metrics"><span>到场 ' + g.joined + '/' + g.headcount + '</span>'
      + '<span>提问 ' + g.questions + '</span><span>交实验 ' + g.lab_subs + '/' + g.headcount + '</span></div></div>'
      + '<table class="live-table"><thead><tr><th style="width:160px">学生</th><th style="width:64px">提问</th><th style="width:90px">实验数据</th><th style="width:110px">状态</th></tr></thead><tbody>'
      + (rows || '<tr><td colspan="4" class="empty">这组还没有名单</td></tr>')
      + '</tbody></table>' + noteHtml + '</div>';
  }

  function renderLive() {
    var s = liveSnap;
    var boxG = document.getElementById('live-groups');
    var boxO = document.getElementById('live-overall');
    var hint = document.getElementById('live-groups-hint');
    if (!s || !s.session) {
      if (boxG) boxG.innerHTML = '<div class="empty">开课后这里显示各组实时数据</div>';
      if (boxO) boxO.innerHTML = '<div class="empty">开课后这里显示全班总评</div>';
      return;
    }
    if (hint) hint.textContent = '刷新于 ' + String(s.at || '').slice(11, 19) + ' · 共 ' + s.groups.length + ' 组';
    if (boxG) boxG.innerHTML = s.groups.map(liveGroupHTML).join('');
    var ov = liveNotes.overall;
    if (boxO) {
      if (ov && ov.text) {
        boxO.innerHTML = '<div class="tag">全班总评 · ' + esc(String(ov.at || '').slice(11, 16)) + '</div><div>' + esc(ov.text).replace(/\n/g, '<br>') + '</div>';
      } else if (ov && ov.ok === false) {
        boxO.innerHTML = '<div class="empty">AI 未连接：' + esc(ov.error || '') + '</div>';
      } else {
        boxO.innerHTML = '<div class="empty">分析中…</div>';
      }
    }
    // 下拉框：各组 + 全班
    var sel = document.getElementById('live-ask-group');
    if (sel) {
      var cur = sel.value;
      sel.innerHTML = '<option value="">全班</option>' + s.groups.map(function (g) {
        return '<option value="' + esc(g.id) + '">' + esc(g.name) + '</option>';
      }).join('');
      sel.value = cur;
    }
  }

  function liveFetch() {
    return api('/api/admin/live', null, 'GET').then(function (r) {
      if (!r || !r.ok) return;
      liveSnap = r.snapshot;
      liveNotes = r.notes || { groups: {}, overall: null };
      renderLive();
      liveAutoAnalyze();
    }).catch(function () {});
  }

  function liveAnalyzeGroup(g, sig) {
    liveAnalyzing[g.id] = true;
    return api('/api/admin/live/analyze', { sid: liveSnap.session.id, scope: 'group', group_id: g.id }).then(function (r) {
      liveAnalyzing[g.id] = false;
      liveSig[g.id] = sig;
      if (r && r.ok && r.note) {
        r.note.q = g.questions;
        liveNotes.groups = liveNotes.groups || {};
        liveNotes.groups[g.id] = r.note;
        renderLive();
      }
    }).catch(function () { liveAnalyzing[g.id] = false; liveSig[g.id] = sig; });
  }

  function liveAnalyzeOverall(force) {
    if (!liveSnap || !liveSnap.session) return;
    return api('/api/admin/live/analyze', { sid: liveSnap.session.id, scope: 'all', force: !!force }).then(function (r) {
      if (r && r.ok && r.note) { liveNotes.overall = r.note; renderLive(); }
    }).catch(function () {});
  }

  // 一组一组排队分析，避免一次打爆小机器
  function liveAutoAnalyze() {
    if (!liveSnap || !liveSnap.ai || liveQueueRunning) return;
    var pending = [];
    (liveSnap.groups || []).forEach(function (g) {
      if (liveAnalyzing[g.id]) return;
      var sig = g.questions + ':' + g.lab_subs + ':' + g.joined;
      var note = (liveNotes.groups || {})[g.id];
      var never = !note || (!note.text && note.ok !== false);
      var changed = liveSig[g.id] !== sig;
      // 再兜一层：只要这组的问题数比上次点评时多，就必须重算（有的缓存签名算不出来）
      var noteQ = note && typeof note.q === 'number' ? note.q : -1;
      if (noteQ >= 0 && g.questions > noteQ) changed = true;
      if (never || changed) pending.push({ g: g, sig: sig });
    });
    if (!pending.length) { liveMaybeOverall(); return; }
    liveQueueRunning = true;
    var i = 0;
    (function next() {
      if (i >= pending.length) {
        liveQueueRunning = false;
        liveMaybeOverall();
        return;
      }
      var it = pending[i++];
      liveAnalyzeGroup(it.g, it.sig).then(next);
    })();
  }

  function liveMaybeOverall() {
    if (!liveSnap || !liveSnap.session || !liveSnap.session.id) return;
    var sig = (liveSnap.groups || []).map(function (g) { return g.id + ':' + g.questions + ':' + g.lab_subs + ':' + g.joined; }).join('|');
    if (sig === liveOverallSig && liveNotes.overall && liveNotes.overall.text) return;
    liveOverallSig = sig;
    liveAnalyzeOverall(false);
  }

  function startLive() { if (liveTimer) return; liveFetch(); liveTimer = setInterval(liveFetch, 4000); }

  var liveRefresh = document.getElementById('live-refresh');
  if (liveRefresh) liveRefresh.addEventListener('click', function () { liveFetch(); });

  var liveAskBtn = document.getElementById('live-ask-btn');
  if (liveAskBtn) liveAskBtn.addEventListener('click', function () {
    var q = (document.getElementById('live-ask-q').value || '').trim();
    if (!q) return;
    if (!liveSnap || !liveSnap.session) { toast('先开一节课', 'bad'); return; }
    var log = document.getElementById('live-ask-log');
    var gid = document.getElementById('live-ask-group').value;
    log.innerHTML += '<div class="q">' + esc(q) + '</div><div class="a" id="live-ask-pending">思考中…</div>';
    document.getElementById('live-ask-q').value = '';
    log.scrollTop = log.scrollHeight;
    api('/api/admin/live/ask', { sid: liveSnap.session.id, group_id: gid, question: q }).then(function (r) {
      var p = document.getElementById('live-ask-pending');
      if (!p) return;
      p.removeAttribute('id');
      p.textContent = r && r.ok ? r.reply : ('AI 没答上：' + ((r && r.error) || '未知错误'));
    });
  });

  var liveAnalyzeAllBtn = document.getElementById('live-analyze-all');
  if (liveAnalyzeAllBtn) liveAnalyzeAllBtn.addEventListener('click', function () { liveAnalyzeOverall(true); });

  var saveCfg = document.getElementById('btn-save-cfg');
  if (saveCfg) saveCfg.addEventListener('click', function () {
    var payload = {
      site_title: document.getElementById('cfg-title').value,
      school: document.getElementById('cfg-school').value,
      class_name: document.getElementById('cfg-class').value,
      teacher_password: document.getElementById('cfg-pass').value,
      ai: {
        base_url: document.getElementById('cfg-base').value,
        model: document.getElementById('cfg-model').value,
        api_key: document.getElementById('cfg-key') ? document.getElementById('cfg-key').value.trim() : ''
      },
      chat: { context_messages: parseInt(document.getElementById('cfg-ctx').value, 10) || 6 }
    };
    var loginBox = document.getElementById('cfg-login');
    if (loginBox) payload.login_required = !!loginBox.checked;
    api('/api/admin/settings', payload).then(function (r) {
      var m = document.getElementById('cfg-msg');
      if (!r.ok) { m.textContent = r.error || '保存失败'; return; }
      m.textContent = '已保存';
      toast('设置已保存', 'ok');
      readClasses();
    });
  });

  // 测试 AI 连接：先把当前填的地址/key 存下来再试，免得测的是旧配置
  var aiTest = document.getElementById('btn-ai-test');
  if (aiTest) aiTest.addEventListener('click', function () {
    var m = document.getElementById('ai-test-msg');
    m.textContent = '正在连…';
    aiTest.disabled = true;
    saveCfg.click();
    setTimeout(function () {
      api('/api/admin/ai/test', {}).then(function (r) {
        aiTest.disabled = false;
        if (!r.ok) {
          m.textContent = '连不上（' + (r.latency_ms || 0) + ' ms）：' + (r.error || '未知错误') + '　地址 ' + (r.base_url || '');
          return;
        }
        var names = (r.models || []).slice(0, 4).join('、');
        m.textContent = '连上了 · ' + (r.latency_ms || 0) + ' ms' + (names ? ' · 可用模型：' + names : '')
          + (r.model && r.model_ok === false ? '　（当前模型名不在清单里，确认一下拼写）' : '');
      });
    }, 900);
  });
})();

/* ---------------- 云端模型 API：明晃晃的 Key，填完就能用 ---------------- */
(function () {
  var base = document.getElementById('ai-base');
  if (!base) return;
  var keyEl = document.getElementById('ai-key');
  var modelEl = document.getElementById('ai-model');
  var badge = document.getElementById('cloud-badge');
  var state = document.getElementById('cloud-state');

  function refreshBadge() {
    var cloud = (base.value.indexOf('127.0.0.1') < 0 && base.value.indexOf('localhost') < 0) && keyEl.value.trim() !== '';
    badge.textContent = cloud ? ('云端 · ' + (modelEl.value || '未填模型')) : '本机模型';
    badge.className = 'badge' + (cloud ? ' ok' : '');
  }
  refreshBadge();

  document.getElementById('btn-key-eye').addEventListener('click', function () {
    var hide = keyEl.type === 'text';
    keyEl.type = hide ? 'password' : 'text';
    this.textContent = hide ? '显示' : '隐藏';
  });

  function save(cb) {
    api('/api/admin/settings', {
      ai: { base_url: base.value.trim(), api_key: keyEl.value.trim(), model: modelEl.value.trim() }
    }).then(function (r) {
      if (!r.ok) { state.textContent = '保存失败：' + (r.error || ''); return; }
      refreshBadge();
      state.textContent = '已保存，正在测连接…';
      api('/api/admin/ai/test', {}).then(function (t) {
        state.textContent = t.ok
          ? ('通了 · ' + (t.latency_ms || 0) + ' ms' + (t.models && t.models.length ? ' · ' + t.models.slice(0, 3).join('、') : ''))
          : ('连不上：' + (t.error || '检查地址和 Key'));
        if (cb) cb();
      });
    });
  }

  document.getElementById('btn-cloud-save').addEventListener('click', function () { save(); });

  document.getElementById('btn-cloud-local').addEventListener('click', function () {
    base.value = 'http://127.0.0.1:1234';
    keyEl.value = '';
    modelEl.value = '';
    save();
  });

  [base, keyEl, modelEl].forEach(function (el) { el.addEventListener('input', refreshBadge); });
})();
