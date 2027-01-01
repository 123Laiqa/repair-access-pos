import { Grant, step } from './policy.mjs';

const endpoint = 'https://pos.phonelabsburnley.co.uk/api/v1/browser-assist/eva/';
const grant = new Grant();
const status = document.querySelector('[role=status]');
const active = async () => (await chrome.tabs.query({active: true, currentWindow: true}))[0];
const el = id => document.getElementById(id);
let session, shared, stopped = false, timer;

async function api(op, body, token = session?.token) {
  const response = await fetch(endpoint + op, {
    method: 'POST', credentials: 'omit', redirect: 'error', cache: 'no-store',
    keepalive: op === 'stop', referrerPolicy: 'no-referrer',
    headers: {'Content-Type': 'application/json', Accept: 'application/json',
      ...(token ? {Authorization: 'Bearer ' + token} : {})},
    body: JSON.stringify(body)
  });
  if (!response.ok) throw Error();
  return response.json();
}
function stop(message = 'Stopped') {
  if (stopped) return;
  stopped = true;
  clearTimeout(timer);
  grant.stop();
  status.textContent = typeof message === 'string' ? message : 'Stopped';
  for (const item of document.querySelectorAll('button')) item.disabled = true;
  el('code').value = '';
  if (session) api('stop', {}, session.token).catch(() => {});
  session = undefined;
}
window.addEventListener('pagehide', stop);
chrome.tabs.onActivated.addListener(stop);
chrome.tabs.onReplaced.addListener(stop);
chrome.tabs.onRemoved.addListener(id => { if (id === shared) stop(); });
chrome.tabs.onUpdated.addListener((id, change) => {
  if (id === shared && (change.status || change.url || change.discarded)) stop();
});
el('stop').onclick = stop;

async function pair() {
  const code = el('code').value.trim().toUpperCase().replace(' ', '');
  el('code').value = '';
  if (!/^[A-Z0-9]{8}$/.test(code)) return stop();
  const tab = await active();
  shared = tab?.id;
  const result = await api('pair', {code});
  if (stopped) return api('stop', {}, result.token);
  session = result;
  if (!['read_page', 'scroll'].includes(session.kind) || tab?.url !== result.target ||
      !result.target.startsWith('https://') || new URL(result.target).origin === new URL(endpoint).origin) return stop();
  const target = session.target;
  // Pin the top-level document before asking for consent. No page content is returned.
  const [frame] = await chrome.scripting.executeScript({
    target: {tabId: shared}, func: expected => location.href === expected, args: [target]
  });
  if (stopped || !frame?.result || frame.frameId !== 0 || !frame.documentId) return stop();
  grant.allow(tab, frame.documentId, Date.now(), target);
  timer = setTimeout(stop, 30000);
  el('prompt').textContent = session.shop + ' · ' + target;
  status.textContent = 'Paired. Nothing shared. Only the action name goes to Claude.';
  el('view').textContent = session.kind === 'scroll' ? 'Allow view for scrolling' : 'Share table row count once';
  el('view').disabled = false;
}

async function execute(kind) {
  const started = Date.now();
  if (!grant.check(await active(), kind, started) || session.kind !== kind) return stop();
  const target = session.target;
  const lease = await api('run', {view: true, control: kind === 'scroll', target});
  const binding = grant.check(await active(), kind, Date.now());
  if (!binding || lease.kind !== kind || !Number.isInteger(lease.remaining_ms) || lease.remaining_ms <= 0) return stop();
  const deadline = Math.min(binding.deadline, started + lease.remaining_ms);
  const [frame] = await chrome.scripting.executeScript({
    target: binding.target, func: step, args: [kind, deadline, target]
  });
  if (!grant.check(await active(), kind, Date.now()) || Date.now() >= deadline ||
      (kind === 'read_page' ? !Number.isSafeInteger(frame?.result) : frame?.result !== true)) return stop();
  await api('finish', kind === 'read_page' ? {rows: frame.result} : {});
  session = undefined;
  stop('Completed once. Access ended.');
}

function listen(id, action) {
  el(id).onclick = event => {
    if (!event.isTrusted || stopped) return;
    el(id).disabled = true;
    action().catch(() => stop());
  };
}
listen('pair', pair);
listen('view', async () => {
  if (!grant.check(await active(), 'read_page', Date.now())) return stop();
  if (session.kind === 'read_page') return execute('read_page');
  status.textContent = 'View allowed. No text, images or values are shared.';
  el('control').hidden = el('control').disabled = false;
});
listen('control', async () => {
  if (!grant.check(await active(), 'control', Date.now())) return stop();
  status.textContent = 'Approve scrolling down 120 pixels once.';
  el('scroll').hidden = el('scroll').disabled = false;
});
listen('scroll', () => execute('scroll'));
