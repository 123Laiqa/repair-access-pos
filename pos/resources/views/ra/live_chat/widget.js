/* Repair Access website live chat. Served from the shop's own domain; talks only to /storefront/account/chat. */
(function () {
  'use strict';
  if (window.__raLiveChat) return; window.__raLiveChat = true;
  var BASE = '/storefront/account/chat', STORE = 'ra-live-chat', csrf = '', state = load(), lastId = 0, timer = null, open = false, sending = false;
  function load() { try { return JSON.parse(localStorage.getItem(STORE) || 'null'); } catch (e) { return null; } }
  function save() { try { state ? localStorage.setItem(STORE, JSON.stringify(state)) : localStorage.removeItem(STORE); } catch (e) {} }
  function token() { var a = new Uint8Array(16); (window.crypto || window.msCrypto).getRandomValues(a); return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join(''); }
  function el(tag, attrs, text) { var n = document.createElement(tag); for (var k in attrs || {}) n.setAttribute(k, attrs[k]); if (text != null) n.textContent = text; return n; }
  function api(method, path, body) {
    var h = {Accept: 'application/json'};
    if (state && state.key) h['X-Chat-Key'] = state.key;
    if (method !== 'GET') { h['Content-Type'] = 'application/json'; h['X-CSRF-TOKEN'] = csrf; }
    return fetch(BASE + path, {method: method, headers: h, credentials: 'same-origin', body: body ? JSON.stringify(body) : undefined})
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return {ok: r.ok, status: r.status, data: d}; }); });
  }
  function firstError(d) { if (d && d.errors) { for (var k in d.errors) return d.errors[k][0]; } return (d && d.message) || 'Something went wrong. Please try again.'; }

  var css = '.rac-btn{position:fixed;right:20px;bottom:20px;z-index:2147483000;width:58px;height:58px;border:0;border-radius:50%;padding:0;display:flex;align-items:center;justify-content:center;background:#111827;color:#fff;box-shadow:0 6px 24px rgba(0,0,0,.25);cursor:pointer}' +
    '.rac-btn svg{width:28px;height:28px}.rac-btn .rac-dot{position:absolute;right:3px;top:3px;margin:0;border:2px solid #fff;width:12px;height:12px}' +
    '.rac-name{position:fixed;right:20px;bottom:82px;z-index:2147483000;font:600 12px/1 system-ui,sans-serif;color:#111827;background:#fff;border-radius:999px;padding:5px 9px;box-shadow:0 2px 10px rgba(0,0,0,.15)}' +
    '.rac-tip{position:fixed;right:88px;bottom:26px;z-index:2147483000;max-width:240px;display:flex;gap:6px;align-items:flex-start;background:#fff;color:#111827;border-radius:14px 14px 4px 14px;padding:10px 12px;font:14px/1.35 system-ui,sans-serif;box-shadow:0 6px 24px rgba(0,0,0,.18)}' +
    '.rac-tip[hidden],.rac-name[hidden]{display:none}.rac-tip p{margin:0;cursor:pointer}.rac-tip button{border:0;background:none;color:#6b7280;font-size:16px;line-height:1;cursor:pointer;padding:0 2px}' +
    '@media (prefers-reduced-motion:no-preference){.rac-tip{animation:rac-in .2s ease-out}}@keyframes rac-in{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}' +
    '.rac-btn:focus-visible,.rac-panel button:focus-visible,.rac-panel input:focus-visible,.rac-panel textarea:focus-visible{outline:3px solid #2563eb;outline-offset:2px}' +
    '.rac-dot{display:inline-block;width:9px;height:9px;border-radius:50%;margin-right:8px;background:#9ca3af}.rac-dot.on{background:#22c55e}' +
    '.rac-panel{position:fixed;right:20px;bottom:84px;z-index:2147483001;width:360px;max-width:calc(100vw - 24px);height:520px;max-height:calc(100vh - 110px);display:flex;flex-direction:column;background:#fff;color:#111827;border-radius:16px;box-shadow:0 12px 40px rgba(0,0,0,.3);font:15px/1.4 system-ui,sans-serif;overflow:hidden}' +
    '.rac-panel[hidden]{display:none}.rac-head{display:flex;align-items:center;justify-content:space-between;padding:12px 14px;background:#111827;color:#fff}.rac-head h2{margin:0;font-size:16px}' +
    '.rac-head button{background:transparent;color:#fff;border:0;font-size:22px;line-height:1;cursor:pointer;padding:4px 8px}.rac-note{padding:8px 14px;font-size:13px;background:#f3f4f6;color:#374151}' +
    '.rac-log{flex:1;overflow:auto;padding:12px 14px;margin:0;list-style:none;display:flex;flex-direction:column;gap:8px}.rac-log li{max-width:85%}' +
    '.rac-log .me{align-self:flex-end}.rac-log .sys{align-self:center;max-width:100%;text-align:center;font-size:13px;color:#4b5563}' +
    '.rac-who{font-size:12px;color:#6b7280}.rac-body{white-space:pre-wrap;overflow-wrap:anywhere;padding:8px 12px;border-radius:12px;background:#f3f4f6}.me .rac-body{background:#dbeafe}.sys .rac-body{background:transparent;padding:0}' +
    '.rac-go{display:inline-block;margin-top:4px;padding:9px 12px;border-radius:8px;background:#111827;color:#fff;font-weight:600;text-decoration:none}' +
    '.rac-form{display:flex;flex-direction:column;gap:6px;padding:10px 14px;border-top:1px solid #e5e7eb}.rac-form label{font-size:13px;font-weight:600}' +
    '.rac-form input,.rac-form textarea{font:inherit;padding:8px 10px;border:1px solid #d1d5db;border-radius:8px;width:100%;box-sizing:border-box}' +
    '.rac-row{display:flex;gap:8px;justify-content:space-between;align-items:center}.rac-send{border:0;border-radius:8px;padding:9px 14px;background:#111827;color:#fff;font:600 14px system-ui,sans-serif;cursor:pointer}' +
    '.rac-link{border:0;background:none;color:#1d4ed8;text-decoration:underline;font:13px system-ui,sans-serif;cursor:pointer;padding:0}.rac-err{color:#b91c1c;font-size:13px;min-height:1em}' +
    '@media (max-width:760px){.rac-btn{right:14px;bottom:88px}.rac-name{display:none}.rac-tip{right:82px;bottom:94px}}' + // clear of the website's own bottom menu
    '@media (max-width:520px){.rac-panel{right:0;bottom:0;width:100vw;max-width:100vw;height:100%;max-height:100%;border-radius:0}}' +
    '@media (prefers-reduced-motion:no-preference){.rac-panel{transition:opacity .15s}}' +
    // A design that writes its buttons and headings in capitals must not change the chat's words.
    '.rac-panel,.rac-panel *,.rac-tip,.rac-tip *,.rac-name{text-transform:none!important;letter-spacing:normal!important}';

  function boot(status) {
    var style = el('style', {}, css); document.head.appendChild(style);
    var agent = String(status.agentName || 'Repair Agent');
    var btn = el('button', {type: 'button', 'class': 'rac-btn', 'aria-haspopup': 'dialog', 'aria-expanded': 'false', 'aria-controls': 'rac-panel', 'aria-label': 'Chat with ' + agent});
    btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/><path d="M8.5 12h.01M12 12h.01M15.5 12h.01"/></svg>';
    var dot = el('span', {'class': 'rac-dot' + (status.online ? ' on' : ''), 'aria-hidden': 'true'});
    btn.appendChild(dot);
    var nameTag = el('span', {'class': 'rac-name', 'aria-hidden': 'true'}, agent);
    // Short messages beside the icon, one at a time on each visit. Closing one hides them for this visit.
    var tip = el('div', {'class': 'rac-tip', role: 'status', hidden: ''}), tipText = el('p'), tipClose = el('button', {type: 'button', 'aria-label': 'Hide messages'}, '\u00d7');
    tip.appendChild(tipText); tip.appendChild(tipClose);
    var tips = (Array.isArray(status.tips) ? status.tips : []).map(String).filter(function (t) { return t.trim(); }).slice(0, 5), tipIndex = 0, tipTimer = null, tipsOff = false;
    try { tipsOff = sessionStorage.getItem('ra-live-chat-tips') === 'off'; } catch (e) {}
    function stopTips() { tipsOff = true; clearTimeout(tipTimer); tip.hidden = true; try { sessionStorage.setItem('ra-live-chat-tips', 'off'); } catch (e) {} }
    function showTip() {
      if (tipsOff || open || !tips.length) { tip.hidden = true; return; }
      tipText.textContent = tips[tipIndex % tips.length]; tip.hidden = false; tipIndex++;
      tipTimer = setTimeout(function () { tip.hidden = true; if (tipIndex < tips.length) tipTimer = setTimeout(showTip, 1500); }, 6000);
    }
    tipClose.addEventListener('click', stopTips);
    tipText.addEventListener('click', function () { stopTips(); setOpen(true); });
    var panel = el('section', {id: 'rac-panel', 'class': 'rac-panel', role: 'dialog', 'aria-modal': 'false', 'aria-labelledby': 'rac-title', hidden: ''});
    var head = el('div', {'class': 'rac-head'}); head.appendChild(el('h2', {id: 'rac-title'}, agent));
    var close = el('button', {type: 'button', 'aria-label': 'Close chat'}, '\u00d7'); head.appendChild(close);
    var note = el('p', {'class': 'rac-note', 'aria-live': 'polite'}, status.note || '');
    var log = el('ol', {'class': 'rac-log', 'aria-live': 'polite', 'aria-label': 'Conversation'});
    var form = el('form', {'class': 'rac-form', novalidate: ''});
    var err = el('p', {'class': 'rac-err', role: 'alert'});
    panel.appendChild(head); panel.appendChild(note); panel.appendChild(log); panel.appendChild(form);
    document.body.appendChild(nameTag); document.body.appendChild(tip); document.body.appendChild(btn); document.body.appendChild(panel);

    // Keep the chat button clear of each design's own controls: it sits above any bar fixed to the bottom of the
    // screen (menu, "Add to basket", a short notice) and steps aside while a menu, basket drawer or pop-up is open.
    var parts = [btn, nameTag, tip, panel], settling = 0;
    function pinned(node) {
      for (; node && node !== document.body && node !== document.documentElement; node = node.parentElement) {
        var p = getComputedStyle(node).position;
        if (p === 'fixed' || p === 'sticky') return node;
      }
      return null;
    }
    function under(box) {
      var xs = [box.left + 2, (box.left + box.right) / 2, box.right - 2], ys = [box.top + 2, (box.top + box.bottom) / 2, box.bottom - 2];
      for (var i = 0; i < xs.length; i++) for (var j = 0; j < ys.length; j++) {
        var all = document.elementsFromPoint(xs[i], ys[j]);
        for (var k = 0; k < all.length; k++) {
          if (parts.some(function (own) { return own.contains(all[k]); })) continue;
          var hit = pinned(all[k]); if (hit) return hit;
          break;
        }
      }
      return null;
    }
    function settle() {
      settling = 0;
      if (open || !document.elementsFromPoint) return;
      btn.style.bottom = nameTag.style.bottom = tip.style.bottom = '';
      var away = false, lift = 0;
      for (var n = 0; n < 4; n++) {
        var bar = under(btn.getBoundingClientRect()); if (!bar) break;
        var r = bar.getBoundingClientRect(), h = window.innerHeight;
        if (r.height > h * 0.5 || r.bottom < h - 160 || n === 3) { away = true; break; }
        lift = Math.round(h - r.top + 10); btn.style.bottom = lift + 'px';
      }
      if (lift) { nameTag.style.bottom = (lift + 62) + 'px'; tip.style.bottom = (lift + 6) + 'px'; }
      btn.style.visibility = nameTag.style.visibility = tip.style.visibility = away ? 'hidden' : '';
    }
    function later() { if (!settling) settling = setTimeout(settle, 120); }
    ['scroll', 'resize', 'click', 'hashchange', 'transitionend'].forEach(function (name) { window.addEventListener(name, later, true); });
    setInterval(function () { if (!document.hidden) settle(); }, 1000);

    function field(id, label, tag, attrs) { var w = el('div'); w.appendChild(el('label', {'for': id}, label)); var f = el(tag, attrs); f.id = id; w.appendChild(f); form.appendChild(w); return f; }
    var nameF, emailF, msgF;
    function buildForm() {
      form.textContent = '';
      if (!state) {
        nameF = field('rac-name', 'Your name', 'input', {autocomplete: 'name', maxlength: '60', required: ''});
        emailF = field('rac-email', 'Email (optional, so we can reply if you leave)', 'input', {type: 'email', autocomplete: 'email', maxlength: '190'});
      }
      msgF = field('rac-msg', 'Message', 'textarea', {rows: '3', maxlength: '2000', required: ''});
      var row = el('div', {'class': 'rac-row'});
      var person = el('button', {type: 'button', 'class': 'rac-link'}, 'Talk to a person');
      person.hidden = !(state && (state.mode === 'ai' || state.eva));
      person.addEventListener('click', function () { api('POST', '/threads/' + state.id + '/person').then(function () { state.mode = 'human'; state.eva = false; save(); person.hidden = true; poll(); }); });
      row.appendChild(person); row.appendChild(el('button', {type: 'submit', 'class': 'rac-send'}, 'Send'));
      form.appendChild(row); form.appendChild(err);
      msgF.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', {cancelable: true})); } });
    }
    function add(m) {
      if (m.id <= lastId) return; lastId = m.id;
      var cls = m.sender === 'visitor' ? 'me' : (m.sender === 'system' ? 'sys' : '');
      var li = el('li', cls ? {'class': cls} : {});
      if (m.sender !== 'system') li.appendChild(el('div', {'class': 'rac-who'}, m.label));
      var bodyEl = el('div', {'class': 'rac-body'}); li.appendChild(bodyEl);
      // A link to a page of this same website, sent by the shop's assistant or team, can be tapped.
      m.body.split(/(https?:\/\/[^\s]+)/).forEach(function (part) {
        if (m.sender !== 'visitor' && part.indexOf(location.origin + '/') === 0) {
          var a = el('a', {href: part, 'class': 'rac-go'}, 'Open the booking page');
          a.addEventListener('click', function () { if (window.innerWidth <= 520) setOpen(false); }); bodyEl.appendChild(a);
        } else if (part) bodyEl.appendChild(document.createTextNode(part));
      });
      log.appendChild(li); log.scrollTop = log.scrollHeight;
    }
    function poll() {
      if (!state) return;
      api('GET', '/threads/' + state.id + '?after=' + lastId).then(function (r) {
        if (r.status === 404) { state = null; save(); lastId = 0; log.textContent = ''; buildForm(); return; }
        if (!r.ok) return;
        (r.data.messages || []).forEach(add);
        if (r.data.mode && (r.data.mode !== state.mode || !!r.data.eva !== !!state.eva)) { state.mode = r.data.mode; state.eva = !!r.data.eva; save(); var typed = msgF.value; buildForm(); msgF.value = typed; }
        note.textContent = r.data.mode === 'ai' ? 'You\u2019re chatting with an automated assistant. You can ask for a person at any time.'
          : r.data.eva ? 'Eva, our automated assistant, is here. You can ask for a person at any time.'
          : (r.data.online ? 'A member of the team is online.' : 'The team is offline right now. They\u2019ll reply here when they\u2019re back.');
        dot.className = 'rac-dot' + (r.data.online ? ' on' : '');
      }).catch(function () {});
    }
    function schedule() { clearInterval(timer); timer = setInterval(function () { if (!document.hidden) poll(); }, open ? 4000 : 20000); }
    form.addEventListener('submit', function (e) {
      e.preventDefault(); if (sending) return; err.textContent = '';
      var body = (msgF.value || '').trim(); if (!body) { err.textContent = 'Type a message.'; msgF.focus(); return; }
      var ct = form.getAttribute('data-token') || token(); form.setAttribute('data-token', ct); sending = true;
      var req = state ? api('POST', '/threads/' + state.id + '/messages', {body: body, client_token: ct})
        : api('POST', '/threads', {name: (nameF.value || '').trim(), email: (emailF.value || '').trim(), message: body, client_token: ct});
      req.then(function (r) {
        sending = false;
        if (r.status === 419) { err.textContent = 'Your session expired. Please reload the page.'; return; }
        if (!r.ok) { err.textContent = firstError(r.data); return; }
        form.removeAttribute('data-token');
        if (!state) { state = {id: r.data.thread, key: r.data.key, mode: r.data.mode, eva: !!r.data.eva}; save(); (r.data.messages || []).forEach(add); buildForm(); }
        else add(r.data.message);
        if (state.eva) setTimeout(poll, 300);
        msgF.value = ''; msgF.focus();
      }).catch(function () { sending = false; err.textContent = 'Not sent. Check your connection and try again.'; });
    });
    function setOpen(v) {
      open = v; panel.hidden = !v; btn.setAttribute('aria-expanded', v ? 'true' : 'false'); nameTag.hidden = v; if (v) { clearTimeout(tipTimer); tip.hidden = true; }
      if (v) { poll(); (msgF && !state ? nameF : msgF).focus(); } else btn.focus();
      schedule(); later();
    }
    btn.addEventListener('click', function () { setOpen(!open); });
    close.addEventListener('click', function () { setOpen(false); });
    panel.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
    buildForm(); if (state) poll(); schedule(); settle(); tipTimer = setTimeout(showTip, 2500);
  }

  fetch(BASE + '/status', {headers: {Accept: 'application/json'}, credentials: 'same-origin'})
    .then(function (r) { return r.ok ? r.json() : null; })
    .then(function (s) { if (!s || !s.enabled) return; csrf = s.csrf || ''; if (document.body) boot(s); else document.addEventListener('DOMContentLoaded', function () { boot(s); }); })
    .catch(function () {});
})();
