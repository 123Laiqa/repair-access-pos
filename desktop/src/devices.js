'use strict';
// Till hardware on Windows and macOS (19 Dec call): receipt and label printers and the cash drawer.
//
// - Receipts and labels print silently to the printer chosen for this till, through the normal printer driver, so any
//   Windows or Mac printer works, Brother and DYMO label printers included (their own drivers do the work).
// - The cash drawer opens with the standard ESC/POS pulse sent raw to the receipt printer the drawer is plugged into.
//   Windows: raw bytes go through the print spooler (winspool via PowerShell, nothing to install).
//   macOS: CUPS `lp -o raw`.
// Everything here is off until the till's own "Printers" settings are filled in and the POS switch is on.
const { execFile } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

/** ESC p m t1 t2: pulse drawer pin 2 (m=0) or pin 5 (m=1), 50 ms on, 500 ms off. */
function drawerBytes(pin = 2) {
  return Buffer.from([0x1b, 0x70, pin === 5 ? 1 : 0, 25, 250]);
}

/** Printer names come from the OS list, but are still checked before they reach a command line. */
function safePrinterName(name) {
  const n = String(name || '');
  if (!n || n.length > 200 || /["'`$\r\n\0]/.test(n)) throw new Error('Choose a printer from the list.');
  return n;
}

/** PowerShell script that sends a file's bytes to a Windows printer as RAW through winspool. */
function windowsRawScript(printer, file) {
  const p = safePrinterName(printer).replace(/'/g, "''");
  const f = String(file).replace(/'/g, "''");
  return [
    "$ErrorActionPreference='Stop'",
    'Add-Type -TypeDefinition @"',
    'using System; using System.Runtime.InteropServices;',
    'public static class RaRaw {',
    '  [StructLayout(LayoutKind.Sequential, CharSet=CharSet.Unicode)] public class DOCINFO { public string pDocName; public string pOutputFile; public string pDatatype; }',
    '  [DllImport("winspool.drv", CharSet=CharSet.Unicode, SetLastError=true)] public static extern bool OpenPrinter(string n, out IntPtr h, IntPtr d);',
    '  [DllImport("winspool.drv", SetLastError=true)] public static extern bool ClosePrinter(IntPtr h);',
    '  [DllImport("winspool.drv", CharSet=CharSet.Unicode, SetLastError=true)] public static extern int StartDocPrinter(IntPtr h, int l, DOCINFO d);',
    '  [DllImport("winspool.drv", SetLastError=true)] public static extern bool EndDocPrinter(IntPtr h);',
    '  [DllImport("winspool.drv", SetLastError=true)] public static extern bool StartPagePrinter(IntPtr h);',
    '  [DllImport("winspool.drv", SetLastError=true)] public static extern bool EndPagePrinter(IntPtr h);',
    '  [DllImport("winspool.drv", SetLastError=true)] public static extern bool WritePrinter(IntPtr h, byte[] b, int c, out int w);',
    '  public static void Send(string printer, byte[] bytes) {',
    '    IntPtr h; if (!OpenPrinter(printer, out h, IntPtr.Zero)) throw new Exception("Printer not found");',
    '    try { var d = new DOCINFO { pDocName = "Repair Access", pDatatype = "RAW" };',
    '      if (StartDocPrinter(h, 1, d) == 0) throw new Exception("Printer refused the job");',
    '      StartPagePrinter(h); int w; WritePrinter(h, bytes, bytes.Length, out w); EndPagePrinter(h); EndDocPrinter(h);',
    '    } finally { ClosePrinter(h); } } }',
    '"@',
    `[RaRaw]::Send('${p}', [System.IO.File]::ReadAllBytes('${f}'))`,
  ].join('\n');
}

/** The command that sends raw bytes on this platform: [program, args]. */
function rawCommand(platform, printer, file) {
  if (platform === 'win32') {
    return ['powershell.exe', ['-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-Command', windowsRawScript(printer, file)]];
  }
  return ['lp', ['-d', safePrinterName(printer), '-o', 'raw', file]];
}

function run(cmd, args) {
  return new Promise((resolve, reject) => execFile(cmd, args, { timeout: 20000, windowsHide: true },
    (err, _out, stderr) => (err ? reject(new Error((stderr || err.message || 'Printing failed').toString().slice(0, 200))) : resolve(true))));
}

/** Send raw bytes (ESC/POS, ZPL, TSPL) to a printer by name. */
async function printRaw(printer, bytes, platform = process.platform) {
  const file = path.join(os.tmpdir(), 'ra-raw-' + process.pid + '-' + Date.now() + '.bin');
  fs.writeFileSync(file, Buffer.from(bytes), { mode: 0o600 });
  try {
    const [cmd, args] = rawCommand(platform, printer, file);
    return await run(cmd, args);
  } finally { fs.rmSync(file, { force: true }); }
}

/** What a page from the POS may ask for. Anything else is refused. */
const DEFAULTS = { enabled: false, receiptPrinter: '', labelPrinter: '', autoReceipt: false, autoDrawer: false, drawerPin: 2 };
function normaliseSettings(s) {
  const o = Object.assign({}, DEFAULTS, s || {});
  return { enabled: !!o.enabled, receiptPrinter: String(o.receiptPrinter || '').slice(0, 200), labelPrinter: String(o.labelPrinter || '').slice(0, 200),
    autoReceipt: !!o.autoReceipt, autoDrawer: !!o.autoDrawer, drawerPin: Number(o.drawerPin) === 5 ? 5 : 2 };
}

/** After a sale: which actions this till takes. Pure, so it can be tested. */
function afterSale(settings, sale) {
  const s = normaliseSettings(settings);
  if (!s.enabled || !sale) return [];
  const out = [];
  if (s.autoReceipt && s.receiptPrinter && /^\/pos\/sales\/\d+$/.test(String(sale.receipt_path || ''))) out.push({ action: 'printUrl', path: sale.receipt_path, printer: s.receiptPrinter });
  if (s.autoDrawer && s.receiptPrinter && sale.cash === true) out.push({ action: 'drawer', printer: s.receiptPrinter, pin: s.drawerPin });
  return out;
}

module.exports = { drawerBytes, safePrinterName, windowsRawScript, rawCommand, printRaw, normaliseSettings, afterSale, DEFAULTS };
