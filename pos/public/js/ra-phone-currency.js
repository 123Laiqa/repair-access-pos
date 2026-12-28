/* Currency and rate boxes, and the same whole-number sums the server uses. */
window.raCurrency = function (id, changed) {
  'use strict';
  var pick = document.getElementById(id + '-cur'), box = document.getElementById(id + '-rate'), wrap = document.getElementById(id + '-ratew');
  if (!pick) return { code: function () { return ''; }, rate: function () { return ''; }, ok: function () { return true; }, gbp: function (m) { return m; }, own: function (p) { return p; }, money: function (m) { return say(m, '£'); }, set: function () {} };
  var last = JSON.parse(pick.dataset.rates || '{}');
  function say(m, sign) { return (m < 0 ? '-' : '') + sign + (Math.abs(m) / 100).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function micro() { var m = /^(\d{1,5})(?:\.(\d{1,6}))?$/.exec(box.value.replace(/[,\s]/g, '')); var n = m ? Number(m[1]) * 1000000 + Number(((m[2] || '') + '000000').slice(0, 6)) : 0; return n >= 1000 ? BigInt(n) : 0n; }
  var me = {
    code: function () { return pick.value; }, rate: function () { return pick.value ? box.value.trim() : ''; }, ok: function () { return !pick.value || micro() > 0n; },
    // This currency to pence, and pence to this currency, to the nearest penny or cent.
    gbp: function (m) { if (!pick.value || m === null || m !== m) return m; var r = micro(); return r ? Number((2n * BigInt(m) * 1000000n + r) / (2n * r)) : NaN; },
    own: function (p) { if (!pick.value || p === null || p !== p) return p; return Number((BigInt(p) * micro() + 500000n) / 1000000n); },
    money: function (m) { return say(m, pick.value ? pick.selectedOptions[0].dataset.sign : '£'); },
    set: function (c) { if (pick.value === c) return; pick.value = c; show(); }
  };
  function show() { wrap.hidden = !pick.value; box.required = !!pick.value; if (pick.value) box.value = last[pick.value] || ''; if (changed) changed(true); }
  pick.addEventListener('change', show); box.addEventListener('change', function () { if (pick.value) last[pick.value] = box.value; if (changed) changed(false); });
  if (pick.value) { box.required = true; if (box.value) last[pick.value] = box.value; }
  return me;
};
