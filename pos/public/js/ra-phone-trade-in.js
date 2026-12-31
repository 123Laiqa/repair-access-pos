/* Trade-in: what the shop buys, what it sells back, and the difference. The server checks and prices everything again when it saves. */
(function () {
  'use strict';
  var set = JSON.parse(document.getElementById('t-set').textContent), $ = function (id) { return document.getElementById(id); }, form = $('t-f'), rows = set.rows, sell = set.sell, items = set.items || [], tech = $('n-tech'), staff = {};
  // Words the page gives for a shop that keeps the words of its old POS. Without them, ours.
  var W = $('t-words') ? JSON.parse($('t-words').textContent) : {}, P = W.places || {};
  var F = ['imei', 'type', 'make', 'model', 'grade', 'capacity', 'colour', 'purchase', 'sale', 'place'], busy = false;
  if (tech) Array.prototype.forEach.call(tech.options, function (o) { staff[o.value] = o.textContent; });
  function el(t, props, kids) { var e = document.createElement(t); Object.keys(props || {}).forEach(function (k) { if (k in e) e[k] = props[k]; else e.setAttribute(k, props[k]); }); (kids || []).forEach(function (c) { e.append(c); }); return e; }
  function pence(s) { s = String(s == null ? '' : s).replace(/[£,\s]/g, ''); if (s === '') return null; var m = /^(\d{1,7})(?:\.(\d{1,2}))?$/.exec(s); return m ? Number(m[1]) * 100 + Number(((m[2] || '') + '00').slice(0, 2)) : NaN; }
  function money(p) { return '£' + (p / 100).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function say(id, t) { $(id).textContent = t; $(id).hidden = !t; }
  function keep(name, v) { return el('input', { type: 'hidden', name: name, value: v == null ? '' : v }); }
  function off(list, n, what) { return el('button', { type: 'button', className: 'btn soft', textContent: 'Remove', onclick: function () { list.splice(n, 1); draw(); }, 'aria-label': 'Remove ' + what }); }
  function draw() {
    var a = $('t-rows'), b = $('t-out'), buy = 0, out = 0; a.textContent = b.textContent = '';
    rows.forEach(function (r, n) {
      var p = pence(r.purchase) || 0, name = [r.make, r.model, r.capacity, r.colour].filter(Boolean).join(' '); buy += p;
      var hold = el('td', {}, [off(rows, n, name)]); F.concat('info', 'tech').forEach(function (k) { hold.append(keep('rows[' + n + '][' + k + ']', r[k])); });
      a.append(el('tr', {}, [n + 1, r.type, r.imei, name, r.grade || '', r.info || '', r.place === 'technician' ? staff[r.tech] || 'A technician' : P[r.place] || (r.place === 'qc' ? 'QC' : r.place === 'unprocessed' ? 'Unprocessed' : 'Stock'), 1, money(p), money(p)].map(function (v, i) { return el('td', { textContent: v, className: i > 6 ? 'ph-num' : '' }); }).concat(hold)));
    });
    items.forEach(function (x, n) {
      var p = pence(x.p) || 0, name = x.n.replace(/ · #\d+$/, '');
      buy += p * x.q; var hold = el('td', {}, [off(items, n, name)]); ['n', 'q', 'p', 's'].forEach(function (k) { hold.append(keep('items[' + n + '][' + k + ']', x[k])); });
      a.append(el('tr', {}, [rows.length + n + 1, 'Accessory', '', name, '', '', 'Stock', x.q, money(p), money(p * x.q)].map(function (v, i) { return el('td', { textContent: v, className: i > 6 ? 'ph-num' : '' }); }).concat(hold)));
    });
    sell.forEach(function (l, n) {
      var p = pence(l.p) || 0; out += p * l.q;
      var price = el('input', { value: l.p, inputMode: 'decimal', style: 'width:110px;text-align:right', 'aria-label': 'Price for ' + l.name, onchange: function () { var v = pence(price.value); if (v === null || v !== v) { price.style.borderColor = '#d64545'; return; } l.p = (v / 100).toFixed(2); draw(); } });
      var q = l.s ? '1' : el('input', { type: 'number', min: 1, max: l.max || 1, value: l.q, style: 'width:80px', 'aria-label': 'Quantity of ' + l.name, onchange: function () { l.q = Math.min(l.max || 1, Math.max(1, parseInt(this.value, 10) || 1)); draw(); } });
      var hold = el('td', {}, [off(sell, n, l.name)]); ['s', 'i', 'q', 'p', 'max'].forEach(function (k) { hold.append(keep('sell[' + n + '][' + k + ']', l[k])); }); hold.append(keep('sell[' + n + '][n]', l.name));
      b.append(el('tr', {}, [el('td', { textContent: n + 1 }), el('td', { textContent: l.s || '' }), el('td', { textContent: l.name }), el('td', { className: 'ph-num' }, [q]), el('td', { className: 'ph-num' }, [price]), el('td', { className: 'ph-num', textContent: money(p * l.q) }), hold]));
    });
    if (!rows.length && !items.length) a.append(el('tr', {}, [el('td', { colSpan: 11, className: 'tiny', textContent: 'Nothing added yet.' })]));
    if (!sell.length) b.append(el('tr', {}, [el('td', { colSpan: 7, className: 'tiny', textContent: 'Nothing added yet.' })]));
    if ($('b-buyt')) $('b-buyt').textContent = money(buy); if ($('b-outt')) $('b-outt').textContent = money(out);
    buy = Math.max(0, buy - (pence($('t-ls').value) || 0)); var net = out - buy; $('b-in').textContent = money(buy); $('b-out').textContent = money(out);
    $('b-word').firstChild.textContent = W.net ? (net ? W.net : W.nothing) + ' ' : net > 0 ? 'They pay you ' : net < 0 ? 'You owe them ' : 'To settle ';
    if ($('b-dir')) $('b-dir').textContent = net > 0 ? 'They pay you' : net < 0 ? 'You owe them' : ''; $('b-net').textContent = money(Math.abs(net)); how();
  }
  function luhn(s) { var t = 0; if (!/^\d{15}$/.test(s)) return false; for (var i = 0; i < 15; i++) { var d = Number(s[i]) * (i % 2 ? 2 : 1); t += d > 9 ? d - 9 : d; } return t % 10 === 0; }
  function add() {
    var r = {}; F.forEach(function (k) { r[k] = $('n-' + k).value.trim(); }); r.tech = tech && r.place === 'technician' ? tech.value : ''; r.info = [$('n-cond').value.trim(), $('n-extra').value.trim()].filter(Boolean).join('. ');
    var p = pence(r.purchase), s = pence(r.sale), why = !r.imei ? ['imei', 'Type the IMEI or serial.'] : rows.some(function (x) { return x.imei.toUpperCase() === r.imei.toUpperCase(); }) ? ['imei', 'That one is on the list already.'] : r.type === 'Phone' && !luhn(r.imei) ? ['imei', 'That is not a phone IMEI. It has 15 digits; dial *#06# on the phone to see it.'] : !r.make ? ['make', 'Type the make.'] : !r.model ? ['model', 'Type the model.']
      : p === null || p !== p ? ['purchase', 'Type what you give for it.'] : s !== s ? ['sale', 'That sale price is not a price.'] : r.place === 'technician' && !r.tech ? ['tech', 'Choose the technician.'] : rows.length >= 50 ? ['imei', 'Up to 50 devices at a time.'] : null;
    if (why) { say('t-bad', why[1]); $('n-' + why[0]).focus(); return false; }
    say('t-bad', ''); rows.push(r); ['imei', 'model', 'grade', 'capacity', 'colour', 'extra', 'purchase', 'sale', 'cond'].forEach(function (k) { $('n-' + k).value = ''; }); draw(); $('n-imei').focus(); return true;
  }
  function thing() {
    var x = { n: $('i-n').value.trim(), q: parseInt($('i-q').value, 10) || 0, p: $('i-p').value.trim(), s: $('i-sw').hidden ? '' : $('i-s').value.trim() }, p = pence(x.p), s = pence(x.s);
    var why = !x.n ? ['n', 'Type the accessory.'] : x.q < 1 || x.q > 10000 ? ['q', 'Type how many.'] : p === null || p !== p ? ['p', 'Type what you give for each.'] : s !== s ? ['s', 'That sale price is not a price.'] : items.length >= 50 ? ['n', 'Up to 50 accessories at a time.'] : null;
    if (why) { say('t-bad', why[1]); $('i-' + why[0]).focus(); return false; }
    say('t-bad', ''); items.push(x); ['n', 'p', 's'].forEach(function (k) { $('i-' + k).value = ''; }); $('i-q').value = 1; $('i-sw').hidden = true; draw(); $('i-n').focus(); return true;
  }
  function take(x) { if (!sell.some(function (l) { return x.s ? l.s === x.s : !l.s && l.i === x.i; })) sell.push({ s: x.s || '', i: x.i, name: x.name + (x.detail ? ' ' + x.detail : ''), q: 1, max: x.max || 1, p: (x.p / 100).toFixed(2) }); }
  function find() {
    var q = $('t-q').value.trim(); if (!q || busy) return; busy = true; say('t-sbad', ''); $('t-pick').hidden = true;
    var m = /#(\d+)$/.exec($('t-c').value.trim());
    fetch(set.find, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': set.csrf }, body: JSON.stringify({ branch_id: $('t-b').value, q: q, customer_id: m ? Number(m[1]) : null }) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error(j.message || 'That did not work. Try again.'); return j; }); })
      .then(function (j) {
        if (j.pick && j.rows.length) { $('t-pick').textContent = ''; j.rows.forEach(function (x) { $('t-pick').append(el('button', { type: 'button', className: 'btn soft', textContent: x.name + ' ' + money(x.p), onclick: function () { take(x); $('t-pick').hidden = true; $('t-q').value = ''; draw(); } })); }); $('t-pick').hidden = false; }
        else j.rows.forEach(take);
        say('t-sbad', j.bad.length ? j.bad.join('\n') : j.rows.length ? '' : 'Nothing found.'); if (!j.pick) $('t-q').value = ''; draw();
      }).catch(function (e) { say('t-sbad', e.message); }).finally(function () { busy = false; $('t-q').focus(); });
  }
  function tab(sellNow) { $('t-buyp').hidden = sellNow; $('t-sellp').hidden = !sellNow; $('t-buy').setAttribute('aria-selected', !sellNow); $('t-sell').setAttribute('aria-selected', sellNow); $(sellNow ? 't-q' : 'n-imei').focus(); }
  // Selling something back always settles on the sale page, so there is nothing to choose here.
  function how() {
    if (sell.length) $('t-n').value = 'sale'; document.querySelector('[data-then]').hidden = sell.length > 0; var pay = $('t-n').value === 'pay';
    document.querySelectorAll('[data-pay]').forEach(function (f) { f.hidden = !pay || (f.contains($('t-bk')) && $('t-m').value !== 'bank' && $('t-m').value !== 'split'); });
    document.querySelectorAll('[data-split]').forEach(function (f) { f.hidden = !pay || $('t-m').value !== 'split'; });
  }
  function who() { var known = /#\d+$/.test($('t-c').value.trim()); document.querySelectorAll('[data-new] input').forEach(function (i) { i.disabled = known; }); }
  $('n-add').onclick = add; $('t-qb').onclick = find; $('t-buy').onclick = function () { tab(false); }; $('t-sell').onclick = function () { tab(true); }; $('t-n').onchange = $('t-m').onchange = how; $('t-c').oninput = who; $('t-ls').oninput = draw;
  form.addEventListener('keydown', function (e) { if (e.key !== 'Enter' || e.target.tagName !== 'INPUT') return; e.preventDefault(); if (e.target === $('t-q')) find(); else if (/^n-/.test(e.target.id)) add(); else if (/^i-/.test(e.target.id)) thing(); });
  if (tech) {
    $('n-place').onchange = function () { $('n-techw').hidden = this.value !== 'technician'; }; $('i-add').onclick = thing;
    // A new accessory has no sale price yet.
    $('i-n').oninput = function () { $('i-sw').hidden = !this.value.trim() || / · #\d+$/.test(this.value); };
  }
  if ($('t-idbox')) $('t-id').onchange = function () { $('t-idbox').hidden = !this.checked; if (this.checked) dispatchEvent(new Event('resize')); };
  form.addEventListener('submit', function (e) {
    if ($('n-imei').value.trim() && !add()) { e.preventDefault(); tab(false); return; } // typed but not added yet
    if (tech && $('i-n').value.trim() && !thing()) { e.preventDefault(); tab(false); return; }
    if (!rows.length && !items.length) { e.preventDefault(); tab(false); say('t-bad', W.none || 'Add at least one device.'); return; } $('t-go').disabled = true;
  });
  window.addEventListener('pageshow', function () { $('t-go').disabled = false; });
  who(); draw();
})();
