/* ============================================================
   元町休憩室 管理サイト — 画面の動き
   サーバー側の api.php とやり取りする。
   トークンはこちら側には一切持たない。
   ============================================================ */
(function () {
  'use strict';

  var API = 'api.php';
  var state = {
    devices: [],
    ac: { temp: 26, mode: 2, fan: 1 },
    allowUnlock: true,
    status: {},
    schedule: [],
    editing: null,
    draftDays: [1, 2, 3, 4, 5, 6, 0],
    draftTemp: 26
  };

  var MODE_NAME = { 1: '自動', 2: '冷房', 3: '除湿', 4: '送風', 5: '暖房' };
  var DAY_NAME = ['日', '月', '火', '水', '木', '金', '土'];
  var ICON = { light: '💡', plug: '🔌', ac: '❄️', lock: '🔒' };
  /* 機器ごとに絵を変えたいときはこちらが優先される */
  var ICON_BY_KEY = { usen: '🎵' };
  function iconOf(d) { return ICON_BY_KEY[d.key] || ICON[d.type] || '⚙️'; }

  function $(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /* ---------- お知らせ ---------- */
  var toastTimer = null;
  function toast(msg, isNg) {
    var t = $('toast');
    t.textContent = msg;
    t.className = 'toast show' + (isNg ? ' ng' : '');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.className = 'toast'; }, 2800);
  }

  /* ---------- 確認ダイアログ ---------- */
  var askCb = null;
  function ask(title, body, cb) {
    $('askTitle').textContent = title;
    $('askBody').textContent = body;
    askCb = cb;
    $('askModal').classList.add('on');
  }
  $('askOk').onclick = function () {
    $('askModal').classList.remove('on');
    if (askCb) { askCb(); askCb = null; }
  };
  $('askNo').onclick = function () {
    $('askModal').classList.remove('on');
    askCb = null;
  };


  /* ============================================================
     デモモード
     api.php が無い場所（GitHub Pages など）で開いたとき、
     画面の動きだけを確かめられるようにする。
     実際の機器は動かない。
     ============================================================ */
  var demo = {
    on: false,
    devices: [
      { key: 'light', name: '照明',         type: 'light', note: '店内の照明' },
      { key: 'ac',    name: 'エアコン',     type: 'ac',    note: '店内の空調' },
      { key: 'usen',  name: 'USEN',         type: 'plug',  note: '店内BGM（プラグミニで電源を切る）' },
      { key: 'lock',  name: 'オートロック', type: 'lock',  note: '入口の鍵' }
    ],
    status: { light: { known: false }, ac: { known: false },
              usen: { known: true, power: 'ON' },
              lock: { known: true, lock: 'locked', door: 'close', battery: 92 } },
    schedule: [
      { id: 'd1', key: 'light', op: 'on',  time: '07:30', days: [0,1,2,3,4,5,6], enabled: true },
      { id: 'd2', key: 'ac',    op: 'on',  time: '07:30', days: [0,1,2,3,4,5,6], enabled: true,
        opt: { temp: 26, mode: 2, fan: 1 } },
      { id: 'd3', key: 'lock',  op: 'unlock', time: '08:00', days: [0,1,2,3,4,5,6], enabled: true },
      { id: 'd4', key: 'lock',  op: 'lock',   time: '22:00', days: [0,1,2,3,4,5,6], enabled: true },
      { id: 'd5', key: 'ac',    op: 'off', time: '22:00', days: [0,1,2,3,4,5,6], enabled: true },
      { id: 'd6', key: 'light', op: 'off', time: '22:05', days: [0,1,2,3,4,5,6], enabled: true },
      { id: 'd7', key: 'usen',  op: 'on',  time: '07:30', days: [0,1,2,3,4,5,6], enabled: true },
      { id: 'd8', key: 'usen',  op: 'off', time: '22:05', days: [0,1,2,3,4,5,6], enabled: true }
    ],
    log: [],
    handle: function (action, p) {
      var two = function (n) { return (n < 10 ? '0' : '') + n; };
      var d = new Date();
      var hhmmss = two(d.getHours()) + ':' + two(d.getMinutes()) + ':' + two(d.getSeconds());
      var ymd = d.getFullYear() + '-' + two(d.getMonth() + 1) + '-' + two(d.getDate());

      if (action === 'session') {
        return { ok: true, loggedIn: sessionStorage.getItem('mkDemoIn') === '1' };
      }
      if (action === 'logout') { sessionStorage.removeItem('mkDemoIn'); return { ok: true }; }
      if (action === 'login') { return { ok: true }; } /* 照合は doLogin 側で必ず行う */
      if (action === 'config') {
        return { ok: true, devices: demo.devices, ac: { temp: 26, mode: 2, fan: 1 },
                 allowUnlock: true, now: 'デモモード（機器は動きません）' };
      }
      if (action === 'status') { return { ok: true, status: demo.status, at: hhmmss }; }
      if (action === 'command') {
        var dev = demo.devices.filter(function (x) { return x.key === p.key; })[0];
        var label = dev ? dev.name : '';
        if (dev && dev.type === 'lock') {
          demo.status.lock.lock = (p.op === 'lock') ? 'locked' : 'unlock';
          label += 'を' + (p.op === 'lock' ? '施錠' : '解錠');
        } else {
          if (dev && dev.type === 'plug') { demo.status[p.key] = { known: true, power: p.op === 'on' ? 'ON' : 'OFF' }; }
          label += 'を' + (p.op === 'on' ? 'オン' : 'オフ');
        }
        demo.log.unshift({ at: ymd + ' ' + hhmmss, who: 'デモ（手動）', text: label, result: '成功' });
        return { ok: true, message: label + 'しました（デモ）' };
      }
      if (action === 'schedule.get') { return { ok: true, items: demo.schedule }; }
      if (action === 'schedule.save') {
        demo.schedule = p.items || [];
        demo.log.unshift({ at: ymd + ' ' + hhmmss, who: 'デモ', text: 'タイマー設定を保存（' + demo.schedule.length + '件）', result: '成功' });
        return { ok: true, items: demo.schedule };
      }
      if (action === 'log.get') {
        return { ok: true, items: demo.log.length ? demo.log
          : [{ at: ymd + ' ' + hhmmss, who: 'デモ', text: 'ここに操作の記録が並びます', result: '成功' }] };
      }
      return { ok: false, error: 'デモでは試せない操作です' };
    }
  };

  /* ---------- サーバーとのやり取り ---------- */
  function call(action, data) {
    var payload = data || {};
    payload.action = action;
    if (demo.on) { return Promise.resolve(demo.handle(action, payload)); }
    return fetch(API, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
      credentials: 'same-origin',
      cache: 'no-store'
    }).then(function (r) {
      return r.text().then(function (txt) {
        var j = null;
        try { j = JSON.parse(txt); } catch (e) {}
        if (!j) {
          /* api.php が動いていない場所 → デモモードに切り替える */
          demo.on = true;
          document.body.dataset.demo = '1';
          return demo.handle(action, payload);
        }
        if (!j.ok) { throw new Error(j.error || 'エラーが起きました'); }
        return j;
      });
    }).catch(function (err) {
      if (err && err.message && err.message.indexOf('Failed to fetch') >= 0) {
        demo.on = true;
        document.body.dataset.demo = '1';
        return demo.handle(action, payload);
      }
      throw err;
    });
  }

  /* ---------- 画面の切り替え ---------- */
  Array.prototype.forEach.call($('tabs').children, function (b) {
    b.onclick = function () {
      Array.prototype.forEach.call($('tabs').children, function (x) { x.classList.remove('on'); });
      b.classList.add('on');
      ['ctrl', 'timer', 'log'].forEach(function (v) {
        $('v-' + v).classList.toggle('on', v === b.dataset.v);
      });
      if (b.dataset.v === 'log') { loadLog(); }
      window.scrollTo(0, 0);
    };
  });

  /* ============================================================
     操作の画面
     ============================================================ */
  function renderDevices() {
    var html = '';
    state.devices.forEach(function (d) {
      var st = state.status[d.key] || {};
      var badge = '';
      if (d.type === 'lock') {
        if (st.known && st.lock) {
          var locked = (st.lock === 'locked' || st.lock === 'lock');
          badge = '<span class="pill ' + (locked ? 'on' : 'off') + '">'
                + (locked ? '施錠中' : (st.lock === 'jammed' ? '引っかかり' : '解錠中')) + '</span>';
        }
        if (st.known && typeof st.battery === 'number') {
          badge += ' <span class="pill">電池 ' + st.battery + '%</span>';
        }
        if (st.known && st.door) {
          badge += ' <span class="pill">扉 ' + (st.door === 'open' ? '開' : '閉') + '</span>';
        }
      } else if (st.known && st.power) {
        badge = '<span class="pill ' + (st.power === 'ON' ? 'on' : 'off') + '">'
              + (st.power === 'ON' ? 'オン' : 'オフ') + '</span>';
      } else {
        badge = '<span class="pill">状態は取れません</span>';
      }

      var ops;
      if (d.type === 'lock') {
        ops = '<button class="op is-lock" data-k="' + esc(d.key) + '" data-op="lock">施錠する</button>'
            + '<button class="op is-unlock" data-k="' + esc(d.key) + '" data-op="unlock"'
            + (state.allowUnlock ? '' : ' disabled') + '>解錠する</button>';
      } else {
        ops = '<button class="op is-on" data-k="' + esc(d.key) + '" data-op="on">オン</button>'
            + '<button class="op is-off" data-k="' + esc(d.key) + '" data-op="off">オフ</button>';
      }

      var acBox = '';
      if (d.type === 'ac') {
        acBox =
          '<div class="ac-set">'
          + '<div class="row"><label>温度</label><div class="temp">'
          + '<button type="button" class="ac-t" data-d="-1">−</button>'
          + '<span id="acTemp">' + state.ac.temp + '℃</span>'
          + '<button type="button" class="ac-t" data-d="1">＋</button>'
          + '</div></div>'
          + '<div class="row"><label>運転</label><select id="acMode">'
          + [1, 2, 3, 4, 5].map(function (m) {
              return '<option value="' + m + '"' + (m === state.ac.mode ? ' selected' : '') + '>' + MODE_NAME[m] + '</option>';
            }).join('')
          + '</select></div>'
          + '<div class="row"><label>風量</label><select id="acFan">'
          + [[1, '自動'], [2, '弱'], [3, '中'], [4, '強']].map(function (f) {
              return '<option value="' + f[0] + '"' + (f[0] === state.ac.fan ? ' selected' : '') + '>' + f[1] + '</option>';
            }).join('')
          + '</select></div>'
          + '<p class="hint">「オン」を押すと、この設定で運転を始めます。</p>'
          + '</div>';
      }

      html +=
        '<div class="dev">'
        + '<div class="dev-hd">'
        + '<div class="dev-ic">' + iconOf(d) + '</div>'
        + '<div><div class="dev-n">' + esc(d.name) + '</div>'
        + '<div class="dev-s">' + esc(d.note || '') + '</div>'
        + '<div style="margin-top:6px">' + badge + '</div></div>'
        + '</div>'
        + '<div class="ops">' + ops + '</div>'
        + acBox
        + '</div>';
    });

    $('devList').innerHTML = html || '<div class="bar warn">機器がまだ登録されていません。config.php の deviceId を入れてください。</div>';

    /* 操作ボタン */
    Array.prototype.forEach.call($('devList').querySelectorAll('.op'), function (b) {
      b.onclick = function () { doOp(b); };
    });
    /* エアコンの温度 */
    Array.prototype.forEach.call($('devList').querySelectorAll('.ac-t'), function (b) {
      b.onclick = function () {
        state.ac.temp = Math.min(30, Math.max(16, state.ac.temp + parseInt(b.dataset.d, 10)));
        $('acTemp').textContent = state.ac.temp + '℃';
      };
    });
    var mSel = $('acMode'), fSel = $('acFan');
    if (mSel) { mSel.onchange = function () { state.ac.mode = parseInt(mSel.value, 10); }; }
    if (fSel) { fSel.onchange = function () { state.ac.fan = parseInt(fSel.value, 10); }; }
  }

  function doOp(btn) {
    var key = btn.dataset.k, op = btn.dataset.op;
    var dev = state.devices.filter(function (d) { return d.key === key; })[0];
    if (!dev) { return; }

    var opt = {};
    if (dev.type === 'ac' && op === 'on') {
      opt = { temp: state.ac.temp, mode: state.ac.mode, fan: state.ac.fan };
    }

    function go() {
      btn.disabled = true;
      call('command', { key: key, op: op, opt: opt })
        .then(function (r) {
          toast(r.message || '送信しました');
          setTimeout(loadStatus, 1500);
        })
        .catch(function (e) { toast(e.message, true); })
        .then(function () { btn.disabled = false; });
    }

    /* 鍵の解錠は必ず確認する */
    if (dev.type === 'lock' && op === 'unlock') {
      ask('入口の鍵を開けます', '遠隔で解錠すると、いまお店の前にいる人が入れる状態になります。実行してよろしいですか。', go);
      return;
    }
    if (dev.type === 'lock' && op === 'lock') {
      ask('入口の鍵を閉めます', '店内に人がいないかご確認ください。', go);
      return;
    }
    go();
  }

  function loadStatus() {
    return call('status').then(function (r) {
      state.status = r.status || {};
      renderDevices();
      var ng = [];
      Object.keys(state.status).forEach(function (k) {
        if (state.status[k].error) { ng.push(state.status[k].error); }
      });
      var bar = $('statusBar');
      if (ng.length) {
        bar.className = 'bar warn';
        bar.innerHTML = '一部の機器につながりません：' + esc(ng.join(' / '));
      } else {
        bar.className = demo.on ? 'bar warn' : 'bar ok';
        bar.textContent = demo.on
          ? 'デモモードです。画面の動きだけ確認できます（実際の機器は動きません）'
          : '接続できています（' + r.at + ' 時点）';
      }
    }).catch(function (e) {
      var bar = $('statusBar');
      bar.className = 'bar err';
      bar.textContent = e.message;
    });
  }

  /* ============================================================
     タイマーの画面
     ============================================================ */
  function opLabel(dev, op, opt) {
    if (!dev) { return ''; }
    if (dev.type === 'lock') { return dev.name + 'を' + (op === 'lock' ? '施錠' : '解錠'); }
    if (dev.type === 'ac' && op === 'on' && opt) {
      return dev.name + 'をオン（' + (MODE_NAME[opt.mode] || '') + ' ' + opt.temp + '℃）';
    }
    return dev.name + 'を' + (op === 'on' ? 'オン' : 'オフ');
  }

  function renderSchedule() {
    if (!state.schedule.length) {
      $('tmList').innerHTML = '<div class="bar">タイマーはまだありません。</div>';
      return;
    }
    var sorted = state.schedule.slice().sort(function (a, b) { return a.time < b.time ? -1 : 1; });
    $('tmList').innerHTML = sorted.map(function (it) {
      var dev = state.devices.filter(function (d) { return d.key === it.key; })[0];
      return '<div class="tm' + (it.enabled ? '' : ' off') + '">'
        + '<div class="tm-main">'
        + '<div class="tm-time">' + esc(it.time) + '</div>'
        + '<div class="tm-what">' + esc(opLabel(dev, it.op, it.opt)) + '</div>'
        + '<div class="tm-days">' + DAY_NAME.map(function (n, i) {
            return '<i class="' + (it.days.indexOf(i) >= 0 ? 'y' : '') + '">' + n + '</i>';
          }).join('') + '</div>'
        + '</div>'
        + '<div class="tm-side">'
        + '<button class="sw' + (it.enabled ? ' on' : '') + '" data-id="' + esc(it.id) + '" data-a="toggle" aria-label="入切"></button>'
        + '<button class="btn sub sm" data-id="' + esc(it.id) + '" data-a="edit">変更</button>'
        + '<button class="btn sub sm" data-id="' + esc(it.id) + '" data-a="del">削除</button>'
        + '</div></div>';
    }).join('');

    Array.prototype.forEach.call($('tmList').querySelectorAll('[data-a]'), function (b) {
      b.onclick = function () {
        var id = b.dataset.id, a = b.dataset.a;
        var idx = -1;
        state.schedule.forEach(function (x, i) { if (x.id === id) { idx = i; } });
        if (idx < 0) { return; }
        if (a === 'toggle') {
          state.schedule[idx].enabled = !state.schedule[idx].enabled;
          saveSchedule();
        } else if (a === 'del') {
          ask('このタイマーを削除します', state.schedule[idx].time + ' の設定を消します。', function () {
            state.schedule.splice(idx, 1);
            saveSchedule();
          });
        } else if (a === 'edit') {
          openTm(state.schedule[idx]);
        }
      };
    });
  }

  function saveSchedule() {
    return call('schedule.save', { items: state.schedule }).then(function (r) {
      state.schedule = r.items || [];
      renderSchedule();
      toast('保存しました');
    }).catch(function (e) { toast(e.message, true); });
  }

  /* ---- タイマーの編集 ---- */
  function fillOpSelect() {
    var key = $('tmKey').value;
    var dev = state.devices.filter(function (d) { return d.key === key; })[0];
    var opts;
    if (dev && dev.type === 'lock') {
      opts = [['lock', '施錠する']];
      if (state.allowUnlock) { opts.push(['unlock', '解錠する']); }
    } else {
      opts = [['on', 'オンにする'], ['off', 'オフにする']];
    }
    $('tmOp').innerHTML = opts.map(function (o) {
      return '<option value="' + o[0] + '">' + o[1] + '</option>';
    }).join('');
    toggleAcBox();
  }
  function toggleAcBox() {
    var key = $('tmKey').value;
    var dev = state.devices.filter(function (d) { return d.key === key; })[0];
    var show = !!(dev && dev.type === 'ac' && $('tmOp').value === 'on');
    $('tmAcBox').style.display = show ? '' : 'none';
  }

  function openTm(item) {
    state.editing = item ? item.id : null;
    $('tmTitle').textContent = item ? 'タイマーを変更' : 'タイマーを追加';

    $('tmKey').innerHTML = state.devices.map(function (d) {
      return '<option value="' + esc(d.key) + '">' + esc(d.name) + '</option>';
    }).join('');

    if (item) { $('tmKey').value = item.key; }
    fillOpSelect();
    if (item) { $('tmOp').value = item.op; toggleAcBox(); }

    $('tmTime').value = item ? item.time : '08:00';
    state.draftDays = item ? item.days.slice() : [1, 2, 3, 4, 5, 6, 0];
    state.draftTemp = item && item.opt ? item.opt.temp : state.ac.temp;
    $('tmTemp').textContent = state.draftTemp + '℃';
    $('tmMode').value = item && item.opt ? item.opt.mode : state.ac.mode;
    $('tmFan').value = item && item.opt ? item.opt.fan : state.ac.fan;
    paintDays();
    $('tmModal').classList.add('on');
  }

  function paintDays() {
    Array.prototype.forEach.call($('tmDays').children, function (b) {
      b.classList.toggle('y', state.draftDays.indexOf(parseInt(b.dataset.d, 10)) >= 0);
    });
  }
  Array.prototype.forEach.call($('tmDays').children, function (b) {
    b.onclick = function () {
      var d = parseInt(b.dataset.d, 10);
      var i = state.draftDays.indexOf(d);
      if (i >= 0) { state.draftDays.splice(i, 1); } else { state.draftDays.push(d); }
      paintDays();
    };
  });
  Array.prototype.forEach.call($('tmAcBox').querySelectorAll('[data-d]'), function (b) {
    b.onclick = function () {
      state.draftTemp = Math.min(30, Math.max(16, state.draftTemp + parseInt(b.dataset.d, 10)));
      $('tmTemp').textContent = state.draftTemp + '℃';
    };
  });
  $('tmKey').onchange = fillOpSelect;
  $('tmOp').onchange = toggleAcBox;
  $('addTmBtn').onclick = function () { openTm(null); };
  $('tmCancel').onclick = function () { $('tmModal').classList.remove('on'); };

  $('tmSave').onclick = function () {
    if (!state.draftDays.length) { toast('曜日を1つ以上えらんでください', true); return; }
    var key = $('tmKey').value;
    var dev = state.devices.filter(function (d) { return d.key === key; })[0];
    var item = {
      id: state.editing || ('s' + Date.now()),
      key: key,
      op: $('tmOp').value,
      time: $('tmTime').value,
      days: state.draftDays.slice(),
      enabled: true
    };
    if (dev && dev.type === 'ac' && item.op === 'on') {
      item.opt = {
        temp: state.draftTemp,
        mode: parseInt($('tmMode').value, 10),
        fan: parseInt($('tmFan').value, 10)
      };
    }
    if (state.editing) {
      state.schedule = state.schedule.map(function (x) { return x.id === state.editing ? item : x; });
    } else {
      state.schedule.push(item);
    }
    state.editing = null;
    $('tmModal').classList.remove('on');
    saveSchedule();
  };

  /* ============================================================
     記録の画面
     ============================================================ */
  function loadLog() {
    call('log.get').then(function (r) {
      var items = r.items || [];
      if (!items.length) {
        $('logList').innerHTML = '<div class="bar">まだ記録がありません。</div>';
        return;
      }
      $('logList').innerHTML = items.map(function (x) {
        var ng = x.result && x.result.indexOf('失敗') === 0;
        return '<div class="lg">'
          + '<div class="lg-at">' + esc(x.at) + '</div>'
          + '<div class="lg-tx">' + esc(x.text)
          + '<div class="lg-r' + (ng ? ' ng' : '') + '">' + esc(x.who) + '／' + esc(x.result) + '</div>'
          + '</div></div>';
      }).join('');
    }).catch(function (e) {
      $('logList').innerHTML = '<div class="bar err">' + esc(e.message) + '</div>';
    });
  }

  /* ============================================================
     立ち上げ
     ============================================================ */
  function boot() {
    $('login').style.display = 'none';
    $('app').style.display = '';
    call('config').then(function (r) {
      state.devices = r.devices || [];
      state.ac = r.ac || state.ac;
      state.allowUnlock = !!r.allowUnlock;
      $('hdSub').textContent = r.now;
      renderDevices();
      return call('schedule.get');
    }).then(function (r) {
      state.schedule = r.items || [];
      renderSchedule();
      return loadStatus();
    }).catch(function (e) {
      $('statusBar').className = 'bar err';
      $('statusBar').textContent = e.message;
    });
  }

  function showLogin(msg) {
    $('app').style.display = 'none';
    $('login').style.display = '';
    if (msg) {
      $('loginErr').style.display = '';
      $('loginErr').textContent = msg;
    }
    setTimeout(function () { $('uid').focus(); }, 100);
  }

  /* デモで照合に使う値（IDとパスワードそのものは置かない） */
  var DEMO_KEY = '28349f38ed8c5245202d6fcdbec482381d96d0e9e4161a0ae88aa1ad5a2db7f6';

  function sha256hex(text) {
    if (!window.crypto || !window.crypto.subtle) { return Promise.resolve(''); }
    return window.crypto.subtle
      .digest('SHA-256', new TextEncoder().encode(text))
      .then(function (buf) {
        return Array.prototype.map.call(new Uint8Array(buf), function (b) {
          return ('0' + b.toString(16)).slice(-2);
        }).join('');
      });
  }

  function loginFailed(msg) {
    $('loginErr').style.display = '';
    $('loginErr').textContent = msg;
    $('loginBtn').disabled = false;
  }

  function doLogin() {
    var uid = $('uid').value.trim();
    var pw = $('pw').value;
    if (!uid || !pw) { loginFailed('管理者IDとパスワードを入れてください'); return; }
    $('loginBtn').disabled = true;

    /* デモのときは、この端末の中だけで照合する */
    if (demo.on) {
      sha256hex(uid + ':' + pw).then(function (h) {
        if (h === DEMO_KEY) {
          sessionStorage.setItem('mkDemoIn', '1');
          $('uid').value = ''; $('pw').value = '';
          $('loginErr').style.display = 'none';
          $('loginBtn').disabled = false;
          boot();
        } else {
          loginFailed('管理者IDまたはパスワードが違います');
        }
      });
      return;
    }

    call('login', { uid: uid, password: pw })
      .then(function () {
        /* 送ってみた結果、サーバーが無い場所だと分かった場合は
           ここで端末内の照合をやり直す（素通りを防ぐ） */
        if (demo.on) {
          return sha256hex(uid + ':' + pw).then(function (h) {
            if (h !== DEMO_KEY) { throw new Error('管理者IDまたはパスワードが違います'); }
            sessionStorage.setItem('mkDemoIn', '1');
          });
        }
      })
      .then(function () {
        $('uid').value = ''; $('pw').value = '';
        $('loginErr').style.display = 'none';
        $('loginBtn').disabled = false;
        boot();
      })
      .catch(function (e) { loginFailed(e.message); });
  }
  $('loginBtn').onclick = doLogin;
  $('uid').onkeydown = function (e) { if (e.key === 'Enter') { $('pw').focus(); } };
  $('pw').onkeydown = function (e) { if (e.key === 'Enter') { doLogin(); } };

  $('reloadBtn').onclick = function () {
    $('statusBar').className = 'bar';
    $('statusBar').textContent = '状態を確認しています…';
    loadStatus();
  };
  $('logoutBtn').onclick = function () {
    ask('ログアウトします', 'もう一度使うときはパスワードが必要です。', function () {
      call('logout').then(function () { showLogin(''); });
    });
  };

  /* 画面を開いたとき／携帯で戻ってきたときに状態を見直す */
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden && $('app').style.display !== 'none') { loadStatus(); }
  });

  call('session').then(function (r) {
    if (r.loggedIn) { boot(); } else { showLogin(''); }
  }).catch(function (e) {
    showLogin(e.message);
  });

  /* デモのときは、ログイン画面にもその旨を出す */
  setTimeout(function () {
    if (demo.on && $('login').style.display !== 'none') {
      var p = $('login').querySelector('p');
      if (p) { p.textContent = 'オートロック・照明・エアコンの操作（デモ）'; }
    }
  }, 300);

})();
