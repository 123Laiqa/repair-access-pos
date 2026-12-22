// Runs inside a web page with chrome.scripting.executeScript, so it must be self-contained. One entry point, several jobs.
// The banner sits in a closed shadow root: the page can't read it, restyle it or press its buttons (only real clicks count).
export function page(op, arg) {
  const BANNER = 'ra-browser-assist-banner';
  const PRIVATE = /pass|pwd|card ?(n|code|cvc|holder|exp)|\bcard$|\bcc\b|credit|debit|\bcvc|\bcvv|\bcsc\b|\bpin\b|\botp\b|one ?time|iban|sort ?code|account ?n|security ?code|2fa|mfa|totp|verif/;
  const words = (s) => String(s || '').replace(/([a-z])([A-Z])/g, '$1 $2').replace(/[^A-Za-z0-9]+/g, ' ').trim().toLowerCase();
  const labelOf = (el) => ((el.labels && el.labels[0] && el.labels[0].innerText) || el.getAttribute('aria-label') || el.placeholder || el.innerText || el.title || el.name || '').trim().replace(/\s+/g, ' ').slice(0, 120);
  const isPrivate = (el) => !!el && /^(INPUT|TEXTAREA)$/.test(el.tagName) && !['checkbox', 'radio', 'submit', 'button', 'search'].includes(el.type) &&
    (el.type === 'password' || [el.autocomplete, el.name, el.id, labelOf(el)].some((v) => PRIVATE.test(words(v))));
  const visible = (el) => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(el).visibility !== 'hidden'; };
  const fail = (m) => { throw new Error(m); };
  const isOurs = (el) => el && (el.id === BANNER || el.closest('#' + BANNER));

  function target(cmd) {
    const p = cmd.payload || {};
    let el;
    if (p.selector) { try { el = document.querySelector(p.selector); } catch (e) { fail('That selector is not valid.'); } }
    else if (cmd.kind === 'type' || cmd.kind === 'key') el = document.activeElement;
    else el = document.elementFromPoint('fx' in p ? Math.min(innerWidth - 1, p.fx * innerWidth) : p.x, 'fy' in p ? Math.min(innerHeight - 1, p.fy * innerHeight) : p.y);
    if (isOurs(el)) fail('The Repair Access bar can only be used by the customer.');
    if (cmd.kind === 'click') {
      if (!el) fail('Nothing found to click.');
      if (el.tagName === 'IFRAME') fail('That part of the page can only be used by the customer.');
      el = el.closest('a[href],button,input,select,textarea,label,[role=button],[role=menuitem],[role=tab],[onclick]') || el;
    }
    if (cmd.kind === 'type') {
      if (!el || el === document.body || !(/^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) || el.isContentEditable)) fail('Click a box to type into first.');
      if (el.type === 'file') fail('Only the customer can choose a file.');
    }
    if ((cmd.kind === 'type' || cmd.kind === 'key' || cmd.kind === 'click') && isPrivate(el)) fail('Password, card and code boxes are filled in by the customer only.');
    return el;
  }
  const quoted = (t, other) => t ? '“' + t.slice(0, 60) + '”' : other;

  function draw({ text, sharing, ask }) {
    let st = globalThis.__raAssist;
    if (!sharing) { if (st) st.host.remove(); globalThis.__raAssist = null; const old = document.getElementById(BANNER); if (old) old.remove(); return; }
    if (!st || !st.host.isConnected) {
      const old = document.getElementById(BANNER); if (old) old.remove();
      const host = document.createElement('div');
      host.id = BANNER;
      host.style.cssText = 'all:initial;position:fixed;top:0;left:0;right:0;z-index:2147483647';
      const root = host.attachShadow({ mode: 'closed' });
      root.innerHTML = '<style>.b{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:center;padding:8px 12px;background:#8a1f1f;color:#fff;font:600 14px/1.35 system-ui,sans-serif;box-shadow:0 2px 6px rgba(0,0,0,.3)}' +
        '.a{background:#fff;color:#1d1d1f;border-bottom:3px solid #8a1f1f}[hidden]{display:none}button{min-height:36px;border:1px solid #8a1f1f;border-radius:6px;padding:4px 14px;font:600 14px system-ui,sans-serif;cursor:pointer;background:#fff;color:#8a1f1f}.y{background:#17663a;border-color:#17663a;color:#fff}</style>' +
        '<div class="b" role="status"><span></span><button>Stop sharing</button></div><div class="b a" role="alertdialog" hidden><span></span><button class="y">Allow</button><button>No</button></div>';
      const [bar, box] = root.querySelectorAll('.b');
      st = globalThis.__raAssist = { host, bar, box, ask: null };
      const real = (fn) => (e) => { if (e.isTrusted) fn(); };
      bar.querySelector('button').addEventListener('click', real(() => chrome.runtime.sendMessage({ type: 'stop-sharing' })));
      const [yes, no] = box.querySelectorAll('button');
      yes.addEventListener('click', real(() => st.ask && chrome.runtime.sendMessage({ type: 'answer', id: st.ask, ok: true })));
      no.addEventListener('click', real(() => st.ask && chrome.runtime.sendMessage({ type: 'answer', id: st.ask, ok: false })));
      document.documentElement.appendChild(host);
    }
    st.bar.querySelector('span').textContent = text;
    st.ask = ask ? ask.id : null;
    st.box.hidden = !ask;
    if (ask) st.box.querySelector('span').textContent = ask.text;
  }

  try {
    if (op === 'banner') return draw(arg);
    if (op === 'private') return [...document.querySelectorAll('input,textarea')].some((el) => isPrivate(el) && visible(el));
    const cmd = arg, p = cmd.payload || {};
    if (op === 'describe') { // what the customer is asked to allow; also compared again just before it is done
      if (cmd.kind === 'click') { const el = target(cmd); return { text: 'Click ' + quoted(labelOf(el) || el.value, 'here on the page'), label: labelOf(el) || String(el.value || '') }; }
      if (cmd.kind === 'type') return { text: 'Type ' + quoted(p.text, 'nothing') + ' into ' + quoted(labelOf(target(cmd)), 'the box you can see'), label: '' };
      if (cmd.kind === 'key') { const el = target(cmd); return { text: 'Press ' + p.key + (el && el !== document.body ? ' in ' + quoted(labelOf(el), 'this box') : ''), label: '' }; }
      return { text: '', label: '' };
    }
    switch (cmd.kind) {
      case 'read_page': {
        const fields = [...document.querySelectorAll('input,select,textarea,button,a[href]')].slice(0, 200).map((el) => {
          const selector = el.id ? '#' + CSS.escape(el.id) : (el.name ? el.tagName.toLowerCase() + '[name="' + CSS.escape(el.name) + '"]' : '');
          const value = isPrivate(el) || el.type === 'hidden' ? '(hidden)' : ('value' in el && el.tagName !== 'BUTTON' ? String(el.value).slice(0, 200) : '');
          return { tag: el.tagName.toLowerCase(), type: el.type || '', label: labelOf(el), selector, value };
        });
        return JSON.stringify({ url: location.origin + location.pathname, title: document.title, text: (document.body ? document.body.innerText : '').slice(0, 15000), fields });
      }
      case 'click': {
        const el = target(cmd);
        if (el.focus) el.focus();
        el.click();
        return 'Clicked ' + quoted(labelOf(el), el.tagName.toLowerCase());
      }
      case 'type': {
        const el = target(cmd);
        el.focus();
        if (el.isContentEditable) el.textContent = p.text;
        else {
          const setter = Object.getOwnPropertyDescriptor(Object.getPrototypeOf(el), 'value');
          setter && setter.set ? setter.set.call(el, p.text) : (el.value = p.text);
        }
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
        return 'Typed into ' + quoted(labelOf(el), 'the box');
      }
      case 'scroll':
        window.scrollBy({ top: p.dy || 0, behavior: 'smooth' });
        return 'Scrolled';
      case 'key': {
        const el = target(cmd) || document.body;
        const go = el.dispatchEvent(new KeyboardEvent('keydown', { key: p.key, bubbles: true, cancelable: true }));
        el.dispatchEvent(new KeyboardEvent('keyup', { key: p.key, bubbles: true }));
        if (go && p.key === 'Enter' && el.form && el.tagName === 'INPUT') el.form.requestSubmit();
        return 'Pressed ' + p.key;
      }
      default: fail('Unknown action.');
    }
  } catch (e) { return { error: e.message }; }
}
