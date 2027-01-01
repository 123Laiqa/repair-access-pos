<?php

/*
 * "Clear test data" in Super Admin (owner, 26 Dec 2026): before a POS is handed to its customer, one shop's trial orders,
 * and if chosen its stock and prices, are cleared. Table => null: the shop's own rows. Table => [column, parent]: rows of a listed parent.
 * RaTestDataClearTest fails when a new table hangs off a cleared one and is in neither list here.
 */
return [
    'enabled' => (bool) env('RA_CLEAR_TEST_DATA', false),
    'undo_days' => (int) env('RA_CLEAR_TEST_DATA_UNDO_DAYS', 30),

    'orders' => [
        // Till sales, payments, refunds and their papers
        'ra_sales' => null, 'ra_sale_lines' => ['ra_sale_id', 'ra_sales'], 'ra_payments' => ['ra_sale_id', 'ra_sales'], 'ra_payment_labels' => null, 'ra_sale_line_costs' => ['ra_sale_line_id', 'ra_sale_lines'],
        'ra_sale_discounts' => null, 'ra_sale_extras' => null, 'ra_sale_sends' => null, 'ra_phone_drafts' => null, 'ra_phone_orders' => null, 'ra_trade_site_orders' => null, 'ra_phone_repairs' => null, 'ra_phone_handovers' => null, 'ra_phone_repair_bookings' => null, 'ra_phone_order_lines' => ['ra_phone_order_id', 'ra_phone_orders'], 'ra_phone_order_sales' => ['ra_phone_order_id', 'ra_phone_orders'], 'ra_monthly_cost_posts' => null, 'ra_phone_returns' => null, 'ra_phone_return_units' => ['ra_phone_return_id', 'ra_phone_returns'], 'ra_phone_return_items' => null, 'ra_account_money' => null, 'ra_account_entries' => null, 'ra_sale_multibuys' => null, 'ra_sale_refunds' => null, 'ra_sale_returns' => null, 'ra_sale_return_lines' => ['ra_sale_return_id', 'ra_sale_returns'], 'ra_sale_voids' => null,
        'ra_return_condition_checks' => null, 'ra_return_inspections' => null, 'ra_restocking_fees' => null,
        'ra_refund_line_allocations' => null, 'ra_retail_account_credits' => null, 'ra_retail_credit_documents' => null, 'ra_retail_exchanges' => null, 'ra_retail_payment_accounts' => null, 'ra_retail_payment_events' => null,
        'ra_retail_payment_event_lines' => ['ra_retail_payment_event_id', 'ra_retail_payment_events'], 'ra_retail_account_refunds' => ['ra_retail_payment_account_id', 'ra_retail_payment_accounts'], 'ra_retail_sale_documents' => null,
        'ra_credit_notes' => null, 'ra_credit_invoices' => null, 'ra_credit_receipts' => null, 'ra_royal_mail_sale_shipments' => ['ra_sale_id', 'ra_sales'], 'ra_checkout_drafts' => null, 'ra_checkout_requests' => null,
        'ra_repeat_bills' => null, 'ra_repeat_bill_runs' => ['ra_repeat_bill_id', 'ra_repeat_bills'], 'ra_till_extras' => null, 'ra_device_outbox' => null, 'ra_terminal_payments' => null, 'ra_stripe_payment_attempts' => null,
        'ra_stripe_stock_reservations' => null, 'ra_gift_cards' => null, 'ra_gift_card_entries' => null, 'ra_loyalty_entries' => null, 'ra_loyalty_balances' => null, 'ra_staff_commission_lines' => null,
        'ra_cash_sessions' => null, 'ra_cash_entries' => null, 'ra_cash_counts' => null, 'ra_estimates' => null, 'ra_estimate_lines' => ['ra_estimate_id', 'ra_estimates'],
        // Website and trade website orders, bookings and enquiries
        'ra_storefront_requests' => null, 'ra_sample_orders' => null, 'ra_storefront_order_reads' => null, 'ra_storefront_dispatch_notices' => null, 'ra_storefront_invoice_notices' => null, 'ra_storefront_refund_notices' => null, 'ra_exchange_payouts' => null, 'ra_website_enquiries' => null,
        'ra_trade_web_orders' => null, 'ra_trade_web_order_lines' => null, 'ra_public_repair_requests' => null, 'ra_w123_booking_idempotency' => null, 'ra_appointment_reminders' => null,
        'ra_google_calendar_events' => ['ra_public_repair_request_id', 'ra_public_repair_requests'], 'ra_booking_copy_deliveries' => null,
        // Devices bought from people
        'ra_catalog_buy_intakes' => null, 'ra_buyback_release_evidence' => null, 'ra_device_checks' => null, 'ra_seller_ids' => null, 'ra_margin_evidence' => null, 'ra_margin_evidence_reviews' => null, 'ra_margin_sale_postings' => null,
        // Repairs
        'ra_repairs' => null, 'ra_repair_events' => ['ra_repair_id', 'ra_repairs'], 'ra_repair_packaging' => ['ra_repair_id', 'ra_repairs'],
        'ra_repair_booking_lines' => null, 'ra_repair_channels' => null, 'ra_repair_charge_authorizations' => null, 'ra_repair_checks' => null, 'ra_repair_collection_identity_checks' => null, 'ra_repair_comments' => null,
        'ra_repair_customer_links' => null, 'ra_repair_deposits' => null, 'ra_repair_device_access' => null, 'ra_repair_diagnostics' => null, 'ra_repair_email_outbox' => null, 'ra_repair_email_preferences' => null, 'ra_repair_extras' => null,
        'ra_repair_handovers' => null, 'ra_repair_intake_conditions' => null, 'ra_repair_internal_custody' => null, 'ra_repair_invoice_allocations' => null, 'ra_repair_invoice_drafts' => null, 'ra_repair_issued_invoices' => null,
        'ra_repair_loaner_checkouts' => null, 'ra_repair_notification_reads' => null, 'ra_repair_parts' => null, 'ra_repair_pay_links' => null, 'ra_repair_photos' => null, 'ra_repair_pickup_codes' => null, 'ra_repair_qc_approvals' => null, 'ra_repair_qc_checks' => null,
        'ra_repair_quote_decision_evidence' => null, 'ra_repair_quote_email_dispatches' => null, 'ra_repair_quote_issue_requests' => null, 'ra_repair_quote_versions' => null, 'ra_repair_receipt_reversal_evidence' => null,
        'ra_repair_receipt_reviews' => null, 'ra_repair_sale_links' => null, 'ra_repair_storage_movements' => null, 'ra_repair_storage_positions' => null, 'ra_repair_supplied' => null, 'ra_repair_times' => null, 'ra_repair_waivers' => null,
        'ra_repair_warranty_claims' => null, 'ra_diagnostic_imports' => null, 'ra_signature_requests' => null, 'ra_review_requests' => null, 'ra_shop_job_runs' => null, 'ra_sms_outbox' => null,
    ],
    'chats' => [
        'ra_live_chat_threads' => null, 'ra_live_chat_messages' => null, 'ra_live_chat_ai_jobs' => null, 'ra_live_chat_audit' => null, 'ra_support_chat_threads' => null, 'ra_support_chat_messages' => ['thread_id', 'ra_support_chat_threads'],
        'ra_buyer_threads' => null, 'ra_buyer_messages' => ['ra_buyer_thread_id', 'ra_buyer_threads'], 'ra_agent_pro_chats' => null, 'ra_agent_pro_messages' => ['chat_id', 'ra_agent_pro_chats'], 'ra_agent_pro_actions' => null,
        'ra_marketing_studio_chats' => null, 'ra_marketing_studio_messages' => null, 'ra_whatsapp_messages' => null,
    ],
    'stock' => [
        // Stock items, counts and history
        'ra_products' => null, 'ra_catalog_product_details' => null, 'ra_product_images' => null, 'ra_product_changes' => null, 'ra_accessory_model_links' => null, 'ra_accessory_junk' => null, 'ra_retail_junk' => null,
        'ra_stocks' => null, 'ra_serial_units' => null, 'ra_unit_details' => null, 'ra_unit_second_imeis' => null, 'ra_unit_costs' => null, 'ra_unit_events' => null, 'ra_phone_batches' => null, 'ra_phone_batch_adds' => null, 'ra_phone_batch_items' => null, 'ra_phone_products' => null, 'ra_stock_movements' => null, 'ra_stock_adjustments' => null, 'ra_stock_counts' => null, 'ra_stock_transfers' => null, 'ra_stock_requests' => null, 'ra_stock_request_holds' => null,
        'ra_stock_request_lines' => ['ra_stock_request_id', 'ra_stock_requests'], 'ra_stocktakes' => null, 'ra_stocktake_lines' => ['ra_stocktake_id', 'ra_stocktakes'], 'ra_stocktake_serials' => ['ra_stocktake_id', 'ra_stocktakes'],
        'ra_stock_thresholds' => null, 'ra_stock_file_batches' => null, 'ra_bulk_stock_batches' => null, 'ra_damaged_stock' => null, 'ra_stock_draft_applications' => null,
        'ra_purchase_orders' => null, 'ra_purchase_order_lines' => ['ra_purchase_order_id', 'ra_purchase_orders'], 'ra_purchase_order_extras' => ['ra_purchase_order_id', 'ra_purchase_orders'], 'ra_phone_order_papers' => null, 'ra_phone_kinds' => null, 'ra_purchase_order_dispatches' => null,
        'ra_goods_receipts' => null, 'ra_supplier_rmas' => null, 'ra_refurb_jobs' => null, 'ra_refurb_batches' => null, 'ra_refurb_parts' => ['ra_refurb_job_id', 'ra_refurb_jobs'], 'ra_refurb_batch_jobs' => ['ra_refurb_job_id', 'ra_refurb_jobs'],
        'ra_facebook_listings' => null, 'ra_multibuy_offers' => null, 'ra_till_suggestions' => null, 'ra_woocommerce_product_links' => null, 'ra_marketplace_listings' => null, 'ra_trade_notify_prices' => ['ra_product_id', 'ra_products'],
        // Prices
        'ra_repair_services' => null, 'ra_counter_repair_junk' => null, 'ra_device_sell_prices' => null, 'ra_sell_valuations' => null, 'ra_device_price_rules' => null, 'ra_device_price_runs' => null,
        'ra_price_list_items' => null, 'ra_price_list_breaks' => null, 'ra_price_changes' => null, 'ra_price_page_shops' => null, 'ra_price_draft_applications' => null,
    ],
    // Tables that point at a cleared one and stay as they are, with why.
    'kept' => [
        'ra_trade_orders' => 'also belongs to the other shop', 'ra_trade_order_lines' => 'also belongs to the other shop', 'ra_trade_jobs' => 'also belongs to the other shop',
        'ra_supplier_catalogue_items' => 'the supplier\'s own list', 'ra_marketing_contacts' => 'people, not orders', 'ra_sms_preferences' => 'the customer\'s own choice', 'ra_spt_part_views' => 'numbers of views on the other system\'s website, not orders', 'ra_spt_sync_state' => 'the other system\'s record of the copy',
        'ra_stripe_webhook_events' => 'the payment company\'s own log', 'ra_website_fulfilment' => 'a delivery setting', 'ra_customers' => 'customers are kept',
        'ra_expenses' => 'the shop\'s own expenses', 'ra_sms_credit_ledger' => 'text messages paid for', 'ra_bank_transfer_events' => 'money paid to us, not a shop order', 'ra_bank_transfer_pictures' => 'screenshots of money paid to us', 'ra_eva_topup_seconds' => 'minutes with Eva the shop has paid for',
        'ra_wholesale_buyer_reviews' => 'wholesale market, not this shop\'s stock', 'ra_wholesale_cart_items' => 'wholesale market', 'ra_wholesale_grn_links' => 'also belongs to the other shop', 'ra_wholesale_intake_drafts' => 'also belongs to the other shop',
        'ra_wholesale_listing_visibility_audits' => 'wholesale market', 'ra_wholesale_order_requests' => 'also belongs to the other shop', 'ra_wholesale_product_images' => 'wholesale market', 'ra_wholesale_stock_revisions' => 'wholesale market',
    ],
];
