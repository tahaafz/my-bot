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
      assert.equal(requests, 36);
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
