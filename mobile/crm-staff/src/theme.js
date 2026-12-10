// Same palette as the Soft Access CRM web app (public/css/crm.css).
export const c = {
  brand: '#4f46e5', brandDark: '#4338ca', dark: '#0f172a', ink: '#1f2937', muted: '#64748b', sky: '#eef2ff', sky2: '#f8fafc',
  stroke: '#e2e8f0', paper: '#ffffff', bg: '#f6f7fb', ok: '#047857', okBg: '#ecfdf5', warn: '#b45309', warnBg: '#fffbeb', bad: '#b91c1c', badBg: '#fef2f2', side: '#111827',
};
export const card = { backgroundColor: c.paper, borderColor: c.stroke, borderWidth: 1, borderRadius: 14, padding: 16, marginBottom: 12 };
export const when = iso => {
  if (!iso) return '—';
  const d = new Date(iso), now = new Date();
  const same = d.toDateString() === now.toDateString();
  const t = d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
  return same ? 'Today ' + t : d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) + ' ' + t;
};
