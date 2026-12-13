<?php
// صفحهٔ «عیب‌یابی اتصال». با لینک امضاشده از ربات باز می‌شود (diag_lib.php).
ini_set('error_log', 'error_log');
date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/../../env/config.php';
require_once __DIR__ . '/botapi.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/panels.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

$action = (string)($_GET['a'] ?? '');
$token = (string)($_GET['t'] ?? '');
$tok = diagVerifyToken($token);
$allowed = $tok && diagAllowed($tok['uid']);

function diagJson(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action !== '') {
    if (!$allowed) diagJson(['ok' => false, 'error' => 'denied'], 403);
    switch ($action) {
        case 'ping':
            diagJson(['t' => (int)round(microtime(true) * 1000)]);
        case 'start':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') diagJson(['ok' => false, 'error' => 'method'], 405);
            $mode = file_get_contents('php://input', false, null, 0, 32);
            diagJson(diagStart($tok, diagClientIp(), (string)($_SERVER['HTTP_USER_AGENT'] ?? ''), (string)$mode));
        case 'report':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') diagJson(['ok' => false, 'error' => 'method'], 405);
            $in = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
            diagJson(diagFinish($tok, is_array($in) ? $in : []));
        default:
            diagJson(['ok' => false, 'error' => 'unknown'], 404);
    }
}

