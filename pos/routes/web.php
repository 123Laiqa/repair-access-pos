<?php
require __DIR__.'/repair_access.php';
require __DIR__.'/ra_ai_agents.php';
require __DIR__.'/ra_k_sprint_routes.php';

// T16 private evidence; the controller also enforces per-job sender/provider authorization.
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
    \Illuminate\Support\Facades\Route::post('pos/trade/jobs/{jobId}/evidence', [\App\Http\Controllers\RaTradeEvidenceController::class, 'store'])->name('ra.trade.evidence.store');
    \Illuminate\Support\Facades\Route::get('pos/trade/jobs/{jobId}/evidence/{attachmentId}', [\App\Http\Controllers\RaTradeEvidenceController::class, 'download'])->name('ra.trade.evidence.download');
});

// T17 Phase 2: guarded superadmin-only commission rate configuration.
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
    \Illuminate\Support\Facades\Route::get('admin/trade/commission', [\App\Http\Controllers\RaTradeCommissionSettingsController::class, 'index'])->name('ra.trade.finance.rates');
    \Illuminate\Support\Facades\Route::post('admin/trade/commission', [\App\Http\Controllers\RaTradeCommissionSettingsController::class, 'store'])->name('ra.trade.finance.rates.store');
});

// T17 Phase 3: read-only superadmin trade invoice preview; controller rechecks role.
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
    \Illuminate\Support\Facades\Route::get('admin/trade/finance/previews', [\App\Http\Controllers\RaTradeInvoicePreviewController::class, 'index'])->name('ra.trade.finance.preview');
    \Illuminate\Support\Facades\Route::get('admin/trade/finance/previews/{jobId}', [\App\Http\Controllers\RaTradeInvoicePreviewController::class, 'show'])->whereNumber('jobId')->name('ra.trade.finance.preview.show');
});

// T17 Phase4A: draft/unverified invoice issuer configuration, no issuance.
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
 \Illuminate\Support\Facades\Route::get('admin/trade/finance/issuers', [\App\Http\Controllers\RaTradeInvoiceIssuerSettingsController::class,'index'])->name('ra.trade.finance.issuers');
 \Illuminate\Support\Facades\Route::post('admin/trade/finance/issuers', [\App\Http\Controllers\RaTradeInvoiceIssuerSettingsController::class,'store'])->name('ra.trade.finance.issuers.store');
});

// T17 Phase4B: internal draft ONLY. Controller enforces superadmin and completed-job rules.
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
    \Illuminate\Support\Facades\Route::get('admin/trade/finance/drafts',[\App\Http\Controllers\RaTradeInvoiceDraftController::class,'index'])->name('ra.trade.finance.drafts');
    \Illuminate\Support\Facades\Route::get('admin/trade/finance/drafts/{invoiceId}',[\App\Http\Controllers\RaTradeInvoiceDraftController::class,'show'])->whereNumber('invoiceId')->name('ra.trade.finance.drafts.show');
    \Illuminate\Support\Facades\Route::post('admin/trade/finance/drafts/from-job/{jobId}',[\App\Http\Controllers\RaTradeInvoiceDraftController::class,'store'])->whereNumber('jobId')->name('ra.trade.finance.drafts.store');
});

// T18: trade cases + read-only operations report, participant authorization in controllers.
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
    \Illuminate\Support\Facades\Route::get('pos/trade/jobs/{jobId}/cases', [\App\Http\Controllers\RaTradeCaseController::class,'index'])->whereNumber('jobId')->name('ra.trade.cases.index');
    \Illuminate\Support\Facades\Route::post('pos/trade/jobs/{jobId}/cases', [\App\Http\Controllers\RaTradeCaseController::class,'store'])->whereNumber('jobId')->name('ra.trade.cases.store');
    \Illuminate\Support\Facades\Route::get('pos/trade/jobs/{jobId}/cases/{caseId}', [\App\Http\Controllers\RaTradeCaseController::class,'show'])->whereNumber('jobId')->whereNumber('caseId')->name('ra.trade.cases.show');
    \Illuminate\Support\Facades\Route::post('pos/trade/jobs/{jobId}/cases/{caseId}', [\App\Http\Controllers\RaTradeCaseController::class,'update'])->whereNumber('jobId')->whereNumber('caseId')->name('ra.trade.cases.update');
    \Illuminate\Support\Facades\Route::get('pos/trade/operations-report', [\App\Http\Controllers\RaTradeOpsReportController::class,'index'])->name('ra.trade.ops.report');
});
// T17 Phase 5A: superadmin-only READ-ONLY payment ledger. No mutation routes.
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
    \Illuminate\Support\Facades\Route::get('admin/trade/finance/ledger',[\App\Http\Controllers\RaTradePaymentLedgerController::class,'index'])->name('ra.trade.finance.ledger');
    \Illuminate\Support\Facades\Route::get('admin/trade/finance/ledger/{invoiceId}',[\App\Http\Controllers\RaTradePaymentLedgerController::class,'show'])->whereNumber('invoiceId')->name('ra.trade.finance.ledger.show');
});

