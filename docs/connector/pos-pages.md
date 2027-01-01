# Every POS page and save, and what an assistant can do with it

Made with `php artisan ra:connector-pages`. Every save still passes the POS's own checks: role, branch, plugin and shop.

| | How many |
|---|---|
| Page, 1 look | 623 |
| Page, 1 look, link only | 21 |
| Page, 4 person only | 42 |
| Page, not part of the signed-in POS | 20 |
| Save, 1 no question | 32 |
| Save, 1 no question, link only | 5 |
| Save, 2 yes in the chat | 49 |
| Save, 3 tap | 744 |
| Save, 3 tap, link only | 24 |
| Save, 4 person only | 114 |
| Save, not part of the signed-in POS | 10 |

## Saves

| Save | Group | Can Claude do it |
|---|---|---|
| `POST /pos/academy` | 3 tap | Yes |
| `DELETE /pos/academy/{id}` | 3 tap | Yes |
| `POST /pos/academy/{id}/done` | 3 tap | Yes |
| `POST /pos/account/sounds` | 3 tap | Yes |
| `DELETE /pos/accounts/entry/{id}` | 3 tap | Yes |
| `POST /pos/accounts/import` | 3 tap | Yes |
| `POST /pos/accounts/import/check` | 3 tap | Gives the link: it needs a file |
| `DELETE /pos/accounts/money/{id}` | 3 tap | Yes |
| `POST /pos/accounts/money/{id}/email` | 3 tap | Yes |
| `POST /pos/accounts/money/{id}/whatsapp` | 3 tap | Yes |
| `POST /pos/accounts/monthly` | 3 tap | Yes |
| `POST /pos/accounts/monthly/enter` | 3 tap | Yes |
| `DELETE /pos/accounts/monthly/{id}` | 3 tap | Yes |
| `POST /pos/accounts/new` | 3 tap | Yes |
| `POST /pos/accounts/sales/{id}/email` | 3 tap | Yes |
| `POST /pos/accounts/sales/{id}/group` | 3 tap | Yes |
| `POST /pos/accounts/sales/{id}/whatsapp` | 3 tap | Yes |
| `POST /pos/accounts/wording` | 3 tap | Yes |
| `POST /pos/accounts/{id}` | 3 tap | Yes |
| `POST /pos/accounts/{id}/entry` | 3 tap | Yes |
| `POST /pos/accounts/{id}/merge` | 3 tap | Yes |
| `POST /pos/accounts/{id}/money` | 3 tap | Yes |
| `POST /pos/accounts/{id}/remove` | 3 tap | Yes |
| `POST /pos/accounts/{id}/use` | 3 tap | Yes |
| `POST /pos/active-branch` | 3 tap | Yes |
| `POST /pos/agent/cards/{id}` | 4 person only | No, on purpose |
| `POST /pos/agent/file` | 4 person only | No, on purpose |
| `POST /pos/agent/files/{id}` | 4 person only | No, on purpose |
| `POST /pos/agent/jobs/{id}` | 4 person only | No, on purpose |
| `POST /pos/agent/messages` | 4 person only | No, on purpose |
| `POST /pos/agent/messages/step` | 4 person only | No, on purpose |
| `POST /pos/agent/payment` | 4 person only | No, on purpose |
| `POST /pos/agent/stock/{id}` | 4 person only | No, on purpose |
| `POST /pos/agent/task` | 4 person only | No, on purpose |
| `POST /pos/agent/usage` | 4 person only | No, on purpose |
| `POST /pos/agent/view` | 4 person only | No, on purpose |
| `POST /pos/ai-feature-chat` | 3 tap | Yes |
| `POST /pos/ai-feature-chat/{job}/apply` | 3 tap | Yes |
| `POST /pos/aircall` | 3 tap | Yes |
| `POST /pos/aircall/{action}` | 3 tap | Yes |
| `POST /pos/app-management/spt/copy-to-pos/{step}` | 4 person only | No, on purpose |
| `POST /pos/app-management/spt/do/{action}/{id}` | 3 tap | Yes |
| `POST /pos/app-management/spt/sync/{step}` | 4 person only | No, on purpose |
| `POST /pos/app-management/spt/website/{step}` | 4 person only | No, on purpose |
| `POST /pos/appointments/blocked` | 3 tap | Yes |
| `POST /pos/appointments/blocked/{id}/remove` | 3 tap | Yes |
| `POST /pos/appointments/cap` | 3 tap | Yes |
| `POST /pos/appointments/reminders` | 3 tap | Yes |
| `POST /pos/billing/bank` | 4 person only | No, on purpose |
| `POST /pos/billing/bank/{id}/cancel` | 4 person only | No, on purpose |
| `POST /pos/billing/direct-debit` | 4 person only | No, on purpose |
| `POST /pos/billing/how-you-pay` | 4 person only | No, on purpose |
| `POST /pos/billing/{id}/pay` | 4 person only | No, on purpose |
| `POST /pos/bought-devices/seller-id-settings` | 4 person only | No, on purpose |
| `DELETE /pos/bought-devices/{intake}/seller` | 4 person only | No, on purpose |
| `POST /pos/bought-devices/{intake}/seller/link` | 4 person only | No, on purpose |
| `POST /pos/bought-devices/{intake}/seller/told` | 4 person only | No, on purpose |
| `POST /pos/bought-devices/{intake}/seller/{kind}` | 4 person only | No, on purpose |
| `POST /pos/branch-tax-settings` | 3 tap | Yes |
| `POST /pos/branches` | 3 tap | Yes |
| `PATCH /pos/branches/{branchId}` | 3 tap | Yes |
| `DELETE /pos/branches/{branchId}` | 3 tap | Yes |
| `DELETE /pos/branches/{branchId}/permanent` | 3 tap | Yes |
| `PATCH /pos/branches/{branchId}/restore` | 3 tap | Yes |
| `PATCH /pos/branches/{branchId}/toggle` | 3 tap | Yes |
| `POST /pos/browser-assist` | 4 person only | No, on purpose |
| `POST /pos/browser-assist/settings` | 4 person only | No, on purpose |
| `POST /pos/browser-assist/{id}/command` | 4 person only | No, on purpose |
| `POST /pos/browser-assist/{id}/end` | 4 person only | No, on purpose |
| `POST /pos/business-services/approvals/{asset}/versions/{version}` | 3 tap | Yes |
| `POST /pos/business-services/requests` | 3 tap | Yes |
| `POST /pos/business-services/requests/{ref}/replies` | 3 tap | Yes |
| `POST /pos/c/pay/{token}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `POST /pos/c/quote/{token}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `POST /pos/c/reviews/stop/{customer}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `POST /pos/catalog-manager/accessories/manage` | 2 yes in the chat | Yes |
| `PATCH /pos/catalog-manager/accessories/manage/{id}` | 2 yes in the chat | Yes |
| `POST /pos/catalog-manager/accessories/{id}/junk` | 3 tap | Yes |
| `DELETE /pos/catalog-manager/accessories/{id}/permanent` | 3 tap | Yes |
| `POST /pos/catalog-manager/accessories/{id}/restore` | 3 tap | Yes |
| `POST /pos/catalog-manager/accessories/{productId}/compatibility` | 3 tap | Yes |
| `POST /pos/catalog-manager/brands` | 3 tap | Yes |
| `POST /pos/catalog-manager/buy` | 2 yes in the chat | Yes |
| `PATCH /pos/catalog-manager/buy/{id}` | 2 yes in the chat | Yes |
| `PATCH /pos/catalog-manager/buy/{id}/archive` | 3 tap | Yes |
| `POST /pos/catalog-manager/buy/{id}/junk` | 3 tap | Yes |
| `DELETE /pos/catalog-manager/buy/{id}/permanent` | 3 tap | Yes |
| `POST /pos/catalog-manager/buy/{id}/restore` | 3 tap | Yes |
| `POST /pos/catalog-manager/categories/bulk-restore` | 3 tap | Yes |
| `POST /pos/catalog-manager/categories/{id}/junk` | 3 tap | Yes |
| `DELETE /pos/catalog-manager/categories/{id}/permanent` | 3 tap | Yes |
| `POST /pos/catalog-manager/categories/{id}/restore` | 3 tap | Yes |
| `POST /pos/catalog-manager/images/{kind}/{id}` | 3 tap | Gives the link: it needs a file |
| `DELETE /pos/catalog-manager/images/{kind}/{id}` | 3 tap | Yes |
| `POST /pos/catalog-manager/models` | 3 tap | Yes |
| `POST /pos/catalog-manager/order-setting` | 3 tap | Yes |
| `POST /pos/catalog-manager/repair-quotations/apply` | 3 tap | Gives the link: it needs a file |
| `PATCH /pos/catalog-manager/repair-quotations/models/{id}` | 3 tap | Yes |
| `POST /pos/catalog-manager/repair-quotations/offers` | 3 tap | Yes |
| `DELETE /pos/catalog-manager/repair-quotations/offers/{id}` | 3 tap | Yes |
| `PATCH /pos/catalog-manager/repair-quotations/offers/{id}` | 3 tap | Yes |
| `POST /pos/catalog-manager/repair-quotations/preview` | 1 no question | Gives the link: it needs a file |
| `POST /pos/catalog-manager/repair-type-names` | 3 tap | Yes |
| `POST /pos/catalog-manager/repairs/{id}/junk` | 3 tap | Yes |
| `DELETE /pos/catalog-manager/repairs/{id}/permanent` | 3 tap | Yes |
| `POST /pos/catalog-manager/repairs/{id}/restore` | 3 tap | Yes |
| `PATCH /pos/catalog-manager/repairs/{id}/website` | 3 tap | Yes |
| `POST /pos/catalog-manager/sell` | 2 yes in the chat | Yes |
| `POST /pos/catalog-manager/sell/conditions` | 3 tap | Yes |
| `POST /pos/catalog-manager/sell/conditions/conflicts/{key}/resolve` | 3 tap | Yes |
| `POST /pos/catalog-manager/sell/conditions/review-keys` | 3 tap | Yes |
| `POST /pos/catalog-manager/sell/conditions/unmatched/{id}` | 3 tap | Yes |
| `PATCH /pos/catalog-manager/sell/conditions/{id}` | 3 tap | Yes |
| `POST /pos/catalog-manager/sell/conditions/{id}/archive` | 3 tap | Yes |
| `PATCH /pos/catalog-manager/sell/{id}` | 2 yes in the chat | Yes |
| `POST /pos/catalog-manager/sell/{id}/junk` | 3 tap | Yes |
| `DELETE /pos/catalog-manager/sell/{id}/permanent` | 3 tap | Yes |
| `POST /pos/catalog-manager/sell/{id}/restore` | 3 tap | Yes |
| `POST /pos/catalog-manager/series` | 3 tap | Yes |
| `POST /pos/catalog-manager/series-setting` | 3 tap | Yes |
| `POST /pos/catalog-manager/types` | 3 tap | Yes |
| `DELETE /pos/catalog-manager/{kind}/{id}` | 3 tap | Yes |
| `POST /pos/catalog/buy-intakes` | 3 tap | Yes |
| `POST /pos/catalog/buy-intakes/{id}/release` | 3 tap | Yes |
| `POST /pos/catalog/categories` | 3 tap | Yes |
| `PATCH /pos/catalog/categories/{id}` | 3 tap | Yes |
| `DELETE /pos/catalog/categories/{id}` | 3 tap | Yes |
| `POST /pos/catalog/devices` | 3 tap | Yes |
| `PATCH /pos/catalog/devices/{id}` | 3 tap | Yes |
| `DELETE /pos/catalog/devices/{id}` | 3 tap | Yes |
| `POST /pos/catalog/products` | 2 yes in the chat | Yes |
| `PATCH /pos/catalog/products/{id}` | 2 yes in the chat | Yes |
| `DELETE /pos/catalog/products/{id}` | 3 tap | Yes |
| `POST /pos/catalog/repairs` | 3 tap | Yes |
| `PATCH /pos/catalog/repairs/{id}` | 3 tap | Yes |
| `DELETE /pos/catalog/repairs/{id}` | 3 tap | Yes |
| `POST /pos/catalogue/files/{kind}/apply` | 3 tap | Yes |
| `POST /pos/catalogue/files/{kind}/columns` | 1 no question | Gives the link: it needs a file |
| `POST /pos/catalogue/files/{kind}/preview` | 1 no question | Yes |
| `POST /pos/change-person` | 4 person only | No, on purpose |
| `POST /pos/checkout` | 3 tap | Yes |
| `POST /pos/checkout/amount-due` | 1 no question | Yes |
| `POST /pos/checkout/bulk-lines` | 3 tap | Yes |
| `POST /pos/checkout/drafts` | 1 no question | Yes |
| `POST /pos/checkout/drafts/{id}/discard` | 3 tap | Yes |
| `POST /pos/checkout/extras` | 3 tap | Yes |
| `POST /pos/checkout/imei-check` | 1 no question | Yes |
| `POST /pos/checkout/jobs/{extra}` | 3 tap | Yes |
| `POST /pos/checkout/phone-prices` | 1 no question | Yes |
| `POST /pos/checkout/quick-items/{item}` | 3 tap | Yes |
| `DELETE /pos/checkout/quick-items/{item}` | 3 tap | Yes |
| `POST /pos/commissions/rules` | 3 tap | Yes |
| `POST /pos/commissions/rules/{rule}/end` | 3 tap | Yes |
| `POST /pos/connected-apps/allow` | 4 person only | No, on purpose |
| `POST /pos/connected-apps/switch` | 4 person only | No, on purpose |
| `POST /pos/connected-apps/yes/{ref}` | 4 person only | No, on purpose |
| `POST /pos/connected-apps/{id}/disconnect` | 4 person only | No, on purpose |
| `POST /pos/corporate/accounts` | 3 tap | Yes |
| `POST /pos/corporate/accounts/{id}/batches` | 3 tap | Yes |
| `POST /pos/corporate/accounts/{id}/contracts` | 3 tap | Yes |
| `POST /pos/corporate/accounts/{id}/credit` | 3 tap | Yes |
| `POST /pos/corporate/accounts/{id}/credit/payments` | 3 tap | Yes |
| `POST /pos/corporate/accounts/{id}/sites` | 3 tap | Yes |
| `POST /pos/corporate/batches/{id}/billing-draft` | 3 tap | Yes |
| `POST /pos/corporate/batches/{id}/billing-review` | 3 tap | Yes |
| `POST /pos/corporate/batches/{id}/closeout` | 3 tap | Yes |
| `POST /pos/corporate/batches/{id}/custody` | 3 tap | Yes |
| `POST /pos/corporate/batches/{id}/devices/{deviceId}` | 3 tap | Yes |
| `POST /pos/corporate/batches/{id}/invoice-preparation` | 3 tap | Yes |
| `POST /pos/corporate/finance-register/{id}/handover` | 3 tap | Yes |
| `POST /pos/corporate/followups` | 3 tap | Yes |
| `POST /pos/corporate/followups/{id}/complete` | 3 tap | Yes |
| `POST /pos/corporate/reminders/settings` | 3 tap | Yes |
| `POST /pos/corporate/reminders/{id}/ack` | 3 tap | Yes |
| `POST /pos/credit-accounts` | 3 tap | Yes |
| `POST /pos/credit-accounts/{customer}` | 3 tap | Yes |
| `POST /pos/credit-accounts/{customer}/payments` | 3 tap | Yes |
| `POST /pos/customer-app` | 3 tap | Yes |
| `POST /pos/customer-app/items` | 3 tap | Yes |
| `POST /pos/customer-app/submit` | 3 tap | Yes |
| `POST /pos/customer-complaint-notifications/read` | 1 no question | Yes |
| `POST /pos/customer-complaints` | 3 tap | Yes |
| `POST /pos/customer-complaints/{id}/action` | 3 tap | Yes |
| `POST /pos/customer-devices` | 2 yes in the chat | Yes |
| `PATCH /pos/customer-devices/{id}` | 3 tap | Yes |
| `POST /pos/customer-devices/{id}/toggle` | 3 tap | Yes |
| `POST /pos/customer-displays/pair` | 3 tap | Yes |
| `POST /pos/customer-displays/signatures` | 3 tap | Yes |
| `POST /pos/customer-displays/signatures/{id}/cancel` | 3 tap | Yes |
| `POST /pos/customer-displays/{id}/revoke` | 3 tap | Yes |
| `POST /pos/customer-groups` | 3 tap | Yes |
| `POST /pos/customer-groups/assign` | 3 tap | Yes |
| `POST /pos/customer-groups/{id}` | 3 tap | Yes |
| `POST /pos/customer-records/review` | 3 tap | Yes |
| `PATCH /pos/customer-records/review` | 3 tap | Yes |
| `POST /pos/customer-records/{id}/consent` | 3 tap | Yes |
| `POST /pos/customer-service-access/{userId}` | 4 person only | No, on purpose |
| `POST /pos/customer-support/{id}/reply` | 3 tap | Yes |
| `POST /pos/customers` | 2 yes in the chat | Yes |
| `POST /pos/customers/merge` | 3 tap | Yes |
| `POST /pos/customers/sources` | 3 tap | Yes |
| `POST /pos/customers/sources/{key}` | 3 tap | Yes |
| `POST /pos/customers/{customer}/erase` | 4 person only | No, on purpose |
| `POST /pos/customers/{customer}/notify-prefs` | 3 tap | Yes |
| `POST /pos/customers/{customer}/price-list` | 3 tap | Yes |
| `PATCH /pos/customers/{id}` | 2 yes in the chat | Yes |
| `POST /pos/damaged-stock` | 3 tap | Yes |
| `POST /pos/damaged-stock/update` | 3 tap | Yes |
| `POST /pos/dashboard/layout` | 1 no question | Yes |
| `POST /pos/dashboard/targets` | 3 tap | Yes |
| `POST /pos/device-checks` | 3 tap | Yes |
| `POST /pos/device-checks/format` | 3 tap | Yes |
| `POST /pos/device-pricing/apply` | 3 tap | Yes |
| `POST /pos/device-pricing/manual` | 3 tap | Yes |
| `POST /pos/device-pricing/preview` | 1 no question | Yes |
| `POST /pos/device-pricing/rules` | 3 tap | Yes |
| `POST /pos/device-pricing/rules/{id}/run` | 3 tap | Yes |
| `POST /pos/device-pricing/rules/{id}/toggle` | 3 tap | Yes |
| `POST /pos/device-pricing/runs/{id}/undo` | 3 tap | Yes |
| `POST /pos/devices/approve` | 4 person only | No, on purpose |
| `POST /pos/devices/outbox/{id}/review` | 4 person only | No, on purpose |
| `POST /pos/devices/pins/{user}/clear` | 4 person only | No, on purpose |
| `POST /pos/devices/settings` | 4 person only | No, on purpose |
| `POST /pos/devices/{id}/revoke` | 4 person only | No, on purpose |
| `POST /pos/diagnostics/preview` | 1 no question | Yes |
| `POST /pos/diagnostics/{id}/attach` | 3 tap | Yes |
| `POST /pos/diagnostics/{id}/discard` | 3 tap | Yes |
| `POST /pos/discounts/giveaways` | 3 tap | Yes |
| `POST /pos/discounts/giveaways/{giveaway}` | 3 tap | Yes |
| `POST /pos/discounts/giveaways/{giveaway}/clear-entries` | 3 tap | Yes |
| `POST /pos/discounts/giveaways/{giveaway}/close` | 3 tap | Yes |
| `POST /pos/discounts/giveaways/{giveaway}/draw` | 3 tap | Yes |
| `POST /pos/discounts/giveaways/{giveaway}/open` | 3 tap | Yes |
| `POST /pos/discounts/limits` | 3 tap | Yes |
| `POST /pos/discounts/offers` | 3 tap | Yes |
| `POST /pos/discounts/offers/{offer}/toggle` | 3 tap | Yes |
| `POST /pos/discounts/promos` | 3 tap | Yes |
| `POST /pos/discounts/promos/{promo}/toggle` | 3 tap | Yes |
| `POST /pos/dispatch-cutoffs` | 3 tap | Yes |
| `POST /pos/dispatch-cutoffs/closures` | 3 tap | Yes |
| `POST /pos/dispatch-cutoffs/closures/remove` | 3 tap | Yes |
| `POST /pos/email-reports` | 3 tap | Yes |
| `POST /pos/email/auto-replies` | 3 tap | Yes |
| `POST /pos/email/auto-replies/{id}/live` | 3 tap | Yes |
| `POST /pos/email/auto-replies/{id}/preview` | 1 no question | Yes |
| `POST /pos/email/auto-replies/{id}/toggle` | 3 tap | Yes |
| `POST /pos/email/connect` | 3 tap | Yes |
| `POST /pos/email/new-address` | 3 tap | Yes |
| `POST /pos/email/new-address/{id}/retry` | 3 tap | Yes |
| `POST /pos/email/signature` | 3 tap | Yes |
| `POST /pos/email/templates/copy` | 3 tap | Yes |
| `POST /pos/email/templates/default` | 3 tap | Yes |
| `POST /pos/email/templates/design` | 3 tap | Yes |
| `POST /pos/email/templates/{id}` | 3 tap | Yes |
| `POST /pos/email/{mb}/assign` | 3 tap | Yes |
| `POST /pos/email/{mb}/disconnect` | 3 tap | Yes |
| `POST /pos/email/{mb}/drafts/{draft}/delete` | 3 tap | Yes |
| `POST /pos/email/{mb}/marketing` | 3 tap | Yes |
| `POST /pos/email/{mb}/password` | 4 person only | No, on purpose |
| `POST /pos/email/{mb}/reconnect` | 3 tap | Yes |
| `POST /pos/email/{mb}/send` | 3 tap | Yes |
| `POST /pos/email/{mb}/unassign/{user}` | 3 tap | Yes |
| `POST /pos/estimates` | 2 yes in the chat | Yes |
| `POST /pos/estimates/{id}` | 2 yes in the chat | Yes |
| `POST /pos/estimates/{id}/book` | 2 yes in the chat | Yes |
| `POST /pos/estimates/{id}/status` | 3 tap | Yes |
| `POST /pos/eva/alerts` | 1 no question | Yes |
| `POST /pos/eva/end` | 4 person only | No, on purpose |
| `POST /pos/eva/labels` | 4 person only | No, on purpose |
| `POST /pos/eva/remembers` | 1 no question | Yes |
| `POST /pos/eva/reminders` | 1 no question | Yes |
| `POST /pos/eva/start` | 4 person only | No, on purpose |
| `POST /pos/eva/words` | 4 person only | No, on purpose |
| `POST /pos/expenses` | 3 tap | Yes |
| `POST /pos/expenses/categories/{category}` | 3 tap | Yes |
| `DELETE /pos/expenses/{expense}` | 3 tap | Yes |
| `POST /pos/film/{secret}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `POST /pos/financial/clean-void/{id}/request` | 3 tap | Yes |
| `POST /pos/financial/return-policy` | 3 tap | Yes |
| `POST /pos/financial/void-requests/{id}/cancel` | 3 tap | Yes |
| `POST /pos/first-setup` | 3 tap | Yes |
| `POST /pos/gift-cards` | 3 tap | Yes |
| `POST /pos/gift-cards/{id}/reload` | 3 tap | Yes |
| `POST /pos/gift-cards/{id}/void` | 3 tap | Yes |
| `POST /pos/google-calendar/{branch}/calendar` | 3 tap | Yes |
| `POST /pos/google-calendar/{branch}/connect` | 3 tap | Yes |
| `POST /pos/google-calendar/{branch}/{action}` | 3 tap | Yes |
| `POST /pos/google-drive/changes/{id}` | 3 tap | Yes |
| `POST /pos/google-drive/connect` | 3 tap | Yes |
| `POST /pos/google-drive/disconnect` | 3 tap | Yes |
| `POST /pos/google-drive/photos` | 3 tap | Yes |
| `POST /pos/google-drive/refresh` | 3 tap | Yes |
| `POST /pos/google-drive/sync` | 3 tap | Yes |
| `POST /pos/google/ads-account` | 3 tap | Yes |
| `POST /pos/google/connect/{service}` | 3 tap | Yes |
| `POST /pos/grids/accessories/price` | 2 yes in the chat | Yes |
| `POST /pos/grids/devices/cell` | 2 yes in the chat | Yes |
| `POST /pos/grids/devices/conditions` | 3 tap | Yes |
| `POST /pos/grids/devices/fill` | 2 yes in the chat | Yes |
| `POST /pos/grids/devices/price` | 2 yes in the chat | Yes |
| `POST /pos/grids/repairs/buy` | 3 tap | Yes |
| `POST /pos/grids/repairs/cell` | 2 yes in the chat | Yes |
| `POST /pos/grids/repairs/fill` | 2 yes in the chat | Yes |
| `POST /pos/growth/accept` | 3 tap | Yes |
| `POST /pos/growth/review` | 3 tap | Yes |
| `POST /pos/hardware/checks` | 3 tap | Yes |
| `POST /pos/hardware/setup` | 3 tap | Yes |
| `POST /pos/hours/clock` | 2 yes in the chat | Yes |
| `POST /pos/hours/clock-pin` | 3 tap | Gives the link: the person types something private |
| `POST /pos/hours/pay/rates` | 3 tap | Yes |
| `POST /pos/hours/pay/runs` | 3 tap | Yes |
| `DELETE /pos/hours/pay/runs/{run}` | 3 tap | Yes |
| `POST /pos/hours/pay/runs/{run}/lines/{line}/{what}` | 3 tap | Yes |
| `POST /pos/hours/pin` | 3 tap | Gives the link: the person types something private |
| `POST /pos/hours/shift/{shift}` | 3 tap | Yes |
| `DELETE /pos/hours/shift/{shift}` | 3 tap | Yes |
| `POST /pos/integrations/api-keys` | 4 person only | No, on purpose |
| `POST /pos/integrations/api-keys/{key}/revoke` | 4 person only | No, on purpose |
| `POST /pos/integrations/deliveries/{delivery}/retry` | 4 person only | No, on purpose |
| `POST /pos/integrations/webhooks` | 4 person only | No, on purpose |
| `POST /pos/integrations/webhooks/{endpoint}/delete` | 4 person only | No, on purpose |
| `POST /pos/integrations/webhooks/{endpoint}/rotate` | 4 person only | No, on purpose |
| `POST /pos/integrations/webhooks/{endpoint}/test` | 4 person only | No, on purpose |
| `POST /pos/integrations/webhooks/{endpoint}/toggle` | 4 person only | No, on purpose |
| `POST /pos/inventory/adjust` | 3 tap | Yes |
| `POST /pos/inventory/bulk-add/confirm` | 3 tap | Yes |
| `POST /pos/inventory/bulk-add/preview` | 1 no question | Yes |
| `POST /pos/inventory/files/columns` | 1 no question | Gives the link: it needs a file |
| `POST /pos/inventory/files/confirm` | 3 tap | Yes |
| `POST /pos/inventory/files/new-products/columns` | 1 no question | Gives the link: it needs a file |
| `POST /pos/inventory/files/new-products/confirm` | 3 tap | Yes |
| `POST /pos/inventory/files/new-products/preview` | 1 no question | Yes |
| `POST /pos/inventory/files/preview` | 1 no question | Yes |
| `POST /pos/inventory/grid` | 3 tap | Yes |
| `POST /pos/invited-shops` | 3 tap | Yes |
| `POST /pos/invited-shops/alerts` | 3 tap | Yes |
| `POST /pos/invited-shops/alerts/send` | 3 tap | Yes |
| `POST /pos/invited-shops/invites/{id}/cancel` | 3 tap | Yes |
| `POST /pos/invited-shops/invites/{id}/resend` | 3 tap | Yes |
| `POST /pos/invited-shops/orders/{id}/decision` | 3 tap | Yes |
| `POST /pos/invited-shops/{shopId}/offer` | 3 tap | Yes |
| `POST /pos/invited-shops/{shopId}/pos` | 3 tap | Yes |
| `POST /pos/invited-shops/{shopId}/tier` | 3 tap | Yes |
| `POST /pos/job-answers` | 3 tap | Yes |
| `POST /pos/klaviyo` | 3 tap | Yes |
| `POST /pos/klaviyo/{action}` | 3 tap | Yes |
| `POST /pos/labels/presets` | 3 tap | Yes |
| `POST /pos/labels/presets/{id}/delete` | 3 tap | Yes |
| `POST /pos/labels/print` | 3 tap | Yes |
| `POST /pos/layouts` | 3 tap | Yes |
| `POST /pos/layouts/back` | 3 tap | Yes |
| `POST /pos/layouts/try` | 3 tap | Yes |
| `POST /pos/leads` | 2 yes in the chat | Yes |
| `POST /pos/leads/{id}` | 2 yes in the chat | Yes |
| `POST /pos/leads/{id}/notes` | 2 yes in the chat | Yes |
| `POST /pos/live-chat/agent-request` | 3 tap | Yes |
| `POST /pos/live-chat/settings` | 3 tap | Yes |
| `POST /pos/live-chat/{id}/assign` | 3 tap | Yes |
| `POST /pos/live-chat/{id}/eva` | 3 tap | Yes |
| `POST /pos/live-chat/{id}/reply` | 3 tap | Yes |
| `POST /pos/live-chat/{id}/return-to-ai` | 3 tap | Yes |
| `POST /pos/live-chat/{id}/status` | 3 tap | Yes |
| `POST /pos/live-chat/{id}/take-over` | 3 tap | Yes |
| `POST /pos/live-help` | 4 person only | No, on purpose |
| `POST /pos/live-help/{id}/frame` | 4 person only | No, on purpose |
| `POST /pos/live-help/{id}/stop` | 4 person only | No, on purpose |
| `POST /pos/loaner-assets` | 3 tap | Yes |
| `POST /pos/loaner-assets/{asset}/update` | 3 tap | Yes |
| `POST /pos/lock` | 4 person only | No, on purpose |
| `POST /pos/logins/devices` | 4 person only | No, on purpose |
| `POST /pos/logins/devices/{id}/remove` | 4 person only | No, on purpose |
| `POST /pos/logins/open` | 4 person only | No, on purpose |
| `POST /pos/logins/question` | 4 person only | No, on purpose |
| `POST /pos/logins/recover` | 4 person only | No, on purpose |
| `POST /pos/logins/recovery-code` | 4 person only | No, on purpose |
| `POST /pos/logins/save` | 4 person only | No, on purpose |
| `POST /pos/logins/set-up` | 4 person only | No, on purpose |
| `POST /pos/logins/start-again` | 4 person only | No, on purpose |
| `POST /pos/logins/{uid}/delete` | 4 person only | No, on purpose |
| `POST /pos/loyalty/customers/{id}/adjust` | 3 tap | Yes |
| `POST /pos/loyalty/settings` | 3 tap | Yes |
| `POST /pos/mailchimp` | 3 tap | Yes |
| `POST /pos/mailchimp/{action}` | 3 tap | Yes |
| `POST /pos/manage-features/trade-preset` | 3 tap | Yes |
| `POST /pos/manage-features/{feature}` | 3 tap | Yes |
| `POST /pos/margin-evidence` | 3 tap | Yes |
| `POST /pos/margin-evidence/returns/{id}/resale` | 3 tap | Yes |
| `POST /pos/margin-evidence/{id}/review` | 3 tap | Yes |
| `POST /pos/marketing/ads/budget` | 3 tap | Yes |
| `POST /pos/marketing/ads/sync` | 3 tap | Yes |
| `POST /pos/marketing/buyers/{id}` | 3 tap | Yes |
| `POST /pos/marketing/buyers/{id}/book` | 3 tap | Yes |
| `POST /pos/marketing/campaigns` | 3 tap | Yes |
| `POST /pos/marketing/campaigns/ideas` | 3 tap | Yes |
| `POST /pos/marketing/campaigns/{id}/{action}` | 3 tap | Yes |
| `POST /pos/marketing/designs` | 3 tap | Yes |
| `POST /pos/marketing/disconnect/{platform}` | 3 tap | Yes |
| `POST /pos/marketing/ideas/pass` | 3 tap | Yes |
| `POST /pos/marketing/listing/{tab}/{site}` | 3 tap | Yes |
| `POST /pos/marketing/listings` | 3 tap | Yes |
| `POST /pos/marketing/newsletter/campaigns/{id}/resume` | 3 tap | Yes |
| `POST /pos/marketing/newsletter/send` | 3 tap | Yes |
| `POST /pos/marketing/newsletter/subscribers/{id}/unsubscribe` | 3 tap | Yes |
| `POST /pos/marketing/page-help/always` | 3 tap | Yes |
| `POST /pos/marketing/page-help/{id}/answer` | 3 tap | Yes |
| `POST /pos/marketing/page-help/{id}/stop` | 3 tap | Yes |
| `POST /pos/marketing/places` | 3 tap | Yes |
| `POST /pos/marketing/places/{id}` | 3 tap | Yes |
| `POST /pos/marketing/plans` | 3 tap | Yes |
| `POST /pos/marketing/posts` | 3 tap | Yes |
| `POST /pos/marketing/posts/{id}/decide` | 3 tap | Yes |
| `POST /pos/marketing/reminders` | 3 tap | Yes |
| `POST /pos/marketing/reminders/suggestion` | 3 tap | Yes |
| `POST /pos/marketing/review-answer` | 3 tap | Yes |
| `POST /pos/marketing/sell` | 3 tap | Yes |
| `POST /pos/marketing/sell/eva` | 4 person only | No, on purpose |
| `POST /pos/marketing/sell/{id}` | 3 tap | Yes |
| `POST /pos/marketing/sell/{id}/photos` | 3 tap | Yes |
| `POST /pos/marketing/sell/{id}/photos/{photo}/off` | 3 tap | Yes |
| `POST /pos/marketing/shops` | 3 tap | Yes |
| `POST /pos/marketing/shops/{id}` | 3 tap | Yes |
| `POST /pos/marketing/studio` | 3 tap | Yes |
| `POST /pos/marketing/waiting` | 3 tap | Yes |
| `POST /pos/marketing/week/add` | 3 tap | Yes |
| `POST /pos/marketing/week/{id}` | 3 tap | Yes |
| `POST /pos/marketing/week/{id}/photo` | 3 tap | Gives the link: it needs a file |
| `POST /pos/marketing/week/{id}/save` | 3 tap | Yes |
| `POST /pos/marketplaces/{platform}/connect` | 3 tap | Yes |
| `POST /pos/marketplaces/{platform}/disconnect` | 3 tap | Yes |
| `POST /pos/marketplaces/{platform}/listings` | 3 tap | Yes |
| `POST /pos/marketplaces/{platform}/listings/{id}/link` | 3 tap | Yes |
| `POST /pos/marketplaces/{platform}/orders/{id}/accept` | 3 tap | Yes |
| `POST /pos/marketplaces/{platform}/orders/{id}/ship` | 3 tap | Yes |
| `POST /pos/marketplaces/{platform}/reply` | 3 tap | Yes |
| `POST /pos/marketplaces/{platform}/sync` | 3 tap | Yes |
| `POST /pos/master-catalogue/{id}/enable` | 3 tap | Yes |
| `POST /pos/menu/off` | 3 tap | Yes |
| `POST /pos/menu/order` | 3 tap | Yes |
| `POST /pos/menu/reset` | 3 tap | Yes |
| `POST /pos/menu/show` | 3 tap | Yes |
| `POST /pos/menu/sidebar` | 3 tap | Yes |
| `POST /pos/migration/preview` | 4 person only | No, on purpose |
| `POST /pos/move` | 4 person only | No, on purpose |
| `POST /pos/move/agent` | 4 person only | No, on purpose |
| `POST /pos/move/finish` | 4 person only | No, on purpose |
| `POST /pos/move/layout` | 4 person only | No, on purpose |
| `POST /pos/move/share` | 4 person only | No, on purpose |
| `POST /pos/move/unshare` | 4 person only | No, on purpose |
| `POST /pos/my-emails/eva` | 4 person only | No, on purpose |
| `POST /pos/my-emails/samples` | 3 tap | Yes |
| `POST /pos/my-emails/{id}/draft` | 3 tap | Yes |
| `POST /pos/my-emails/{id}/send` | 4 person only | No, on purpose |
| `POST /pos/my-pin` | 4 person only | No, on purpose |
| `POST /pos/my/profile` | 3 tap | Yes |
| `POST /pos/notifications/read-all` | 1 no question | Yes |
| `POST /pos/notifications/settings` | 3 tap | Yes |
| `POST /pos/online-payments` | 3 tap | Yes |
| `POST /pos/online-payments/{id}/cancel` | 3 tap | Yes |
| `POST /pos/online-payments/{id}/reconcile` | 3 tap | Yes |
| `POST /pos/online-payments/{id}/retry` | 3 tap | Yes |
| `POST /pos/online-platforms/{id}/buy` | 3 tap | Yes |
| `POST /pos/online-repair-requests/{id}/review` | 3 tap | Yes |
| `POST /pos/parcel2go` | 3 tap | Yes |
| `POST /pos/parcel2go/quote` | 1 no question | Yes |
| `POST /pos/payment-accounts/{sale}/payments` | 3 tap | Yes |
| `POST /pos/payment-methods` | 3 tap | Yes |
| `POST /pos/payment-methods/{id}` | 3 tap | Yes |
| `POST /pos/phones/add` | 3 tap | Yes |
| `POST /pos/phones/add/check` | 3 tap | Gives the link: it needs a file |
| `POST /pos/phones/checks` | 3 tap | Yes |
| `POST /pos/phones/correct/{id}` | 3 tap | Yes |
| `POST /pos/phones/costs` | 3 tap | Yes |
| `DELETE /pos/phones/costs/{id}` | 3 tap | Yes |
| `POST /pos/phones/deliveries/{id}` | 3 tap | Yes |
| `DELETE /pos/phones/deliveries/{id}` | 3 tap | Yes |
| `POST /pos/phones/deliveries/{id}/cost` | 3 tap | Yes |
| `POST /pos/phones/deliveries/{id}/margin` | 3 tap | Yes |
| `POST /pos/phones/deliveries/{id}/state` | 3 tap | Yes |
| `POST /pos/phones/draft` | 3 tap | Yes |
| `DELETE /pos/phones/drafts/{id}` | 3 tap | Yes |
| `POST /pos/phones/end-of-day` | 3 tap | Yes |
| `POST /pos/phones/end-of-day/count` | 3 tap | Yes |
| `POST /pos/phones/favourite` | 3 tap | Yes |
| `POST /pos/phones/grid-prices` | 3 tap | Yes |
| `POST /pos/phones/grid-prices/check` | 1 no question | Yes |
| `POST /pos/phones/labels` | 3 tap | Yes |
| `POST /pos/phones/language` | 3 tap | Yes |
| `POST /pos/phones/levels` | 3 tap | Yes |
| `POST /pos/phones/move` | 3 tap | Yes |
| `POST /pos/phones/names` | 3 tap | Yes |
| `POST /pos/phones/order` | 3 tap | Gives the link: it needs a file |
| `POST /pos/phones/order/{id}/paper` | 3 tap | Yes |
| `POST /pos/phones/orders/file` | 3 tap | Gives the link: it needs a file |
| `POST /pos/phones/orders/find` | 3 tap | Yes |
| `POST /pos/phones/orders/item` | 3 tap | Yes |
| `POST /pos/phones/orders/new` | 3 tap | Yes |
| `POST /pos/phones/orders/{id}` | 3 tap | Yes |
| `POST /pos/phones/orders/{id}/state` | 3 tap | Yes |
| `POST /pos/phones/other/labels` | 3 tap | Yes |
| `POST /pos/phones/prices` | 3 tap | Yes |
| `POST /pos/phones/reorder` | 3 tap | Yes |
| `POST /pos/phones/repairs/handover` | 3 tap | Yes |
| `POST /pos/phones/repairs/handover/find` | 3 tap | Yes |
| `POST /pos/phones/repairs/labels` | 3 tap | Yes |
| `POST /pos/phones/repairs/new` | 3 tap | Yes |
| `POST /pos/phones/returns/new/{kind}` | 3 tap | Yes |
| `POST /pos/phones/returns/new/{kind}/check` | 3 tap | Yes |
| `POST /pos/phones/returns/{id}/email` | 3 tap | Yes |
| `POST /pos/phones/returns/{id}/whatsapp` | 3 tap | Yes |
| `POST /pos/phones/sale` | 3 tap | Yes |
| `POST /pos/phones/sale/add-phone` | 3 tap | Yes |
| `POST /pos/phones/sale/find` | 3 tap | Yes |
| `POST /pos/phones/settings` | 3 tap | Yes |
| `POST /pos/phones/trade-in` | 3 tap | Yes |
| `POST /pos/phones/trade-ins/new/{intake}/seller/link` | 3 tap | Yes |
| `POST /pos/phones/trade-ins/new/{intake}/seller/told` | 3 tap | Yes |
| `POST /pos/phones/trade-ins/new/{intake}/seller/{kind}` | 3 tap | Gives the link: it needs a file |
| `DELETE /pos/phones/trade-ins/{intake}/seller` | 3 tap | Yes |
| `POST /pos/phones/trade-ins/{intake}/seller/link` | 3 tap | Yes |
| `POST /pos/phones/trade-ins/{intake}/seller/told` | 3 tap | Yes |
| `POST /pos/phones/trade-ins/{intake}/seller/{kind}` | 3 tap | Gives the link: it needs a file |
| `POST /pos/phones/trade-price` | 3 tap | Yes |
| `POST /pos/phones/trade-website/order/{id}` | 3 tap | Yes |
| `POST /pos/phones/trade-website/shop/{id}` | 3 tap | Yes |
| `POST /pos/phones/unit/{id}` | 3 tap | Yes |
| `POST /pos/plugins/ask` | 3 tap | Yes |
| `POST /pos/plugins/get` | 3 tap | Yes |
| `POST /pos/plugins/managers` | 3 tap | Yes |
| `POST /pos/plugins/requests/{id}` | 3 tap | Yes |
| `POST /pos/price-grid/cell` | 2 yes in the chat | Yes |
| `POST /pos/price-grid/fill` | 2 yes in the chat | Yes |
| `POST /pos/price-grid/product` | 2 yes in the chat | Yes |
| `POST /pos/price-lists` | 3 tap | Yes |
| `POST /pos/price-lists/app-prices` | 3 tap | Yes |
| `POST /pos/price-lists/counter-default` | 3 tap | Yes |
| `POST /pos/price-lists/quote` | 1 no question | Yes |
| `POST /pos/price-lists/trade-buyers` | 3 tap | Yes |
| `POST /pos/price-lists/trade-buyers/{id}/revoke` | 3 tap | Yes |
| `POST /pos/price-lists/trade/add` | 3 tap | Yes |
| `POST /pos/price-lists/trade/cell` | 3 tap | Yes |
| `POST /pos/price-lists/trade/level` | 3 tap | Yes |
| `POST /pos/price-lists/trade/name` | 3 tap | Yes |
| `POST /pos/price-lists/trade/pick` | 3 tap | Yes |
| `POST /pos/price-lists/website-prices` | 3 tap | Yes |
| `POST /pos/price-lists/{id}` | 3 tap | Yes |
| `POST /pos/price-lists/{id}/items` | 2 yes in the chat | Yes |
| `POST /pos/prices/accessories/categories` | 3 tap | Yes |
| `POST /pos/prices/accessories/categories/{id}/up` | 3 tap | Yes |
| `POST /pos/prices/accessories/cell` | 2 yes in the chat | Yes |
| `POST /pos/prices/accessories/fill` | 2 yes in the chat | Yes |
| `POST /pos/prices/accessories/find` | 2 yes in the chat | Yes |
| `POST /pos/prices/accessories/item/{id}` | 2 yes in the chat | Yes |
| `POST /pos/prices/accessories/live` | 2 yes in the chat | Yes |
| `POST /pos/prices/accessories/sort` | 3 tap | Yes |
| `POST /pos/prices/accessories/sort/undo` | 3 tap | Yes |
| `POST /pos/prices/accessories/start` | 3 tap | Yes |
| `POST /pos/prices/accessories/types` | 3 tap | Yes |
| `POST /pos/prices/accessories/undo` | 3 tap | Yes |
| `POST /pos/prices/manage/models/{id}/year` | 3 tap | Yes |
| `POST /pos/prices/manage/{kind}` | 3 tap | Yes |
| `POST /pos/prices/manage/{kind}/add` | 3 tap | Yes |
| `POST /pos/prices/manage/{kind}/{id}/picture` | 3 tap | Yes |
| `POST /pos/prices/search/{tab}` | 3 tap | Yes |
| `POST /pos/prices/search/{tab}/ask` | 1 no question | Yes |
| `POST /pos/prices/search/{tab}/stop` | 3 tap | Yes |
| `POST /pos/prices/{tab}/cell` | 2 yes in the chat | Yes |
| `POST /pos/prices/{tab}/column` | 2 yes in the chat | Yes |
| `POST /pos/prices/{tab}/fill` | 2 yes in the chat | Yes |
| `POST /pos/prices/{tab}/live` | 2 yes in the chat | Yes |
| `POST /pos/prices/{tab}/undo` | 3 tap | Yes |
| `POST /pos/prices/{tab}/words` | 3 tap | Yes |
| `POST /pos/pricing/bulk` | 3 tap | Yes |
| `POST /pos/print-agent/agents` | 3 tap | Yes |
| `POST /pos/print-agent/agents/{agent}/revoke` | 3 tap | Yes |
| `POST /pos/print-agent/api/jobs/{job}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `POST /pos/print-agent/repair/{repair}` | 3 tap | Yes |
| `POST /pos/print-agent/sale/{sale}` | 3 tap | Yes |
| `POST /pos/print-agent/test` | 3 tap | Yes |
| `POST /pos/product-photos/{product}` | 3 tap | Gives the link: it needs a file |
| `POST /pos/product-photos/{product}/{image}/delete` | 3 tap | Yes |
| `POST /pos/products` | 2 yes in the chat | Yes |
| `POST /pos/products/bulk` | 3 tap | Yes |
| `PATCH /pos/products/{id}` | 2 yes in the chat | Yes |
| `POST /pos/purchase-orders` | 3 tap | Yes |
| `POST /pos/purchase-orders/low-stock` | 3 tap | Yes |
| `POST /pos/purchase-orders/products` | 3 tap | Yes |
| `POST /pos/purchase-orders/suppliers` | 3 tap | Yes |
| `POST /pos/purchase-orders/suppliers/{id}` | 3 tap | Yes |
| `POST /pos/purchase-orders/{id}/details` | 3 tap | Yes |
| `POST /pos/purchase-orders/{id}/dispatch` | 3 tap | Yes |
| `POST /pos/purchase-orders/{id}/dispatch/{dispatch}/review-unknown` | 3 tap | Yes |
| `POST /pos/purchase-orders/{id}/dispatch/{dispatch}/send` | 3 tap | Yes |
| `POST /pos/purchase-orders/{id}/expected-delivery` | 2 yes in the chat | Yes |
| `POST /pos/purchase-orders/{id}/receive` | 3 tap | Yes |
| `POST /pos/purchase-orders/{id}/receive/bulk` | 3 tap | Yes |
| `POST /pos/purchase-orders/{id}/receive/bulk-check` | 3 tap | Yes |
| `POST /pos/purchase-orders/{id}/returns` | 3 tap | Yes |
| `POST /pos/purchase-orders/{id}/returns/{rmaId}/decision` | 3 tap | Yes |
| `POST /pos/purchase-orders/{id}/returns/{rmaId}/dispatch` | 3 tap | Yes |
| `POST /pos/purchase-orders/{id}/status` | 3 tap | Yes |
| `POST /pos/record-spreadsheets/{domain}/columns` | 1 no question | Gives the link: it needs a file |
| `POST /pos/record-spreadsheets/{domain}/confirm` | 3 tap | Yes |
| `POST /pos/record-spreadsheets/{domain}/preview` | 1 no question | Yes |
| `POST /pos/refurb` | 3 tap | Yes |
| `POST /pos/refurb/{id}/checks` | 3 tap | Yes |
| `POST /pos/refurb/{id}/grade` | 3 tap | Yes |
| `POST /pos/refurb/{id}/part` | 3 tap | Yes |
| `POST /pos/refurb/{id}/release` | 3 tap | Yes |
| `POST /pos/refurb/{id}/scrap` | 3 tap | Yes |
| `POST /pos/refurb/{id}/wipe` | 3 tap | Yes |
| `POST /pos/repair-calculator` | 1 no question | Yes |
| `POST /pos/repair-calculator/apply` | 3 tap | Yes |
| `POST /pos/repair-email` | 3 tap | Yes |
| `POST /pos/repair-forms` | 3 tap | Yes |
| `POST /pos/repair-notifications/{eventId}/read` | 1 no question | Yes |
| `POST /pos/repair-prices` | 2 yes in the chat | Yes |
| `POST /pos/repair-quotes/{id}` | 3 tap | Yes |
| `POST /pos/repair-quotes/{id}/versions/{version}/decision` | 3 tap | Yes |
| `POST /pos/repair-quotes/{id}/versions/{version}/email` | 3 tap | Yes |
| `POST /pos/repair-requests` | 3 tap | Yes |
| `POST /pos/repair-statuses/order` | 3 tap | Yes |
| `POST /pos/repair-statuses/{status}` | 3 tap | Yes |
| `DELETE /pos/repair-statuses/{status}` | 3 tap | Yes |
| `POST /pos/repair-storage/locations` | 3 tap | Yes |
| `POST /pos/repair-storage/locations/{location}/status` | 3 tap | Yes |
| `POST /pos/repair-tools/bulk` | 3 tap | Yes |
| `POST /pos/repair-tools/{repair}/comments` | 1 no question | Yes |
| `POST /pos/repair-tools/{repair}/details` | 2 yes in the chat | Yes |
| `POST /pos/repair-tools/{repair}/due` | 2 yes in the chat | Yes |
| `POST /pos/repair-tools/{repair}/pin` | 2 yes in the chat | Yes |
| `POST /pos/repair-tools/{repair}/timer` | 1 no question | Yes |
| `POST /pos/repairs` | 2 yes in the chat | Yes |
| `POST /pos/repairs/fast/new` | 2 yes in the chat | Yes |
| `POST /pos/repairs/services` | 3 tap | Yes |
| `POST /pos/repairs/{id}/aftercare/passcode` | 4 person only | No, on purpose |
| `POST /pos/repairs/{id}/aftercare/passcode/show` | 4 person only | No, on purpose |
| `POST /pos/repairs/{id}/aftercare/reviews` | 3 tap | Yes |
| `POST /pos/repairs/{id}/collection-identity` | 3 tap | Yes |
| `POST /pos/repairs/{id}/collection-identity/{entry}/review` | 3 tap | Yes |
| `POST /pos/repairs/{id}/customer-links/quote` | 3 tap | Yes |
| `POST /pos/repairs/{id}/customer-links/track/renew` | 3 tap | Yes |
| `POST /pos/repairs/{id}/diagnostics` | 3 tap | Yes |
| `POST /pos/repairs/{id}/forms/{template}` | 3 tap | Yes |
| `POST /pos/repairs/{id}/handover` | 3 tap | Yes |
| `POST /pos/repairs/{id}/intake-condition` | 3 tap | Yes |
| `POST /pos/repairs/{id}/internal-custody` | 3 tap | Yes |
| `POST /pos/repairs/{id}/internal-custody/{entry}/decision` | 3 tap | Yes |
| `POST /pos/repairs/{id}/invoice-allocations` | 3 tap | Yes |
| `POST /pos/repairs/{id}/invoice-allocations/{entry}/review` | 3 tap | Yes |
| `POST /pos/repairs/{id}/invoice-draft` | 3 tap | Yes |
| `POST /pos/repairs/{id}/issued-invoice` | 3 tap | Yes |
| `POST /pos/repairs/{id}/loaner` | 3 tap | Yes |
| `POST /pos/repairs/{id}/loaner/{loan}/return` | 3 tap | Yes |
| `POST /pos/repairs/{id}/packaging` | 3 tap | Yes |
| `POST /pos/repairs/{id}/parts-issue` | 3 tap | Yes |
| `POST /pos/repairs/{id}/pay-links` | 3 tap | Yes |
| `POST /pos/repairs/{id}/pay-links/{link}/cancel` | 3 tap | Yes |
| `POST /pos/repairs/{id}/pay-links/{link}/check` | 3 tap | Yes |
| `POST /pos/repairs/{id}/photos` | 3 tap | Gives the link: it needs a file |
| `DELETE /pos/repairs/{id}/photos/{photo}` | 3 tap | Yes |
| `POST /pos/repairs/{id}/pickup-code` | 3 tap | Yes |
| `POST /pos/repairs/{id}/pickup-code/check` | 3 tap | Yes |
| `POST /pos/repairs/{id}/qc-approve` | 3 tap | Yes |
| `POST /pos/repairs/{id}/qc-checks` | 3 tap | Yes |
| `POST /pos/repairs/{id}/quote-decision` | 3 tap | Yes |
| `POST /pos/repairs/{id}/quote-decision/{entry}/review` | 3 tap | Yes |
| `POST /pos/repairs/{id}/receipt-reversals/request` | 3 tap | Yes |
| `POST /pos/repairs/{id}/receipt-reversals/{entry}/review` | 3 tap | Yes |
| `POST /pos/repairs/{id}/receipt-review/authorize-charge` | 3 tap | Yes |
| `POST /pos/repairs/{id}/receipt-review/record` | 3 tap | Yes |
| `POST /pos/repairs/{id}/receipt-review/{entry}/review` | 3 tap | Yes |
| `POST /pos/repairs/{id}/sale-link-review` | 3 tap | Yes |
| `POST /pos/repairs/{id}/sms` | 3 tap | Yes |
| `PATCH /pos/repairs/{id}/status` | 3 tap | Yes |
| `POST /pos/repairs/{id}/storage` | 3 tap | Yes |
| `PATCH /pos/repairs/{id}/technician` | 2 yes in the chat | Yes |
| `POST /pos/repairs/{id}/warranty-claims` | 3 tap | Yes |
| `POST /pos/repairs/{id}/warranty-claims/{claim}/assign` | 3 tap | Yes |
| `POST /pos/repairs/{id}/warranty-claims/{claim}/review` | 3 tap | Yes |
| `POST /pos/repeat-bills` | 3 tap | Yes |
| `POST /pos/repeat-bills/due/{run}/skip` | 3 tap | Yes |
| `POST /pos/repeat-bills/due/{run}/take` | 3 tap | Yes |
| `POST /pos/repeat-bills/{id}/active` | 3 tap | Yes |
| `POST /pos/reports/view/{report}/star` | 1 no question | Yes |
| `POST /pos/research/apps/{provider}` | 3 tap | Yes |
| `POST /pos/research/{provider}/disconnect` | 3 tap | Yes |
| `POST /pos/returns` | 3 tap | Yes |
| `POST /pos/returns/lines/{id}/condition` | 3 tap | Yes |
| `POST /pos/returns/{id}/approve` | 3 tap | Yes |
| `POST /pos/returns/{id}/reject` | 3 tap | Yes |
| `POST /pos/returns/{return}/restocking-fee` | 3 tap | Yes |
| `POST /pos/reviews` | 3 tap | Yes |
| `POST /pos/sales/{id}/royal-mail` | 3 tap | Yes |
| `POST /pos/sales/{id}/royal-mail/refresh` | 3 tap | Yes |
| `POST /pos/seller-photo/{secret}/told` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `POST /pos/seller-photo/{secret}/{kind}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `POST /pos/seo` | 3 tap | Yes |
| `POST /pos/seo/google/changes/{change}` | 3 tap | Yes |
| `POST /pos/seo/google/disconnect` | 3 tap | Yes |
| `POST /pos/seo/google/hours` | 3 tap | Yes |
| `POST /pos/seo/google/hours/remove` | 3 tap | Yes |
| `POST /pos/seo/google/link` | 3 tap | Yes |
| `POST /pos/seo/google/photos` | 3 tap | Yes |
| `POST /pos/seo/google/profile` | 3 tap | Yes |
| `POST /pos/seo/google/recommendation` | 3 tap | Yes |
| `POST /pos/seo/google/send` | 3 tap | Yes |
| `POST /pos/seo/insights/choose` | 3 tap | Yes |
| `POST /pos/seo/insights/connect` | 3 tap | Yes |
| `POST /pos/seo/insights/disconnect` | 3 tap | Yes |
| `POST /pos/seo/listings` | 3 tap | Yes |
| `POST /pos/seo/listings/{listing}/remove` | 3 tap | Yes |
| `POST /pos/seo/media` | 3 tap | Gives the link: it needs a file |
| `POST /pos/seo/media/{media}/decide` | 3 tap | Yes |
| `POST /pos/seo/media/{media}/withdraw` | 3 tap | Yes |
| `POST /pos/seo/page` | 3 tap | Yes |
| `POST /pos/seo/photos` | 3 tap | Gives the link: it needs a file |
| `POST /pos/seo/photos/{photo}/remove` | 3 tap | Yes |
| `POST /pos/seo/posts/post` | 3 tap | Yes |
| `POST /pos/seo/posts/promotion` | 3 tap | Yes |
| `POST /pos/seo/posts/{what}/{id}/decide` | 3 tap | Yes |
| `POST /pos/seo/speed` | 3 tap | Yes |
| `POST /pos/seo/speed/news` | 3 tap | Yes |
| `POST /pos/seo/work/{id}/undo` | 3 tap | Yes |
| `POST /pos/services/{service}` | 3 tap | Yes |
| `POST /pos/settings/accounting/connect` | 3 tap | Yes |
| `POST /pos/settings/accounting/mappings` | 3 tap | Yes |
| `POST /pos/settings/accounting/status` | 3 tap | Yes |
| `POST /pos/settings/accounting/sync` | 3 tap | Yes |
| `POST /pos/settings/appearance/editors` | 3 tap | Yes |
| `POST /pos/settings/appearance/mine` | 3 tap | Yes |
| `POST /pos/settings/appearance/mine/reset` | 3 tap | Yes |
| `POST /pos/settings/appearance/preview` | 1 no question | Yes |
| `POST /pos/settings/appearance/shop` | 3 tap | Yes |
| `POST /pos/settings/appearance/shop/reset` | 3 tap | Yes |
| `POST /pos/settings/card-terminals` | 4 person only | No, on purpose |
| `POST /pos/settings/card-terminals/{id}` | 4 person only | No, on purpose |
| `POST /pos/settings/card-terminals/{id}/pair` | 4 person only | No, on purpose |
| `POST /pos/settings/card-terminals/{id}/readers` | 4 person only | No, on purpose |
| `POST /pos/settings/card-terminals/{id}/worldpay-licence` | 4 person only | No, on purpose |
| `POST /pos/settings/counter` | 3 tap | Yes |
| `POST /pos/settings/customer-emails/apply-all` | 3 tap | Yes |
| `POST /pos/settings/customer-emails/reset-all` | 3 tap | Yes |
| `POST /pos/settings/customer-emails/{key}` | 3 tap | Yes |
| `POST /pos/settings/customer-emails/{key}/reset` | 3 tap | Yes |
| `POST /pos/settings/customer-emails/{key}/test` | 3 tap | Yes |
| `POST /pos/settings/pay-later/{provider}` | 4 person only | No, on purpose |
| `POST /pos/settings/paypal` | 4 person only | No, on purpose |
| `POST /pos/settings/plan/cancel` | 4 person only | No, on purpose |
| `POST /pos/settings/plan/card` | 4 person only | No, on purpose |
| `POST /pos/settings/privacy-lock` | 4 person only | No, on purpose |
| `POST /pos/settings/repair-methods` | 3 tap | Yes |
| `PUT /pos/settings/royal-mail` | 3 tap | Yes |
| `DELETE /pos/settings/royal-mail` | 3 tap | Yes |
| `POST /pos/settings/royal-mail/test` | 3 tap | Yes |
| `POST /pos/settings/sounds` | 3 tap | Yes |
| `POST /pos/settings/stripe` | 4 person only | No, on purpose |
| `POST /pos/settings/website-domains` | 3 tap | Yes |
| `POST /pos/settings/website-domains/{id}` | 3 tap | Yes |
| `POST /pos/settings/website-domains/{id}/remove` | 3 tap | Yes |
| `POST /pos/settings/website/branch-repairs` | 3 tap | Yes |
| `POST /pos/settings/website/fulfilment` | 3 tap | Yes |
| `POST /pos/shipstation` | 3 tap | Yes |
| `POST /pos/shipstation/{action}` | 3 tap | Yes |
| `POST /pos/shop-jobs/late/{id}` | 4 person only | No, on purpose |
| `POST /pos/shop-jobs/words/{job}` | 4 person only | No, on purpose |
| `POST /pos/shop-jobs/{job}` | 4 person only | No, on purpose |
| `POST /pos/shutdown` | 4 person only | No, on purpose |
| `POST /pos/shutdown/passcode` | 4 person only | No, on purpose |
| `POST /pos/shutdown/preferences` | 4 person only | No, on purpose |
| `POST /pos/sms` | 3 tap | Yes |
| `POST /pos/spt-site/part-view` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `POST /pos/staff` | 3 tap | Gives the link: the person types something private |
| `POST /pos/staff/roles/{role}` | 3 tap | Yes |
| `POST /pos/staff/roles/{role}/delete` | 3 tap | Yes |
| `POST /pos/staff/rules/deposit` | 3 tap | Yes |
| `POST /pos/staff/rules/two-step` | 4 person only | No, on purpose |
| `PATCH /pos/staff/{userId}` | 3 tap | Yes |
| `DELETE /pos/staff/{userId}` | 3 tap | Yes |
| `DELETE /pos/staff/{userId}/permanent` | 4 person only | No, on purpose |
| `POST /pos/staff/{userId}/reset-two-step` | 4 person only | No, on purpose |
| `PATCH /pos/staff/{userId}/restore` | 3 tap | Yes |
| `PATCH /pos/staff/{userId}/toggle` | 3 tap | Yes |
| `POST /pos/staff/{user}/role` | 3 tap | Yes |
| `POST /pos/stock-controls/count` | 3 tap | Yes |
| `POST /pos/stock-controls/count/{id}/post` | 3 tap | Yes |
| `POST /pos/stock-controls/threshold` | 3 tap | Yes |
| `POST /pos/stock-controls/transfer` | 3 tap | Yes |
| `POST /pos/stock-controls/transfer/{id}/dispatch` | 3 tap | Yes |
| `POST /pos/stock-controls/transfer/{id}/receive` | 3 tap | Yes |
| `POST /pos/stock-location` | 2 yes in the chat | Yes |
| `POST /pos/stock-requests` | 3 tap | Yes |
| `POST /pos/stock-requests/branches/{branch}/warehouse` | 3 tap | Yes |
| `POST /pos/stock-requests/{id}/approve` | 3 tap | Yes |
| `POST /pos/stock-requests/{id}/cancel` | 3 tap | Yes |
| `POST /pos/stock-requests/{id}/dispatch` | 3 tap | Yes |
| `POST /pos/stock-requests/{id}/problem` | 3 tap | Yes |
| `POST /pos/stock-requests/{id}/receive` | 3 tap | Yes |
| `POST /pos/stock-requests/{id}/reject` | 3 tap | Yes |
| `POST /pos/stock-requests/{id}/resolve` | 3 tap | Yes |
| `POST /pos/stock-tools/adjust` | 3 tap | Yes |
| `POST /pos/stock-tools/columns` | 1 no question | Yes |
| `POST /pos/stock-tools/places` | 3 tap | Yes |
| `POST /pos/stock-tools/places/move` | 3 tap | Yes |
| `POST /pos/stock-tools/places/{id}/delete` | 3 tap | Yes |
| `POST /pos/stock-tools/refurb` | 3 tap | Yes |
| `POST /pos/stock-tools/refurb/{id}/devices` | 3 tap | Yes |
| `POST /pos/stock-tools/review` | 3 tap | Yes |
| `POST /pos/stock/add` | 3 tap | Yes |
| `POST /pos/stock/add/check` | 1 no question | Yes |
| `POST /pos/stock/list/accessories/{id}` | 3 tap | Yes |
| `POST /pos/stock/list/devices` | 3 tap | Yes |
| `POST /pos/stock/list/devices/units` | 3 tap | Yes |
| `POST /pos/stocktake` | 3 tap | Yes |
| `POST /pos/stocktake/{id}/cancel` | 3 tap | Yes |
| `POST /pos/stocktake/{id}/count` | 3 tap | Yes |
| `POST /pos/stocktake/{id}/post` | 3 tap | Yes |
| `POST /pos/store-credit/{customer}` | 3 tap | Yes |
| `POST /pos/stripe-settings/enabled` | 4 person only | No, on purpose |
| `POST /pos/stripe-settings/link-expiry` | 4 person only | No, on purpose |
| `POST /pos/stripe-settings/testweb` | 4 person only | No, on purpose |
| `POST /pos/subscriptions/addons/{id}/cancel` | 4 person only | No, on purpose |
| `POST /pos/subscriptions/core/cancel` | 4 person only | No, on purpose |
| `POST /pos/subscriptions/core/change` | 4 person only | No, on purpose |
| `POST /pos/supplier-catalogue/feed/{supplier}` | 3 tap | Yes |
| `POST /pos/supplier-catalogue/import` | 3 tap | Gives the link: it needs a file |
| `POST /pos/supplier-catalogue/import/{token}` | 3 tap | Yes |
| `POST /pos/supplier-catalogue/order` | 3 tap | Yes |
| `POST /pos/supplier-invite/{token}` | 4 person only | No, on purpose |
| `POST /pos/support-access/{grant}/decide` | 4 person only | No, on purpose |
| `POST /pos/support-access/{grant}/revoke` | 4 person only | No, on purpose |
| `POST /pos/support-chat` | 3 tap | Gives the link: the person types something private |
| `POST /pos/switch-import` | 3 tap | Gives the link: it needs a file |
| `POST /pos/switch-import/{id}/confirm` | 3 tap | Yes |
| `POST /pos/switch-import/{id}/discard` | 3 tap | Yes |
| `POST /pos/switch-import/{id}/mapping` | 3 tap | Yes |
| `POST /pos/tax-settings` | 3 tap | Yes |
| `POST /pos/terminal-payments` | 3 tap | Yes |
| `POST /pos/terminal-payments/{id}/cancel` | 3 tap | Yes |
| `POST /pos/terminal-payments/{id}/signature` | 3 tap | Yes |
| `POST /pos/terminal-payments/{id}/worldpay-result` | 3 tap | Yes |
| `POST /pos/this-computer/{id}` | 3 tap | Yes |
| `POST /pos/this-computer/{id}/sites` | 3 tap | Yes |
| `DELETE /pos/this-computer/{id}/sites` | 3 tap | Yes |
| `POST /pos/this-computer/{id}/stop` | 3 tap | Yes |
| `POST /pos/ticket-sections/checklist` | 3 tap | Yes |
| `POST /pos/ticket-sections/layout` | 3 tap | Yes |
| `POST /pos/ticket-sections/{repair}/check` | 2 yes in the chat | Yes |
| `POST /pos/ticket-sections/{repair}/move` | 3 tap | Yes |
| `POST /pos/ticket-sections/{repair}/supplied` | 3 tap | Yes |
| `POST /pos/ticket-sections/{repair}/supplied/{item}` | 3 tap | Yes |
| `POST /pos/till-setup` | 3 tap | Yes |
| `POST /pos/till-setup/suggestions` | 3 tap | Yes |
| `DELETE /pos/till-setup/suggestions/{rule}` | 3 tap | Yes |
| `POST /pos/till-setup/tills` | 3 tap | Yes |
| `DELETE /pos/till-setup/tills/{till}` | 3 tap | Yes |
| `POST /pos/trade-buying/orders` | 3 tap | Yes |
| `POST /pos/trade-buying/orders/{id}/cancel` | 3 tap | Yes |
| `POST /pos/trade-buying/orders/{id}/pay` | 3 tap | Yes |
| `POST /pos/trade-signups` | 3 tap | Yes |
| `POST /pos/trade-signups/{id}` | 3 tap | Yes |
| `POST /pos/trade-supplier/direct` | 3 tap | Yes |
| `POST /pos/trade-website/accounts/{id}` | 3 tap | Yes |
| `POST /pos/trade-website/orders/{id}` | 3 tap | Yes |
| `POST /pos/trade-website/price-lists/{list}/breaks` | 3 tap | Yes |
| `POST /pos/trade/jobs/create/{providerId}` | 3 tap | Yes |
| `POST /pos/trade/jobs/{jobId}/cases` | 3 tap | Yes |
| `POST /pos/trade/jobs/{jobId}/cases/{caseId}` | 3 tap | Yes |
| `POST /pos/trade/jobs/{jobId}/decision` | 3 tap | Yes |
| `POST /pos/trade/jobs/{jobId}/evidence` | 3 tap | Gives the link: it needs a file |
| `POST /pos/trade/jobs/{jobId}/note` | 3 tap | Yes |
| `POST /pos/trade/jobs/{jobId}/quote` | 3 tap | Yes |
| `POST /pos/trade/jobs/{jobId}/status` | 3 tap | Yes |
| `POST /pos/trade/notifications/{notificationId}/read` | 3 tap | Yes |
| `POST /pos/trade/offer` | 3 tap | Yes |
| `POST /pos/trade/provider/{id}/coverage` | 3 tap | Yes |
| `POST /pos/trade/provider/{id}/services` | 3 tap | Yes |
| `PATCH /pos/trade/provider/{id}/services/{serviceId}` | 3 tap | Yes |
| `POST /pos/trade/provider/{id}/settings` | 3 tap | Yes |
| `POST /pos/trade/tracking/jobs/{id}/customer` | 3 tap | Yes |
| `POST /pos/trade/tracking/jobs/{id}/details` | 3 tap | Yes |
| `POST /pos/trade/tracking/orders/{id}/stage` | 3 tap | Yes |
| `POST /pos/unlock` | 4 person only | No, on purpose |
| `POST /pos/update` | 4 person only | No, on purpose |
| `POST /pos/update/roll-back` | 4 person only | No, on purpose |
| `POST /pos/videos` | 3 tap | Yes |
| `DELETE /pos/videos/store/{id}` | 3 tap | Yes |
| `POST /pos/videos/store/{id}/used` | 3 tap | Yes |
| `DELETE /pos/videos/{id}` | 3 tap | Yes |
| `POST /pos/videos/{id}/final` | 3 tap | Gives the link: it needs a file |
| `POST /pos/videos/{id}/link` | 3 tap | Yes |
| `POST /pos/videos/{id}/offer` | 3 tap | Gives the link: it needs a file |
| `POST /pos/videos/{id}/stars` | 3 tap | Yes |
| `POST /pos/w/{key}/book` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `POST /pos/w/{key}/track` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `POST /pos/wallet/connect` | 4 person only | No, on purpose |
| `POST /pos/wallet/subscriptions` | 4 person only | No, on purpose |
| `POST /pos/website-address` | 3 tap | Yes |
| `POST /pos/website-address/later` | 3 tap | Yes |
| `POST /pos/website-management/steps/{step}` | 3 tap | Yes |
| `POST /pos/website-requests/{id}` | 3 tap | Yes |
| `POST /pos/website-requests/{id}/read` | 3 tap | Yes |
| `POST /pos/website/accessories-theme/mode` | 3 tap | Yes |
| `POST /pos/website/accessories-theme/promos` | 3 tap | Yes |
| `POST /pos/website/accessories-theme/promos/{promo}/website` | 3 tap | Yes |
| `POST /pos/website/accessories-theme/settings` | 3 tap | Yes |
| `PUT /pos/website/customer-emails/{kind}` | 3 tap | Yes |
| `PUT /pos/website/home-content/page/{channel}` | 3 tap | Yes |
| `PUT /pos/website/home-content/repair-options` | 3 tap | Yes |
| `PUT /pos/website/home-content/repair-payment` | 3 tap | Yes |
| `POST /pos/website/home-sections/{section}` | 3 tap | Yes |
| `POST /pos/website/main-domain` | 3 tap | Yes |
| `POST /pos/website/old-website/read` | 3 tap | Yes |
| `POST /pos/website/old-website/save` | 3 tap | Yes |
| `POST /pos/website/old-website/skip` | 3 tap | Yes |
| `POST /pos/website/old-website/step` | 3 tap | Yes |
| `POST /pos/website/old-website/undo` | 3 tap | Yes |
| `PUT /pos/website/page-copy` | 3 tap | Yes |
| `PUT /pos/website/public-contact` | 3 tap | Yes |
| `POST /pos/website/repair-offers/prices` | 3 tap | Yes |
| `POST /pos/website/repair-offers/{model}` | 3 tap | Yes |
| `POST /pos/website/sections/{section}` | 3 tap | Yes |
| `POST /pos/website/settings/branches` | 3 tap | Yes |
| `POST /pos/website/settings/branches/{branchId}` | 3 tap | Yes |
| `POST /pos/website/settings/branches/{branchId}/main` | 3 tap | Yes |
| `POST /pos/website/settings/card-payments` | 3 tap | Yes |
| `POST /pos/website/settings/payments` | 3 tap | Yes |
| `POST /pos/website/settings/services` | 3 tap | Yes |
| `POST /pos/website/settings/site` | 3 tap | Yes |
| `POST /pos/website/settings/wallets` | 3 tap | Yes |
| `POST /pos/website/themes/branding` | 3 tap | Yes |
| `POST /pos/website/themes/checkout/{ref}` | 3 tap | Yes |
| `POST /pos/website/themes/checkout/{ref}/cancel` | 3 tap | Yes |
| `POST /pos/website/themes/choose` | 3 tap | Yes |
| `POST /pos/website/themes/go-live` | 3 tap | Yes |
| `POST /pos/website/themes/go-live/preview` | 1 no question | Yes |
| `POST /pos/website/themes/go-live/rollback` | 3 tap | Yes |
| `POST /pos/website/themes/preview-api/repair-quotations` | 3 tap | Yes |
| `POST /pos/website/themes/preview-api/shop-request.php` | 3 tap | Yes |
| `POST /pos/website/themes/publish` | 3 tap | Yes |
| `POST /pos/website/themes/unpublish` | 3 tap | Yes |
| `POST /pos/website/themes/{slug}/{version}/use` | 3 tap | Yes |
| `POST /pos/website/widget` | 3 tap | Yes |
| `POST /pos/website/widget/{widget}` | 3 tap | Yes |
| `POST /pos/website/widget/{widget}/toggle` | 3 tap | Yes |
| `POST /pos/whatsapp-offers` | 3 tap | Yes |
| `POST /pos/whatsapp-offers/{promo}` | 3 tap | Yes |
| `POST /pos/whatsapp-offers/{promo}/approve` | 3 tap | Yes |
| `POST /pos/whatsapp-offers/{promo}/cancel` | 3 tap | Yes |
| `POST /pos/whatsapp/connect` | 3 tap | Yes |
| `POST /pos/whatsapp/disconnect` | 3 tap | Yes |
| `POST /pos/whatsapp/{phone}` | 3 tap | Yes |
| `POST /pos/wholesale/apply` | 3 tap | Yes |
| `POST /pos/wholesale/cart/line` | 3 tap | Yes |
| `POST /pos/wholesale/cart/line/{product}/remove` | 3 tap | Yes |
| `POST /pos/wholesale/cart/submit` | 3 tap | Yes |
| `POST /pos/wholesale/disputes/{id}` | 3 tap | Yes |
| `POST /pos/wholesale/grn-handoff/{inspectionId}` | 3 tap | Yes |
| `POST /pos/wholesale/handoffs/{id}/confirm` | 3 tap | Yes |
| `POST /pos/wholesale/intake-drafts/{id}` | 3 tap | Yes |
| `POST /pos/wholesale/intake-inspections/{draftId}` | 3 tap | Yes |
| `POST /pos/wholesale/orders` | 3 tap | Yes |
| `POST /pos/wholesale/orders/{id}/cancel` | 3 tap | Yes |
| `POST /pos/wholesale/reviews/{id}` | 3 tap | Yes |
| `POST /pos/wholesale/supplier/csv-import/confirm` | 3 tap | Gives the link: the person types something private |
| `POST /pos/wholesale/supplier/csv-import/preview` | 1 no question | Yes |
| `POST /pos/wholesale/supplier/disputes/{id}` | 3 tap | Yes |
| `POST /pos/wholesale/supplier/handoffs/{id}` | 3 tap | Yes |
| `POST /pos/wholesale/supplier/images/{id}` | 3 tap | Gives the link: it needs a file |
| `POST /pos/wholesale/supplier/listing-visibility/{id}` | 3 tap | Yes |
| `POST /pos/wholesale/supplier/orders/{id}/decision` | 3 tap | Yes |
| `POST /pos/wholesale/supplier/price-tiers` | 3 tap | Yes |
| `POST /pos/wholesale/supplier/products` | 3 tap | Yes |
| `POST /pos/wholesale/supplier/stock-updates/{id}` | 3 tap | Yes |
| `POST /pos/wholesale/supplier/terms/{id}` | 3 tap | Yes |
| `POST /pos/wholesale/terms/{id}/acknowledge` | 3 tap | Yes |
| `POST /pos/woocommerce` | 3 tap | Yes |
| `POST /pos/woocommerce/orders/{id}/{action}` | 3 tap | Yes |
| `POST /pos/woocommerce/{action}` | 3 tap | Yes |

