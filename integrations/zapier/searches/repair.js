'use strict';

const { base } = require('../lib');

module.exports = {
  key: 'find_repair',
  noun: 'Repair',
  display: { label: 'Find Repair', description: 'Finds a repair by its reference (RA-R123) or tracking reference.' },
  operation: {
    inputFields: [{ key: 'reference', label: 'Repair reference', required: true }],
    perform: async (z, bundle) =>
      (await z.request({ url: `${base(bundle)}/repairs`, params: { reference: bundle.inputData.reference } })).data,
    sample: { id: 512, reference: 'RA-R512', tracking_reference: 'iphone-13-repair-1a2b3c4d', status: 'ready', device: 'Apple iPhone 13',
      branch_id: 1, quote_pence: 8999, due_date: '2026-12-18', customer_id: 1042 },
  },
};