// T18 admin read-only Trade Job Oversight; participant actions remain restricted.
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function(){
 \Illuminate\Support\Facades\Route::get('admin/trade/jobs', [\App\Http\Controllers\RaTradeAdminOversightController::class,'index'])->name('ra.trade.admin.jobs');
 \Illuminate\Support\Facades\Route::get('admin/trade/jobs/{jobId}', [\App\Http\Controllers\RaTradeAdminOversightController::class,'show'])->whereNumber('jobId')->name('ra.trade.admin.jobs.show');
});

// C01–C08 Corporate Repairs internal pilot — shop role enforced in controller.
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
    \Illuminate\Support\Facades\Route::get('pos/corporate', [\App\Http\Controllers\RaCorporatePilotController::class, 'index'])->name('ra.corporate.index');
    \Illuminate\Support\Facades\Route::post('pos/corporate/accounts', [\App\Http\Controllers\RaCorporatePilotController::class, 'accountStore'])->name('ra.corporate.account.store');
    \Illuminate\Support\Facades\Route::get('pos/corporate/accounts/{id}', [\App\Http\Controllers\RaCorporatePilotController::class, 'accountShow'])->whereNumber('id')->name('ra.corporate.account');
    \Illuminate\Support\Facades\Route::post('pos/corporate/accounts/{id}/sites', [\App\Http\Controllers\RaCorporatePilotController::class, 'siteStore'])->whereNumber('id')->name('ra.corporate.site.store');
    \Illuminate\Support\Facades\Route::post('pos/corporate/accounts/{id}/contracts', [\App\Http\Controllers\RaCorporatePilotController::class, 'contractStore'])->whereNumber('id')->name('ra.corporate.contract.store');
    \Illuminate\Support\Facades\Route::post('pos/corporate/accounts/{id}/credit', [\App\Http\Controllers\RaCorporatePilotController::class, 'creditSave'])->whereNumber('id')->name('ra.corporate.credit.save');
    \Illuminate\Support\Facades\Route::post('pos/corporate/accounts/{id}/credit/payments', [\App\Http\Controllers\RaCorporatePilotController::class, 'settlementStore'])->whereNumber('id')->name('ra.corporate.credit.payment');
    \Illuminate\Support\Facades\Route::post('pos/corporate/accounts/{id}/batches', [\App\Http\Controllers\RaCorporatePilotController::class, 'batchStore'])->whereNumber('id')->name('ra.corporate.batch.store');
    \Illuminate\Support\Facades\Route::get('pos/corporate/batches/{id}', [\App\Http\Controllers\RaCorporatePilotController::class, 'batchShow'])->whereNumber('id')->name('ra.corporate.batch');
    \Illuminate\Support\Facades\Route::post('pos/corporate/batches/{id}/devices/{deviceId}', [\App\Http\Controllers\RaCorporatePilotController::class, 'deviceUpdate'])->whereNumber('id')->whereNumber('deviceId')->name('ra.corporate.device.update');
    \Illuminate\Support\Facades\Route::post('pos/corporate/batches/{id}/custody', [\App\Http\Controllers\RaCorporatePilotController::class, 'custody'])->whereNumber('id')->name('ra.corporate.custody.store');
});


// C09 - Internal corporate workload reporting (read-only).
\Illuminate\Support\Facades\Route::middleware(['web', 'auth'])->group(function () {
    \Illuminate\Support\Facades\Route::get('pos/corporate/workload', [\App\Http\Controllers\RaCorporateWorkloadController::class, 'index'])->name('ra.corporate.workload');
    \Illuminate\Support\Facades\Route::get('pos/corporate/workload.csv', [\App\Http\Controllers\RaCorporateWorkloadController::class, 'export'])->name('ra.corporate.workload.export');
});


