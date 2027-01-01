import { Grant, step } from './policy.mjs';

const grant = new Grant();
const status = document.querySelector('[role=status]');
const active = async () => (await chrome.tabs.query({active: true, currentWindow: true}))[0];
const button = id => document.getElementById(id);
let shared, started;
function stop() {
  grant.stop();
  if (started !== undefined) {
    status.dataset.tabMs = String(Math.ceil(performance.now() - started));
    started = undefined;
  }
  status.textContent = 'Stopped';
  for (const item of document.querySelectorAll('button')) item.disabled = true;
}
window.addEventListener('pagehide', stop);
chrome.tabs.onActivated.addListener(stop);
chrome.tabs.onReplaced.addListener(stop);
chrome.tabs.onRemoved.addListener(id => { if (id === shared) stop(); });
chrome.tabs.onUpdated.addListener((id, change) => {
  if (id === shared && (change.status || change.url || change.discarded)) stop();
});
button('stop').onclick = stop;

async function run(kind) {
  const tab = await active();
  if (kind === 'read_page') {
    if (tab?.url !== 'https://inventory.test/demo') return stop();
    shared = tab.id;
    const [frame] = await chrome.scripting.executeScript({
      target: {tabId: shared}, func: () => location.href === 'https://inventory.test/demo'
    });
    if (!frame?.result || frame.frameId !== 0) return stop();
    started = performance.now();
    grant.allow(tab, frame.documentId, Date.now());
    setTimeout(stop, 30000);
  }
  const binding = grant.check(await active(), kind, Date.now());
  if (!binding) return stop();
  if (kind === 'control') {
    button('scroll').disabled = false;
    status.textContent = 'Control enabled. Approve each scroll.';
    return;
  }
  const [frame] = await chrome.scripting.executeScript({
    target: binding.target, func: step, args: [kind, binding.deadline]
  });
  if (!grant.check(await active(), kind, Date.now()) || frame?.result == null) return stop();
  if (kind === 'read_page') {
    status.textContent = 'Sharing row count only • ' + frame.result;
    button('control').disabled = false;
  } else {
    status.textContent = 'Scrolled once';
    button('scroll').disabled = false;
  }
}
for (const [id, kind] of [['view', 'read_page'], ['control', 'control'], ['scroll', 'scroll']]) {
  button(id).onclick = event => {
    if (!event.isTrusted) return;
    button(id).disabled = true;
    run(kind).catch(stop);
  };
}
