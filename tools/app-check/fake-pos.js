'use strict';
// A pretend POS on this computer only, to test the Windows app updating itself. usage: node fake-pos.js <new installer> <its version>
const http = require('http'), fs = require('fs'), crypto = require('crypto');
const [, , file, version] = process.argv, body = fs.readFileSync(file), sha256 = crypto.createHash('sha256').update(body).digest('hex');
const page = '<!doctype html><title>Pretend POS</title><h1>Pretend POS</h1>';
const log = [];
http.createServer((q, s) => {
  const u = new URL(q.url, 'http://127.0.0.1:8099'), json = (c, o) => { s.writeHead(c, { 'Content-Type': 'application/json' }); s.end(JSON.stringify(o)); };
  let d = ''; q.on('data', c => { d += c; }); q.on('end', () => {
    if (u.pathname === '/api/v1/desktop/enrol') return json(201, { enrol_secret: 'x', pairing_code: 'TEST-CODE' });
    if (u.pathname === '/api/v1/desktop/enrol/claim') return json(200, { status: 'active', device_token: 'pretend' });
    if (u.pathname === '/api/v1/desktop/session') return json(200, { device_id: 1, name: 'Test', offline_until: new Date(Date.now() + 36e5).toISOString(), staff: [], offline_scope: [], computer: { stops: 0 } });
    if (u.pathname === '/api/v1/desktop/catalogue') return json(200, { products: [] });
    if (u.pathname === '/api/v1/desktop/computer') return json(200, { stops: 0, eva: { may: false, why: 'not_ready' }, help: { may: false, why: 'not_ready' } });
    if (u.pathname === '/api/v1/desktop/computer/log') { const l = JSON.parse(d).lines; log.push(...l.map(x => x.words)); return json(200, { kept: l.map(x => x.id) }); }
    if (u.pathname === '/api/v1/desktop/update') return json(200, u.searchParams.get('version') === version ? { newer: false } : { newer: true, version, bytes: body.length, sha256, url: 'http://127.0.0.1:8099/file' });
    if (u.pathname === '/file') { s.writeHead(200, { 'Content-Length': body.length }); return s.end(body); }
    if (u.pathname === '/log') return json(200, log);
    s.writeHead(200, { 'Content-Type': 'text/html' }); s.end(page);
  });
}).listen(8099, '127.0.0.1', () => console.log('pretend POS ready'));