// C10 — Read-only corporate operational ageing watchlist (NOT contractual SLA enforcement).
\Illuminate\Support\Facades\Route::middleware(['web', 'auth'])->group(function () {
    \Illuminate\Support\Facades\Route::get('pos/corporate/ageing', [\App\Http\Controllers\RaCorporateAgeingController::class, 'index'])->name('ra.corporate.ageing');
    \Illuminate\Support\Facades\Route::get('pos/corporate/ageing.csv', [\App\Http\Controllers\RaCorporateAgeingController::class, 'export'])->name('ra.corporate.ageing.export');
});


// C11: internal corporate follow-up tasks (no emails / SLA enforcement).
\Illuminate\Support\Facades\Route::middleware(['web', 'auth'])->group(function () {
    \Illuminate\Support\Facades\Route::get('pos/corporate/followups', [\App\Http\Controllers\RaCorporateFollowupController::class, 'index'])->name('ra.corporate.followups');
    \Illuminate\Support\Facades\Route::post('pos/corporate/followups', [\App\Http\Controllers\RaCorporateFollowupController::class, 'store'])->name('ra.corporate.followups.store');
    \Illuminate\Support\Facades\Route::post('pos/corporate/followups/{id}/complete', [\App\Http\Controllers\RaCorporateFollowupController::class, 'complete'])->name('ra.corporate.followups.complete');
});


// C12: internal corporate reminder queue. No external sends.
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
 \Illuminate\Support\Facades\Route::get('pos/corporate/reminders',[\App\Http\Controllers\RaCorporateReminderController::class,'index'])->name('ra.corporate.reminders');
 \Illuminate\Support\Facades\Route::post('pos/corporate/reminders/settings',[\App\Http\Controllers\RaCorporateReminderController::class,'save'])->name('ra.corporate.reminders.settings');
 \Illuminate\Support\Facades\Route::post('pos/corporate/reminders/{id}/ack',[\App\Http\Controllers\RaCorporateReminderController::class,'acknowledge'])->name('ra.corporate.reminders.ack');
});


// C13 read-only corporate operations reporting.
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
 \Illuminate\Support\Facades\Route::get('pos/corporate/operations-report',[\App\Http\Controllers\RaCorporateOperationsReportController::class,'index'])->name('ra.corporate.operations.report');
 \Illuminate\Support\Facades\Route::get('pos/corporate/operations-report.csv',[\App\Http\Controllers\RaCorporateOperationsReportController::class,'export'])->name('ra.corporate.operations.export');
});


// C14 — corporate closeout and non-posting billing drafts
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
 \Illuminate\Support\Facades\Route::get('/pos/corporate/batches/{id}/closeout',[\App\Http\Controllers\RaCorporateCloseoutController::class,'show'])->whereNumber('id')->name('ra.corporate.closeout');
 \Illuminate\Support\Facades\Route::post('/pos/corporate/batches/{id}/closeout',[\App\Http\Controllers\RaCorporateCloseoutController::class,'close'])->whereNumber('id')->name('ra.corporate.closeout.store');
 \Illuminate\Support\Facades\Route::post('/pos/corporate/batches/{id}/billing-draft',[\App\Http\Controllers\RaCorporateCloseoutController::class,'billingDraft'])->whereNumber('id')->name('ra.corporate.billing.draft');
});

// C15 corporate billing non-posting draft approval
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
 \Illuminate\Support\Facades\Route::get('/pos/corporate/batches/{id}/billing-review',[\App\Http\Controllers\RaCorporateBillingApprovalController::class,'show'])->whereNumber('id')->name('ra.corporate.billing.review');
 \Illuminate\Support\Facades\Route::post('/pos/corporate/batches/{id}/billing-review',[\App\Http\Controllers\RaCorporateBillingApprovalController::class,'decide'])->whereNumber('id')->name('ra.corporate.billing.decide');
});

// C16 non-posting corporate invoice preparation
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
 \Illuminate\Support\Facades\Route::get('/pos/corporate/batches/{id}/invoice-preparation',[\App\Http\Controllers\RaCorporateInvoicePreparationController::class,'show'])->whereNumber('id')->name('ra.corporate.invoice.preparation');
 \Illuminate\Support\Facades\Route::post('/pos/corporate/batches/{id}/invoice-preparation',[\App\Http\Controllers\RaCorporateInvoicePreparationController::class,'store'])->whereNumber('id')->name('ra.corporate.invoice.preparation.store');
});

