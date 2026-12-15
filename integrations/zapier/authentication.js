'use strict';

const { base } = require('./lib');

module.exports = {
  type: 'custom',
  fields: [
    { key: 'pos_url', label: 'Your POS address', required: true, type: 'string',
      helpText: 'The address you sign in to the POS at, for example https://pos.yourshop.co.uk' },
    { key: 'api_key', label: 'Zapier API key', required: true, type: 'password',
      helpText: 'In the POS, go to Integrations, make a new key and choose one of the Zapier options. It starts with ra122_.' },
  ],
  test: async (z, bundle) => (await z.request({ url: `${base(bundle)}/me` })).data,
  connectionLabel: '{{shop}}',
};
