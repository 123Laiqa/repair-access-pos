/* Bulk sale: a scanned list with one price per model or per phone. The server works out every total again before saving. */
(function () {
  'use strict';
  var set = JSON.parse(document.getElementById('s-set').textContent), $ = function (id) { return document.getElementById(id); };
  var lines = [], hasTax = Object.keys(set.taxes).length > 0, busy = false, queue = [];
  function el(t, props, kids) { var e = document.createElement(t); Object.keys(props || {}).forEach(function (k) { if (k in e && k !== 'list') e[k] = props[k]; else e.setAttribute(k, props[k]); }); (kids || []).forEach(function (c) { if (c !== null) e.append(c); }); return e; }
  // Whole pennies only. Empty = nothing typed, NaN = not a price.
  function pence(s) { s = String(s).replace(/[£,\s]/g, ''); if (s === '') return null; var m = /^(\d{1,7})(?:\.(\d{1,2}))?$/.exec(s); return m ? Number(m[1]) * 100 + Number(((m[2] || '') + '00').slice(0, 2)) : NaN; }
  function plain(p) { return (p / 100).toFixed(2); }
  function money(p) { return (p < 0 ? '-' : '') + '£' + (Math.abs(p) / 100).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function bad(box, text) { box.textContent = text; box.hidden = !text; }
  function customer() { var m = /#(\d+)$/.exec($('s-c').value.trim()); return m ? Number(m[1]) : null; }
  function post(url, data) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': set.csrf }, body: JSON.stringify(data) }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0][0]) || j.message || 'That did not work. Check the connection and try again.'); return j; });
    });
  }
  function goods() { return lines.reduce(function (t, l) { return t + (l.p || 0) * l.q; }, 0); }
  function due() {
    var g = goods(), d = $('d-disc').value.trim(), off = 0;
    if (d) { if ($('d-kind').value === 'percent') { off = /^\d{1,2}(\.\d{1,2})?$/.test(d) ? Math.floor((g * Math.round(Number(d) * 100) + 5000) / 10000) : NaN; } else off = pence(d); }
    var c = pence($('d-ch').value); return g - off + (c || 0) + (c !== c ? NaN : 0);
  }
  function foot() { $('s-total').textContent = money(goods()); var n = lines.reduce(function (t, l) { return t + l.q; }, 0); $('s-count').textContent = n + (n === 1 ? ' item' : ' items'); $('s-go').disabled = !lines.length; }
  function price(value, label, save) {
    var i = el('input', { className: 'bs-in', inputMode: 'decimal', value: value === null ? '' : plain(value) }); i.setAttribute('aria-label', label);
    i.addEventListener('change', function () { var p = pence(i.value); if (p !== p || p === null) { i.style.borderColor = '#d64545'; save(null); } else save(p); });
    i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); i.blur(); $('s-q').focus(); } }); return i;
  }
  function draw() {
    var groups = {}, body = $('s-models'), list = $('s-items'); body.textContent = ''; list.textContent = '';
    lines.forEach(function (l) { (groups[l.name] = groups[l.name] || []).push(l); });
    Object.keys(groups).forEach(function (name, n) {
      var g = groups[name], same = g.every(function (l) { return l.p === g[0].p; }), q = g.reduce(function (t, l) { return t + l.q; }, 0), sum = g.reduce(function (t, l) { return t + (l.p || 0) * l.q; }, 0);
      var box = price(same ? g[0].p : null, 'Price for every ' + name, function (p) { if (p !== null) { g.forEach(function (l) { l.p = p; l.typed = true; }); draw(); } });
      if (!same) box.placeholder = 'Mixed';
      body.append(el('tr', {}, [el('td', { textContent: n + 1 }), el('td', { className: 'bs-model', textContent: name }), el('td', { className: 'ph-num', textContent: q }), el('td', { className: 'ph-num' }, [box]), el('td', { className: 'ph-num', textContent: money(sum) })]));
    });
    lines.slice().reverse().forEach(function (l) {
      var qty = l.s ? '1' : el('input', { className: 'bs-in', type: 'number', min: 1, max: l.max, value: l.q, style: 'width:80px' });
      if (!l.s) { qty.setAttribute('aria-label', 'Quantity of ' + l.name); qty.addEventListener('change', function () { l.q = Math.max(1, Math.min(l.max, parseInt(qty.value, 10) || 1)); draw(); }); }
      var tax = null;
      if (hasTax) { tax = el('select', { style: 'width:130px' }, Object.keys(set.taxes).map(function (k) { return el('option', { value: k, textContent: set.taxes[k], selected: k === l.tax }); })); tax.setAttribute('aria-label', 'VAT for ' + (l.s || l.name)); tax.addEventListener('change', function () { l.tax = tax.value; }); }
      var off = el('button', { type: 'button', className: 'btn soft', textContent: 'Remove' }); off.setAttribute('aria-label', 'Remove ' + (l.s || l.name)); off.addEventListener('click', function () { lines.splice(lines.indexOf(l), 1); draw(); });
      var detail = l.s ? l.name + (l.detail ? ' · ' + l.detail : '') : l.name;
      list.append(el('tr', {}, [el('td', { textContent: l.s || '' }), el('td', {}, [detail, l.wait ? el('div', { className: 'tiny', textContent: 'Margin VAT not confirmed yet' }) : null]), el('td', { textContent: l.info }), el('td', { className: 'ph-num bs-cost', textContent: l.cost === null ? 'Not known' : money(l.cost) }), hasTax ? el('td', {}, [tax]) : null, el('td', { className: 'ph-num' }, [qty]), el('td', { className: 'ph-num' }, [price(l.p, 'Price of ' + (l.s || l.name), function (p) { l.p = p; draw(); })]), el('td', {}, [off])]));
    });
    if (!lines.length) { body.append(el('tr', {}, [el('td', { colSpan: 5, textContent: 'Nothing scanned yet.' })])); list.append(el('tr', {}, [el('td', { colSpan: 8, textContent: 'Your list shows here.' })])); }
    foot();
  }
  function put(r) {
    var there = lines.find(function (l) { return r.s ? l.s === r.s : !l.s && l.i === r.i; });
    if (there) { if (r.s) return r.s + ' is already on this sale.'; there.q = Math.min(there.max, there.q + 1); return ''; }
    if (lines.length >= set.max) return 'One sale can hold up to ' + set.max + ' lines.';
    // The price already typed for this model is used for the next one too.
    var same = lines.filter(function (l) { return l.name === r.name && l.typed; })[0];
    lines.push({ s: r.s || null, i: r.i, name: r.name, detail: r.detail, info: r.info, p: same ? same.p : r.p, q: 1, cost: r.cost, tax: r.tax, max: r.max || 1, wait: r.wait }); return '';
  }
  function next() {
    if (busy || !queue.length) return; busy = true; var q = queue.shift();
    post(set.find, { q: q, branch_id: set.branch, customer_id: customer() }).then(function (j) {
      var no = j.bad.slice(); $('s-pick').hidden = true;
      if (j.pick && j.rows.length) {
        $('s-pick').textContent = ''; $('s-pick').hidden = false;
        j.rows.forEach(function (r) { var b = el('button', { type: 'button', className: 'btn soft', style: 'margin:0 8px 8px 0', textContent: r.name + ' · ' + money(r.p) + ' · ' + r.max + ' in stock' }); b.addEventListener('click', function () { bad($('s-bad'), put(r)); draw(); $('s-pick').hidden = true; $('s-q').focus(); }); $('s-pick').append(b); });
      } else if (j.pick && !no.length) no.push('Nothing in stock with that name.');
      else j.rows.forEach(function (r) { var w = put(r); if (w) no.push(w); });
      bad($('s-bad'), no.join('\n')); draw();
    }).catch(function (e) { bad($('s-bad'), q.length < 60 ? q + ': ' + e.message : e.message); }).finally(function () { busy = false; next(); });
  }
  function add(q) { q = q.trim(); if (!q) return; queue.push(q); next(); }
  function scan() { add($('s-q').value); $('s-q').value = ''; $('s-q').focus(); }
  $('s-add').addEventListener('click', scan); $('s-q').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); scan(); } });
  $('s-manyb').addEventListener('click', function () { add($('s-many').value); $('s-many').value = ''; });
  if ($('s-b')) $('s-b').addEventListener('change', function () { if (lines.length && !confirm('Change branch and clear this list?')) { $('s-b').value = set.branch; return; } lines = []; location = set.page + '?branch=' + $('s-b').value; });
  window.addEventListener('beforeunload', function (e) { if (lines.length) e.preventDefault(); });
  function how() { return document.querySelector('[name=pay]:checked').value; }
  function sums() {
    var t = due(), h = how(); $('d-goods').textContent = money(goods()); $('d-due').textContent = t === t ? money(t) : 'Check the amounts';
    document.querySelectorAll('[data-pay]').forEach(function (f) { f.hidden = !(h === 'split' || (h === 'cash' && f.dataset.pay === 'cash')); });
    var got = 0; if (h === 'split') ['cash', 'card', 'bank'].forEach(function (k) { got += pence($('d-' + k).value) || 0; }); else if (h === 'cash') got = pence($('d-cash').value) || t; else got = h === 'account' ? 0 : t;
    var left = t - got; $('d-leftn').textContent = left > 0 ? 'Left on their account' : 'Change'; $('d-left').textContent = left === left ? money(Math.abs(left)) : '';
  }
  $('s-go').addEventListener('click', function () {
    if (lines.some(function (l) { return l.p === null; })) { bad($('s-bad'), 'Type a price for every item.'); return; }
    var c = customer(); if ($('s-c').value.trim() && !c) { bad($('s-bad'), 'Pick the customer from the list, or clear the box.'); $('s-c').focus(); return; }
    bad($('s-bad'), ''); bad($('d-bad'), ''); $('d-vatw').hidden = !lines.some(function (l) { return hasTax && l.tax === 'reverse'; }); if (c && !$('d-vat').value && set.vat[c]) $('d-vat').value = set.vat[c]; sums(); $('s-d').showModal();
  });
  $('d-back').addEventListener('click', function () { $('s-d').close(); });
  $('s-d').addEventListener('input', sums); $('s-d').addEventListener('change', sums);
  $('d-save').addEventListener('click', function () {
    var t = due(), b = $('d-save'); if (t !== t) { bad($('d-bad'), 'Type amounts like 12 or 12.50.'); return; }
    b.disabled = true; bad($('d-bad'), '');
    post(set.save, { token: set.token, branch_id: set.branch, customer_id: customer(), sale_type: $('s-t').value, note: $('s-n').value, lines: lines.map(function (l) { return { s: l.s, i: l.i, q: l.q, p: plain(l.p), t: hasTax ? l.tax : null }; }),
      discount: $('d-disc').value, discount_type: $('d-kind').value, charge: $('d-ch').value, charge_name: $('d-chn').value, customer_vat: $('d-vat').value, pay: how(), cash: $('d-cash').value, card: $('d-card').value, bank: $('d-bank').value, expect: t })
      .then(function (j) { lines = []; location = j.url; }).catch(function (e) { bad($('d-bad'), e.message); b.disabled = false; });
  });
  draw(); $('s-q').focus();
  var from = sessionStorage.getItem('ra-phones-sell'); if (from) { sessionStorage.removeItem('ra-phones-sell'); add(from); }
})();
