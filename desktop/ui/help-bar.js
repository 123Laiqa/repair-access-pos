'use strict';
const $ = i => document.getElementById(i), name = window.help.info.name; let paused = false;
const show = () => { $('who').textContent = paused ? 'Paused. ' + name + " can't see your screen" : name + ' from Repair Access can see your screen'; $('who').title = $('who').textContent; $('pause').textContent = paused ? 'Carry on' : 'Pause'; document.body.classList.toggle('paused', paused); };
window.help.onNow(s => { if (s.paused !== paused) { paused = s.paused; show(); } $('left').textContent = Math.floor(s.left / 60) + ':' + String(s.left % 60).padStart(2, '0') + ' left'; });
$('pause').onclick = () => window.help.bar(paused ? 'resume' : 'pause'); $('stop').onclick = () => window.help.bar('stop'); show();