$botLink = 'https://t.me/' . rawurlencode((string)($usernamebot ?? ''));
if (!$allowed) {
    http_response_code(403);
}
header('Content-Type: text/html; charset=utf-8');
$cfg = json_encode(['t' => $allowed ? $token : '', 'bot' => $botLink], JSON_UNESCAPED_SLASHES);
?><!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="referrer" content="no-referrer">
<meta name="robots" content="noindex, nofollow">
<title>عیب‌یابی اتصال</title>
<style>
:root{--bg:#f4f6fa;--card:#fff;--fg:#1d2433;--muted:#6b7489;--line:#e3e7ef;--ok:#1a9b5b;--bad:#d64545;--warn:#c98a00;--acc:#2f6fed;--soft:#eef3ff}
@media (prefers-color-scheme:dark){:root{--bg:#10141c;--card:#181e29;--fg:#e8ecf4;--muted:#97a0b3;--line:#283143;--ok:#3cc884;--bad:#f07070;--warn:#e7b43c;--acc:#6f9bff;--soft:#1d2840}}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--fg);font:15px/1.8 Vazirmatn,"Segoe UI",Tahoma,sans-serif}
main{max-width:560px;margin:0 auto;padding:16px}
h1{font-size:20px;margin:8px 0 4px}
.sub{color:var(--muted);font-size:13px;margin:0 0 14px}
.card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:14px 16px;margin:0 0 12px}
.card h2{font-size:15px;margin:0 0 8px}
.bar{height:8px;background:var(--line);border-radius:8px;overflow:hidden;margin:6px 0 2px}
.bar i{display:block;height:100%;width:0;background:var(--acc);transition:width .4s}
.row{display:flex;justify-content:space-between;gap:10px;padding:5px 0;border-top:1px solid var(--line);font-size:14px}
.row:first-of-type{border-top:0}
.row .k{min-width:0;overflow-wrap:anywhere}
.row .v{flex-shrink:0;max-width:56%;color:var(--muted)}
.ok{color:var(--ok)!important}.bad{color:var(--bad)!important}.warn{color:var(--warn)!important}
.tag{font-size:11px;color:var(--muted);border:1px solid var(--line);border-radius:6px;padding:0 5px;margin-inline-start:4px}
.verdict{border-width:2px}
.verdict.good{border-color:var(--ok)}.verdict.badv{border-color:var(--bad)}
.verdict h2{font-size:18px}
.verdict ul{margin:6px 0 0;padding-inline-start:20px}
.note{background:var(--soft);border-radius:10px;padding:8px 12px;font-size:13px;margin-top:8px}
.btn{display:block;text-align:center;background:var(--acc);color:#fff;text-decoration:none;border-radius:10px;padding:10px;margin-top:10px;font-weight:bold}
button.btn{width:100%;border:0;font:inherit;cursor:pointer}
.hidden{display:none}
.small{font-size:12px;color:var(--muted)}
</style>
</head>
<body>
<main>
  <h1>🔍 عیب‌یابی اتصال</h1>
  <p class="sub" id="intro">تا پایان تست صبر کنید و صفحه را نبندید. اگر VPN روشن است، اول خاموشش کنید.</p>

  <div class="card" id="denied" <?= $allowed ? 'hidden' : '' ?>>
    <h2>⛔️ لینک نامعتبر است</h2>
    <p>این لینک منقضی شده یا مال شما نیست. از ربات دوباره دکمهٔ «عیب‌یابی اتصال» را بزنید.</p>
    <a class="btn" href="<?= htmlspecialchars($botLink) ?>">بازگشت به ربات</a>
  </div>

  <div id="app" <?= $allowed ? '' : 'hidden' ?>>
    <div class="card hidden" id="vpnWarning" role="alert">
      <h2 id="vpnTitle">اول VPN یا پروکسی را خاموش کنید</h2>
      <p id="vpnText">به نظر می‌رسد VPN یا پروکسی روشن است. برای تست با اینترنت خودتان، آن را خاموش کنید و بعد دکمهٔ زیر را بزنید.</p>
      <button type="button" class="btn" id="vpnRetry">خاموش کردم، دوباره بررسی کن</button>
      <button type="button" class="btn hidden" id="vpnConfirm">VPN خاموش است، تست را شروع کن</button>
    </div>
    <div class="card" id="progressCard">
      <div id="stage">در حال آماده‌سازی…</div>
      <div class="bar"><i id="prog"></i></div>
    </div>
    <div class="card verdict hidden" id="verdict"></div>
    <div class="card hidden" id="svcCard"><h2>📦 سرویس‌های شما</h2><div id="svcs"></div></div>
    <div class="card hidden" id="netCard"><h2>📡 اینترنت شما</h2><div id="net"></div></div>
    <div class="card hidden" id="tgtCard"><h2>🖥 دسترسی به سرورها</h2><div id="tgts"></div>
      <p class="small">پینگ، دانلود و آپلود از اینترنت شما تا مقصد HTTPS هر سرور اندازه‌گیری می‌شود. اتصال VLESS و اعتبار کانفیگ در مرورگر قابل بررسی نیست. برای هر سرور ۴ مگابایت دانلود می‌شود. فایل اول اتصال را آماده می‌کند و سرعت از سه فایل بعدی محاسبه می‌شود. تست کامل شش سرور با آپلود حدود ۲۵٫۵ مگابایت مصرف دارد.</p>
    </div>
    <div class="card hidden" id="longCard">
      <h2>بررسی دوبارهٔ دانلود</h2>
      <p class="small">برای مسیر انتخابی یک فایل برای آماده‌سازی اتصال و سپس سه فایل پشت سر هم دانلود می‌شود. میانگین سه دانلود آخر فقط اینجا نمایش داده می‌شود. هر بار ۴ مگابایت مصرف دارد.</p>
      <select id="longNode" aria-label="انتخاب مسیر دانلود" style="width:100%;font:inherit;padding:8px"></select>
      <button class="btn" type="button" id="longRun">تکرار دانلود ۴ مگابایتی</button>
      <div id="longResult" role="status"></div>
    </div>
    <a class="btn hidden" id="back" href="<?= htmlspecialchars($botLink) ?>">بازگشت به ربات</a>
  </div>
</main>
<script>
(function(){
  var CFG = <?= $cfg ?>;
  if (!CFG.t) return;
  var $ = function(id){ return document.getElementById(id); };
  var API = function(a){ return 'diag.php?a=' + a + '&t=' + encodeURIComponent(CFG.t); };
  var esc = function(s){ return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); };
  var fa = function(n){ return String(n).replace(/\d/g, function(d){ return '۰۱۲۳۴۵۶۷۸۹'[d]; }); };
  var progress = 0;
  function stage(text, p){ $('stage').textContent = text; if (p > progress){ progress = p; $('prog').style.width = p + '%'; } }
  function show(id){ $(id).classList.remove('hidden'); }
  function row(k, v, cls){ return '<div class="row"><span class="k">' + k + '</span><span class="v ' + (cls||'') + '">' + v + '</span></div>'; }
  function now(){ return (window.performance && performance.now) ? performance.now() : Date.now(); }

  function probe(url, timeout){
    var ctl = new AbortController(), t0 = now(), timedOut = false;
    var timer = setTimeout(function(){ timedOut = true; ctl.abort(); }, timeout);
    var u = url + (url.indexOf('?') >= 0 ? '&' : '?') + '_=' + Date.now();
    return fetch(u, {mode:'no-cors', cache:'no-store', credentials:'omit', referrerPolicy:'no-referrer', signal: ctl.signal})
      .then(function(){ return {outcome:'resolved', ms: Math.round(now() - t0)}; })
      .catch(function(){ return {outcome: timedOut ? 'timeout' : 'error', ms: Math.round(now() - t0)}; })
      .finally(function(){ clearTimeout(timer); });
  }
  function anyOk(urls){
    return Promise.all(urls.map(function(u){ return probe(u, 6000); })).then(function(rs){
      return rs.some(function(r){ return r.outcome === 'resolved'; });
    });
  }
  async function jsonRequest(action, options, timeout) {
    var ctl = new AbortController(), timer = setTimeout(function(){ ctl.abort(); }, timeout);
    try {
      options.signal = ctl.signal;
      var response = await fetch(API(action), options);
      if (response.status >= 500) throw new Error('server');
      return await response.json();
    } finally { clearTimeout(timer); }
  }
  function clock(){
    var best = null, i = 0;
    function one(){
      var t0 = Date.now();
      return jsonRequest('ping', {cache:'no-store'}, 4000).then(function(j){
        var t1 = Date.now(), rtt = t1 - t0, skew = Math.round((t0 + t1) / 2 - j.t);
        if (!best || rtt < best.rtt) best = {rtt: rtt, skew: skew};
      }).catch(function(){});
    }
    return one().then(one).then(one).then(function(){ return best; });
  }
  async function measure(url, bytes, upload) {
    var ctl = new AbortController(), timer = setTimeout(function(){ ctl.abort(); }, 6000);
    var opts = {signal:ctl.signal, cache:'no-store', credentials:'omit', redirect:'error'};
    try {
      if (upload) {
        opts.method = 'POST';
        opts.headers = {'Content-Type':'text/plain'};
        opts.body = new Uint8Array(bytes);
        for (var i = 0; i < bytes; i += 65536) crypto.getRandomValues(opts.body.subarray(i, i + 65536));
      }
      var t0 = now();
      var response = await fetch(url, opts);
      if (bytes && !upload) {
        if (response.status !== 200 || (await response.arrayBuffer()).byteLength !== bytes) return 'invalid';
      } else if (response.status !== 204) return 'invalid';
      var ms = Math.max(1, now() - t0);
      return Math.round(bytes ? bytes * 8 / ms : ms);
    } catch (e) {
      return ctl.signal.aborted ? 'timeout' : 'error';
    } finally { clearTimeout(timer); }
  }
  async function pingNode(x) {
    var r = {id:x.id, outcome:'skip'};
    res.targets[x.id] = r;
    if (!x.urls) return;
    var el = $('tg' + x.id);
    // Warm up DNS and TLS. A failed warm-up still gets a retry.
    var first = await measure(x.urls.ping, 0);
    var samples = [];
    for (var i = 0; i < 3; i++) {
      var ms = await measure(x.urls.ping, 0);
      if (typeof ms === 'number') samples.push(ms);
      if (i === 0 && !samples.length && typeof first !== 'number') break;
    }
    if (!samples.length) {
      r.outcome = ms === 'timeout' ? 'timeout' : 'error';
      el.className = 'v bad';
      el.textContent = ms === 'timeout' ? 'پاسخ نداد' : 'خطای تست';
      return;
    }
    r.outcome = 'resolved';
    r.samples = samples.sort(function(a,b){ return a-b; });
    var n = samples.length;
    r.ping_ms = n === 2 ? Math.round((samples[0] + samples[1])/2) : samples[Math.floor(n/2)];
    el.textContent = fa(r.ping_ms) + ' ms';
    if (n < 3) el.textContent += ' · ' + fa(3-n) + ' ناموفق';
  }
  async function measureDownload(url, update) {
    var bytes = 1048576, started;
    for (var i = 0; i < 4; i++) {
      update(i === 0 ? 'آماده‌سازی اتصال…' : 'دانلود ' + fa(i) + ' از ۳…');
      if (i === 1) started = now();
      var sample = await measure(url, bytes);
      if (typeof sample !== 'number') return sample;
    }
    return Math.round(3 * bytes * 8 / Math.max(1, now() - started));
  }
  function renderSpeeds(r, issues) {
    function speed(value, status, slow) {
      if (!value) return {timeout:'مهلت ۶ ثانیه تمام شد', invalid:'پاسخ نامعتبر', error:'خطای ارتباط'}[status] || 'نامشخص';
      return fa((value / 1000).toFixed(2)) + ' Mbps' + (slow ? ' · کند' : '');
    }
    var el = $('tg' + r.id);
    var ping = fa(r.ping_ms) + ' ms';
    if (r.samples.length < 3) ping += ' · ' + fa(3 - r.samples.length) + ' ناموفق';
    el.innerHTML = ping + '<br>⬇️ ' + speed(r.dl_kbps, r.dl_status, issues && issues.includes('slow_dl'));
    if (r.ul_status) el.innerHTML += '<br>⬆️ ' + speed(r.ul_kbps, r.ul_status, issues && issues.includes('slow_ul'));
    if (issues) el.className = 'v ' + (!issues.length && r.dl_kbps && r.ul_kbps ? 'ok' : 'warn');
  }
  async function speedTests(nodes) {
    for (var x of nodes) {
      var r = res.targets[x.id];
      if (r.outcome !== 'resolved') continue;
      var dl = await measureDownload(x.urls.dl, function(message){
        stage(x.label + ' — ' + message, 55 + 35 * x.id / nodes.length);
      });
      r.dl_status = typeof dl === 'number' ? 'ok' : dl;
      r.dl_kbps = typeof dl === 'number' ? dl : null;
      renderSpeeds(r);
      stage('آپلود به ' + x.label, 55 + 35 * (x.id + 0.5) / nodes.length);
      var ul = await measure(x.urls.ul, 262144, true);
      r.ul_status = typeof ul === 'number' ? 'ok' : ul;
      r.ul_kbps = typeof ul === 'number' ? ul : null;
      renderSpeeds(r);
    }
  }
  function offerLongDownload(nodes) {
    var available = nodes.filter(function(x){ return res.targets[x.id].outcome === 'resolved'; });
    if (!available.length || res.offline) return;
    var menu = $('longNode'), button = $('longRun'), output = $('longResult');
    menu.innerHTML = available.map(function(x){ return '<option>' + esc(x.label) + '</option>'; }).join('');
    show('longCard');
    button.onclick = async function(){
      var x = available[menu.selectedIndex];
      if (now() >= deadline) {
        output.textContent = 'مهلت لینک تمام شد. از ربات لینک جدید بگیرید.';
        return;
      }
      button.disabled = menu.disabled = true;
      try {
        var kbps = await measureDownload(x.urls.dl, function(message){ output.textContent = message; });
        if (typeof kbps !== 'number') {
          output.textContent = kbps === 'timeout' ? 'یکی از فایل‌ها در ۶ ثانیه دانلود نشد.' :
            (kbps === 'invalid' ? 'سرور فایل کامل را تحویل نداد.' : 'ارتباط هنگام دانلود قطع شد.');
          return;
        }
        output.textContent = x.label + ' — میانگین دانلود ' + fa((kbps / 1000).toFixed(2)) + ' مگابیت‌برثانیه';
      } finally { button.disabled = menu.disabled = false; }
    };
  }
  function fail(msg){ stage(msg, 100); $('prog').style.background = 'var(--bad)'; show('back'); }

  var res = {targets: [], offline:false}, deadline;
  window.addEventListener('offline', function(){
    res.offline = true;
    stage('شبکه قطع شد. برای ارسال نتیجه صفحه را باز نگه دارید.', progress);
  });
  async function submitReport(){
    var delay = 2000;
    do {
      try {
        var result = await jsonRequest('report', {
          method:'POST', headers:{'Content-Type':'application/json'},
          body:JSON.stringify({
            clock_skew_ms: res.clock ? res.clock.skew : null, offline:res.offline,
            inet_ir:res.inet_ir, inet_foreign:res.inet_foreign, targets:res.targets
          })
        }, 15000);
        if (result.error === 'used') {
          return {ok:false, received:true};
        }
        return result;
      } catch (e) {
        stage('گزارش هنوز تأیید نشده. صفحه را باز نگه دارید تا دوباره ارسال شود.', 94);
        await new Promise(function(resolve){
          var timer = setTimeout(done, delay);
          function done(){
            clearTimeout(timer);
            window.removeEventListener('online', done);
            resolve();
          }
          window.addEventListener('online', done);
        });
        delay = Math.min(delay * 2, 30000);
      }
    } while (now() < deadline);
    return {ok:false};
  }
  async function start(mode){
    $('vpnWarning').classList.add('hidden');
    show('progressCard');
    stage('بررسی اتصال و وضعیت VPN…', 5);
    var j;
    try {
      j = await jsonRequest('start', {method:'POST', cache:'no-store', body:mode}, 60000);
    } catch (e) {
      $('vpnTitle').textContent = 'اتصال برقرار نشد';
      $('vpnText').textContent = 'چند ثانیه صبر کنید تا اینترنت وصل شود و دوباره بررسی کنید.';
      $('vpnRetry').textContent = 'بررسی دوباره';
      $('vpnConfirm').classList.add('hidden');
      $('progressCard').classList.add('hidden');
      show('vpnWarning');
      return;
    }
    if (j.error === 'vpn_on' || j.vpn === true) {
      if (mode === 'retry') {
        $('vpnTitle').textContent = 'وضعیت VPN قطعی نیست';
        $('vpnText').textContent = 'آدرس اینترنت شما هنوز خارجی یا مربوط به پروکسی تشخیص داده می‌شود. اگر VPN و پروکسی خاموش‌اند، می‌توانید تست را ادامه دهید.';
        $('vpnRetry').textContent = 'بررسی دوباره';
        show('vpnConfirm');
      }
      $('intro').classList.add('hidden');
      $('progressCard').classList.add('hidden');
      show('vpnWarning');
      return;
    }
    res.offline = false;
    deadline = now() + j.remaining_seconds * 1000;
    if (!j.ok) {
      var m = {used:'این لینک قبلاً استفاده شده؛ از ربات لینک جدید بگیرید.', rate:'تعداد تست‌ها زیاد است؛ یک ساعت دیگر دوباره امتحان کنید.', denied:'دسترسی ندارید؛ از ربات دوباره لینک بگیرید.'};
      return fail(m[j.error] || 'خطا در شروع تست؛ دوباره امتحان کنید.');
    }
    var s = '';
    if (!j.services.length) s = row('سرویس فعالی پیدا نشد', '—');
    j.services.forEach(function(x){
      s += row(esc(x.username), esc(x.state_text) + (x.state === 'ok' && !x.online ? ' · هرگز وصل نشده' : ''), x.state === 'ok' ? 'ok' : (x.state === 'unknown' ? 'warn' : 'bad'));
    });
    $('svcs').innerHTML = s; show('svcCard');
    $('net').innerHTML = row('اپراتور', esc(j.operator || 'نامشخص')) + row('VPN', j.vpn === false ? 'شناسایی نشد' : 'نامشخص', j.vpn === false ? 'ok' : '')
      + '<div id="netLive"></div>';
    show('netCard');
    var t = '';
    j.targets.forEach(function(x){
      t += '<div class="row"><span class="k">' + esc(x.label) + '</span><span class="v" dir="ltr" id="tg' + x.id + '">' + (x.urls ? '⏳' : 'تنظیم نشده') + '</span></div>';
    });
    $('tgts').innerHTML = t || row('کانفیگی برای تست پیدا نشد', '—');
    show('tgtCard');

    stage('بررسی ساعت، اینترنت و سرورها…', 15);
    var tick = setInterval(function(){ if (progress < 55) stage($('stage').textContent, progress + 3); }, 500);
    var jobs = [
      clock().then(function(c){ res.clock = c; }),
      anyOk(['https://www.aparat.com/favicon.ico', 'https://www.digikala.com/favicon.ico']).then(function(v){ res.inet_ir = v; }),
      anyOk(['https://www.google.com/favicon.ico', 'https://www.cloudflare.com/favicon.ico']).then(function(v){ res.inet_foreign = v; })
    ];
    j.targets.forEach(function(x){ jobs.push(pingNode(x)); });
    return Promise.all(jobs).then(function(){
      clearInterval(tick);
      var live = '';
      if (res.clock) live += row('ساعت گوشی', Math.abs(res.clock.skew) > 60000 ? fa(Math.round(Math.abs(res.clock.skew) / 1000)) + ' ثانیه اختلاف ❌' : 'درست ✅', Math.abs(res.clock.skew) > 60000 ? 'bad' : 'ok');
      live += row('سایت‌های ایرانی', res.inet_ir ? 'باز ✅' : 'باز نشد ❌', res.inet_ir ? 'ok' : 'bad');
      live += row('سایت‌های خارجی', res.inet_foreign ? 'باز ✅' : 'باز نشد ❌', res.inet_foreign ? 'ok' : 'bad');
      $('netLive').innerHTML = live;
      return speedTests(j.targets);
    }).then(function(){
      stage('ثبت نتیجه…', 92);
      return submitReport();
    }).then(function(r){
      if (r.received) { stage('گزارش قبلاً دریافت شد. نتیجه را در ربات ببینید.', 100); show('back'); return; }
      if (!r.ok) return fail('ثبت نتیجه انجام نشد؛ از ربات لینک جدید بگیرید.');
      (r.targets || []).forEach(function(target, id){
        if (target.ok && res.targets[id].outcome === 'resolved') renderSpeeds(res.targets[id], target.issues);
      });
      var v = r.verdict, good = v.code === 'all_ok';
      var h = '<h2>' + (good ? '✅ ' : '⚠️ ') + esc(v.title) + '</h2><ul>' + v.advice.map(function(a){ return '<li>' + esc(a) + '</li>'; }).join('') + '</ul>';
      if (v.notes && v.notes.length) h += '<div class="note">' + v.notes.map(esc).join('<br>') + '</div>';
      h += '<p class="small">نتیجهٔ تست در ربات هم برایتان ارسال شد.</p>';
      var el = $('verdict'); el.innerHTML = h; el.classList.add(good ? 'good' : 'badv'); show('verdict');
      $('svcCard').parentNode.insertBefore(el, $('svcCard'));
      offerLongDownload(j.targets);
      stage('تست تمام شد.', 100); show('back');
      el.scrollIntoView({behavior:'smooth', block:'start'});
    });
  }
  function run(mode){
    start(mode).catch(function(){ fail('ارتباط با سرور قطع شد؛ دوباره امتحان کنید.'); });
  }
  $('vpnRetry').onclick = function(){ run('retry'); };
  $('vpnConfirm').onclick = function(){ run('confirmed'); };
  run('');
})();
</script>
</body>
</html>
