'use strict';
const { contextBridge, ipcRenderer } = require('electron');
// Only the local till screen gets these calls; the POS web pages get nothing. The page has no Node access.
if (location.protocol === 'file:') {
  const call = name => (...args) => ipcRenderer.invoke('till:' + name, ...args);
  contextBridge.exposeInMainWorld('till', {
    status: call('status'), setup: call('setup'), claim: call('claim'), staff: call('staff'), signIn: call('signIn'), signOut: call('signOut'),
    catalogue: call('catalogue'), sale: call('sale'), repair: call('repair'), history: call('history'), sync: call('sync'), openPos: call('openPos'),
  });
}
