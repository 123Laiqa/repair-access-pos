// Added by RaBookingRetry on signed testweb. addresses only: a booking the website did not answer properly.
(() => {
  'use strict';
  if (typeof submitShopRequest !== 'function' || typeof createRecord !== 'function' || typeof S !== 'object') return;
  const KEEP = 'ra-booking-kept', FOR = 30 * 60 * 1000, WORD = {repair: 'booking', buy: 'order', sell: 'request'};
  let failed = null, notice = null;

  const kept = () => { try { const k = JSON.parse(sessionStorage.getItem(KEEP)); if (k && WORD[k.type] && k.key && Date.now() - k.at < FOR) return k; sessionStorage.removeItem(KEEP); } catch {} return null; };
  const forget = () => { try { sessionStorage.removeItem(KEEP); } catch {} };
  // The free times of the chosen day, as this page last read them. The shop checks the time again when the booking arrives.
  function day() {
    const iso = dates()[S.dateIndex]?.iso; if (!iso || typeof visitTimes === 'undefined') return null;
    return {iso, times: visitTimes.get(visitKey(iso)), windows: typeof raCollectWindows === 'undefined' ? undefined : raCollectWindows.get(iso), seen: typeof raCollectWindowVersionSeen === 'undefined' ? null : raCollectWindowVersionSeen};
  }
  function putDay(d) {
    const at = d ? dates().findIndex(x => x.iso === d.iso) : -1; if (at < 0) return;
    S.dateIndex = at;
    if (d.times) visitTimes.set(visitKey(d.iso), d.times);
    if (d.windows) { raCollectWindows.set(d.iso, d.windows); raCollectFetchedDays.add(d.iso); raCollectWindowVersionSeen = d.seen; }
  }
  const fingerprint = async ({previous_key, ...body}) => Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(JSON.stringify(body)))), b => b.toString(16).padStart(2, '0')).join('');
  const snapshot = (type, key, fingerprint) => { try { return JSON.stringify({type, key, fingerprint, at: Date.now(), hash: location.hash, day: day(), S: {...S, records: []}}); } catch { return null; } };
  const keep = (value) => { try { if (value) sessionStorage.setItem(KEEP, value); } catch {} };
  const unresolved = () => Object.assign(Error('The earlier request is not confirmed. Review your original details or contact the shop.'), {unresolved: true});
  const lost = (check, booking) => Object.assign(Error(booking ? 'We could not confirm this yet. Please try again.' : 'We could not reach the shop. Please try again.'), {lost: true, check});

  // One question to the shop. No answer, a page instead of an answer, or a server fault are all "we don't know".
  async function call(payload, signal) {
    let r, data;
    try {
      r = await fetch('/shop-request.php', {method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: JSON.stringify(payload), signal});
    } catch { throw lost(false, payload.key); }
    try { data = await r.json(); } catch { throw lost(!signal?.aborted, payload.key); }
    if (r.status >= 500 || !data || typeof data !== 'object') throw lost(false, payload.key);
    if (!r.ok) throw Error(data.error || 'Please try again.');
    return data;
  }
  async function timed(payload) {
    const stop = new AbortController(), timer = setTimeout(() => stop.abort(), 30000);
    try { return await call(payload, stop.signal); } finally { clearTimeout(timer); }
  }
  const arrived = async (key) => {
    const s = await timed({action: 'request_state', key});
    if (s.found === true && typeof s.ref === 'string' && s.ref.trim()) { forget(); throw Object.assign(Error('This has already gone through.'), {ref: s.ref}); }
    return s;
  };

  postShop = call;
  submitShopRequest = async function (payload) {
    const word = payload?.key && WORD[payload.type];
    if (!word) return timed(payload);
    const old = kept(), hash = await fingerprint(payload), original = old ? null : snapshot(payload.type, payload.key, hash);
    try {
      // An absent row is not proof that the earlier POST will not commit later.
      // previous_key is not a cancellation fence for an uncommitted online request either.
      if (old && (old.key !== payload.key || (old.fingerprint && old.fingerprint !== hash))) {
        try { await arrived(old.key); } catch (e) { if (e.ref) throw e; }
        throw unresolved();
      }
      const r = await timed(payload);
      forget();
      return r;
    } catch (e) {
      if (e.unresolved) failed = {type: old.type, changed: true};
      else if (e.lost) {
        // Never replace the original key or review with edited details (even if state lookup fails).
        if (!old) keep(original);
        failed = {type: payload.type, check: e.check};
      }
      else if (e.ref) failed = {type: old?.type || payload.type, ref: e.ref};
      else if (old && old.key === payload.key) {
        // Refused this time: the original attempt may still be running. Absence is not definitive.
        try { await arrived(old.key); }
        catch (x) { if (x.ref) failed = {type: payload.type, ref: x.ref}; }
        if (!failed) failed = {type: old.type, changed: true};
      }
      throw e;
    }
  };

  const send = createRecord;
  createRecord = async function (type) {
    failed = null; notice = null; document.querySelector('.ra-retry')?.remove();
    await send(type);
    if (!failed) return;
    notice = failed; failed = null;
    const toasts = document.getElementById('toast'); if (toasts) toasts.innerHTML = '';
    show(true);
  };

  function show(look) {
    document.querySelector('.ra-retry')?.remove();
    const main = document.querySelector('main');
    if (!notice || !main || !['wizard', 'checkout'].includes(S.view)) return;
    const {type, ref, check, back, changed} = notice, word = WORD[type], box = document.createElement('div'), add = (tag, text) => { const el = document.createElement(tag); el.textContent = text; box.append(el); return el; };
    box.className = 'ra-retry'; box.setAttribute('role', 'alert'); box.tabIndex = -1;
    if (ref) {
      add('b', 'Your first ' + word + ' did go through');
      add('p', 'Your reference is ' + ref + '. We have not sent a second one. To change anything, contact the shop.');
      add('button', 'Contact the shop').onclick = () => { notice = null; go('#/stores'); };
    } else if (changed) {
      add('b', 'Your earlier ' + word + ' is not confirmed');
      add('p', 'We have not sent the changed details. Review the original details and retry them without changes, or contact the shop before sending another request.');
      add('button', 'Review original details').onclick = () => {
        const saved = kept();
        if (!saved || !saved.S || saved.type !== type) {
          notice = {type, changed: true};
          go('#/stores');
          return;
        }
        restore(saved);
        notice = {type, back: true};
        go(saved.hash);
        show(true);
      };
      add('button', 'Contact the shop').onclick = () => { notice = null; go('#/stores'); };
    } else {
      add('b', back ? 'Your details are back' : "We couldn't confirm your " + word);
      add('p', (back ? 'We could not confirm your ' + word + ' before the page was refreshed.' : 'The website did not answer, so your ' + word + ' may not have gone through. Your details are still here.') + ' Retry without changing the details to reuse the original request. Do not start another request while the result is uncertain.');
      // Only opening the page again gets past a visitor check: the browser cannot show it inside a form.
      add('button', 'Try again').onclick = () => check ? location.reload() : createRecord(type);
    }
    main.prepend(box);
    if (look) { box.scrollIntoView({block: 'center'}); box.focus({preventScroll: true}); }
  }
  const style = document.createElement('style');
  style.textContent = '.ra-retry{max-width:680px;margin:16px auto;padding:16px 18px;background:#fff4d6;color:#3d2a00;border:2px solid #b97800;border-radius:12px;font-size:16px;line-height:1.45;outline:0;width:calc(100% - 32px);box-sizing:border-box}'
    + '.ra-retry b{display:block;font-size:19px;color:inherit}.ra-retry p{margin:6px 0 12px;color:inherit}.ra-retry button{min-height:46px;padding:10px 20px;border:0;border-radius:10px;background:#3d2a00;color:#fff;font:inherit;font-weight:700;cursor:pointer}'
    + '.ra-retry button:focus-visible{outline:3px solid #b97800;outline-offset:2px}';
  document.head.append(style);

  const draw = render;
  render = function () { draw(); if (notice) show(false); };

  // After a refresh on the same step, the details come back once the catalogue is in.
  const old = kept(), open = route;
  function restore(saved) {
    Object.assign(S, saved.S, {records: []});
    putDay(saved.day);
  }
  function back() {
    restore(old);
    notice = {type: old.type, back: true};
  }
  if (old && old.hash === location.hash) {
    if (catalogueLoaded) { back(); open(); show(true); }
    else route = function () {
      if (!catalogueLoaded) return open();
      route = open; if (location.hash === old.hash) back();
      open(); show(true);
    };
  }
})();
