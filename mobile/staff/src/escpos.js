// Printer commands for the admin phone app (One-go list 5). Pure functions that return bytes, so they run and are
// tested without a printer. Receipts use ESC/POS, which most 58 mm and 80 mm receipt printers understand (Epson,
// Star in ESC/POS mode, Xprinter, Munbyn, Netum). Labels use the two common label languages: ZPL (Zebra) and TSPL
// (TSC, Xprinter label, Munbyn label). Brother and DYMO need their own SDKs and are not covered here yet.

const ESC = 0x1b, GS = 0x1d, LF = 0x0a;

// Receipt printers use code page 858 (PC858) for the £ sign; everything else is plain ASCII.
function text(s) {
  const out = [];
  for (const ch of String(s ?? '')) {
    if (ch === '£') out.push(0x9c);
    else if (ch === '€') out.push(0xd5);
    else { const code = ch.charCodeAt(0); out.push(code >= 0x20 && code < 0x7f ? code : 0x3f); }
  }
  return out;
}

const pad = (left, right, width) => {
  const l = String(left), r = String(right);
  const space = width - l.length - r.length;
  return space >= 1 ? l + ' '.repeat(space) + r : l.slice(0, Math.max(0, width - r.length - 1)) + ' ' + r;
};
export const money = p => '£' + (Number(p || 0) / 100).toFixed(2);

/**
 * A sale receipt. width is characters per line: 32 for 58 mm paper, 48 for 80 mm.
 * receipt = { shop, address, lines: [{ name, qty, total_pence }], total_pence, paid: [{ method, pence }], change_pence, ref, at, footer }
 */
export function receipt(r, { width = 32, cut = true, drawer = false } = {}) {
  const b = [ESC, 0x40, ESC, 0x74, 19]; // initialise, code page 858
  const line = s => { b.push(...text(s), LF); };
  const center = on => b.push(ESC, 0x61, on ? 1 : 0);
  const bold = on => b.push(ESC, 0x45, on ? 1 : 0);
  const big = on => b.push(GS, 0x21, on ? 0x11 : 0x00);
  center(true); bold(true); big(true); line(r.shop || ''); big(false); bold(false);
  for (const a of String(r.address || '').split('\n').filter(Boolean)) line(a);
  center(false); line('-'.repeat(width));
  for (const l of r.lines || []) {
    const name = (l.qty > 1 ? l.qty + ' x ' : '') + l.name;
    line(pad(name.slice(0, width - 10), money(l.total_pence), width));
  }
  line('-'.repeat(width));
  bold(true); line(pad('TOTAL', money(r.total_pence), width)); bold(false);
  for (const p of r.paid || []) line(pad(p.method, money(p.pence), width));
  if (r.change_pence) line(pad('Change', money(r.change_pence), width));
  b.push(LF); center(true);
  if (r.ref) line(r.ref);
  if (r.at) line(r.at);
  if (r.footer) line(r.footer);
  center(false); b.push(LF, LF, LF);
  if (drawer) b.push(ESC, 0x70, 0, 25, 250); // kick the cash drawer on pin 2
  if (cut) b.push(GS, 0x56, 0x42, 0); // feed and partial cut
  return Uint8Array.from(b);
}

/** A repair ticket for the counter: job number, device, fault and the customer's first name. */
export function repairTicket(t, opts = {}) {
  return receipt({ shop: t.shop, lines: [], total_pence: t.quote_pence || 0, ref: t.ref,
    address: [t.device, 'Fault: ' + (t.fault || ''), t.customer ? 'For: ' + t.customer : ''].filter(Boolean).join('\n'),
    at: t.at, footer: t.footer || 'Keep this ticket to collect your device.' }, { ...opts, drawer: false });
}

const clean = s => String(s ?? '').replace(/[\^~\\"]/g, ' ').slice(0, 60);

/** Zebra ZPL barcode label (default 50 x 25 mm at 203 dpi). label = { name, price_pence, barcode, sku } */
export function zplLabel(l, { widthDots = 400, heightDots = 200, copies = 1 } = {}) {
  const code = clean(l.barcode || l.sku);
  return ['^XA', '^CI28', `^PW${widthDots}`, `^LL${heightDots}`,
    `^FO20,15^A0N,28,28^FB${widthDots - 40},1,0,L^FD${clean(l.name)}^FS`,
    `^FO20,50^A0N,34,34^FD${money(l.price_pence)}^FS`,
    code ? `^FO20,95^BY2^BCN,70,Y,N,N^FD${code}^FS` : '',
    `^PQ${Math.max(1, copies | 0)}`, '^XZ'].filter(Boolean).join('\n');
}

/** TSPL barcode label for TSC-style label printers (sizes in mm). */
export function tsplLabel(l, { widthMm = 50, heightMm = 25, copies = 1 } = {}) {
  const code = clean(l.barcode || l.sku).replace(/,/g, ' ');
  return [`SIZE ${widthMm} mm,${heightMm} mm`, 'GAP 2 mm,0 mm', 'DIRECTION 1', 'CLS',
    `TEXT 16,12,"2",0,1,1,"${clean(l.name).replace(/,/g, ' ')}"`,
    `TEXT 16,44,"3",0,1,1,"${money(l.price_pence).replace('£', 'GBP ')}"`,
    code ? `BARCODE 16,84,"128",60,1,0,2,2,"${code}"` : '',
    `PRINT ${Math.max(1, copies | 0)},1`].filter(Boolean).join('\r\n') + '\r\n';
}

/** Printer models tested against these formats are listed in the README; others using the same language should work. */
export const LANGUAGES = { escpos: 'Receipt printers (ESC/POS)', zpl: 'Zebra labels (ZPL)', tspl: 'TSC/Xprinter labels (TSPL)' };
