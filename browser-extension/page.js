// Functions injected into the customer's tab with chrome.scripting.executeScript. Each must be self-contained.

/** Banner shown on the tab while anything is shared. "Stop" takes both permissions back at once. */
export function banner(text, sharing) {
  const id = 'ra-browser-assist-banner';
  let el = document.getElementById(id);
  if (!sharing) { if (el) el.remove(); return; }
  if (!el) {
    el = document.createElement('div');
    el.id = id;
    el.setAttribute('role', 'status');
    el.style.cssText = 'position:fixed;top:0;left:0;right:0;z-index:2147483647;display:flex;gap:12px;align-items:center;justify-content:center;' +
      'padding:8px 12px;background:#8a1f1f;color:#fff;font:600 14px/1.3 system-ui,sans-serif;box-shadow:0 2px 6px rgba(0,0,0,.3)';
    const span = document.createElement('span');
    const btn = document.createElement('button');
    btn.textContent = 'Stop sharing';
    btn.style.cssText = 'background:#fff;color:#8a1f1f;border:0;border-radius:6px;padding:4px 10px;font:600 13px system-ui,sans-serif;cursor:pointer';
    btn.addEventListener('click', () => chrome.runtime.sendMessage({ type: 'stop-sharing' }));
    el.append(span, btn);
    document.documentElement.appendChild(el);
  }
  el.firstChild.textContent = text;
}

/** True when the page shows a password, card or one-time-code field: no picture is sent of such a page. */
export function hasSensitiveFields() {
  const bad = /card|cc-|cvc|cvv|csc|pass|pin|otp|one-time|iban|sort.?code|account.?number/i;
  return [...document.querySelectorAll('input')].some((i) => i.type === 'password' || bad.test(i.autocomplete || '') || bad.test(i.name || '') || bad.test(i.id || ''));
}

/** Runs one helper action. Never reads or types into password, card or one-time-code fields. */
export function run(cmd) {
  const bad = /card|cc-|cvc|cvv|csc|pass|pin|otp|one-time|iban|sort.?code|account.?number/i;
  const sensitive = (el) => el && el.tagName === 'INPUT' && (el.type === 'password' || bad.test(el.autocomplete || '') || bad.test(el.name || '') || bad.test(el.id || ''));
  const find = (sel) => { try { return document.querySelector(sel); } catch (e) { throw new Error('That selector is not valid.'); } };
  const p = cmd.payload || {};
  try {
  switch (cmd.kind) {
    case 'read_page': {
      const fields = [...document.querySelectorAll('input,select,textarea,button,a[href]')].slice(0, 200).map((el) => {
        const label = (el.labels && el.labels[0] && el.labels[0].innerText) || el.getAttribute('aria-label') || el.placeholder || el.innerText || el.name || '';
        const sel = el.id ? '#' + CSS.escape(el.id) : (el.name ? el.tagName.toLowerCase() + '[name="' + el.name.replace(/"/g, '\\"') + '"]' : '');
        const value = sensitive(el) || el.type === 'hidden' ? '(hidden)' : ('value' in el && el.tagName !== 'BUTTON' ? String(el.value).slice(0, 200) : '');
        return { tag: el.tagName.toLowerCase(), type: el.type || '', label: String(label).trim().slice(0, 120), selector: sel, value };
      });
      return JSON.stringify({ url: location.href, title: document.title, text: (document.body ? document.body.innerText : '').slice(0, 15000), fields });
    }
    case 'click': {
      const el = p.selector ? find(p.selector) : document.elementFromPoint(p.x, p.y);
      if (!el) throw new Error('Nothing found to click.');
      el.scrollIntoView({ block: 'center' });
      el.click();
      return 'Clicked ' + el.tagName.toLowerCase();
    }
    case 'type': {
      const el = find(p.selector);
      if (!el) throw new Error('Field not found.');
      if (sensitive(el)) throw new Error('Password, card and code fields are filled in by the customer only.');
      el.focus();
      const setter = Object.getOwnPropertyDescriptor(Object.getPrototypeOf(el), 'value');
      setter && setter.set ? setter.set.call(el, p.text || '') : (el.value = p.text || '');
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
      return 'Typed into ' + (el.name || el.id || el.tagName.toLowerCase());
    }
    case 'scroll':
      window.scrollBy({ top: p.dy || 0, behavior: 'smooth' });
      return 'Scrolled';
    case 'key': {
      const el = document.activeElement || document.body;
      if (sensitive(el)) throw new Error('Not in a password, card or code field.');
      for (const type of ['keydown', 'keyup']) el.dispatchEvent(new KeyboardEvent(type, { key: p.key, bubbles: true }));
      if (p.key === 'Enter' && el.form) el.form.requestSubmit ? el.form.requestSubmit() : el.form.submit();
      return 'Pressed ' + p.key;
    }
    default:
      throw new Error('Unknown action.');
  }
  } catch (e) {
    return { error: e.message };
  }
}