// C17 corporate finance register (internal/non-posting only)
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
    \Illuminate\Support\Facades\Route::get('/pos/corporate/finance-register', [\App\Http\Controllers\RaCorporateFinanceHandoverController::class,'index'])->name('ra.corporate.finance.register');
    \Illuminate\Support\Facades\Route::get('/pos/corporate/finance-register.csv', [\App\Http\Controllers\RaCorporateFinanceHandoverController::class,'export'])->name('ra.corporate.finance.export');
    \Illuminate\Support\Facades\Route::post('/pos/corporate/finance-register/{id}/handover', [\App\Http\Controllers\RaCorporateFinanceHandoverController::class,'handover'])->whereNumber('id')->name('ra.corporate.finance.handover');
});

// W101 - Customer device registry (scoped)
require __DIR__ . '/ra_w101_customer_devices.php';
require __DIR__ . '/ra_buyback_verification_routes.php';

// W102 repair condition intake
require __DIR__ . '/ra_w102_intake.php';

// W103 staff-to-staff custody, NOT customer handover
require __DIR__ . '/ra_w103_internal_custody.php';

// W104 courtesy loaner register, no repaired-device handover
require __DIR__ . '/ra_w104_loaners.php';

// W105 loaner asset inventory and audit
require __DIR__ . '/ra_w105_loaner_assets.php';

// W106 safe branch-specific repair storage positions
require __DIR__ . '/ra_w106_repair_storage.php';

// W108 — genuine recipient identity verification. Does not unlock W84.
require __DIR__ . '/ra_w108_collection_identity.php';

// W109 — immutable issued repair invoice register. W84 unaffected.
require __DIR__ . '/ra_w109_issued_invoice.php';

// W110: internal verified-receipt evidence allocation to W109. Never unlock W84.
require __DIR__ . '/ra_w110_invoice_allocations.php';

require __DIR__."/ra_w111_customer_complaints.php";

require __DIR__."/ra_w116_notifications.php";

// W118 Customer Service module access permissions
require __DIR__.'/ra_w118_staff_module_access.php';

// W119 read-only financial preflight
require __DIR__ . "/ra_w119_void_preflight.php";

// W122: read-only scoped shop API foundation.
require __DIR__.'/ra_w122_secure_api.php';

// W123: scoped website booking intake.
require __DIR__.'/ra_w123_booking_api.php';
// S1–S5 website settings.
require __DIR__.'/ra_website_settings.php';
require __DIR__.'/ra_lookup.php';
require __DIR__.'/ra_identity.php';

// W124: shop-scoped read-only booking status.
require __DIR__.'/ra_w124_booking_status.php';

// W126: read-only catalogue API
require __DIR__.'/ra_w126_catalogue_api.php';

// W142-C: read-only repair evidence diagnostic. W84 remains locked.
require __DIR__ . "/ra_w142_routes.php";

require __DIR__.'/storefront-routes.php';

// Owner-reviewed evidence lineage for reselling a fully returned margin unit.
require __DIR__.'/ra_margin_resale.php';

// Printable, scoped customer refund/credit documents.
require __DIR__.'/ra_retail_documents.php';

// Link a completed refund to its separately paid replacement sale.
require __DIR__.'/ra_retail_exchanges.php';

// Existing retail document numbers and recorded payment/refund allocations.
require __DIR__.'/ra_retail_invoices.php';

// Review, prepare and explicitly dispatch a submitted purchase order.
require __DIR__.'/ra_purchase_order_dispatch.php';

// Operator-recorded printer/scanner checks and a non-transactional sample receipt.
require __DIR__.'/ra_hardware_readiness.php';

// Customer contact matching and explicit, channel-specific marketing choices.
require __DIR__.'/ra_customer_records.php';

// Disabled-by-default hosted Stripe payments with a route-local signed webhook.
require __DIR__.'/ra_retail_stripe.php';

// Recorded split tenders, later balance collection and immutable goods credits.
require __DIR__.'/ra_retail_payment_accounts.php';

// Read-only quick cart lookup within the selected permitted branch.
require __DIR__.'/ra_retail_cart_lookup.php';
require __DIR__.'/ra_bulk_sales.php';
require __DIR__.'/ra_desktop_devices.php';
require __DIR__.'/ra_mobile_staff.php';
require __DIR__.'/ra_customer_market.php';
require __DIR__.'/ra_mobile_admin.php';

// Shop owners register their customer website domains.
require __DIR__.'/ra_website_domains.php';

// Bulk percentage price changes for retail, trade, web and app prices.
require __DIR__.'/ra_bulk_pricing.php';

// Card terminals (SumUp, Worldpay) connected to checkout.
require __DIR__.'/ra_card_terminals.php';

