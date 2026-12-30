// Show/hide eye on every password box. API keys, payment secrets and staff PINs are left alone:
// only boxes named password, password_confirmation or new_password (or marked data-eye-on) get it.
(() => {
  const PICK = ['password', 'password_confirmation', 'new_password'].map(n => `input[type=password][name=${n}]:not([data-eye],[data-no-eye])`).join() + ',input[type=password][data-eye-on]:not([data-eye])';
  const svg = d => `<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
  const OPEN = svg('<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.8"/>');
  const SHUT = svg('<path d="M4 4l16 16M9.9 5.7A9 9 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a17 17 0 0 1-3 3.7M6.3 7.3A16.5 16.5 0 0 0 2.5 12S6 18.5 12 18.5a9 9 0 0 0 4.2-1M9.9 9.9a2.8 2.8 0 0 0 4 4"/>');
  const css = document.createElement('style');
  css.textContent = '.ra-eye{position:relative;display:block;min-width:0}.ra-eye>input{padding-right:48px!important;width:100%;box-sizing:border-box}.ra-eye>input::-ms-reveal{display:none}'
    + '.ra-eye>button.ra-eye-b{all:unset;box-sizing:border-box;position:absolute;right:0;bottom:0;width:46px;display:flex;align-items:center;justify-content:center;color:#476078;cursor:pointer;border-radius:10px}'
    + '.ra-eye>button.ra-eye-b:hover{color:#12263a}.ra-eye>button.ra-eye-b:focus-visible{outline:3px solid #1561ba;outline-offset:-3px}.ra-eye:has(>input[hidden]){display:none}';
  document.head.appendChild(css);
  const add = i => {
    i.dataset.eye = ''; i.dataset.person = ''; i.setAttribute('data-ra-sensitive', ''); // still a private box to Eva and to live help while it is readable
    const had = document.activeElement === i, look = getComputedStyle(i), w = document.createElement('span'), b = document.createElement('button');
    const inRow = i.parentElement && /flex/.test(getComputedStyle(i.parentElement).display);
    w.className = 'ra-eye'; w.style.marginTop = look.marginTop; w.style.marginBottom = look.marginBottom;
    if (inRow) w.style.flex = '1 1 200px';
    if (look.maxWidth !== 'none') w.style.maxWidth = look.maxWidth;
    i.style.marginTop = i.style.marginBottom = '0';
    b.type = 'button'; b.className = 'ra-eye-b';
    const set = on => { i.type = on ? 'text' : 'password'; b.innerHTML = on ? SHUT : OPEN; b.setAttribute('aria-label', on ? 'Hide password' : 'Show password'); b.title = on ? 'Hide password' : 'Show password'; };
    i.setAttribute('autocapitalize', 'none'); i.setAttribute('spellcheck', 'false'); i.setAttribute('autocorrect', 'off');
    set(false);
    i.before(w); w.append(i, b); b.style.height = look.height === 'auto' ? '44px' : look.height;
    b.addEventListener('mousedown', e => e.preventDefault()); // the cursor stays in the box
    b.addEventListener('click', () => { const at = i.selectionStart; set(i.type === 'password'); try { i.setSelectionRange(at, at); } catch (e) {} });
    i._raEyeHide = () => set(false);
    if (had) i.focus();
  };
  const scan = () => document.querySelectorAll(PICK).forEach(add);
  // Hidden again before it is sent, so the browser never keeps it as ordinary typed text, and when the page is left.
  const hide = r => r.querySelectorAll('input[data-eye]').forEach(i => i._raEyeHide && i._raEyeHide());
  document.addEventListener('submit', e => hide(e.target), true);
  addEventListener('pagehide', () => hide(document));
  let due = 0;
  const start = () => { scan(); new MutationObserver(m => { if (!due && m.some(x => x.addedNodes.length)) due = requestAnimationFrame(() => { due = 0; scan(); }); }).observe(document.body, {childList: true, subtree: true}); };
  document.body ? start() : document.addEventListener('DOMContentLoaded', start);
})();