## Pages

| Page | Group | Can Claude do it |
|---|---|---|
| `/pos` | 1 look | Yes |
| `/pos/academy` | 1 look | Yes |
| `/pos/academy/{id}` | 1 look | Yes |
| `/pos/account-credits/{credit}` | 1 look | Yes |
| `/pos/account/sounds` | 1 look | Yes |
| `/pos/accounts` | 1 look | Yes |
| `/pos/accounts/dashboard` | 1 look | Yes |
| `/pos/accounts/import` | 1 look | Yes |
| `/pos/accounts/import/example` | 1 look | Yes |
| `/pos/accounts/ledger` | 1 look | Yes |
| `/pos/accounts/money/{id}` | 1 look | Yes |
| `/pos/accounts/money/{id}/pdf` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/accounts/monthly` | 1 look | Yes |
| `/pos/accounts/new` | 1 look | Yes |
| `/pos/accounts/pay` | 1 look | Yes |
| `/pos/accounts/profit` | 1 look | Yes |
| `/pos/accounts/sales` | 1 look | Yes |
| `/pos/accounts/sales/{id}/excel` | 1 look | Yes |
| `/pos/accounts/sales/{id}/pdf` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/accounts/sent` | 1 look | Yes |
| `/pos/accounts/trial-balance` | 1 look | Yes |
| `/pos/accounts/visits` | 1 look | Yes |
| `/pos/accounts/wording` | 1 look | Yes |
| `/pos/accounts/{id}` | 1 look | Yes |
| `/pos/agent` | 1 look | Yes |
| `/pos/agent/files/{id}/download` | 4 person only | No, on purpose |
| `/pos/agent/pages` | 4 person only | No, on purpose |
| `/pos/agent/state` | 4 person only | No, on purpose |
| `/pos/agent/template` | 4 person only | No, on purpose |
| `/pos/agent/usage` | 4 person only | No, on purpose |
| `/pos/ai-feature-chat` | 1 look | Yes |
| `/pos/ai-feature-chat/{job}` | 1 look | Yes |
| `/pos/ai-usage` | 1 look | Yes |
| `/pos/aircall` | 1 look | Yes |
| `/pos/all-pages` | 1 look | Yes |
| `/pos/app-management/spt` | 1 look | Yes |
| `/pos/app-management/spt/copy-to-pos` | 1 look | Yes |
| `/pos/app-management/spt/part-views` | 1 look | Yes |
| `/pos/app-management/spt/support-tickets/{id}` | 1 look | Yes |
| `/pos/app-management/spt/sync` | 1 look | Gives the link: opening it starts something |
| `/pos/app-management/spt/website` | 1 look | Yes |
| `/pos/app-management/spt/{section}` | 1 look | Yes |
| `/pos/app-open` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/appointments` | 1 look | Yes |
| `/pos/billing` | 1 look | Yes |
| `/pos/billing/bank` | 4 person only | No, on purpose |
| `/pos/billing/bank/{id}` | 4 person only | No, on purpose |
| `/pos/billing/how-you-pay` | 4 person only | No, on purpose |
| `/pos/bought-devices/seller-id-settings` | 4 person only | No, on purpose |
| `/pos/bought-devices/{intake}/seller` | 4 person only | No, on purpose |
| `/pos/bought-devices/{intake}/seller/state` | 4 person only | No, on purpose |
| `/pos/bought-devices/{intake}/seller/{kind}` | 4 person only | No, on purpose |
| `/pos/branch-tax-settings` | 1 look | Yes |
| `/pos/branches` | 1 look | Yes |
| `/pos/browser-assist` | 4 person only | No, on purpose |
| `/pos/browser-assist/{id}` | 4 person only | No, on purpose |
| `/pos/browser-assist/{id}/state` | 4 person only | No, on purpose |
| `/pos/business-services` | 1 look | Yes |
| `/pos/business-services/approvals/{asset}` | 1 look | Yes |
| `/pos/business-services/requests/{ref}` | 1 look | Yes |
| `/pos/c/marketing/media/{job}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/c/pay/{token}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/c/pay/{token}/done` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/c/quote/{token}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/c/reviews/stop/{customer}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/c/track/{token}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/catalog` | 1 look | Yes |
| `/pos/catalog-manager` | 1 look | Yes |
| `/pos/catalog-manager/accessories` | 1 look | Yes |
| `/pos/catalog-manager/accessories/junk` | 1 look | Yes |
| `/pos/catalog-manager/accessories/manage` | 1 look | Yes |
| `/pos/catalog-manager/accessories/manage/{id}/image` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/catalog-manager/buy` | 1 look | Yes |
| `/pos/catalog-manager/buy/{id}/image` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/catalog-manager/categories` | 1 look | Yes |
| `/pos/catalog-manager/category-images` | 1 look | Yes |
| `/pos/catalog-manager/devices` | 1 look | Yes |
| `/pos/catalog-manager/image-file/{kind}/{id}` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/catalog-manager/junk` | 1 look | Yes |
| `/pos/catalog-manager/repair-quotations` | 1 look | Yes |
| `/pos/catalog-manager/repairs` | 1 look | Yes |
| `/pos/catalog-manager/sell` | 1 look | Yes |
| `/pos/catalog-manager/sell/conditions` | 1 look | Yes |
| `/pos/catalog-manager/sell/conditions/create` | 1 look | Yes |
| `/pos/catalog-manager/sell/conditions/options` | 1 look | Yes |
| `/pos/catalog-manager/sell/conditions/review-keys` | 1 look | Yes |
| `/pos/catalog-manager/sell/conditions/unmatched/{id}` | 1 look | Yes |
| `/pos/catalog-manager/sell/conditions/{id}/edit` | 1 look | Yes |
| `/pos/catalog-manager/sell/{id}/edit` | 1 look | Yes |
| `/pos/catalog-manager/sprint-review` | 1 look | Yes |
| `/pos/catalog/buy-intakes/offers/{product}` | 1 look | Yes |
| `/pos/catalog/buy-intakes/review` | 1 look | Yes |
| `/pos/catalogue/files/{kind}` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/catalogue/files/{kind}/download` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/catalogue/files/{kind}/template` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/checkout` | 1 look | Yes |
| `/pos/checkout/drafts` | 1 look | Yes |
| `/pos/checkout/extras/repair` | 1 look | Yes |
| `/pos/checkout/jobs` | 1 look | Yes |
| `/pos/checkout/lookup` | 1 look | Yes |
| `/pos/checkout/quick-items` | 1 look | Yes |
| `/pos/checkout/suggest` | 1 look | Yes |
| `/pos/checkout/warranty` | 1 look | Yes |
| `/pos/commissions/report` | 1 look | Yes |
| `/pos/commissions/rules` | 1 look | Yes |
| `/pos/connected-apps` | 4 person only | No, on purpose |
| `/pos/connected-apps/authorize` | 4 person only | No, on purpose |
| `/pos/connected-apps/waiting` | 4 person only | No, on purpose |
| `/pos/connected-apps/yes/{ref}` | 4 person only | No, on purpose |
| `/pos/corporate` | 1 look | Yes |
| `/pos/corporate/accounts/{id}` | 1 look | Yes |
| `/pos/corporate/ageing` | 1 look | Yes |
| `/pos/corporate/ageing.csv` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/corporate/batches/{id}` | 1 look | Yes |
| `/pos/corporate/batches/{id}/billing-review` | 1 look | Yes |
| `/pos/corporate/batches/{id}/closeout` | 1 look | Yes |
| `/pos/corporate/batches/{id}/invoice-preparation` | 1 look | Yes |
| `/pos/corporate/finance-register` | 1 look | Yes |
| `/pos/corporate/finance-register.csv` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/corporate/followups` | 1 look | Yes |
| `/pos/corporate/operations-report` | 1 look | Yes |
| `/pos/corporate/operations-report.csv` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/corporate/reminders` | 1 look | Yes |
| `/pos/corporate/workload` | 1 look | Yes |
| `/pos/corporate/workload.csv` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/credit-accounts` | 1 look | Yes |
| `/pos/credit-accounts/reports/aged-debt` | 1 look | Yes |
| `/pos/credit-accounts/reports/ledger` | 1 look | Yes |
| `/pos/credit-accounts/{customer}` | 1 look | Yes |
| `/pos/credit-accounts/{customer}/statement` | 1 look | Yes |
| `/pos/credit-notes/{id}` | 1 look | Yes |
| `/pos/customer-app` | 1 look | Yes |
| `/pos/customer-complaint-notifications` | 1 look | Yes |
| `/pos/customer-complaints` | 1 look | Yes |
| `/pos/customer-complaints/{id}` | 1 look | Yes |
| `/pos/customer-devices` | 1 look | Yes |
| `/pos/customer-devices/{id}` | 1 look | Yes |
| `/pos/customer-displays` | 1 look | Yes |
| `/pos/customer-displays/signatures/send` | 1 look | Yes |
| `/pos/customer-displays/signatures/{id}` | 1 look | Yes |
| `/pos/customer-groups` | 1 look | Yes |
| `/pos/customer-groups/export` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/customer-groups/{id}` | 1 look | Yes |
| `/pos/customer-records/review` | 1 look | Yes |
| `/pos/customer-records/{id}` | 1 look | Yes |
| `/pos/customer-service-access` | 1 look | Yes |
| `/pos/customer-services` | 1 look | Yes |
| `/pos/customer-support` | 1 look | Yes |
| `/pos/customer-support/{id}` | 1 look | Yes |
| `/pos/customers` | 1 look | Yes |
| `/pos/customers/duplicates` | 1 look | Yes |
| `/pos/customers/merge` | 1 look | Yes |
| `/pos/customers/sources` | 1 look | Yes |
| `/pos/customers/{customer}/erase` | 4 person only | No, on purpose |
| `/pos/daily-tips` | 1 look | Yes |
| `/pos/damaged-stock` | 1 look | Yes |
| `/pos/damaged-stock/export` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/damaged-stock/products` | 1 look | Yes |
| `/pos/dashboard` | 1 look | Yes |
| `/pos/dashboard/business` | 1 look | Yes |
| `/pos/dashboard/targets` | 1 look | Yes |
| `/pos/delivery-methods` | 1 look | Yes |
| `/pos/delivery-methods/guide/{slug}` | 1 look | Yes |
| `/pos/desktop-app` | 1 look | Yes |
| `/pos/desktop-app/download/{os}` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/device-checks` | 1 look | Yes |
| `/pos/device-pricing` | 1 look | Yes |
| `/pos/device-pricing/suggest` | 1 look | Yes |
| `/pos/devices` | 1 look | Yes |
| `/pos/devices/windows-app` | 4 person only | No, on purpose |
| `/pos/devices/windows-app/file` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/diagnostics` | 1 look | Yes |
| `/pos/diagnostics/repairs/{repair}` | 1 look | Yes |
| `/pos/discounts` | 1 look | Yes |
| `/pos/discounts/giveaways` | 1 look | Yes |
| `/pos/discounts/giveaways/{giveaway}` | 1 look | Yes |
| `/pos/dispatch-cutoffs` | 1 look | Yes |
| `/pos/dispatch-cutoffs/preview` | 1 look | Yes |
| `/pos/email` | 1 look | Yes |
| `/pos/email-reports` | 1 look | Yes |
| `/pos/email/auto-replies` | 1 look | Yes |
| `/pos/email/connect` | 1 look | Gives the link: opening it starts something |
| `/pos/email/customers` | 1 look | Yes |
| `/pos/email/customers/{id}` | 1 look | Yes |
| `/pos/email/new-address` | 1 look | Yes |
| `/pos/email/settings` | 1 look | Yes |
| `/pos/email/signature` | 1 look | Yes |
| `/pos/email/suppliers/{id}` | 1 look | Yes |
| `/pos/email/templates` | 1 look | Yes |
| `/pos/email/templates/preview` | 1 look | Yes |
| `/pos/email/templates/preview/frame` | 1 look | Yes |
| `/pos/email/templates/{id}/edit` | 1 look | Yes |
| `/pos/email/{mb}/compose` | 1 look | Yes |
| `/pos/email/{mb}/drafts` | 1 look | Yes |
| `/pos/email/{mb}/settings` | 1 look | Yes |
| `/pos/email/{mb}/{folder}` | 1 look | Yes |
| `/pos/email/{mb}/{folder}/{uid}` | 1 look | Yes |
| `/pos/email/{mb}/{folder}/{uid}/attachments/{aid}` | 1 look | Yes |
| `/pos/estimates` | 1 look | Yes |
| `/pos/estimates/new` | 1 look | Yes |
| `/pos/estimates/products` | 1 look | Yes |
| `/pos/estimates/{id}` | 1 look | Yes |
| `/pos/estimates/{id}/edit` | 1 look | Yes |
| `/pos/eva` | 4 person only | No, on purpose |
| `/pos/eva/alerts` | 1 look | Yes |
| `/pos/eva/alerts/new` | 4 person only | No, on purpose |
| `/pos/eva/remembers` | 1 look | Yes |
| `/pos/exchanges/{id}` | 1 look | Yes |
| `/pos/expenses` | 1 look | Yes |
| `/pos/film/{secret}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/financial` | 1 look | Yes |
| `/pos/financial/cash/{id}/report` | 1 look | Yes |
| `/pos/financial/clean-void` | 1 look | Yes |
| `/pos/financial/clean-void/{id}` | 1 look | Yes |
| `/pos/financial/conflicts/{id}` | 1 look | Yes |
| `/pos/financial/void-impact/{id}` | 1 look | Yes |
| `/pos/financial/void-preflight/{id}` | 1 look | Yes |
| `/pos/financial/void-readiness` | 1 look | Yes |
| `/pos/gift-cards` | 1 look | Yes |
| `/pos/gift-cards/lookup` | 1 look | Yes |
| `/pos/gift-cards/{id}` | 1 look | Yes |
| `/pos/google` | 1 look | Yes |
| `/pos/google-calendar` | 1 look | Yes |
| `/pos/google-calendar/callback` | 1 look | Gives the link: opening it starts something |
| `/pos/google-drive` | 1 look | Yes |
| `/pos/google-drive/callback` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/google-drive/picker-token` | 4 person only | No, on purpose |
| `/pos/google/return` | 1 look | Gives the link: opening it starts something |
| `/pos/grids/accessories` | 1 look | Yes |
| `/pos/grids/devices` | 1 look | Yes |
| `/pos/grids/repairs` | 1 look | Yes |
| `/pos/grids/repairs/find` | 1 look | Yes |
| `/pos/grids/repairs/model/{id}` | 1 look | Yes |
| `/pos/growth` | 1 look | Yes |
| `/pos/hardware` | 1 look | Yes |
| `/pos/hardware/sample-receipt` | 1 look | Yes |
| `/pos/hardware/setup` | 1 look | Yes |
| `/pos/hardware/setup/sample` | 1 look | Yes |
| `/pos/help` | 1 look | Yes |
| `/pos/help/{slug}` | 1 look | Yes |
| `/pos/hours` | 1 look | Yes |
| `/pos/hours/activity` | 1 look | Yes |
| `/pos/hours/pay` | 1 look | Yes |
| `/pos/hours/pay/runs/{run}` | 1 look | Yes |
| `/pos/hours/pay/runs/{run}/download` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/hours/productivity` | 1 look | Yes |
| `/pos/hours/shift/new` | 1 look | Yes |
| `/pos/hours/shift/{shift}` | 1 look | Yes |
| `/pos/hours/team` | 1 look | Yes |
| `/pos/hours/team/download` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/integrations` | 1 look | Yes |
| `/pos/inventory` | 1 look | Yes |
| `/pos/inventory/bulk-add` | 1 look | Yes |
| `/pos/inventory/files` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/inventory/files/export` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/inventory/files/new-products` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/inventory/files/new-products/references` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/inventory/files/new-products/template/{format}` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/inventory/files/receipts/{batch}/{format}` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/inventory/files/template/{format}` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/inventory/grid` | 1 look | Yes |
| `/pos/invite` | 1 look | Yes |
| `/pos/invited-shops` | 1 look | Yes |
| `/pos/invited-shops/alerts` | 1 look | Yes |
| `/pos/invited-shops/orders` | 1 look | Yes |
| `/pos/invoice-link/{sale}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/invoices` | 1 look | Yes |
| `/pos/invoices-export` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/invoices/{id}` | 1 look | Yes |
| `/pos/klaviyo` | 1 look | Yes |
| `/pos/labels` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/layout-font/{font}.woff2` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/layouts` | 1 look | Yes |
| `/pos/leads` | 1 look | Yes |
| `/pos/leads/new` | 1 look | Yes |
| `/pos/leads/{id}` | 1 look | Yes |
| `/pos/live-chat` | 1 look | Yes |
| `/pos/live-chat/counts` | 1 look | Yes |
| `/pos/live-chat/settings` | 1 look | Yes |
| `/pos/live-chat/{id}` | 1 look | Yes |
| `/pos/live-chat/{id}/poll` | 1 look | Yes |
| `/pos/live-help` | 4 person only | No, on purpose |
| `/pos/loaner-assets` | 1 look | Yes |
| `/pos/locked` | 1 look | Yes |
| `/pos/logins` | 4 person only | No, on purpose |
| `/pos/lookup` | 1 look | Yes |
| `/pos/loyalty/customers/{id}` | 1 look | Yes |
| `/pos/loyalty/settings` | 1 look | Yes |
| `/pos/mailchimp` | 1 look | Yes |
| `/pos/manage-features` | 1 look | Yes |
| `/pos/margin-evidence` | 1 look | Yes |
| `/pos/margin-preflight` | 1 look | Yes |
| `/pos/marketing` | 1 look | Yes |
| `/pos/marketing/buyers` | 1 look | Yes |
| `/pos/marketing/campaigns` | 1 look | Yes |
| `/pos/marketing/campaigns/new` | 1 look | Yes |
| `/pos/marketing/campaigns/{id}` | 1 look | Yes |
| `/pos/marketing/channel/{channel}` | 1 look | Yes |
| `/pos/marketing/connect/{platform}` | 1 look | Gives the link: opening it starts something |
| `/pos/marketing/designs` | 1 look | Yes |
| `/pos/marketing/designs/{id}/file` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/marketing/google-ads` | 1 look | Yes |
| `/pos/marketing/ideas` | 1 look | Yes |
| `/pos/marketing/jobs/{channel}` | 1 look | Yes |
| `/pos/marketing/listing/{tab}/{site}` | 1 look | Yes |
| `/pos/marketing/listings` | 1 look | Yes |
| `/pos/marketing/newsletter` | 1 look | Yes |
| `/pos/marketing/newsletter/compose` | 1 look | Yes |
| `/pos/marketing/newsletter/export` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/marketing/oauth/{group}/callback` | 1 look | Gives the link: opening it starts something |
| `/pos/marketing/page-help` | 1 look | Yes |
| `/pos/marketing/plans` | 1 look | Yes |
| `/pos/marketing/posts` | 1 look | Yes |
| `/pos/marketing/reminders` | 1 look | Yes |
| `/pos/marketing/sell` | 1 look | Yes |
| `/pos/marketing/sell/{id}` | 1 look | Yes |
| `/pos/marketing/sell/{id}/photos/{photo}` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/marketing/shops` | 1 look | Yes |
| `/pos/marketing/studio/{id}` | 1 look | Yes |
| `/pos/marketing/summary` | 1 look | Yes |
| `/pos/marketing/waiting` | 1 look | Yes |
| `/pos/marketing/week` | 1 look | Yes |
| `/pos/marketing/week/{id}/picture` | 1 look | Yes |
| `/pos/marketplace` | 1 look | Yes |
| `/pos/marketplaces` | 1 look | Yes |
| `/pos/marketplaces/{platform}` | 1 look | Yes |
| `/pos/marketplaces/{platform}/authorize` | 1 look | Gives the link: opening it starts something |
| `/pos/marketplaces/{platform}/callback` | 1 look | Gives the link: opening it starts something |
| `/pos/master-catalogue` | 1 look | Yes |
| `/pos/menu/{section}` | 1 look | Yes |
| `/pos/migration` | 4 person only | No, on purpose |
| `/pos/migration/template/{kind}` | 4 person only | No, on purpose |
| `/pos/money-link/{id}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/move` | 4 person only | No, on purpose |
| `/pos/my-emails` | 1 look | Yes |
| `/pos/my-emails/{id}` | 1 look | Yes |
| `/pos/my-pin` | 4 person only | No, on purpose |
| `/pos/my/commission` | 1 look | Yes |
| `/pos/my/profile` | 1 look | Yes |
| `/pos/notifications/settings` | 1 look | Yes |
| `/pos/notifications/{id}` | 1 look | Gives the link: opening it starts something |
| `/pos/online-payments` | 1 look | Yes |
| `/pos/online-platforms` | 1 look | Yes |
| `/pos/online-repair-requests` | 1 look | Yes |
| `/pos/parcel2go` | 1 look | Yes |
| `/pos/payment-accounts/{sale}` | 1 look | Yes |
| `/pos/payment-events/{event}` | 1 look | Yes |
| `/pos/payment-methods` | 1 look | Yes |
| `/pos/phones` | 1 look | Yes |
| `/pos/phones/activity` | 1 look | Yes |
| `/pos/phones/add` | 1 look | Yes |
| `/pos/phones/add/example` | 1 look | Yes |
| `/pos/phones/add/lookup` | 1 look | Yes |
| `/pos/phones/ask` | 1 look | Yes |
| `/pos/phones/checks` | 1 look | Yes |
| `/pos/phones/correct/{id}` | 1 look | Yes |
| `/pos/phones/costs` | 1 look | Yes |
| `/pos/phones/dashboard` | 1 look | Yes |
| `/pos/phones/deliveries` | 1 look | Yes |
| `/pos/phones/deliveries/{id}` | 1 look | Yes |
| `/pos/phones/drafts` | 1 look | Yes |
| `/pos/phones/drafts/{id}/print` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/phones/end-of-day` | 1 look | Yes |
| `/pos/phones/find` | 1 look | Yes |
| `/pos/phones/grid-prices` | 1 look | Yes |
| `/pos/phones/items` | 1 look | Yes |
| `/pos/phones/levels` | 1 look | Yes |
| `/pos/phones/list` | 1 look | Yes |
| `/pos/phones/move` | 1 look | Yes |
| `/pos/phones/moves` | 1 look | Yes |
| `/pos/phones/names` | 1 look | Yes |
| `/pos/phones/new` | 1 look | Yes |
| `/pos/phones/order/example` | 1 look | Yes |
| `/pos/phones/order/{id}/paper` | 1 look | Yes |
| `/pos/phones/order/{id}/pdf` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/phones/orders` | 1 look | Yes |
| `/pos/phones/orders/example` | 1 look | Yes |
| `/pos/phones/orders/new` | 1 look | Yes |
| `/pos/phones/orders/{id}` | 1 look | Yes |
| `/pos/phones/orders/{id}/print` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/phones/other-items` | 1 look | Yes |
| `/pos/phones/prices` | 1 look | Yes |
| `/pos/phones/purchase-orders` | 1 look | Yes |
| `/pos/phones/reorder` | 1 look | Yes |
| `/pos/phones/repairs` | 1 look | Yes |
| `/pos/phones/repairs/booking/{id}` | 1 look | Yes |
| `/pos/phones/repairs/booking/{id}/print` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/phones/repairs/customers` | 1 look | Yes |
| `/pos/phones/repairs/handover` | 1 look | Yes |
| `/pos/phones/repairs/new` | 1 look | Yes |
| `/pos/phones/repairs/report/{kind}` | 1 look | Yes |
| `/pos/phones/repairs/scan` | 1 look | Yes |
| `/pos/phones/returns` | 1 look | Yes |
| `/pos/phones/returns/new/{kind}` | 1 look | Yes |
| `/pos/phones/returns/new/{kind}/check` | 1 look | Yes |
| `/pos/phones/returns/{id}` | 1 look | Yes |
| `/pos/phones/returns/{id}/pdf` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/phones/sale` | 1 look | Yes |
| `/pos/phones/sale/owed` | 1 look | Yes |
| `/pos/phones/settings` | 1 look | Yes |
| `/pos/phones/trade-in` | 1 look | Yes |
| `/pos/phones/trade-ins` | 1 look | Yes |
| `/pos/phones/trade-ins/new/{intake}/seller/state` | 1 look | Yes |
| `/pos/phones/trade-ins/{intake}/seller` | 1 look | Yes |
| `/pos/phones/trade-ins/{intake}/seller/state` | 1 look | Yes |
| `/pos/phones/trade-ins/{intake}/seller/{kind}` | 1 look | Yes |
| `/pos/phones/trade-website` | 1 look | Yes |
| `/pos/phones/trade-website/open` | 1 look | Gives the link: opening it starts something |
| `/pos/phones/user-activity` | 1 look | Yes |
| `/pos/postal-packaging` | 1 look | Yes |
| `/pos/price-grid` | 1 look | Yes |
| `/pos/price-lists` | 1 look | Yes |
| `/pos/price-lists/trade` | 1 look | Yes |
| `/pos/prices/accessories` | 1 look | Yes |
| `/pos/prices/accessories/check` | 1 look | Yes |
| `/pos/prices/accessories/find` | 1 look | Yes |
| `/pos/prices/accessories/sort` | 1 look | Yes |
| `/pos/prices/manage/{kind}` | 1 look | Yes |
| `/pos/prices/{tab}` | 1 look | Yes |
| `/pos/prices/{tab}/check` | 1 look | Yes |
| `/pos/prices/{tab}/words` | 1 look | Yes |
| `/pos/pricing/bulk` | 1 look | Yes |
| `/pos/print-agent` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/print-agent/api/jobs` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/print-agent/download` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/procurement-operations` | 1 look | Yes |
| `/pos/product-photos/{product}` | 1 look | Yes |
| `/pos/products` | 1 look | Yes |
| `/pos/products/bulk` | 1 look | Yes |
| `/pos/published-catalogue/{shop}/{kind}/{filename}` | 1 look | Yes |
| `/pos/purchase-orders` | 1 look | Yes |
| `/pos/purchase-orders/low-stock` | 1 look | Yes |
| `/pos/purchase-orders/returns` | 1 look | Yes |
| `/pos/purchase-orders/suppliers` | 1 look | Yes |
| `/pos/purchase-orders/{id}` | 1 look | Yes |
| `/pos/purchase-orders/{id}/dispatch` | 1 look | Yes |
| `/pos/purchase-orders/{id}/dispatch/{dispatch}` | 1 look | Yes |
| `/pos/purchase-orders/{id}/dispatch/{dispatch}/email-draft` | 1 look | Yes |
| `/pos/purchase-orders/{id}/print` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/purchase-orders/{id}/receive` | 1 look | Yes |
| `/pos/purchase-orders/{id}/returns` | 1 look | Yes |
| `/pos/record-spreadsheets/{domain}` | 1 look | Yes |
| `/pos/record-spreadsheets/{domain}/export` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/record-spreadsheets/{domain}/template/{format}` | 1 look | Yes |
| `/pos/refurb` | 1 look | Yes |
| `/pos/refurb/{id}` | 1 look | Yes |
| `/pos/repair-board` | 1 look | Yes |
| `/pos/repair-calculator` | 1 look | Yes |
| `/pos/repair-calendar` | 1 look | Yes |
| `/pos/repair-email` | 1 look | Yes |
| `/pos/repair-forms` | 1 look | Yes |
| `/pos/repair-notifications` | 1 look | Yes |
| `/pos/repair-operations` | 1 look | Yes |
| `/pos/repair-operations/{tool}` | 1 look | Yes |
| `/pos/repair-prices` | 1 look | Yes |
| `/pos/repair-quotes` | 1 look | Yes |
| `/pos/repair-quotes/{id}` | 1 look | Yes |
| `/pos/repair-quotes/{id}/versions/{version}/email` | 1 look | Yes |
| `/pos/repair-requests` | 1 look | Yes |
| `/pos/repair-review` | 1 look | Yes |
| `/pos/repair-statuses` | 1 look | Yes |
| `/pos/repair-storage` | 1 look | Yes |
| `/pos/repairs` | 1 look | Yes |
| `/pos/repairs/fast/new` | 1 look | Yes |
| `/pos/repairs/services/search` | 1 look | Yes |
| `/pos/repairs/{id}` | 1 look | Yes |
| `/pos/repairs/{id}/aftercare` | 1 look | Yes |
| `/pos/repairs/{id}/collection-identity` | 1 look | Yes |
| `/pos/repairs/{id}/customer-links` | 1 look | Yes |
| `/pos/repairs/{id}/diagnostics` | 1 look | Yes |
| `/pos/repairs/{id}/evidence-reconciliation` | 1 look | Yes |
| `/pos/repairs/{id}/financial-reconciliation` | 1 look | Yes |
| `/pos/repairs/{id}/forms/{template}` | 1 look | Yes |
| `/pos/repairs/{id}/intake-condition` | 1 look | Yes |
| `/pos/repairs/{id}/internal-custody` | 1 look | Yes |
| `/pos/repairs/{id}/invoice-allocations` | 1 look | Yes |
| `/pos/repairs/{id}/invoice-draft` | 1 look | Yes |
| `/pos/repairs/{id}/issued-invoice` | 1 look | Yes |
| `/pos/repairs/{id}/lifecycle` | 1 look | Yes |
| `/pos/repairs/{id}/loaner` | 1 look | Yes |
| `/pos/repairs/{id}/packaging` | 1 look | Yes |
| `/pos/repairs/{id}/parts-invoice` | 1 look | Yes |
| `/pos/repairs/{id}/photos` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/repairs/{id}/photos/{photo}` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/repairs/{id}/pickup-code` | 1 look | Yes |
| `/pos/repairs/{id}/qc-handover` | 1 look | Yes |
| `/pos/repairs/{id}/quote-decision` | 1 look | Yes |
| `/pos/repairs/{id}/readiness-diagnostic` | 1 look | Yes |
| `/pos/repairs/{id}/receipt-reversals` | 1 look | Yes |
| `/pos/repairs/{id}/receipt-review` | 1 look | Yes |
| `/pos/repairs/{id}/sale-link-review` | 1 look | Yes |
| `/pos/repairs/{id}/settlement-blockers` | 1 look | Yes |
| `/pos/repairs/{id}/settlement-readiness` | 1 look | Yes |
| `/pos/repairs/{id}/storage` | 1 look | Yes |
| `/pos/repairs/{id}/warranty-claims` | 1 look | Yes |
| `/pos/repeat-bills` | 1 look | Yes |
| `/pos/repeat-bills/new` | 1 look | Yes |
| `/pos/reports` | 1 look | Yes |
| `/pos/reports/all` | 1 look | Yes |
| `/pos/reports/view/{report}` | 1 look | Yes |
| `/pos/research` | 1 look | Yes |
| `/pos/research/meta/callback` | 1 look | Gives the link: opening it starts something |
| `/pos/research/meta/connect` | 1 look | Gives the link: opening it starts something |
| `/pos/return-link/{id}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/returns` | 1 look | Yes |
| `/pos/returns/{id}/replacement` | 1 look | Yes |
| `/pos/reviews` | 1 look | Yes |
| `/pos/sales/{id}` | 1 look | Yes |
| `/pos/sales/{id}/royal-mail` | 1 look | Yes |
| `/pos/sales/{id}/royal-mail/label` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/seller-photo/{secret}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/seo` | 1 look | Yes |
| `/pos/seo/google` | 1 look | Yes |
| `/pos/seo/google-kit` | 1 look | Yes |
| `/pos/seo/google-kit/{list}.csv` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/seo/google/connect` | 1 look | Gives the link: opening it starts something |
| `/pos/seo/google/locations` | 1 look | Yes |
| `/pos/seo/google/oauth/callback` | 1 look | Gives the link: opening it starts something |
| `/pos/seo/insights` | 1 look | Yes |
| `/pos/seo/insights/callback` | 1 look | Gives the link: opening it starts something |
| `/pos/seo/listings` | 1 look | Yes |
| `/pos/seo/media` | 1 look | Yes |
| `/pos/seo/media/{media}` | 1 look | Yes |
| `/pos/seo/photos` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/seo/posts` | 1 look | Yes |
| `/pos/seo/report` | 1 look | Yes |
| `/pos/seo/speed` | 1 look | Yes |
| `/pos/seo/work` | 1 look | Yes |
| `/pos/services` | 1 look | Yes |
| `/pos/settings/accounting` | 1 look | Yes |
| `/pos/settings/accounting/quickbooks/callback` | 1 look | Gives the link: opening it starts something |
| `/pos/settings/accounting/quickbooks/start` | 1 look | Gives the link: opening it starts something |
| `/pos/settings/accounting/sage/callback` | 1 look | Gives the link: opening it starts something |
| `/pos/settings/accounting/sage/start` | 1 look | Gives the link: opening it starts something |
| `/pos/settings/accounting/xero/callback` | 1 look | Gives the link: opening it starts something |
| `/pos/settings/accounting/xero/start` | 1 look | Gives the link: opening it starts something |
| `/pos/settings/appearance` | 1 look | Yes |
| `/pos/settings/appearance/match-logo` | 1 look | Yes |
| `/pos/settings/card-terminals` | 4 person only | No, on purpose |
| `/pos/settings/counter` | 1 look | Yes |
| `/pos/settings/customer-emails` | 1 look | Yes |
| `/pos/settings/customer-emails/{key}` | 1 look | Yes |
| `/pos/settings/customer-emails/{key}/preview` | 1 look | Yes |
| `/pos/settings/pay-later/{provider}` | 4 person only | No, on purpose |
| `/pos/settings/paypal` | 4 person only | No, on purpose |
| `/pos/settings/plan` | 1 look | Yes |
| `/pos/settings/plan/card/done` | 4 person only | No, on purpose |
| `/pos/settings/privacy-lock` | 4 person only | No, on purpose |
| `/pos/settings/repair-methods` | 1 look | Yes |
| `/pos/settings/royal-mail` | 1 look | Yes |
| `/pos/settings/sounds` | 1 look | Yes |
| `/pos/settings/stripe` | 4 person only | No, on purpose |
| `/pos/settings/website-domains` | 1 look | Yes |
| `/pos/settings/website/branch-repairs` | 1 look | Yes |
| `/pos/settings/website/fulfilment` | 1 look | Yes |
| `/pos/shipstation` | 1 look | Yes |
| `/pos/shop-jobs` | 1 look | Yes |
| `/pos/shop-jobs/late` | 4 person only | No, on purpose |
| `/pos/shop-jobs/{id}` | 4 person only | No, on purpose |
| `/pos/shutdown` | 4 person only | No, on purpose |
| `/pos/sms` | 1 look | Yes |
| `/pos/sounds/feed` | 1 look | Yes |
| `/pos/spt-site/settings.json` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/staff` | 1 look | Yes |
| `/pos/staff/roles` | 1 look | Yes |
| `/pos/staff/roles/new` | 1 look | Yes |
| `/pos/staff/roles/{role}` | 1 look | Yes |
| `/pos/staff/rules` | 1 look | Yes |
| `/pos/stock-controls` | 1 look | Yes |
| `/pos/stock-controls/transfers/{id}` | 1 look | Yes |
| `/pos/stock-requests` | 1 look | Yes |
| `/pos/stock-requests/sources` | 1 look | Yes |
| `/pos/stock-requests/{id}` | 1 look | Yes |
| `/pos/stock-tools/adjust` | 1 look | Yes |
| `/pos/stock-tools/changes` | 1 look | Yes |
| `/pos/stock-tools/find` | 1 look | Yes |
| `/pos/stock-tools/places` | 1 look | Yes |
| `/pos/stock-tools/refurb` | 1 look | Yes |
| `/pos/stock-tools/refurb/{id}` | 1 look | Yes |
| `/pos/stock/add` | 1 look | Yes |
| `/pos/stock/list/{tab}` | 1 look | Yes |
| `/pos/stocktake` | 1 look | Yes |
| `/pos/stocktake/{id}` | 1 look | Yes |
| `/pos/store-credit` | 1 look | Yes |
| `/pos/store-credit/balance` | 1 look | Yes |
| `/pos/store-credit/{customer}` | 1 look | Yes |
| `/pos/subscriptions` | 1 look | Yes |
| `/pos/supplier-alerts` | 1 look | Yes |
| `/pos/supplier-catalogue` | 1 look | Yes |
| `/pos/supplier-catalogue/import/{token}` | 1 look | Yes |
| `/pos/supplier-invite/{token}` | 4 person only | No, on purpose |
| `/pos/support-access` | 1 look | Yes |
| `/pos/support-chat` | 1 look | Yes |
| `/pos/switch-import` | 1 look | Yes |
| `/pos/switch-import/invoices` | 1 look | Yes |
| `/pos/switch-import/template/{kind}` | 1 look | Yes |
| `/pos/switch-import/{id}` | 1 look | Yes |
| `/pos/tax-review` | 1 look | Yes |
| `/pos/tax-settings` | 1 look | Yes |
| `/pos/terminal-payments/{id}` | 1 look | Yes |
| `/pos/this-computer/{id}` | 1 look | Yes |
| `/pos/this-computer/{id}/record` | 1 look | Yes |
| `/pos/till-setup` | 1 look | Yes |
| `/pos/trade-buying` | 1 look | Yes |
| `/pos/trade-buying/orders` | 1 look | Yes |
| `/pos/trade-buying/orders/{id}/paid` | 1 look | Yes |
| `/pos/trade-signups` | 1 look | Yes |
| `/pos/trade-supplier` | 1 look | Yes |
| `/pos/trade-website` | 1 look | Yes |
| `/pos/trade/jobs` | 1 look | Yes |
| `/pos/trade/jobs/create/{providerId}` | 1 look | Yes |
| `/pos/trade/jobs/{jobId}` | 1 look | Yes |
| `/pos/trade/jobs/{jobId}/cases` | 1 look | Yes |
| `/pos/trade/jobs/{jobId}/cases/{caseId}` | 1 look | Yes |
| `/pos/trade/jobs/{jobId}/evidence/{attachmentId}` | 1 look | Yes |
| `/pos/trade/notifications` | 1 look | Yes |
| `/pos/trade/offer` | 1 look | Yes |
| `/pos/trade/operations-report` | 1 look | Yes |
| `/pos/trade/provider/{id}/coverage` | 1 look | Yes |
| `/pos/trade/provider/{id}/settings` | 1 look | Yes |
| `/pos/trade/providers` | 1 look | Yes |
| `/pos/trade/tracking` | 1 look | Yes |
| `/pos/trade/tracking/orders/{id}` | 1 look | Yes |
| `/pos/update` | 4 person only | No, on purpose |
| `/pos/videos` | 1 look | Yes |
| `/pos/videos/store/{id}` | 1 look | Yes |
| `/pos/videos/{id}` | 1 look | Yes |
| `/pos/videos/{id}/{kind}` | 1 look | Yes |
| `/pos/w/{key}` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/w/{key}.js` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/w/{key}/slots` | not part of the signed-in POS | No: a customer's, supplier's or machine's own address |
| `/pos/wallet` | 1 look | Yes |
| `/pos/wallet/connected` | 4 person only | No, on purpose |
| `/pos/website-address` | 1 look | Yes |
| `/pos/website-management` | 1 look | Yes |
| `/pos/website-requests` | 1 look | Yes |
| `/pos/website-requests/order-alerts` | 1 look | Yes |
| `/pos/website/accessories-theme` | 1 look | Yes |
| `/pos/website/customer-emails` | 1 look | Yes |
| `/pos/website/home-content` | 1 look | Yes |
| `/pos/website/home-sections` | 1 look | Yes |
| `/pos/website/main-domain` | 1 look | Yes |
| `/pos/website/old-website` | 1 look | Yes |
| `/pos/website/page-copy` | 1 look | Yes |
| `/pos/website/public-contact` | 1 look | Yes |
| `/pos/website/repair-offers` | 1 look | Yes |
| `/pos/website/sections` | 1 look | Yes |
| `/pos/website/settings/branches` | 1 look | Yes |
| `/pos/website/settings/branches/new` | 1 look | Yes |
| `/pos/website/settings/branches/{branchId}` | 1 look | Yes |
| `/pos/website/settings/payments` | 1 look | Yes |
| `/pos/website/settings/services` | 1 look | Yes |
| `/pos/website/settings/services/quote` | 1 look | Yes |
| `/pos/website/settings/site` | 1 look | Yes |
| `/pos/website/themes` | 1 look | Yes |
| `/pos/website/themes/checkout-return` | 1 look | Yes |
| `/pos/website/themes/checkout/{ref}` | 1 look | Yes |
| `/pos/website/themes/go-live` | 1 look | Yes |
| `/pos/website/themes/preview-api/repair-quotations` | 1 look | Yes |
| `/pos/website/themes/preview-api/retail-account.js` | 1 look | Yes |
| `/pos/website/themes/preview-api/shop-catalogue.php` | 1 look | Yes |
| `/pos/website/themes/preview-api/shop-postcode.php` | 1 look | Yes |
| `/pos/website/themes/preview-api/shop-request.php` | 1 look | Yes |
| `/pos/website/themes/{slug}/{version}/preview` | 1 look | Yes |
| `/pos/website/themes/{slug}/{version}/thumb` | 1 look | Yes |
| `/pos/website/themes/{slug}/{version}/use` | 1 look | Yes |
| `/pos/website/widget` | 1 look | Yes |
| `/pos/whatsapp` | 1 look | Yes |
| `/pos/whatsapp-offers` | 1 look | Yes |
| `/pos/whatsapp-offers/{promo}` | 1 look | Yes |
| `/pos/whatsapp/{phone}` | 1 look | Yes |
| `/pos/wholesale/accessories` | 1 look | Yes |
| `/pos/wholesale/apply` | 1 look | Yes |
| `/pos/wholesale/cart` | 1 look | Yes |
| `/pos/wholesale/catalogue` | 1 look | Yes |
| `/pos/wholesale/disputes` | 1 look | Yes |
| `/pos/wholesale/fee-estimates` | 1 look | Yes |
| `/pos/wholesale/grn-handoff` | 1 look | Yes |
| `/pos/wholesale/grn-readiness` | 1 look | Yes |
| `/pos/wholesale/handoffs` | 1 look | Yes |
| `/pos/wholesale/intake-drafts` | 1 look | Yes |
| `/pos/wholesale/intake-inspections` | 1 look | Yes |
| `/pos/wholesale/items/{id}` | 1 look | Yes |
| `/pos/wholesale/marketplace` | 1 look | Yes |
| `/pos/wholesale/orders` | 1 look | Yes |
| `/pos/wholesale/parts` | 1 look | Yes |
| `/pos/wholesale/po-readiness` | 1 look | Yes |
| `/pos/wholesale/price-tiers` | 1 look | Yes |
| `/pos/wholesale/reconciliation` | 1 look | Yes |
| `/pos/wholesale/reviews` | 1 look | Yes |
| `/pos/wholesale/supplier/availability-exposure` | 1 look | Yes |
| `/pos/wholesale/supplier/csv-import` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/wholesale/supplier/disputes` | 1 look | Yes |
| `/pos/wholesale/supplier/fee-estimates` | 1 look | Yes |
| `/pos/wholesale/supplier/handoffs` | 1 look | Yes |
| `/pos/wholesale/supplier/images` | 1 look | Reads it, or gives the link when it is a file |
| `/pos/wholesale/supplier/listing-visibility` | 1 look | Yes |
| `/pos/wholesale/supplier/orders` | 1 look | Yes |
| `/pos/wholesale/supplier/price-tiers` | 1 look | Yes |
| `/pos/wholesale/supplier/products` | 1 look | Yes |
| `/pos/wholesale/supplier/reconciliation` | 1 look | Yes |
| `/pos/wholesale/supplier/reviews` | 1 look | Yes |
| `/pos/wholesale/supplier/stock-updates` | 1 look | Yes |
| `/pos/wholesale/supplier/terms` | 1 look | Yes |
| `/pos/wholesale/terms` | 1 look | Yes |
| `/pos/woocommerce` | 1 look | Yes |
