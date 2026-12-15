// Run the page's actual script with fake endpoints and a browser disconnect.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const src = fs.readFileSync(__dirname + '/../../diag.php', 'utf8')
  .split('<script>')[1].split('</script>')[0].replace('<?= $cfg ?>', '{t:"test"}');
const elements = {};
global.window = new EventTarget();
global.document = {getElementById(id) {
  return elements[id] ??= {style:{}, classList:{add(){},remove(){}}, parentNode:{insertBefore(){}}, scrollIntoView(){}};
}};
global.crypto ??= require('node:crypto').webcrypto;
const targets = Array.from({length:6}, (_, id) => ({
  id, label:'node'+id, urls:{ping:id+'/ping', dl:id+'/dl', ul:id+'/ul'}
}));
let attempts = 0, requests = 0;
const watchdog = setTimeout(() => { throw Error('report never received'); }, 5000);
global.fetch = async (url, opts) => {
  if (url.includes('a=start')) return Response.json({ok:true,services:[],targets,remaining_seconds:600});
  if (url.includes('a=report')) {
    if (++attempts === 1) {
      window.dispatchEvent(new Event('offline'));
      setTimeout(() => window.dispatchEvent(new Event('online')), 20);
      throw Error('offline');
    }
    const report = JSON.parse(opts.body);
    setImmediate(() => {
      assert.equal(attempts, 2);
      assert.equal(report.offline, true);
      assert.equal(requests, 54);
      assert.equal(report.targets.length, 6);
      assert.ok(report.targets.every(t => t.samples.length === 3 && t.dl_kbps && t.ul_kbps));
      assert.match(elements.stage.textContent, /تمام/);
      clearTimeout(watchdog);
      console.log('Six-node test and offline report retry passed');
    });
    return Response.json({ok:true,verdict:{code:'interrupted',advice:[]}});
  }
  if (url.includes('a=ping')) return Response.json({t:Date.now()});
  if (url.startsWith('https')) return new Response('ok');
  requests++;
  if (url.endsWith('/dl')) return new Response(new Uint8Array(1048576));
  if (url.endsWith('/ul')) assert.equal(opts.body.length, 262144);
  return new Response(null,{status:204});
};
const vm = require('node:vm');
const calls = [];
const visible = new Set();
const controls = {};
vm.runInNewContext(src, {
  window, performance, AbortController, setTimeout, clearTimeout,
  document: {getElementById(id) {
    return controls[id] ??= {style:{}, classList:{add(){visible.delete(id);}, remove(){visible.add(id);}}};
  }},
  fetch: async (url, opts) => {
    calls.push([url, opts.body]);
    return Response.json({ok:false, error:['foreign_ip','country_unknown','vpn_on'][calls.length - 1]});
  }
});
const next = () => new Promise(resolve => setImmediate(resolve));
(async () => {
  await next();
  assert.match(controls.vpnTitle.textContent, /IP ایران/);
  controls.vpnRetry.onclick();
  await next();
  assert.match(controls.vpnTitle.textContent, /مشخص نشد/);
  controls.vpnRetry.onclick();
  await next();
  assert.match(controls.vpnTitle.textContent, /پروکسی/);
  assert.ok(visible.has('vpnWarning') && !src.includes('vpnConfirm'));
  assert.deepEqual(calls, ['', 'retry', 'retry'].map(mode => ['diag.php?a=start&t=test',mode]));
  console.log('Blocked networks allow recheck only');
  vm.runInThisContext(src);
})();

// A slow completed upload must be visible. The download test discards
// its warm-up, then divides the three full payloads by their total duration.
(async () => {
  const ui = {};
  let time = 0, downloads = 0, reports = 0;
  const clock = {now:() => time};
  vm.runInNewContext(src, {
    window:{performance:clock,addEventListener(){}}, performance:clock,
    crypto, AbortController, setTimeout, clearTimeout, setInterval, clearInterval,
    document:{getElementById(id) {
      return ui[id] ??= {style:{}, innerHTML:'', classList:{add(){},remove(){}},
        parentNode:{insertBefore(){}}, scrollIntoView(){}};
    }},
    fetch: async url => {
      if (url.includes('a=start')) return Response.json({ok:true,services:[],targets:targets.slice(0,1),remaining_seconds:600});
      if (url.includes('a=ping')) return Response.json({t:Date.now()});
      if (url.includes('a=report')) {
        reports++;
        assert.equal(downloads, 4);
        return Response.json({ok:true,targets:[{ok:true,issues:['slow_ul'],grades:{dl:'متوسط',ul:'بسیار ضعیف',ping:'ضعیف'}}],verdict:{code:'route_quality',advice:[],notes:['جزئیات'],grades:{dl:'متوسط',ul:'بسیار ضعیف',ping:'ضعیف'},recommended:'node<1>'}});
      }
      if (url.endsWith('/dl')) {
        time += downloads++ % 4 === 0 ? 2000 : 500;
        return new Response(new Uint8Array(1048576));
      }
      time += url.endsWith('/ul') ? 4370 : 1;
      return new Response(null,{status:204});
    }
  });
  await next();
  assert.match(ui.tg0.innerHTML, /ms · ضعیف.*بسیار ضعیف/);
  assert.match(ui.verdict.innerHTML, /متوسط.*بسیار ضعیف.*پینگ.*ضعیف.*جزئیات.*node&lt;1&gt;.*پیشنهاد می‌شود/);
  assert.equal(ui.tg0.className, 'v warn');
  assert.equal(downloads, 4);
  assert.match(ui.tg0.innerHTML, /۱۶[.]۷۸/);
  assert.equal(ui.longRun, undefined);
  assert.equal(reports, 1);
  assert.doesNotMatch(ui.verdict.innerHTML, /در ربات/);
  console.log('Slow upload and single 4 MiB download average passed');
})();

// Switching to a foreign IP after clock sampling stops the first speed transfer.
(async () => {
  const ui = {}, transfers = [];
  let checks = 0;
  vm.runInNewContext(src, {
    window, performance, crypto, AbortController, setTimeout, clearTimeout, setInterval, clearInterval,
    document:{getElementById(id) {
      return ui[id] ??= {style:{}, classList:{add(){},remove(){}}};
    }},
    fetch: async url => {
      if (url.includes('a=start')) return Response.json({ok:true,services:[],targets,remaining_seconds:600});
      if (url.includes('a=ping')) return Response.json(++checks <= 3 ? {t:Date.now()} : {ok:false,error:'foreign_ip'});
      if (!url.startsWith('https') && !url.endsWith('/ping')) transfers.push(url);
      return new Response(null,{status:204});
    }
  });
  await next();
  assert.equal(checks, 4);
  assert.deepEqual(transfers, []);
  assert.match(ui.vpnTitle.textContent, /IP ایران/);
  console.log('IP change stops speed transfers and report submission');
})();
