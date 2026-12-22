# WhatsApp connector for shops (22 Dec 2026)

Shops connect their own number through the Repair Access Meta app (Tech Provider). Released switched off (`RA_WHATSAPP_SHOP_NUMBERS`).

- Connect checks the number belongs to the shared account, registers it with a random PIN (stored encrypted) unless it stays on the
  WhatsApp Business app, subscribes for messages, and asks Meta to approve the message templates in the shop's own account.
- Meta charges the shop's own card. The page shows what is free and what is charged. `RA_WHATSAPP_OWN_PAID_BY=resold` keeps the old
  Repair Access-pays way, which needs a Solution Partner credit line.
- Repair updates use the shop's number only once its template is approved; until then the shared sender or a text is used.
- Photos and files show as "received" in the inbox; they are not downloaded. Late refusals from Meta show as "not sent".
- Webhook keys may come from Super Admin, Accounts, Meta. Meta's calls stay refused until a key is saved.

Tests: `RaWhatsAppShopNumbersTest`, `RaWhatsAppExtrasTest`, `RaWhatsAppTest`, using a fake Meta. Not tested against real Meta.
Known limit: a shop still needs at least one message credit for an update to be sent; it is given back when its own number is used.
Rollback: leave the switch off. The migration only adds three empty columns.