// Marketplace connections (Back Market first; Shopify, eBay, Etsy, Amazon later).
require __DIR__.'/ra_marketplaces.php';

// Browser assist: consent-based view and control of a customer's Chrome tab.
require __DIR__.'/ra_browser_assist.php';
require __DIR__.'/ra_page_help.php';
require __DIR__.'/ra_shop_move.php';
require __DIR__.'/ra_ai_staff.php';
require __DIR__.'/ra_agent_pro.php';
require __DIR__.'/ra_videos.php';
require __DIR__.'/ra_seller_ids.php';
require __DIR__.'/ra_agent_chat.php';

// Super Admin research tools (official Meta and TikTok APIs, no scraping).
require __DIR__.'/ra_research.php';
require __DIR__.'/ra_google_drive.php';
require __DIR__.'/ra_google_connect.php';

// Websites and apps sold to shops (super admin prices, platform Stripe).
require __DIR__.'/ra_platform_store.php';

// Universal hardware preferences: additive, owner/manager scoped, no raw device commands.
\Illuminate\Support\Facades\Route::get('/pos/hardware/setup', [\App\Http\Controllers\RaUniversalHardwareController::class, 'index'])->middleware('auth')->name('ra.hardware.universal.index');
\Illuminate\Support\Facades\Route::post('/pos/hardware/setup', [\App\Http\Controllers\RaUniversalHardwareController::class, 'save'])->middleware('auth')->name('ra.hardware.universal.save');
\Illuminate\Support\Facades\Route::get('/pos/hardware/setup/sample', [\App\Http\Controllers\RaUniversalHardwareController::class, 'sample'])->middleware('auth')->name('ra.hardware.universal.sample');

// RA Repair Quote Email candidate (owner-only controller, explicit confirmation).
\Illuminate\Support\Facades\Route::middleware(['web', 'auth'])->group(function () {
    \Illuminate\Support\Facades\Route::get('pos/repair-quotes/{id}/versions/{version}/email', [\App\Http\Controllers\RaRepairQuoteEmailController::class, 'show'])->whereNumber('id')->whereNumber('version')->name('ra.quote_email.show');
    \Illuminate\Support\Facades\Route::post('pos/repair-quotes/{id}/versions/{version}/email', [\App\Http\Controllers\RaRepairQuoteEmailController::class, 'send'])->whereNumber('id')->whereNumber('version')->name('ra.quote_email.send');
});

// Soft Access CRM: My Business Services portal.
require __DIR__.'/ra_business_services.php';

