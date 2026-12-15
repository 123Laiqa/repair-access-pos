'use strict';

const { version } = require('./package.json');
const authentication = require('./authentication');
const { addApiKey, handleErrors } = require('./lib');
const triggers = require('./triggers');
const createCustomer = require('./creates/customer');
const findRepair = require('./searches/repair');

let platformVersion;
try { platformVersion = require('zapier-platform-core').version; } catch (e) { platformVersion = undefined; } // only installed when pushing to Zapier

module.exports = {
  version,
  platformVersion,
  authentication,
  beforeRequest: [addApiKey],
  afterResponse: [handleErrors],
  triggers: Object.fromEntries(triggers.map((t) => [t.key, t])),
  creates: { [createCustomer.key]: createCustomer },
  searches: { [findRepair.key]: findRepair },
};
