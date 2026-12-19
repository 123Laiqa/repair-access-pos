<?php

// Direct Debit (19 Dec call). Stripe Bacs Direct Debit through the platform Stripe account.
// RA_DIRECT_DEBIT: shops can set up a mandate (Stripe's own mandate pages); sign-up pre-selects Direct Debit.
// RA_DD_COLLECTIONS: collect bills and trade commission from mandates, card as backup. Takes real money:
//   needs Taswar's yes, and also needs platform charging on and "Keep it free" off.
// RA_DD_PERKS: the best perks (verified badge, top spot for nearby repairs, free premium theme) need a mandate.
// RA_TRADE_COMMISSION: the 1% trade commission builds up in the trader's wallet; trade sales pause if unpaid.
return [
    'enabled' => (bool) env('RA_DIRECT_DEBIT', false),
    'collections' => (bool) env('RA_DD_COLLECTIONS', false),
    'perks' => (bool) env('RA_DD_PERKS', false),
    'trade_commission' => (bool) env('RA_TRADE_COMMISSION', false),
];
