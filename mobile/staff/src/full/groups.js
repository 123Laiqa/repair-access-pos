// The menu's groups, used by the front end for review and by the connected app.
export const GROUPS = [['desk', 'Orders and customers', 'cart'], ['appr', 'Approvals', 'tick'], ['app', 'Your customer app', 'phone'], ['sales', 'Sales and till', 'cart'], ['repairs', 'Repairs', 'tool'], ['prices', 'Prices', 'tag'], ['stock', 'Stock and buying', 'box'], ['cust', 'Customers', 'user'],
  ['reports', 'Reports', 'bars'], ['conn', 'Connectors', 'plug'], ['mkt', 'Marketing', 'horn'], ['msg', 'Messages', 'chat'], ['web', 'Website and delivery', 'globe'], ['staff', 'Staff', 'team'],
  ['cat', 'Catalogue', 'grid'], ['trade', 'Trade', 'swap'], ['whole', 'Wholesale', 'truck'], ['corp', 'Company repairs', 'case'], ['set', 'Settings', 'gear'], ['acc', 'Account and help', 'help']];
export const groupName = k => (GROUPS.find(g => g[0] === k) || [0, 'Home'])[1];
