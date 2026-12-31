'use strict';
// Which POS pages are never shown in screen help: sign-in, password, card and one-time code pages. If in doubt, hidden.
const PAGES = require('./private-pages.json').map(x => new RegExp(x, 'i'));

function hiddenAddress(url, serverUrl) {
  let u; try { u = new URL(url); } catch (e) { return true; }
  if (u.protocol === 'file:') return !/\/ui\/printers\.html$/.test(u.pathname); // the offline till screen has PINs and the pairing code
  try { if (u.origin !== new URL(serverUrl).origin) return true; } catch (e) { return true; }
  let p; try { p = decodeURIComponent(u.pathname); } catch (e) { return true; }
  return PAGES.some(x => x.test(p.replace(/\/{2,}/g, '/')));
}

/** Runs in each frame of the page. True when a box for a password, code or card is on the screen. */
const LOOK = `(() => {
  const seen = e => { const r = e.getBoundingClientRect(); return r.width > 1 && r.height > 1 && (!e.checkVisibility || e.checkVisibility({ visibilityProperty: true })); };
  const kinds = /(^|\\s)(cc-[a-z-]+|current-password|new-password|one-time-code)(\\s|$)/i;
  const words = /pass\\s?_?-?(word|code|phrase)|(^|[^a-z])(pin|otp|cvv|cvc)([^a-z]|$)|one.?time.?code|authenticator|recovery.?code|backup.?code|pick.?up.?code|pairing.?code|card.?(number|no\\b|num\\b)|security.?code|sort.?code|account.?number|api.?key|secret|access.?token/i;
  const all = (root, q) => [...root.querySelectorAll(q)].concat(...[...root.querySelectorAll('*')].filter(e => e.shadowRoot).map(e => all(e.shadowRoot, q)));
  for (const e of all(document, 'input,textarea')) {
    if (e.type === 'hidden' || !seen(e)) continue;
    if (e.type === 'password' || 'eye' in e.dataset || kinds.test(e.autocomplete || e.getAttribute('autocomplete') || '')) return true;
    if (['checkbox', 'radio', 'button', 'submit', 'range', 'color', 'file'].includes(e.type)) continue;
    if (words.test([e.name, e.id, e.placeholder, e.getAttribute('aria-label'), ...[...(e.labels || [])].map(l => l.textContent)].join(' | '))) return true;
  }
  return all(document, '[data-ra-sensitive]').some(e => !e.closest('[data-ra-ls]') && seen(e));
})()`;

const within = (p, ms) => { let t; return Promise.race([p, new Promise((_, no) => { t = setTimeout(() => no(new Error('slow')), ms); })]).finally(() => clearTimeout(t)); };

/** Is the page in this window one that must be hidden now? A page still opening, one from anywhere else inside it, or no answer counts as yes. */
async function hidden(contents, serverUrl) {
  try {
    if (contents.isDestroyed() || contents.isCrashed() || contents.isLoadingMainFrame() || hiddenAddress(contents.getURL(), serverUrl)) return true;
    const own = new URL(contents.getURL());
    for (const f of contents.mainFrame.framesInSubtree) {
      const u = f.url;
      if (f !== contents.mainFrame && u && !/^about:(blank|srcdoc)$/.test(u) && (own.protocol === 'file:' || hiddenAddress(u, serverUrl))) return true; // a card box from a payment company is one of these
      if (await within(f.executeJavaScript(LOOK), 1500) !== false) return true;
    }
    return false;
  } catch (e) { return true; }
}
module.exports = { hidden, hiddenAddress, within, LOOK };
