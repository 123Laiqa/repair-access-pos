'use strict';

const { base } = require('../lib');

module.exports = {
  key: 'create_customer',
  noun: 'Customer',
  display: { label: 'Create Customer', description: 'Adds a customer to the POS, or finds the one that already has this email or phone.' },
  operation: {
    inputFields: [
      { key: 'name', label: 'Name', required: true },
      { key: 'email', label: 'Email' },
      { key: 'phone', label: 'Phone', helpText: 'Give an email, a phone number, or both.' },
    ],
    perform: async (z, bundle) => {
      const { name, email, phone } = bundle.inputData;
      return (await z.request({ url: `${base(bundle)}/customers`, method: 'POST', body: { name, email, phone } })).data;
    },
    sample: { id: 1042, created: true },
  },
};
