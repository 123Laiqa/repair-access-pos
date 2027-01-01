/*
 * Stock In and Stock Out by IMEI scan. The camera is in ra-camera-scan.js; this is the list of phones, the model search and
 * the handheld scanner, which types 15 digits and presses Enter wherever the cursor is. Every check is made again when saving.
 */
(function () {
  'use strict';
  var root = document.querySelector('[data-scan-stock]');
  if (!root) return;
  var $ = function (id) { return document.getElementById(id); };
  var desk = window.matchMedia && matchMedia('(pointer: fine)').matches;

  // Fifteen digits with a correct check digit, or ''.
  function imei(text) {
    var d = String(text || '').replace(/[\s-]+/g, ''), sum = 0;
    if (!/^\d{15}$/.test(d) || /^(\d)\1+$/.test(d)) return '';
    for (var i = 0; i < 15; i++) { var n = +d[i]; if (i % 2) { n *= 2; if (n > 9) n -= 9; } sum += n; }
    return sum % 10 === 0 ? d : '';
  }

  var box = $('ss-imei'), next = $('ss-next'), scanner = box || next;
  if (box && desk && !root.querySelector('.ss-state.ok #ss-sell:focus')) box.focus({ preventScroll: true });
  if (box) box.addEventListener('input', function () { $('ss-imei2').value = ''; }); // typed or scanned by hand: the other number is no longer its pair

  // A handheld scanner while nothing is selected: send the digits to the scan box.
  document.addEventListener('keydown', function (e) {
    if (!scanner || e.ctrlKey || e.metaKey || e.altKey || !/^\d$/.test(e.key)) return;
    var at = document.activeElement;
    if (at && /^(INPUT|TEXTAREA|SELECT)$/.test(at.tagName) && !/^(radio|checkbox)$/.test(at.type)) return;
    scanner.value = ''; scanner.focus();
  });

  var form = $('ss-add');
  if (!form) return;

  var list = $('ss-rows'), say = $('ss-next-say'), rows = [];
  try { rows = JSON.parse(list.dataset.rows) || []; } catch (e) { rows = []; }

  function button(text, run) { var b = document.createElement('button'); b.type = 'button'; b.textContent = text; b.addEventListener('click', run); return b; }
  function hidden(name, value) { var i = document.createElement('input'); i.type = 'hidden'; i.name = name; i.value = value; return i; }
  function draw() {
    list.textContent = '';
    rows.forEach(function (r, i) {
      var li = document.createElement('li'), top = document.createElement('div'), two = document.createElement('div'), n = document.createElement('strong');
      top.className = 'top'; two.className = 'two'; n.className = 'ss-num'; n.textContent = 'IMEI ' + r.imei; top.appendChild(n);
      if (rows.length > 1) { var x = button('Remove', function () { rows.splice(i, 1); draw(); }); x.setAttribute('aria-label', 'Remove IMEI ' + r.imei); top.appendChild(x); }
      li.appendChild(top);
      if (r.second) {
        var s = document.createElement('div'); s.className = 'ss-num'; s.textContent = 'Second IMEI ' + r.second; li.appendChild(s);
        two.appendChild(button('These are two phones', function () { rows.splice(i, 1, { imei: r.imei, second: '' }, { imei: r.second, second: '' }); draw(); }));
      } else {
        if (i > 0 && !rows[i - 1].second) two.appendChild(button('Same phone as above, its second IMEI', function () { rows[i - 1].second = r.imei; rows.splice(i, 1); draw(); }));
        if (!r.typing) two.appendChild(button('Add a second IMEI', function () { r.typing = true; draw(); $('ss-second-' + i).focus(); }));
      }
      if (r.typing && !r.second) {
        var f = document.createElement('input'); f.id = 'ss-second-' + i; f.setAttribute('aria-label', 'Second IMEI of ' + r.imei); f.placeholder = 'Second IMEI, 15 digits'; f.inputMode = 'numeric'; f.maxLength = 60; f.autocomplete = 'off';
        var set = function () {
          var v = imei(f.value);
          if (!v) { if (f.value.trim()) say.textContent = 'That is not an IMEI. It has 15 digits.'; return; }
          if (has(v)) { say.textContent = v + ' is already on this list.'; return; }
          look(v, function () { r.second = v; r.typing = false; say.textContent = 'Second IMEI added.'; draw(); });
        };
        f.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); set(); } });
        f.addEventListener('change', set);
        li.appendChild(f);
      }
      if (two.childNodes.length) li.appendChild(two);
      li.appendChild(hidden('items[' + i + '][imei]', r.imei)); li.appendChild(hidden('items[' + i + '][second]', r.second || ''));
      list.appendChild(li);
    });
    $('ss-count').textContent = rows.length === 1 ? '1 phone' : rows.length + ' phones';
    words();
  }
  function has(v) { return rows.some(function (r) { return r.imei === v || r.second === v; }); }

  var asking = 0;
  function look(v, ok, second) {
    asking++; say.textContent = 'Checking…';
    fetch(root.dataset.look + '?imei=' + v + (second ? '&imei2=' + second : ''), { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(function (j) { if (j.ok) ok(); else say.textContent = j.say; }, function () { say.textContent = 'That could not be checked. Scan it again.'; })
      .then(function () { asking--; });
  }
  function more(v, second) {
    if (second === v || (second && has(second))) second = '';
    if (!v) { say.textContent = 'That is not an IMEI. It has 15 digits; dial *#06# on the phone to see it.'; return; }
    if (has(v)) { say.textContent = v + ' is already on this list.'; return; }
    if (rows.length >= 100) { say.textContent = 'Add these 100 first.'; return; }
    look(v, function () { if (has(v)) return; rows.push({ imei: v, second: second || '' }); say.textContent = 'Added to the list. ' + rows.length + ' phones.'; draw(); }, second);
  }
  function typed() { var v = next.value; next.value = ''; if (v.trim()) more(imei(v)); next.focus(); }
  next.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); typed(); } });
  $('ss-next-add').addEventListener('click', typed);
  next.addEventListener('ra:imeis', function (e) { e.preventDefault(); next.value = ''; more(e.detail.imeis[0], e.detail.imeis[1]); });

  // Enter never sends this form by itself: a handheld scanner presses it. An IMEI scanned into another box goes to the list.
  form.addEventListener('keydown', function (e) {
    var t = e.target;
    if (e.key !== 'Enter' || t === next || e.defaultPrevented || t.tagName !== 'INPUT') return;
    e.preventDefault();
    var m = /(\d{15})$/.exec(t.value || ''), v = m && imei(m[1]);
    if (v) { t.value = t.value.slice(0, -15); more(v); } else if (t.id === 'ss-find') find();
  });

  // ---- which phone
  var product = $('ss-product'), price = $('ss-price'), typedPrice = price.value !== '';
  price.addEventListener('input', function () { typedPrice = true; });
  function need() { var on = !product.value; ['ss-make', 'ss-model', 'ss-storage', 'ss-condition'].forEach(function (id) { $(id).required = on; }); }
  function choose(p) {
    product.value = p.id; $('ss-chosen-name').textContent = p.name;
    $('ss-chosen-more').textContent = [p.storage, p.colour, p.condition].filter(Boolean).join(' · ');
    price.value = (p.price / 100).toFixed(2); typedPrice = false;
    ['make', 'model', 'colour'].forEach(function (k) { $('ss-' + k).value = p[k] || ''; });
    ['storage', 'condition'].forEach(function (k) { var s = $('ss-' + k), v = Array.prototype.find.call(s.options, function (o) { return p[k] && o.value.toLowerCase() === p[k].toLowerCase(); }); s.value = v ? v.value : ''; });
    $('ss-price-say').textContent = 'A new price here changes the price of every phone of this kind' + (p.website ? ', also on your website.' : '.');
    $('ss-chosen').hidden = false; $('ss-price-say').hidden = false; $('ss-details').hidden = true; need(); $('ss-change').focus();
  }
  $('ss-change').addEventListener('click', function () { product.value = ''; $('ss-chosen').hidden = true; $('ss-price-say').hidden = true; $('ss-details').hidden = false; need(); $('ss-model').focus(); });
  root.querySelectorAll('[data-pick]').forEach(function (b) { b.addEventListener('click', function () { choose(JSON.parse(b.dataset.pick)); }); });

  var q = $('ss-find'), found = $('ss-found'), timer, turn = 0;
  function pick(left, right, run) { var b = document.createElement('button'), a = document.createElement('span'), c = document.createElement('span'); b.type = 'button'; a.textContent = left; c.textContent = right; b.appendChild(a); b.appendChild(c); b.addEventListener('click', run); found.appendChild(b); }
  function find() {
    clearTimeout(timer);
    var my = ++turn, words = q.value.trim();
    if (words.length < 2) { found.textContent = ''; return; }
    fetch(root.dataset.models + '?q=' + encodeURIComponent(words), { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); }).then(function (j) {
      if (my !== turn) return;
      found.textContent = '';
      j.products.forEach(function (p) { pick(p.name, '£' + (p.price / 100).toFixed(2), function () { choose(p); }); });
      j.models.forEach(function (m) { pick(m.make + ' ' + m.model, 'New storage or colour', function () { $('ss-make').value = m.make; $('ss-model').value = m.model; found.textContent = ''; q.value = ''; $('ss-storage').focus(); }); });
      if (!j.products.length && !j.models.length) found.textContent = 'No model with that name yet. Type the make and model below.';
    }).catch(function () { if (my === turn) found.textContent = 'The search did not work. Type the make and model below.'; });
  }
  q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(find, 300); });

  // ---- where from, and the button
  function words() {
    var from = form.querySelector('input[name=from]:checked'), v = from ? from.value : '', sup = $('ss-supplier-row');
    $('ss-buy-say').hidden = v !== 'customer'; $('ss-paid-row').hidden = v === 'customer';
    sup.hidden = v !== 'purchase' || sup.hasAttribute('data-none');
    var ask = $('ss-counted'); if (ask) { ask.hidden = v === 'customer'; ask.querySelectorAll('input').forEach(function (i) { i.required = v !== 'customer'; }); }
    $('ss-save').textContent = v === 'customer' ? 'Next: who sold it' : rows.length > 1 ? 'Add ' + rows.length + ' phones to stock' : 'Add to stock';
  }
  form.addEventListener('change', function (e) { if (e.target.name === 'from') words(); });
  var sent = false;
  form.addEventListener('submit', function (e) {
    if (asking) { e.preventDefault(); say.textContent = 'Still checking the last scan. Press the button again.'; return; }
    if (sent) { e.preventDefault(); return; }
    sent = true;
  });
  window.addEventListener('pageshow', function () { sent = false; });
  need(); draw();
})();
