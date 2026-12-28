/* The phone pages in another language. Same rules as app/Services/Phones/Words.php: # is a number, {} is anything else. It only changes what is shown. */
(function () {
  'use strict';
  var set = window.raWords; if (!set) return;
  var W = new Map(Object.entries(set.words)), NUM = '#?£?\\d[\\d,]*(?:\\.\\d+)?%?', num = new RegExp(NUM, 'g'), rules = [], day = '(?:(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun)[a-z]* )?\\d{1,2} (?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*(?: \\d{2,4})?(?:,? \\d{1,2}:\\d{2})?', days = new RegExp('^' + day + '(?: to ' + day + ')?$'), esc = /[.*+?^${}()|[\]\\\/]/g;
  W.forEach(function (v, k) { if (k.indexOf('{}') < 0) return; rules.push([new RegExp('^' + k.split(/(\{\}|#)/).map(function (p) { return p === '{}' ? '([\\s\\S]*?)' : p === '#' ? '(' + NUM + ')' : p.replace(esc, '\\$&'); }).join('') + '$'), k.match(/\{\}|#/g), v]); });
  function fill(v, n, a) { return v.replace(/\{\}|#/g, function (m) { return (m === '#' ? n : a).shift(); }); }
  function find(s, deep) {
    if (W.has(s)) return W.get(s);
    if (days.test(s)) return s.replace(/([A-Z][a-z]{2})[a-z]*/g, function (m, a) { return set.months[a] || m; }).replace(' to ', ' a ');
    var n = s.match(num), k = n && s.replace(num, '#'); if (n && W.has(k)) return fill(W.get(k), n, []);
    if (!deep) return null;
    for (var i = 0; i < rules.length; i++) { var m = rules[i][0].exec(s); if (!m) continue; var ns = [], as = []; rules[i][1].forEach(function (o, j) { if (o === '#') ns.push(m[j + 1]); else as.push(say(m[j + 1], false)); }); return fill(rules[i][2], ns, as); }
    return s.indexOf(' · ') < 0 ? null : s.split(' · ').map(function (p) { return say(p, true); }).join(' · ');
  }
  function say(s, deep) { if (!/[A-Za-z]{2}/.test(s)) return s; var m = /^(\s*)([\s\S]*?)(\s*)$/.exec(s), t = find(m[2].replace(/\s+/g, ' '), deep !== false); return t === null ? s : m[1] + t + m[3]; }
  function text(n) {
    var p = n.parentElement; if (!p || /^(SCRIPT|STYLE|TEXTAREA|CODE)$/.test(p.tagName) || !p.closest(set.where) || p.closest('[data-as-is]')) return;
    var t = say(n.nodeValue); if (t === n.nodeValue) return;
    if (p.tagName === 'OPTION' && !p.hasAttribute('value')) p.setAttribute('value', p.value); // the form still sends the English
    n.nodeValue = t;
  }
  function attrs(e) { if (e.matches(set.where + ',' + set.where.split(',').map(function (w) { return w + ' *'; }).join(',')) && !e.closest('[data-as-is]')) ['placeholder', 'aria-label', 'title'].forEach(function (a) { var v = e.getAttribute(a); if (v) { var t = say(v); if (t !== v) e.setAttribute(a, t); } }); }
  function walk(n) { if (n.nodeType === 3) return text(n); if (n.nodeType !== 1) return; attrs(n); var w = document.createTreeWalker(n, 5), x; while ((x = w.nextNode())) x.nodeType === 3 ? text(x) : attrs(x); }
  new MutationObserver(function (l) { l.forEach(function (m) { if (m.type === 'childList') m.addedNodes.forEach(walk); else if (m.type === 'characterData') text(m.target); else attrs(m.target); }); }).observe(document.documentElement, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['placeholder', 'aria-label', 'title'] });
  ['confirm', 'alert'].forEach(function (f) { var was = window[f].bind(window); window[f] = function (s) { return was(say(String(s))); }; });
  if (set.where === 'body') document.documentElement.lang = set.lang;
})();
