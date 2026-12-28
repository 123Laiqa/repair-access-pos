'use strict';
// Runs one line in the app's window through its test port and prints the answer. usage: node say.js "<javascript>"
(async () => {
  for (let i = 0; i < 40; i++) {
    try {
      const page = (await (await fetch('http://127.0.0.1:9333/json/list')).json()).find(p => p.type === 'page');
      if (page) {
        const w = new WebSocket(page.webSocketDebuggerUrl); await new Promise((ok, no) => { w.onopen = ok; w.onerror = no; });
        w.send(JSON.stringify({ id: 1, method: 'Runtime.evaluate', params: { expression: process.argv[2], awaitPromise: true, returnByValue: true } }));
        const r = await new Promise(ok => { w.onmessage = m => ok(JSON.parse(m.data).result); setTimeout(() => ok({ timeout: true }), 20000); });
        const v = r.result && r.result.value; console.log(typeof v === 'string' ? v : JSON.stringify(v !== undefined ? v : r)); process.exit(0);
      }
    } catch (e) { /* not up yet */ }
    await new Promise(ok => setTimeout(ok, 1500));
  }
  console.log('no window'); process.exit(1);
})();
