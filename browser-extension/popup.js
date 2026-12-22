const $ = (id) => document.getElementById(id);
const send = (msg) => chrome.runtime.sendMessage(msg).then((r) => { if (r && r.error) throw new Error(r.error); return r; });
let askId = null;

function render(state) {
  const s = state.session;
  const active = !!(state.token && s && s.status === 'paired');
  $('connect').hidden = active;
  $('session').hidden = !active;
  if (active) {
    $('who').textContent = `${s.helper} from ${s.organisation}${s.reason ? ' — ' + s.reason : ''}.`;
    $('ai').hidden = !s.ai;
    $('view').checked = !!s.can_view;
    $('control').checked = !!s.can_control;
    $('control').disabled = !s.can_view;
    $('each').checked = state.askEach !== false;
    $('each').disabled = !s.can_control;
    $('screen').hidden = !s.can_view || !!s.can_screen;
    $('stop').hidden = !s.can_view;
    $('other').hidden = !s.can_view;
    $('tab').hidden = !s.can_view;
    $('tab').textContent = state.tabTitle ? 'Shared: ' + state.tabTitle : '';
    const ask = state.ask && state.ask.answer === undefined ? state.ask : null;
    askId = ask ? ask.id : null;
    $('ask').hidden = !ask;
    if (ask) $('ask-text').textContent = ask.text;
  }
  $('log').replaceChildren(...(state.log || []).map((l) => { const li = document.createElement('li'); li.textContent = `${l.at} ${l.line}`; return li; }));
}

async function refresh() { render(await send({ type: 'state' })); }
async function act(msg) {
  $('error').textContent = '';
  try { await send(msg); } catch (e) { $('error').textContent = e.message; }
  await refresh();
}
const on = (id, ev, msg) => $(id).addEventListener(ev, () => act(msg()));

on('pair', 'click', () => ({ type: 'pair', server: $('server').value.trim(), code: $('code').value }));
on('view', 'change', () => ({ type: 'consent', view: $('view').checked, control: $('view').checked && $('control').checked }));
on('control', 'change', () => ({ type: 'consent', view: $('view').checked, control: $('control').checked }));
on('each', 'change', () => ({ type: 'ask-each', on: $('each').checked }));
on('other', 'click', () => ({ type: 'share-this-tab' }));
on('screen', 'click', () => ({ type: 'open-screen' }));
on('stop', 'click', () => ({ type: 'stop-sharing' }));
on('yes', 'click', () => ({ type: 'answer', id: askId, ok: true }));
on('no', 'click', () => ({ type: 'answer', id: askId, ok: false }));
on('end', 'click', () => ({ type: 'end' }));
chrome.storage.local.get('server').then(({ server }) => { if (server) $('server').value = server; });
refresh();
setInterval(refresh, 1000);
