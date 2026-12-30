<?php

// Shops pay us by bank transfer for Eva top-ups and Repair Agent plans (owner, 31 Dec 2026). Shops are named here: "24", or "all".
// Blank means nobody. The option also stays hidden until our bank details are typed in Super Admin, and while Keep it free is on.
return [
    'shops' => (string) env('RA_BANK_TRANSFER_SHOPS', ''),
    // Platform staff who are not Super Admins but may press Received or Not received. Comma-separated user ids.
    'staff_user_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('RA_BANK_TRANSFER_STAFF_USER_IDS', ''))))),
    // The CRM's Bank payments page: our team sees each payment with its screenshot there, and answers it there.
    'crm' => (bool) env('RA_BANK_TRANSFER_CRM', false),
    'renew_days' => 7, // how many days before a plan's month ends the next payment and its reference are made
];
