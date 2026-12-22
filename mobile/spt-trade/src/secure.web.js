// Browser copy, used only to test the screens: nothing is kept after the page closes.
const m = {};
export const get = async k => m[k] || null;
export const set = async (k, v) => { m[k] = v; };
export const del = async k => { delete m[k]; };
