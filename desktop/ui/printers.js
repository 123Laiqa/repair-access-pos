'use strict';
const $ = id => document.getElementById(id);
const say = (msg, bad) => { const b = $('banner'); b.textContent = msg; b.hidden = false; b.className = 'banner' + (bad ? ' error' : ''); };
async function load() {
  const [list, s] = await Promise.all([till.printers(), till.deviceSettings()]);
  for (const id of ['receipt', 'label']) {
    const sel = $(id); sel.innerHTML = '';
    sel.append(new Option('None', ''));
    for (const p of list) sel.append(new Option(p.displayName || p.name, p.name));
  }
  $('enabled').checked = s.enabled; $('receipt').value = s.receiptPrinter; $('label').value = s.labelPrinter;
  $('autoReceipt').checked = s.autoReceipt; $('autoDrawer').checked = s.autoDrawer; $('pin').value = String(s.drawerPin);
}
const current = () => ({ enabled: $('enabled').checked, receiptPrinter: $('receipt').value, labelPrinter: $('label').value,
  autoReceipt: $('autoReceipt').checked, autoDrawer: $('autoDrawer').checked, drawerPin: Number($('pin').value) });
$('save').onclick = async () => { await till.saveDeviceSettings(current()); say('Saved.'); };
$('testReceipt').onclick = async () => { try { await till.testPrint(current().receiptPrinter); say('Test receipt sent.'); } catch (e) { say(e.message, true); } };
$('testDrawer').onclick = async () => { try { await till.testDrawer(current().receiptPrinter, current().drawerPin); say('Drawer signal sent.'); } catch (e) { say(e.message, true); } };
$('back').onclick = () => till.openPos();
load().catch(e => say(e.message, true));
