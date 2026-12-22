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

  // ---- Moving from another POS. Column headings and button names are read here; records are copied only by collect_table.
  const HIDDEN_COLUMN = /pass ?(word|code)?\b|pwd|\bpattern\b|card ?(n|code|cvc|exp)|\bcvc|\bcvv|\bpin\b|iban|sort ?code|security ?code|bank ?account/;
  const textOf = (el) => (el ? el.innerText || el.textContent || '' : '').trim().replace(/\s+/g, ' ');
  function tables() {
    const out = [];
    for (const t of document.querySelectorAll('table,[role=grid],[role=table]')) {
      if (!visible(t) || isOurs(t) || t.querySelector('table')) continue;
      const cellsOf = (r) => [...r.querySelectorAll('th,td,[role=columnheader],[role=rowheader],[role=cell],[role=gridcell]')];
      const rows = [...t.querySelectorAll('tr,[role=row]')].map((r) => ({ r, cells: cellsOf(r) })).filter((x) => x.cells.length > 1);
      const headed = rows.filter((x) => x.cells.every((el) => el.tagName === 'TH' || el.getAttribute('role') === 'columnheader'));
      const head = headed.length ? headed[headed.length - 1] : rows[0];
      if (!head) continue;
      const names = head.cells.map(textOf);
      const keep = names.map((n, i) => i).filter((i) => names[i] && !HIDDEN_COLUMN.test(words(names[i])));
      const body = rows.filter((x) => x !== head && !headed.includes(x) && x.cells.length === names.length && visible(x.r));
      if (keep.length > 1 && body.length) out.push({ headings: keep.map((i) => names[i].slice(0, 120)), rows: () => body.slice(0, 500).map((x) => keep.map((i) => textOf(x.cells[i]).slice(0, 1000))), count: Math.min(500, body.length), more: body.length > 500 });
    }
    return out.sort((a, b) => b.count * b.headings.length - a.count * a.headings.length).slice(0, 5);
  }
  const chosen = (cmd) => tables()[(cmd.payload || {}).table || 0] || fail('No list was found on this page.');
  function pathTo(el) {
    const steps = [];
    for (let n = el; n && n !== document.body && steps.length < 12; n = n.parentElement) {
      if (n.id && document.querySelectorAll('#' + CSS.escape(n.id)).length === 1) { steps.unshift('#' + CSS.escape(n.id)); break; }
      steps.unshift(n.tagName.toLowerCase() + ':nth-of-type(' + ([...n.parentElement.children].filter((x) => x.tagName === n.tagName).indexOf(n) + 1) + ')');
    }
    const s = steps.join(' > ');
    return s.length <= 300 && document.querySelector(s) === el ? s : '';
  }
  /** Names and places of menus and buttons. Never what is typed in a box, inside a list, or anything that looks like a person's details. */
  function screen() {
    const MOVE = /^(next|previous|prev|older|newer|show|view|all|export|download|print|new|add|create|open|back|›|»|>|\d{1,4}$)|\b(customers?|clients?|contacts?|products?|inventory|stock|items?|tickets?|repairs?|jobs?|work ?orders?|invoices?|sales|orders?|payments?|returns?|refunds?|reports?|suppliers?|purchas\w*|settings|dashboard|register|checkout|till)\b/i;
    const at = (el) => { const r = el.getBoundingClientRect(), f = (v) => Math.round(v * 1000) / 1000; return { x: f(r.left / innerWidth), y: f(r.top / innerHeight), w: f(r.width / innerWidth), h: f(r.height / innerHeight) }; };
    const items = [], seen = new Set();
    for (const el of document.querySelectorAll('a[href],button,[role=button],[role=menuitem],[role=tab],[role=link],input[type=submit],input[type=button]')) {
      if (items.length >= 150) break;
      if (!visible(el) || isOurs(el) || el.closest('table,[role=grid],[role=table],[role=row],[role=listbox]')) continue;
      const label = (labelOf(el) || String(el.value || '')).trim().slice(0, 60);
      const menu = !!el.closest('nav,aside,[role=navigation],[role=menu],[role=menubar],[class*=sidebar i],[class*=side-nav i],[class*=navbar i]');
      if (!label || /@|\d{5}|[£$€]\s?\d/.test(label) || (!menu && /^(A|SPAN|DIV)$/.test(el.tagName) && !MOVE.test(label)) || seen.has(label + menu)) continue;
      seen.add(label + menu);
      items.push({ label, menu, ...at(el), selector: pathTo(el) });
    }
    let basket = null;
    for (const el of document.querySelectorAll('[id*=cart i],[class*=cart i],[id*=basket i],[class*=basket i],[aria-label*=cart i],[aria-label*=basket i]')) {
      const p = visible(el) && !isOurs(el) ? at(el) : null;
      if (p && p.w > 0.12 && p.w < 0.7 && p.h > 0.2 && (!basket || p.w * p.h > basket.w * basket.h)) basket = p;
    }
    return { path: location.pathname.replace(/\d{3,}/g, '#').slice(0, 200), items, basket, tables: tables().map(({ headings, count, more }) => ({ headings, count, more })) };
  }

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
      if (cmd.kind === 'collect_table') { const t = chosen(cmd); return { text: 'Copy this list into your Repair Access shop, for you to check: ' + t.count + ' rows (' + t.headings.join(', ').slice(0, 160) + ')', label: '' }; }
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
      case 'collect_table': { const t = chosen(cmd); return JSON.stringify({ headings: t.headings, rows: t.rows(), more: t.more }); }
      case 'collect_screen': return JSON.stringify(screen());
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