// Shop-branded POS addresses (super admin).
require __DIR__.'/ra_frontend_sites.php';
require __DIR__.'/ra_hosting_setup.php';
require __DIR__.'/ra_hosting_publish.php';
require __DIR__.'/ra_enom.php';
require __DIR__.'/ra_seo.php';
require __DIR__ . '/ra_stock_requests.php';
require __DIR__ . '/ra_platform_billing.php';
require __DIR__ . '/ra_bank_transfer.php';
require __DIR__ . '/ra_paid_offline.php';
require __DIR__ . '/ra_shop_delivery.php';
require __DIR__ . '/ra_clear_test_data.php';
require __DIR__ . '/ra_legal.php';
require __DIR__ . '/ra_gift_cards.php';
require __DIR__ . '/ra_trade_credit.php';
require __DIR__ . '/ra_platform_accounts.php';
require __DIR__ . '/ra_direct_debit.php';
require __DIR__ . '/ra_whatsapp_inbox.php';
require __DIR__ . '/ra_whatsapp_promos.php';
require __DIR__ . '/ra_loyalty.php';
require __DIR__ . '/ra_staff_commissions.php';
require __DIR__ . '/ra_staff_hours.php';
require __DIR__ . '/ra_shop_reports.php';
require __DIR__ . '/ra_ticket_tools.php';
require __DIR__ . '/ra_ticket_sections.php';
require __DIR__ . '/ra_stock_tools.php';
require __DIR__ . '/ra_account_tools.php';
require __DIR__ . '/ra_all_pages.php';
require __DIR__ . '/ra_ai_guide.php';
require __DIR__ . '/ra_till_extras.php';
require __DIR__ . '/ra_shop_dashboard.php';
require __DIR__ . '/ra_estimates.php';
require __DIR__ . '/ra_buying.php';
require __DIR__ . '/ra_till_care.php';
require __DIR__ . '/ra_customer_groups.php';
require __DIR__ . '/ra_dispatch_cutoffs.php';
require __DIR__ . '/ra_sounds.php';
require __DIR__ . '/ra_diagnostics.php';
require __DIR__ . '/ra_display_signatures.php';
require __DIR__ . '/ra_desktop.php';
require __DIR__ . '/ra_computers.php';
require __DIR__ . '/ra_accounting.php';
require __DIR__ . '/ra_privacy_lock.php';
require __DIR__ . '/ra_shutdown.php';
require __DIR__ . '/ra_logins.php';
require __DIR__ . '/ra_appearance.php';
require __DIR__ . '/ra_plan.php';
require __DIR__ . '/ra_trade_pos.php';
require __DIR__ . '/ra_trade_invites.php';
require __DIR__ . '/ra_storefront_themes.php';
require __DIR__ . '/ra_site_copy.php';
require __DIR__ . '/ra_live_support.php';
require __DIR__ . '/ra_live_chat.php';
require __DIR__ . '/ra_website_renewal.php';
require __DIR__.'/ra_newsletter.php';
require __DIR__.'/ra_email_management.php';
require __DIR__.'/ra_business_email.php';
require __DIR__ . '/ra_trial.php';
require __DIR__ . '/ra_website_home.php';
require __DIR__ . '/ra_price_drafts.php';
require __DIR__ . '/ra_stock_drafts.php';
require __DIR__ . '/ra_customer_comms.php';
require __DIR__ . '/ra_marketing.php';
require __DIR__ . '/ra_marketing_screens.php';
require __DIR__ . '/ra_social_screens.php';
require __DIR__ . '/ra_grow.php';
require __DIR__ . '/ra_phone_trade.php';
require __DIR__ . '/ra_trade_site.php';
require __DIR__ . '/ra_phone_layout.php';
require __DIR__ . '/ra_wallet.php';
require __DIR__ . '/ra_email_designs.php';
require __DIR__ . '/ra_pos_tools.php';
require __DIR__ . '/ra_aftercare.php';
require __DIR__ . '/ra_till_discounts.php';
require __DIR__ . '/ra_platform_tools.php';
require __DIR__ . '/ra_website_widget.php';
require __DIR__ . '/ra_connections.php';
require __DIR__ . '/ra_print_agent.php';
require __DIR__ . '/ra_google_calendar.php';
require __DIR__ . '/ra_whatsapp.php';
require __DIR__ . '/ra_zapier.php';
require __DIR__ . '/ra_customer_notify.php';
require __DIR__ . '/ra_repair_photos.php';
require __DIR__ . '/ra_stocktake.php';
require __DIR__ . '/ra_refurb.php';
require __DIR__ . '/ra_supplier_catalogue.php';
require __DIR__ . '/ra_trade_website.php';
require __DIR__ . '/ra_device_pricing.php';
require __DIR__ . '/ra_spt.php';
require __DIR__ . '/ra_price_grid.php';
require __DIR__ . '/ra_menu_edit.php';
require __DIR__ . '/ra_price_grids.php';
require __DIR__ . '/ra_notification_panel.php';
require __DIR__ . '/ra_delivery_hub.php';
require __DIR__ . '/ra_giveaways.php';
require __DIR__ . '/ra_starter_menus.php';
require __DIR__ . '/ra_help_guides.php';
require __DIR__ . '/ra_pos_updates.php';
require __DIR__ . '/ra_support_chat.php';
require __DIR__ . '/ra_accessories_theme.php';
require __DIR__ . '/ra_trade_tracking.php';
require __DIR__ . '/ra_damaged_stock.php';
require __DIR__ . '/ra_connector.php';

// Super Admin > Keep it free (owner, 18 Dec 2026): one switch that stops every Repair Access charge.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/admin/commercial-settings', [\App\Http\Controllers\RaCommercialSettingsController::class, 'show'])->name('ra.admin.commercial');
    Route::post('/admin/commercial-settings', [\App\Http\Controllers\RaCommercialSettingsController::class, 'save'])->name('ra.admin.commercial.save');
    Route::get('/admin/keep-free', [\App\Http\Controllers\RaKeepFreeController::class, 'show'])->name('ra.admin.keep-free');
    Route::post('/admin/keep-free', [\App\Http\Controllers\RaKeepFreeController::class, 'save'])->name('ra.admin.keep-free.save');
});

// Isolated review. No production route, even if a feature switch is set.
if (app()->environment('testing')) {
    Route::post('/pos/imei-consent/{action}', \App\Http\Controllers\RaImeiConsentController::class)
        ->whereIn('action', ['grant', 'check', 'status', 'withdraw'])->middleware('auth');
}
