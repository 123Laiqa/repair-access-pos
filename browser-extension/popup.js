const $ = (id) => document.getElementById(id);
const send = (msg) => chrome.runtime.sendMessage(msg).then((r) => { if (r && r.error) throw new Error(r.error); return r; });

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
  }
  $('log').replaceChildren(...(state.log || []).map((l) => { const li = document.createElement('li'); li.textContent = `${l.at} ${l.line}`; return li; }));
}

async function refresh() { render(await send({ type: 'state' })); }
async function act(msg) {
  $('error').textContent = '';
  try { await send(msg); } catch (e) { $('error').textContent = e.message; }
  await refresh();
}

$('pair').addEventListener('click', () => act({ type: 'pair', server: $('server').value.trim(), code: $('code').value }));
$('view').addEventListener('change', () => act({ type: 'consent', view: $('view').checked, control: $('view').checked && $('control').checked }));
$('control').addEventListener('change', () => act({ type: 'consent', view: $('view').checked, control: $('control').checked }));
$('end').addEventListener('click', () => act({ type: 'end' }));
chrome.storage.local.get('server').then(({ server }) => { if (server) $('server').value = server; });
refresh();
setInterval(refresh, 2000);
