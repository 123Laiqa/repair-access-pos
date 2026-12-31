'use strict';
const { contextBridge, ipcRenderer } = require('electron');
// Only the Allow box and the red bar get this. The main process checks which of the two is speaking.
if (location.protocol === 'file:') contextBridge.exposeInMainWorld('help', {
  info: JSON.parse(new URLSearchParams(location.search).get('info') || '{}'),
  answer: a => ipcRenderer.send('help:answer', { allow: a.allow === true, what: String(a.what || '') }),
  bar: word => ipcRenderer.send('help:bar', String(word)),
  onNow: f => ipcRenderer.on('help:now', (_e, s) => f({ left: Number(s.left), paused: !!s.paused })),
});
