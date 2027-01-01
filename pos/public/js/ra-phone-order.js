/* A customer's order: find items, type how many and the price. The server checks every line again. */
(function () {
  'use strict';
  var $ = function (i) { return document.getElementById(i); }, set = JSON.parse($('o-set').textContent), lines = set.lines, was = '', dirty = false, tax = Object.keys(set.taxes);
  var turn = false, cur = raCurrency('o', function (code) {
    turn = turn || code; if (!cur.ok()) { draw(); return; } // the pound prices wait until a rate is typed
    lines.forEach(function (l) { if (l.b && !l.own) l.p = cur.own(l.b); else if (turn && l.p !== null) l.p = cur.own(l.g); }); turn = false; mark(); draw();
  });
  function mark() { if (!turn && cur.ok()) lines.forEach(function (l) { l.g = cur.gbp(l.p); }); }
  function pence(s) { s = String(s).replace(/[£,\s]/g, ''); if (s === '') return null; var m = /^(\d{1,7})(?:\.(\d{1,2}))?$/.exec(s); return m ? Number(m[1]) * 100 + Number(((m[2] || '') + '00').slice(0, 2)) : NaN; }
  function el(t, p, kids) { var e = document.createElement(t); Object.keys(p || {}).forEach(function (k) { if (k in e) e[k] = p[k]; else e.setAttribute(k, p[k]); }); (kids || []).forEach(function (c) { if (c !== null) e.append(c); }); return e; }
  function bad(t) { $('o-bad').textContent = t; $('o-bad').hidden = !t; }
  function send(url, body) {
    var h = { Accept: 'application/json', 'X-CSRF-TOKEN': set.csrf }; if (!(body instanceof FormData)) { h['Content-Type'] = 'application/json'; body = JSON.stringify(body); }
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: h, body: body }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0][0]) || j.message || 'That did not work. Try again.'); return j; }); });
  }
  function branch() { return $('o-b') ? $('o-b').value : set.branch; }
  function put(r) {
    var same = lines.find(function (l) { return l.i === r.i && r.typed === undefined; }); dirty = true; if (same) { same.q++; return; }
    lines.push({ i: r.i, details: r.details, name: r.name, q: r.q || 1, b: r.p, own: r.typed !== undefined && r.typed !== null, p: r.typed !== undefined && r.typed !== null ? r.typed : (r.p ? cur.own(r.p) : null), t: r.t || 'standard', stock: r.stock });
  }
  function totals() {
    var a = 0, g = 0; lines.forEach(function (l) { a += (l.p || 0) * l.q; g += (cur.gbp(l.p) || 0) * l.q; }); var d = $('o-d').value.trim(), pc = $('o-dt').value === 'percent' ? Math.round(Number(d) * 100) : 0;
    var x = d === '' ? 0 : pc ? Math.floor((a * pc + 5000) / 10000) : pence(d), y = d === '' ? 0 : pc ? Math.floor((g * pc + 5000) / 10000) : cur.gbp(pence(d));
    $('o-total').textContent = !cur.ok() ? 'Type the rate' : 'Total ' + (x === x ? cur.money(a - x) : 'check the discount'); $('o-gbp').textContent = cur.code() ? (cur.ok() ? '£' + ((g - y) / 100).toFixed(2) + ' in pounds' : '') : ''; $('o-save').disabled = !lines.length;
  }
  function draw() {
    var b = $('o-rows'); b.textContent = '';
    lines.forEach(function (l, n) {
      var q = el('input', { className: 'or-in', type: 'number', min: 1, max: 10000, value: l.q, style: 'width:84px' }), p = el('input', { className: 'or-in', inputMode: 'decimal', value: l.p === null || l.p !== l.p ? '' : (l.p / 100).toFixed(2) }), sum = el('td', { className: 'ph-num', textContent: cur.money((l.p || 0) * l.q) });
      q.setAttribute('aria-label', 'Quantity of ' + l.name); p.setAttribute('aria-label', 'Price of ' + l.name);
      q.addEventListener('change', function () { l.q = Math.max(1, Math.min(10000, parseInt(q.value, 10) || 1)); dirty = true; draw(); });
      p.addEventListener('change', function () { var v = pence(p.value); if (v === null || v !== v) { l.p = null; p.style.borderColor = '#d64545'; } else { l.p = v; l.own = true; p.style.borderColor = ''; } dirty = true; mark(); sum.textContent = cur.money((l.p || 0) * l.q); totals(); });
      var t = null; if (tax.length) { t = el('select', { style: 'width:130px' }, tax.map(function (k) { return el('option', { value: k, textContent: set.taxes[k], selected: k === l.t }); })); t.setAttribute('aria-label', 'VAT for ' + l.name); t.addEventListener('change', function () { l.t = t.value; }); }
      var off = el('button', { type: 'button', className: 'btn soft', textContent: 'Remove' }); off.setAttribute('aria-label', 'Remove ' + l.name); off.addEventListener('click', function () { lines.splice(n, 1); dirty = true; draw(); });
      // The page says which column comes where; without that, the order is ours.
      var cell = { number: el('td', { textContent: n + 1 }), item: el('td', {}, [l.name, l.stock === null || l.stock === undefined ? null : el('div', { className: 'tiny', textContent: l.stock + ' in stock' })]), tax: t ? el('td', {}, [t]) : null, quantity: el('td', { className: 'ph-num' }, [q]), price: el('td', { className: 'ph-num' }, [p]), total: sum, off: el('td', {}, [off]) };
      if (set.order) ['type', 'make', 'model', 'grade'].forEach(function (key) {
        cell[key] = el('td', { textContent: (l.details && l.details[key]) || '' });
      });
      b.append(el('tr', {}, (set.order || ['number', 'item', 'tax', 'quantity', 'price', 'total', 'off']).map(function (k) { return cell[k]; })));
    });
    if (!lines.length) b.append(el('tr', {}, [el('td', { colSpan: b.closest('table').tHead.rows[0].cells.length, textContent: 'Nothing on this order yet.' })])); mark(); totals();
  }
  var timer; $('o-q').addEventListener('input', function () {
    clearTimeout(timer); var q = $('o-q').value.trim(); if (q.length < 2) { $('o-pick').hidden = true; return; }
    timer = setTimeout(function () { send(set.find, { q: q, branch_id: branch() }).then(function (j) {
      if ($('o-q').value.trim() !== q) return; var w = $('o-pick'); w.textContent = ''; w.hidden = false; if (!j.rows.length) w.textContent = 'Nothing with that name. Use "Add a new model".';
      j.rows.forEach(function (r) { var x = el('button', { type: 'button', className: 'btn soft', style: 'margin:0 8px 8px 0', textContent: r.name + ' · ' + r.stock + ' in stock' }); x.addEventListener('click', function () { put(r); draw(); w.hidden = true; $('o-q').value = ''; $('o-q').focus(); }); w.append(x); });
    }).catch(function (e) { bad(e.message); }); }, 250);
  });
  $('o-new').addEventListener('click', function () { $('o-nf').hidden = !$('o-nf').hidden; if (!$('o-nf').hidden) $('n-model').focus(); });
  $('o-nf').addEventListener('submit', function (e) { e.preventDefault(); send(set.item, Object.fromEntries(new FormData($('o-nf')))).then(function (j) { bad(''); j.rows.forEach(function (r) { delete r.typed; put(r); }); $('n-model').value = $('n-capacity').value = $('n-grade').value = $('n-colour').value = ''; $('o-nf').hidden = true; draw(); }).catch(function (x) { bad(x.message); }); });
  $('o-filel').addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $('o-file').click(); } });
  $('o-file').addEventListener('change', function () { if (!$('o-file').files[0]) return; var f = new FormData(); f.append('file', $('o-file').files[0]); send(set.file, f).then(function (j) { bad(''); j.rows.forEach(put); draw(); }).catch(function (x) { bad(x.message); }).finally(function () { $('o-file').value = ''; }); });
  ['o-d', 'o-dt'].forEach(function (i) { $(i).addEventListener('input', function () { dirty = true; totals(); }); });
  function who() { var m = /#(\d+)$/.exec($('o-c').value.trim()); return m ? Number(m[1]) : null; }
  $('o-c').addEventListener('change', function () { var c = who(); if (c && set.uses[c] && !cur.code()) cur.set(set.uses[c]); });
  $('o-save').addEventListener('click', function () {
    var b = $('o-save'); if (!who()) { bad('Choose the customer from the list.'); $('o-c').focus(); return; } if (!cur.ok()) { bad('Type the rate.'); $('o-rate').focus(); return; } if (lines.some(function (l) { return l.p === null || l.p !== l.p; })) { bad('Type a price for every item.'); return; } b.disabled = true;
    send(set.save, { request_key: set.key, branch_id: branch(), customer_id: who(), ordered_on: $('o-on').value, sale_type: $('o-t').value, note: $('o-n').value, currency: cur.code() || null, rate: cur.rate() || null, discount: $('o-d').value, discount_type: $('o-dt').value, lines: lines.map(function (l) { return { i: l.i, q: l.q, p: (l.p / 100).toFixed(2), t: tax.length ? l.t : null }; }) })
      .then(function (j) { dirty = false; location = j.url; }).catch(function (e) { bad(e.message); b.disabled = false; });
  });
  window.addEventListener('beforeunload', function (e) { if (dirty) e.preventDefault(); });
  mark(); draw();
})();
