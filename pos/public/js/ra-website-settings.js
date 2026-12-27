/* Website settings: ? help that opens on hover, focus or tap, email chips, and the WhatsApp link made from a number. */
(function () {
  // ---- ? help: kept inside the screen on a phone ----
  document.querySelectorAll('.ws-q').forEach(function (q) {
    var b = q.querySelector('button'), p = q.querySelector('.ws-pop');
    function show(on) {
      q.classList.toggle('on', on);
      if (!on) return;
      p.style.left = '0'; p.style.width = Math.min(280, innerWidth - 24) + 'px';
      var r = p.getBoundingClientRect(), over = r.right - (document.documentElement.clientWidth - 12);
      if (over > 0) p.style.left = -over + 'px';
    }
    q.addEventListener('mouseenter', function () { show(true); });
    q.addEventListener('mouseleave', function () { show(false); });
    b.addEventListener('focus', function () { show(true); });
    b.addEventListener('blur', function () { show(false); });
    b.addEventListener('click', function () { show(true); });
    b.addEventListener('keydown', function (e) { if (e.key === 'Escape') show(false); });
  });

  // ---- booking copy emails: a comma, Enter or Tab turns each address into a chip. The real field keeps the list. ----
  document.querySelectorAll('textarea[data-email-chips]').forEach(function (t) {
    var max = +t.dataset.emailChips || 10, list = [];
    var box = document.createElement('div'), input = document.createElement('input'), say = document.createElement('p');
    box.className = 'ws-chips'; say.className = 'muted'; say.setAttribute('role', 'status');
    input.type = 'text'; input.inputMode = 'email'; input.autocomplete = 'off'; input.id = t.id + '-add';
    input.setAttribute('aria-label', t.getAttribute('aria-label') || 'Add an email address');
    input.placeholder = 'name@example.com';
    box.appendChild(input); t.hidden = true; t.after(box, say);
    var label = document.querySelector('label[for="' + t.id + '"]'); if (label) label.htmlFor = input.id;
    function good(e) { return /^[^\s@,;<>]+@[^\s@,;<>]+\.[^\s@,;<>]{2,}$/.test(e); }
    function draw() {
      box.querySelectorAll('.ws-chip').forEach(function (c) { c.remove(); });
      list.forEach(function (e, i) {
        var c = document.createElement('span'), x = document.createElement('button');
        c.className = 'ws-chip' + (good(e) ? '' : ' bad'); c.appendChild(document.createTextNode(e));
        x.type = 'button'; x.textContent = '×'; x.setAttribute('aria-label', 'Remove ' + e);
        x.addEventListener('click', function () { list.splice(i, 1); draw(); input.focus(); });
        c.appendChild(x); box.insertBefore(c, input);
      });
      t.value = list.join('\n');
      var bad = list.filter(function (e) { return !good(e); });
      say.textContent = bad.length ? 'Check this address: ' + bad.join(', ') : list.length > max ? 'Up to ' + max + ' addresses. Remove ' + (list.length - max) + '.' : '';
    }
    function add(text) {
      String(text).split(/[\s,;]+/).forEach(function (e) {
        e = e.trim().toLowerCase(); if (e && list.indexOf(e) < 0) list.push(e);
      });
      draw();
    }
    input.addEventListener('input', function () { if (/[\s,;]/.test(input.value)) { var v = input.value; input.value = ''; add(v); } });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); if (input.value.trim()) { add(input.value); input.value = ''; } }
      else if (e.key === 'Tab' && input.value.trim()) { add(input.value); input.value = ''; }
      else if (e.key === 'Backspace' && !input.value && list.length) { list.pop(); draw(); }
    });
    function rest() { if (input.value.trim()) { add(input.value); input.value = ''; } }
    input.addEventListener('blur', rest);
    if (t.form) t.form.addEventListener('submit', rest);
    box.addEventListener('click', function (e) { if (e.target === box) input.focus(); });
    add(t.value);
  });

  // ---- WhatsApp: show the link the number makes. The server makes the real one the same way. ----
  var n = document.getElementById('whatsapp_number'), out = document.getElementById('whatsapp-link');
  if (n && out) {
    var kept = out.innerHTML;
    var make = function () {
      var raw = n.value.trim(); if (!raw) { out.innerHTML = kept; return; }
      if (raw === n.defaultValue) { out.innerHTML = kept; return; }
      var plus = raw.charAt(0) === '+', d = raw.replace(/\D/g, '');
      if (d.slice(0, 2) === '00') d = d.slice(2); else if (!plus && d.charAt(0) === '0') d = '44' + d.slice(1);
      if (d.slice(0, 3) === '440') d = '44' + d.slice(3);
      out.textContent = /^[1-9]\d{8,14}$/.test(d) ? 'Your link: https://wa.me/' + d : 'Enter the whole number, like 07700 900123.';
    };
    n.addEventListener('input', make); make();
  }
})();
