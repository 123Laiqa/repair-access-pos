'use strict';
const { contextBridge, ipcRenderer } = require('electron');
// Only the local till screen gets these calls; the POS web pages get nothing. The page has no Node access.
if (location.protocol === 'file:') {
  const call = name => (...args) => ipcRenderer.invoke('till:' + name, ...args);
  contextBridge.exposeInMainWorld('till', {
    status: call('status'), setup: call('setup'), claim: call('claim'), staff: call('staff'), signIn: call('signIn'), signOut: call('signOut'),
    catalogue: call('catalogue'), sale: call('sale'), repair: call('repair'), history: call('history'), sync: call('sync'), openPos: call('openPos'),
    printers: call('printers'), deviceSettings: call('deviceSettings'), saveDeviceSettings: call('saveDeviceSettings'),
    testPrint: call('testPrint'), testDrawer: call('testDrawer'),
  });
} else {
  // POS pages from the till's own POS address get a few narrow calls: tell the till a sale finished (it then prints
  // and opens the drawer as set on this computer) print the label sheet on screen,
  // press Stop, and (on the This computer page only) see and update the app's version. The main process checks the
  // page's address again; nothing else of the computer is reachable.
  contextBridge.exposeInMainWorld('raTill', {
    saleCompleted: sale => ipcRenderer.invoke('device:saleCompleted', sale),
    printLabels: () => ipcRenderer.invoke('device:printLabels'),
    computer: () => ipcRenderer.invoke('computer:now'), stop: () => ipcRenderer.invoke('computer:stop'),
    // Screen help: which till this is, and "ask the POS now". Neither can start or allow anything.
    which: () => ipcRenderer.invoke('computer:which'), wake: () => ipcRenderer.invoke('computer:wake'),
    checkUpdate: () => ipcRenderer.invoke('computer:check'), installUpdate: () => ipcRenderer.invoke('computer:install'),
  });
}
