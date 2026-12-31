'use strict';
const $ = i => document.getElementById(i), info = window.help.info;
$('name').textContent = info.name;
[{ id: 'window', name: 'The POS window' }, ...info.screens].forEach((s, i) => {
  const l = document.createElement('label'), r = document.createElement('input'); l.className = 'pick'; r.type = 'radio'; r.name = 'what'; r.value = s.id; r.checked = i === 0; l.append(r, s.name); $('picks').append(l);
});
$('me').textContent = info.may ? 'Signed in here as ' + info.me + '.' : (info.me ? info.me + ' is signed in here. ' : '') + "Only the owner or a manager can allow this. Press Don't allow, sign in as one of them, then ask again.";
$('me').classList.toggle('no', !info.may);
// The box can open while somebody is typing: a key meant for the POS must never be a yes.
$('no').focus();
let ready = false; setTimeout(() => { ready = true; $('yes').disabled = !info.may; }, 1200);
$('yes').onclick = () => window.help.answer({ allow: true, what: document.querySelector('[name=what]:checked').value });
$('no').onclick = e => { if (ready || e.detail) window.help.answer({ allow: false }); }; // a barcode scanner's Enter is not an answer either
