// Drives the exported web build of the CRM staff app in jsdom against a fake CRM API (synthetic data only).
// Run: npx expo export --platform web --output-dir /tmp/crm-web && node test/web-smoke.js /tmp/crm-web   (needs jsdom: npm i --no-save jsdom@24)
const { JSDOM } = require('jsdom');
const fs = require('fs');
const dir = process.argv[2];
const html = fs.readFileSync(dir + '/index.html', 'utf8').replace(/<script[^>]*src="([^"]+)"[^>]*><\/script>/g, '');
const js = fs.readFileSync(dir + '/' + fs.readdirSync(dir + '/_expo/static/js/web').map(f => '_expo/static/js/web/' + f)[0], 'utf8');
const calls = [];
const today = new Date(); const iso = (h, m) => { const d = new Date(today); d.setHours(h, m, 0, 0); return d.toISOString(); };
let alertCalls = 0; let aiPolls = 0; let ticketAssignee = null; let blockStatus = 'planned'; let activity = [];
function api(method, path, body) {
  calls.push(method + ' ' + path + (body ? ' ' + JSON.stringify(body) : ''));
  const me = { id: 1, name: 'Sam Test', email: 'sam@example.test', roles: ['Support'], can: { review_work: true, internal_notes: true, work_tickets: true, assign_tickets: true, leads: true, reports: true, tips: false, releases: false } };
  const ticket = () => ({ ticket: { id: 7, reference: 'T-7', subject: 'Till printer offline', status: 'open', priority: 'normal', client: 'Sample Phones', assignee: ticketAssignee, description: 'Synthetic', messages: [], can_work: true, can_note: true, next_statuses: ['assigned'], response_due_at: null } });
  if (path === '/auth/login') return { challenge: 'c1' };
  if (path.startsWith('/alerts')) { alertCalls++; return alertCalls === 1 ? { available: true, cursor: { 'ticket-assigned': 10 }, events: [], muted: false }
    : { available: true, cursor: { 'ticket-assigned': 11 }, events: [{ id: 'ticket-assigned:11', kind: 'ticket-assigned', sound: true, name: 'Ticket assigned to me' }], muted: false }; }
  if (path.startsWith('/leads/9')) return { lead: { id: 9, company: 'Sample Repairs', contact_name: 'Ana', status: 'contacted', next_callback_at: null, phone: null, calling_allowed: false, owner: 'Sam Test', web_path: '/leads/9' } };
  if (path.startsWith('/leads')) return { view: 'mine', leads: [{ id: 9, company: 'Sample Repairs', contact_name: 'Ana', status: 'contacted', overdue: false, phone: null }] };
  if (path.startsWith('/renewals')) return { days: 60, renewals: [{ client_id: 4, client: 'Sample Phones', service: 'Website hosting', type: 'website', status: 'active', renews_on: '2027-01-10', overdue: false }] };
  if (path === '/ai/chats') return { available: true, connected: true, left_today: 59, chats: [] };
  if (path === '/ai/ask') return { id: 3, title: body.text, messages: [{ id: 1, role: 'user', body: body.text, status: 'sent' }, { id: 2, role: 'assistant', body: null, status: 'waiting' }] };
  if (path === '/ai/chats/3') { aiPolls++; return { id: 3, title: 'Hi', messages: [{ id: 1, role: 'user', body: 'How do I reset a till PIN?', status: 'sent' }, { id: 2, role: 'assistant', body: 'Open Staff, then Reset PIN.', status: 'done' }] }; }
  if (path === '/alert-settings' && method === 'GET') return { available: true, muted: false, volume: 'medium', events: [{ key: 'ticket-assigned', name: 'Ticket assigned to me', hint: 'x', on: true, choice: 'default' }] };
  if (path === '/alert-settings') return { available: true, muted: body.muted, volume: 'medium', events: [{ key: 'ticket-assigned', name: 'Ticket assigned to me', hint: 'x', on: body.events['ticket-assigned'] !== 'off', choice: body.events['ticket-assigned'] }] };
  if (path === '/auth/mfa') return { token: 't1', user: me };
  if (path === '/home') return { user: me, counts: { tasks: 2, tasks_overdue: 0, reviews: 0, follow_ups_due: 1, tickets: 1 } };
  if (path.startsWith('/my-day/blocks/5/check-in')) { blockStatus = body.response; }
  if (path.startsWith('/my-day')) return { date: '2026-12-22', planned: true, starts_at: iso(9, 0), ends_at: iso(17, 30), focus: 'Tickets', blocks: [
    { id: 5, kind: 'work', title: 'Reply to support tickets', status: blockStatus, task_id: 3, starts_at: iso(0, 1), ends_at: iso(1, 0), can_check_in: blockStatus === 'planned', check_in_due: blockStatus === 'planned', note: null }] };
  if (path.startsWith('/clients/4/notes')) { activity = [{ id: 1, type: 'contact.note', summary: body.summary, by: 'Sam Test', at: new Date().toISOString(), next_action_due_at: body.due_on ? body.due_on + 'T09:00:00Z' : null }]; }
  if (path.startsWith('/clients/4')) return { client: { id: 4, name: 'Sample Phones', legal_name: 'Sample Phones Ltd', status: 'active', open_tickets: [{ id: 7, reference: 'T-7', subject: 'Till printer offline', status: 'open' }], open_tasks: [], activity } };
  if (path.startsWith('/clients')) return { clients: [{ id: 4, name: 'Sample Phones', status: 'active' }] };
  if (path === '/ticket-options') return { categories: ['pos_support', 'website'], priorities: [{ value: 'low', label: 'Low' }, { value: 'normal', label: 'Normal' }], can_assign: true, staff: [{ id: 1, name: 'Sam Test' }, { id: 2, name: 'Tara Test' }] };
  if (method === 'POST' && path === '/tickets') return { id: 7, reference: 'T-7', created: true };
  if (path === '/tickets/7/assign') { ticketAssignee = 'Tara Test'; return ticket(); }
  if (path === '/tickets/7') return ticket();
  if (path.startsWith('/tickets')) return { view: 'mine', tickets: [] };
  if (path.startsWith('/tasks')) return { view: 'mine', tasks: [] };
  if (path === '/follow-ups') return { follow_ups: [] };
  return {};
}
const dom = new JSDOM(html, { runScripts: 'outside-only', pretendToBeVisual: true, url: 'http://localhost/' });
const w = dom.window;
w.fetch = async (url, opt) => { const path = url.replace('https://crm.example.test/api/v1/staff', ''); const body = opt.body ? JSON.parse(opt.body) : null; const out = api(opt.method, path, body); return { ok: true, status: 200, json: async () => out }; };
w.matchMedia = w.matchMedia || (() => ({ matches: false, addListener() {}, removeListener() {}, addEventListener() {}, removeEventListener() {} }));
const opened = []; w.open = u => { opened.push(u); return null; }; w.navigator.vibrate = () => { vibrated = true; return true; }; let vibrated = false;
w.eval(js);
const sleep = ms => new Promise(r => setTimeout(r, ms));
const text = () => w.document.body.textContent;
const byText = t => { const all = [...w.document.querySelectorAll('[role="button"],[role="tab"]')]; return all.filter(e => e.textContent.trim() === t).pop() || all.filter(e => e.textContent.trim().startsWith(t)).pop(); };
async function click(t) { const e = byText(t); if (!e) throw new Error('no button: ' + t + '\n' + text().slice(0, 600)); e.dispatchEvent(new w.MouseEvent('click', { bubbles: true })); await sleep(150); }
function type(label, v) {
  const el = [...w.document.querySelectorAll('input,textarea')].find(e => e.getAttribute('aria-label') === label || e.getAttribute('placeholder') === label);
  if (!el) throw new Error('no field: ' + label);
  const setter = Object.getOwnPropertyDescriptor(Object.getPrototypeOf(el), 'value').set; setter.call(el, v);
  el.dispatchEvent(new w.Event('input', { bubbles: true }));
}
const ok = []; const must = (cond, what) => { if (!cond) throw new Error('FAIL: ' + what + '\n' + text().slice(0, 900)); ok.push(what); };
(async () => {
  await sleep(500);
  type('CRM address', 'https://crm.example.test'); type('Email', 'sam@example.test'); type('Password', 'synthetic-pass');
  await click('Continue'); type('Code', '123456'); await click('Sign in'); await sleep(300);
  must(text().includes('My open tasks'), 'signed in, home shows');
  await click('My day'); await sleep(200);
  must(text().includes('Reply to support tickets') && text().includes('Check in'), 'My day shows block with check-in');
  await click('Done'); type('Note (optional)', 'All replied'); await click('Save: Done'); await sleep(200);
  must(calls.some(c => c.startsWith('POST /my-day/blocks/5/check-in') && c.includes('"response":"done"')), 'check-in sent');
  must(text().includes('Check-in saved.'), 'check-in confirmed');
  await click('Clients'); await sleep(200);
  must(text().includes('Sample Phones'), 'client list');
  await click('Sample Phones'); await sleep(200);
  must(text().includes('Open tickets') && text().includes('T-7'), 'client detail');
  type('Internal note (staff only)', 'Asked about website'); await click('Tomorrow'); await click('Schedule follow-up'); await sleep(200);
  must(calls.some(c => c.startsWith('POST /clients/4/notes') && /"due_on":"\d{4}-\d\d-\d\d"/.test(c)), 'follow-up sent with date');
  must(text().includes('Follow-up scheduled.') && text().includes('Asked about website'), 'follow-up shows in activity');
  await click('+ New ticket for this client'); await sleep(200);
  type('Subject', 'Till printer offline'); type("What's wrong", 'Synthetic'); await click('Raise ticket'); await sleep(250);
  const post = calls.find(c => c.startsWith('POST /tickets '));
  must(post && post.includes('"client_id":4') && post.includes('"priority":"normal"') && /"idempotency_key":"[0-9a-f-]{36}"/.test(post), 'new ticket posted with key');
  must(text().includes('Till printer offline') && text().includes('Assign'), 'lands on the new ticket with Assign');
  await click('Choose who'); await sleep(150); await click('Tara Test'); await sleep(200);
  must(calls.some(c => c.startsWith('POST /tickets/7/assign') && c.includes('"assigned_user_id":2')), 'assign posted');
  must(text().includes('Now: Tara Test'), 'assignee updated');
  await click('‹ Back'); await sleep(200);
  must(text().includes('Sample Phones Ltd'), 'back returns to client');
  await click('More'); must(text().includes('Follow-ups') && text().includes('Account'), 'More tab');
  await click('Follow-ups'); await sleep(150); must(text().includes('Your scheduled callbacks'), 'follow-ups reachable');
  await click('Tickets'); await sleep(150); must(!!byText('+ New ticket'), 'tickets tab has New ticket');
  await click('More'); await click('Leads'); await sleep(200);
  must(text().includes('Sample Repairs'), 'leads list');
  await click('Sample Repairs'); await sleep(200);
  must(text().includes("calling isn't permitted"), 'lead hides number without permission');
  await click('Log the call on the website ↗'); must(opened.some(u => u === 'https://crm.example.test/leads/9'), 'lead opens web page for call logging');
  await click('More'); await click('Renewals'); await sleep(200);
  must(text().includes('Website hosting'), 'renewals list');
  await click('More'); await click('Ask AI'); await sleep(200);
  must(text().includes('59 questions left today'), 'ask AI chats');
  await click('+ New chat'); type('Your question', 'How do I reset a till PIN?'); await click('Send'); await sleep(200);
  must(text().includes('Thinking'), 'AI answer pending');
  await sleep(4500);
  must(aiPolls > 0 && text().includes('Open Staff, then Reset PIN.'), 'AI answer arrives by polling');
  await click('More'); await click('Alerts'); await sleep(200);
  await click('Off'); await sleep(200);
  must(calls.some(c => c.startsWith('POST /alert-settings') && c.includes('"ticket-assigned":"off"')), 'alert setting saved');
  await click('More'); await sleep(100);
  await click('Reports ↗'); must(opened.includes('https://crm.example.test/reports'), 'web-only section opens');
  must(!text().includes('Payroll') && !text().includes('Finance ↗'), 'no finance or payroll links');
  await sleep(31000);
  must(alertCalls >= 2 && text().includes('Ticket assigned to me'), 'alert banner shows a new alert');
  must(calls.some(c => c.includes('/alerts?after[ticket-assigned]=10')), 'alert poll sends cursor');
  console.log('PASS ' + ok.length + ' checks:\n- ' + ok.join('\n- '));
  process.exit(0);
})().catch(e => { console.log(e.message); process.exit(1); });
