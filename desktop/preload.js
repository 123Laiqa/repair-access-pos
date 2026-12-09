'use strict';
const { contextBridge, ipcRenderer } = require('electron');
// Only these calls reach the till client; the page gets no Node access.
contextBridge.exposeInMainWorld('till', {
  status: () => ipcRenderer.invoke('till:status'),
  enrol: name => ipcRenderer.invoke('till:enrol', name),
  claim: () => ipcRenderer.invoke('till:claim'),
  catalogue: () => ipcRenderer.invoke('till:catalogue'),
  sale: (staff, lines, tendered) => ipcRenderer.invoke('till:sale', staff, lines, tendered),
  repair: (staff, intake) => ipcRenderer.invoke('till:repair', staff, intake),
  retry: () => ipcRenderer.invoke('till:retry'),
});
