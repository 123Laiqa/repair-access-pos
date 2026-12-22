// Browser copy, used only to test the screens: the test decides the answer. No payment is possible here.
export async function pay(d) { if (!globalThis.__testPay) throw new Error('Paying works in the phone app only.'); return globalThis.__testPay(d); }
