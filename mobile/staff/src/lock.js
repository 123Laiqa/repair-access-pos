// The staging-locked build talks to exactly one https origin, fixed at build time. Nothing at run time can change it:
// there is no address field, saved addresses from an older install are ignored, and a request or response for any
// other origin (a live POS address, a redirect elsewhere) is refused. Pure functions, so they can be tested in Node.
export function origin(url) {
  const m = /^(https?):\/\/([^/?#@]+)(?:[/?#]|$)/i.exec(String(url || ''));
  return m ? (m[1] + '://' + m[2]).toLowerCase() : null;
}

/** The address requests go to: the locked origin, or (pilot build) what the person saved or typed. */
export function effectiveServer({ locked, lockedServer, saved }) {
  if (locked) {
    const o = origin(lockedServer);
    if (!o || !o.startsWith('https://') || o !== String(lockedServer).toLowerCase()) throw new Error('This staging build has no valid POS address.');
    return o;
  }
  return saved || lockedServer || '';
}

/** Throws unless url is on the allowed origin. Used before every request and on every response. */
export function assertSameOrigin(url, allowed) {
  const a = origin(allowed), u = origin(url);
  if (!a || !u || a !== u) {
    const e = new Error('This test app only works with its staging POS. The request was stopped.');
    e.refused = true;
    throw e;
  }
}
