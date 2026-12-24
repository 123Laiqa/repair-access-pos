{{-- Repair Agent support chat icon (RA_SUPPORT_CHAT_ENABLED). Shop staff chat with the Repair Access support team. --}}
@if(Route::has('ra.support_chat.state') && \App\Services\RaSupportChat::enabled() && \App\Services\RaSupportChat::shopUser(auth()->user()))
@php
    $raaEva = !request()->routeIs('ra.eva') && \App\Services\AgentPro\EvaVoice::inChat(auth()->user());
@endphp
<div id="ra-agent" data-state="{{ route('ra.support_chat.state') }}" data-send="{{ route('ra.support_chat.send') }}" data-csrf="{{ csrf_token() }}" data-name="{{ \App\Services\RaSupportChat::agentName() }}">
<span class="raa-name" aria-hidden="true">{{ \App\Services\RaSupportChat::agentName() }}</span>
<div class="raa-tip" role="status" hidden><p></p><button type="button" aria-label="Hide messages">&times;</button></div>
<button type="button" class="raa-btn" aria-haspopup="dialog" aria-expanded="false" aria-controls="raa-panel" aria-label="Chat with {{ \App\Services\RaSupportChat::agentName() }} (Repair Access support)">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/><path d="M8.5 12h.01M12 12h.01M15.5 12h.01"/></svg>
<span class="raa-badge" hidden></span></button>
<section id="raa-panel" class="raa-panel" role="dialog" aria-modal="false" aria-labelledby="raa-title" hidden>
<div class="raa-head"><h2 id="raa-title">{{ \App\Services\RaSupportChat::agentName() }}</h2><button type="button" class="raa-close" aria-label="Close chat">&times;</button></div>
@if($raaEva)
<div class="raa-tabs" role="group" aria-label="Type or talk"><button type="button" data-raa="type" aria-pressed="true">Type</button><button type="button" data-raa="talk" aria-pressed="false">Talk to Eva</button></div>
<div class="raa-talk" data-src="{{ route('ra.eva', ['window' => 1]) }}" hidden></div>
@endif
<p class="raa-note" aria-live="polite">Ask me where things are. The support team reads this too.</p>
<ol class="raa-log" aria-live="polite" aria-label="Conversation"></ol>
<form class="raa-form" novalidate><label for="raa-msg">Message</label><textarea id="raa-msg" rows="3" maxlength="2000" required></textarea>
<p class="raa-err" role="alert"></p><button type="submit" class="btn">Send</button></form>
</section>
</div>
<style>
#ra-agent .raa-btn{position:fixed;right:20px;bottom:20px;z-index:900;width:56px;height:56px;border:0;border-radius:50%;background:#111827;color:#fff;display:flex;align-items:center;justify-content:center;box-shadow:0 6px 24px rgba(0,0,0,.25);cursor:pointer}
#ra-agent .raa-btn svg{width:26px;height:26px}
#ra-agent .raa-badge{position:absolute;top:-2px;right:-2px;min-width:20px;height:20px;border-radius:999px;background:#dc2626;color:#fff;font:700 12px/20px system-ui,sans-serif;padding:0 5px}
#ra-agent .raa-name{position:fixed;right:20px;bottom:80px;z-index:900;font:600 12px/1 system-ui,sans-serif;background:#fff;color:#111827;border-radius:999px;padding:5px 9px;box-shadow:0 2px 10px rgba(0,0,0,.15)}
#ra-agent .raa-tip{position:fixed;right:86px;bottom:26px;z-index:900;max-width:250px;display:flex;gap:6px;align-items:flex-start;background:#fff;color:#111827;border-radius:14px 14px 4px 14px;padding:10px 12px;font:14px/1.35 system-ui,sans-serif;box-shadow:0 6px 24px rgba(0,0,0,.18)}
#ra-agent .raa-tip p{margin:0;cursor:pointer}#ra-agent .raa-tip button,#ra-agent .raa-close{border:0;background:none;font-size:18px;line-height:1;cursor:pointer;color:inherit}
#ra-agent [hidden]{display:none!important}
#ra-agent .raa-panel{position:fixed;right:20px;bottom:86px;z-index:901;width:360px;max-width:calc(100vw - 24px);height:500px;max-height:calc(100vh - 110px);display:flex;flex-direction:column;background:#fff;color:#111827;border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,.25);overflow:hidden}
#ra-agent .raa-head{display:flex;justify-content:space-between;align-items:center;padding:12px 14px;background:#111827;color:#fff}#ra-agent .raa-head h2{margin:0;font-size:16px;color:#fff}
#ra-agent .raa-note{margin:0;padding:8px 14px;font-size:13px;background:#f3f4f6}
#ra-agent .raa-log{flex:1;overflow:auto;list-style:none;margin:0;padding:12px 14px;display:flex;flex-direction:column;gap:8px}
#ra-agent .raa-log li{max-width:85%}#ra-agent .raa-log .me{align-self:flex-end}#ra-agent .raa-who{font-size:12px;color:#6b7280}
#ra-agent .raa-body{white-space:pre-wrap;overflow-wrap:anywhere;padding:8px 12px;border-radius:12px;background:#f3f4f6}#ra-agent .me .raa-body{background:#dbeafe}
#ra-agent .raa-form{display:flex;flex-direction:column;gap:6px;padding:10px 14px;border-top:1px solid #e5e7eb}#ra-agent .raa-form textarea{font:inherit;padding:8px 10px;border:1px solid #d1d5db;border-radius:8px}
#ra-agent .raa-err{margin:0;color:#b91c1c;font-size:13px;min-height:1em}
#ra-agent .raa-tabs{display:flex;gap:4px;padding:8px 14px;background:#111827}#ra-agent .raa-tabs button{flex:1;min-height:40px;border:0;border-radius:9px;background:#2b3546;color:#fff;font:600 14px/1 system-ui,sans-serif;cursor:pointer}#ra-agent .raa-tabs [aria-pressed=true]{background:#fff;color:#111827}#ra-agent .raa-tabs button:focus-visible{outline:3px solid #7db2ff}
#ra-agent .raa-talk{flex:1;min-height:0}#ra-agent .raa-talk iframe{display:block;width:100%;height:100%;border:0}#ra-agent .raa-talking{height:640px}
@media (max-width:520px){#ra-agent .raa-panel{right:0;bottom:0;width:100vw;max-width:100vw;height:100%;max-height:100%;border-radius:0}}
</style>
<script>
(function () {
  var root = document.getElementById('ra-agent'); if (!root) return;
  var $ = function (s) { return root.querySelector(s); };
  var btn = $('.raa-btn'), panel = $('.raa-panel'), log = $('.raa-log'), form = $('.raa-form'), msg = $('#raa-msg'), err = $('.raa-err'), note = $('.raa-note');
  var badge = $('.raa-badge'), nameTag = $('.raa-name'), tip = $('.raa-tip'), tipText = $('.raa-tip p'), name = root.dataset.name;
  var lastId = 0, open = false, sending = false, timer = null, tipTimer = null, tipIndex = 0, tipsOff = false, pending = null;
  try { tipsOff = sessionStorage.getItem('ra-agent-tips') === 'off'; } catch (e) {}
  var tips = ['Hi, I\u2019m ' + name + '. Need a hand with the POS?', 'Chat with the Repair Access support team here.'];
  if (root.querySelector('.raa-talk')) tips.push('You can talk to Eva in here too.');
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; }
  function token() { var a = new Uint8Array(16); crypto.getRandomValues(a); return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join(''); }
  // Page addresses in Repair Agent's own answers become links. Everything else stays plain text.
  function fill(box, m) {
    if (m.sender !== 'system') { box.textContent = m.body; return box; }
    m.body.split('\n').forEach(function (line, i) {
      if (i) box.appendChild(document.createTextNode('\n'));
      var x = line.match(/^(.+): (\/pos\/[a-z0-9\/_-]+)$/);
      if (!x) { box.appendChild(document.createTextNode(line)); return; }
      var a = el('a', '', x[1]); a.href = x[2]; box.appendChild(a);
    });
    return box;
  }
  function add(m) {
    if (m.id <= lastId) return; lastId = m.id;
    var li = el('li', m.sender === 'shop' ? 'me' : ''); li.appendChild(el('div', 'raa-who', m.label)); li.appendChild(fill(el('div', 'raa-body'), m));
    log.appendChild(li); log.scrollTop = log.scrollHeight;
  }
  function apply(d) {
    (d.messages || []).forEach(add);
    var unread = open ? 0 : (d.unread || 0); badge.hidden = !unread; badge.textContent = unread > 9 ? '9+' : String(unread);
    if (unread && !tipsOff) { tips = ['You have a reply from Repair Access support.']; tipIndex = 0; showTip(); }
    note.textContent = d.status === 'closed' ? 'This conversation is closed. Send a message to start a new one.'
      : (d.online ? 'The support team is online.' : 'The support team will reply here as soon as they can.');
  }
  function poll() {
    fetch(root.dataset.state + '?after=' + lastId + (open ? '&read=1' : ''), {headers: {Accept: 'application/json'}, credentials: 'same-origin'})
      .then(function (r) { return r.ok ? r.json() : null; }).then(function (d) { if (d) apply(d); }).catch(function () {});
  }
  function schedule() { clearInterval(timer); timer = setInterval(function () { if (!document.hidden) poll(); }, open ? 5000 : 30000); }
  function showTip() {
    clearTimeout(tipTimer);
    if (tipsOff || open || tipIndex >= tips.length) { tip.hidden = true; return; }
    tipText.textContent = tips[tipIndex++]; tip.hidden = false;
    tipTimer = setTimeout(function () { tip.hidden = true; tipTimer = setTimeout(showTip, 1500); }, 6000);
  }
  function stopTips() { tipsOff = true; clearTimeout(tipTimer); tip.hidden = true; try { sessionStorage.setItem('ra-agent-tips', 'off'); } catch (e) {} }
  // Eva's own screen, in the same window. Closing it, or going back to typing, hangs up.
  var talkBox = $('.raa-talk');
  function talk(on) {
    if (!talkBox) return;
    var f = talkBox.querySelector('iframe:not([hidden])');
    // Her frame goes only once the server has been told the call ended, or the shop would be charged for the whole call.
    if (!on && f) { f.hidden = true; var ended = null, gone = function () { f.remove(); }; try { ended = f.contentWindow.evaStop && f.contentWindow.evaStop(); } catch (e) {} ended ? ended.then(gone, gone) : gone(); }
    if (on && !f) { f = el('iframe'); f.title = 'Talk to Eva'; f.allow = 'microphone; autoplay'; f.src = talkBox.dataset.src; talkBox.appendChild(f); }
    talkBox.hidden = !on; panel.classList.toggle('raa-talking', on); note.hidden = log.hidden = form.hidden = on;
    root.querySelectorAll('[data-raa]').forEach(function (b) { b.setAttribute('aria-pressed', (b.dataset.raa === 'talk') === on ? 'true' : 'false'); });
  }
  root.querySelectorAll('[data-raa]').forEach(function (b) { b.addEventListener('click', function () { talk(b.dataset.raa === 'talk'); }); });
  function setOpen(v) {
    if (!v) talk(false);
    open = v; panel.hidden = !v; nameTag.hidden = v; btn.setAttribute('aria-expanded', v ? 'true' : 'false');
    if (v) { clearTimeout(tipTimer); tip.hidden = true; badge.hidden = true; poll(); msg.focus(); } else btn.focus();
    schedule();
  }
  btn.addEventListener('click', function () { setOpen(!open); });
  $('.raa-close').addEventListener('click', function () { setOpen(false); });
  $('.raa-tip button').addEventListener('click', stopTips);
  tipText.addEventListener('click', function () { stopTips(); setOpen(true); });
  panel.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
  msg.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); } });
  form.addEventListener('submit', function (e) {
    e.preventDefault(); if (sending) return; err.textContent = '';
    var body = msg.value.trim(); if (!body) { err.textContent = 'Type a message.'; return; }
    pending = pending || token(); sending = true;
    fetch(root.dataset.send, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf},
      body: JSON.stringify({body: body, client_token: pending, after: lastId})})
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return {ok: r.ok, status: r.status, d: d}; }); })
      .then(function (r) {
        sending = false;
        if (r.status === 419) { err.textContent = 'Your session expired. Please reload the page.'; return; }
        if (!r.ok) { var e1 = r.d && r.d.errors; err.textContent = e1 ? e1[Object.keys(e1)[0]][0] : 'Not sent. Please try again.'; return; }
        pending = null; msg.value = ''; apply(r.d);
      }).catch(function () { sending = false; err.textContent = 'Not sent. Check your connection and try again.'; });
  });
  poll(); schedule(); tipTimer = setTimeout(showTip, 2500);
})();
</script>
@endif
