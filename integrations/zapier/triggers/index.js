'use strict';

const { base } = require('../lib');

const customer = { id: 1042, name: 'Sam Sample', phone: '07700 900123', email: 'sam@example.com' };
const repair = { id: 512, reference: 'iphone-13-repair-1a2b3c4d', branch_id: 1, status: 'ready', device: 'Apple iPhone 13',
  quote_pence: 8999, due_date: '2026-12-18', created_at: '2026-12-15T10:00:00+00:00' };

// One REST hook trigger per event. Zapier adds a webhook in the POS when the Zap is switched on and removes it when switched off.
const hookTrigger = ({ key, event, noun, label, description, data }) => ({
  key,
  noun,
  display: { label, description },
  operation: {
    type: 'hook',
    performSubscribe: async (z, bundle) =>
      (await z.request({ url: `${base(bundle)}/hooks`, method: 'POST', body: { event, target_url: bundle.targetUrl } })).data,
    performUnsubscribe: async (z, bundle) =>
      (await z.request({ url: `${base(bundle)}/hooks/${encodeURIComponent(bundle.subscribeData.id)}`, method: 'DELETE' })).data,
    perform: (z, bundle) => [bundle.cleanedRequest],
    performList: async (z, bundle) => (await z.request({ url: `${base(bundle)}/samples/${event}` })).data,
    sample: { id: `${event}:1`, event, shop_id: 7, sent_at: '2026-12-15T10:05:00+00:00', data },
  },
});

module.exports = [
  hookTrigger({ key: 'new_customer', event: 'customer.created', noun: 'Customer', label: 'New Customer',
    description: 'Triggers when a customer is added in the POS.', data: { created_at: '2026-12-15T10:00:00+00:00', customer } }),
  hookTrigger({ key: 'new_repair', event: 'repair.created', noun: 'Repair', label: 'New Repair',
    description: 'Triggers when a repair is booked in.', data: { repair, customer } }),
  hookTrigger({ key: 'repair_status_changed', event: 'repair.status_changed', noun: 'Repair', label: 'Repair Status Changed',
    description: 'Triggers when a repair moves to a new status, for example ready to collect.',
    data: { repair, from_status: 'in_progress', to_status: 'ready', changed_at: '2026-12-15T15:30:00+00:00', customer } }),
  hookTrigger({ key: 'sale_completed', event: 'sale.completed', noun: 'Sale', label: 'Sale Completed',
    description: 'Triggers when a sale is completed at the till.',
    data: { sale: { id: 2201, branch_id: 1, total_pence: 1200, vat_pence: 200, payment_method: 'card', created_at: '2026-12-15T11:00:00+00:00',
      lines: [{ sku: 'CASE-1', product_name: 'Clear case', quantity: 1, unit_pence: 1200, line_pence: 1200, vat_pence: 200 }] }, customer } }),
];
