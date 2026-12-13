// Run the page's actual script with fake endpoints and a browser disconnect.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const src = fs.readFileSync(__dirname + '/../../diag.php', 'utf8')
  .split('<script>')[1].split('</script>')[0].replace('<?= $cfg ?>', '{t:"test",minDl:2000,minUl:500,highPing:350,spread:200}');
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
    return Response.json({ok:false, error:opts.body === 'confirmed' ? 'used' : 'vpn_on'});
  }
});
const next = () => new Promise(resolve => setImmediate(resolve));
(async () => {
  await next();
  assert.ok(visible.has('vpnWarning') && !visible.has('vpnConfirm'));
  controls.vpnRetry.onclick();
  await next();
  assert.ok(visible.has('vpnConfirm'));
  controls.vpnConfirm.onclick();
  await next();
  assert.deepEqual(calls, ['', 'retry', 'confirmed'].map(mode => ['diag.php?a=start&t=test',mode]));
  console.log('VPN warning, recheck and confirmation passed');
  vm.runInThisContext(src);
})();

// A slow completed upload must be visible. Both download modes discard
// its warm-up, then divide the three full payloads by their total duration.
(async () => {
  const ui = {};
  let time = 0, downloads = 0, reports = 0;
  const clock = {now:() => time};
  vm.runInNewContext(src, {
    window:{performance:clock,addEventListener(){}}, performance:clock,
    crypto, AbortController, setTimeout, clearTimeout, setInterval, clearInterval,
    document:{getElementById(id) {
      return ui[id] ??= {style:{}, selectedIndex:0, innerHTML:'', classList:{add(){},remove(){}},
        parentNode:{insertBefore(){}}, scrollIntoView(){}};
    }},
    fetch: async url => {
      if (url.includes('a=start')) return Response.json({ok:true,services:[],targets:targets.slice(0,1),remaining_seconds:600});
      if (url.includes('a=ping')) return Response.json({t:Date.now()});
      if (url.includes('a=report')) {
        reports++;
        assert.equal(downloads, 4);
        return Response.json({ok:true,verdict:{code:'route_quality',advice:[]}});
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
  assert.match(ui.tg0.innerHTML, /کند/);
  assert.equal(ui.tg0.className, 'v warn');
  assert.equal(downloads, 4);
  assert.match(ui.tg0.innerHTML, /۱۶[.]۷۸/);
  await ui.longRun.onclick();
  assert.equal(downloads, 8);
  assert.equal(reports, 1);
  assert.match(ui.longResult.textContent, /۱۶.۷۸/);
  console.log('Slow upload and both 4 MiB download averages passed');
})();
