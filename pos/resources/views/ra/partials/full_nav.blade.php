{{-- The full sidebar for every role. Also read by the starter menu hubs (17 Dec brief, item 3), so access rules stay in one place. --}}
            <div class="nav-label">Workspace</div>
            @if(auth()->user()->ra_role === 'super_admin')
                <a href="{{ route('ra.admin') }}" class="nav-link {{ request()->routeIs('ra.admin') ? 'active' : '' }}"><span class="nav-icon">◫</span> Overview & Shops</a>
                <a href="{{ route('ra.admin.all-pages') }}" class="nav-link {{ request()->routeIs('ra.admin.all-pages') ? 'active' : '' }}"><span class="nav-icon">≡</span> All pages</a>
                <a href="{{ route('ra.admin.activity') }}" class="nav-link {{ request()->routeIs('ra.admin.activity') ? 'active' : '' }}"><span class="nav-icon">◷</span> Activity log</a>
                    <a href="{{ route('ra.master.manage') }}" class="nav-link {{ request()->routeIs('ra.master.manage') ? 'active' : '' }}"><span class="nav-icon" aria-hidden="true">▦</span> Catalogue</a>
                    @if(\Illuminate\Support\Facades\Route::has('ra.admin.keep-free') && \Illuminate\Support\Facades\Schema::hasTable('ra_platform_flags'))<a href="{{ route('ra.admin.keep-free') }}" class="nav-link {{ request()->routeIs('ra.admin.keep-free*') ? 'active' : '' }}"><span class="nav-icon">£</span> Keep it free: {{ \App\Services\RaKeepFree::on() ? 'ON' : 'off' }}</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.admin.billing'))<a href="{{ route('ra.admin.billing') }}" class="nav-link {{ request()->routeIs('ra.admin.billing*') && !request()->routeIs('ra.admin.billing.bank*') ? 'active' : '' }}"><span class="nav-icon">£</span> Commissions &amp; billing</a>@endif
                    @if(\App\Services\RaBankTransfer::live())@php $raBankDue = \App\Services\RaBankTransfer::waiting(); @endphp<a href="{{ route('ra.admin.billing.bank') }}" class="nav-link {{ request()->routeIs('ra.admin.billing.bank*') ? 'active' : '' }}"><span class="nav-icon">£</span> Bank payments{{ $raBankDue ? ' ('.$raBankDue.')' : '' }}</a>@endif
                    @if(\App\Services\RaWallet::invitesOn() || \App\Services\RaWallet::walletOn())<a href="{{ route('ra.admin.wallet') }}" class="nav-link {{ request()->routeIs('ra.admin.wallet*') ? 'active' : '' }}"><span class="nav-icon">£</span> Invites &amp; wallet</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.admin.company') && \App\Services\RaCompanyDetails::installed())<a href="{{ route('ra.admin.company') }}" class="nav-link {{ request()->routeIs('ra.admin.company*') ? 'active' : '' }}"><span class="nav-icon">§</span> Company &amp; legal details</a>@endif
                    @if(\App\Services\RaHelpGuides::available())<a href="{{ route('ra.help.admin') }}" class="nav-link {{ request()->routeIs('ra.help.admin*') ? 'active' : '' }}"><span class="nav-icon">?</span> Help guides</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.admin.store'))<a href="{{ route('ra.admin.store') }}" class="nav-link {{ request()->routeIs('ra.admin.store*') ? 'active' : '' }}"><span class="nav-icon">★</span> Online platform prices</a>@endif
                    @if(config('ra_customer_market.enabled'))<a href="{{ route('ra.admin.customer_app') }}" class="nav-link {{ request()->routeIs('ra.admin.customer_app*') ? 'active' : '' }}"><span class="nav-icon">▣</span> Customer app listings</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.admin.frontend'))<a href="{{ route('ra.admin.frontend') }}" class="nav-link {{ request()->routeIs('ra.admin.frontend*') ? 'active' : '' }}"><span class="nav-icon">◎</span> Shop POS addresses</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.admin.hosting') && \App\Services\RaHostingAutoSetup::installed())<a href="{{ route('ra.admin.hosting') }}" class="nav-link {{ request()->routeIs('ra.admin.hosting*') ? 'active' : '' }}"><span class="nav-icon">◎</span> Signup auto-setup</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.trade-invite-terms.index') && \App\Services\RaTradeInvites::enabled() && \App\Services\RaTradeInviteTerms::available())<a href="{{ route('ra.trade-invite-terms.index') }}" class="nav-link {{ request()->routeIs('ra.trade-invite-terms*') ? 'active' : '' }}"><span class="nav-icon">✉</span> Invited shop pricing</a>@endif
                <!-- RA_W272_OVERVIEW_FIRST -->
    <div class="nav-label">Wholesale Marketplace</div>
    <a href="{{ route('ra.wholesale.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.admin*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Applications</a>
    <a href="{{ route('ra.wholesale.catalogue.review') }}" class="nav-link {{ request()->routeIs('ra.wholesale.catalogue.review*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Product Reviews</a>
    <!-- RA_W42_LINK -->
    <a href="{{ route('ra.wholesale.stock.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.stock.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Quantity Change Audit</a>
    <!-- RA_W28_ORDER_NAV -->
    <a href="{{ route('ra.wholesale.orders.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.orders.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Order Oversight</a>
    <!-- RA_W55_LINK -->
    <a href="{{ route('ra.wholesale.exposure.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.exposure.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Availability Risk</a>
    <!-- RA_W58_LINK -->
    <a href="{{ route('ra.wholesale.launch.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.launch.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Launch Readiness</a>
    <!-- RA_W46_LINK -->
    <a href="{{ route('ra.wholesale.fees.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.fees.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Fee Estimate Review</a>
    <!-- RA_W47_LINK -->
    <a href="{{ route('ra.wholesale.reconcile.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.reconcile.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Reconciliation Oversight</a>
    <!-- RA_W45_LINK -->
    <a href="{{ route('ra.wholesale.terms.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.terms.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Payment Terms Oversight</a>
    <!-- RA_W43_LINK -->
    <a href="{{ route('ra.wholesale.reviews.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.reviews.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Feedback Moderation</a>
    <!-- RA_W32_HANDOFF -->
    <a href="{{ route('ra.wholesale.handoffs.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.handoffs.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Handover Oversight</a>
    <!-- RA_W34_LINK -->
    <a href="{{ route('ra.wholesale.intake.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.intake.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Intake Oversight</a>
    <!-- RA_W48_LINK -->
    <a href="{{ route('ra.wholesale.inspection.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.inspection.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Inspection Oversight</a>
    <!-- RA_W49_LINK -->
    <a href="{{ route('ra.wholesale.grnlink.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.grnlink.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> PO Handoff Oversight</a>
    <!-- RA_W52_GRN_READINESS -->
    <a href="{{ route('ra.wholesale.grnreadiness.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.grnreadiness.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> GRN Readiness Oversight</a>
    <!-- RA_W33_LINK -->
    <a href="{{ route('ra.wholesale.disputes.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.disputes.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Dispute Oversight</a>
    <!-- RA_W31_TIER_PRICING -->
    <a href="{{ route('ra.wholesale.tiers.review') }}" class="nav-link {{ request()->routeIs('ra.wholesale.tiers.review') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Pricing Reviews</a>
                <div class="nav-label">Platform modules</div>
                @if(Route::has('ra.admin.theme-catalogue') && \App\Services\RaThemeShop::enabled())
                    <a href="{{ route('ra.admin.theme-catalogue') }}" class="nav-link {{ request()->routeIs('ra.admin.theme-catalogue*') ? 'active' : '' }}"><span class="nav-icon">🎨</span> Theme Catalogue</a>
                @endif
                @if(Route::has('ra.admin.verifications') && \App\Services\RaShopVerification::enabled())
                    <a href="{{ route('ra.admin.verifications') }}" class="nav-link {{ request()->routeIs('ra.admin.verifications*') ? 'active' : '' }}"><span class="nav-icon">✓</span> Shop Verification</a>
                @endif
                @if(Route::has('ra.trade.admin'))
                    <a href="{{ route('ra.trade.admin') }}" class="nav-link {{ request()->routeIs('ra.trade.admin*') ? 'active' : '' }}"><span class="nav-icon">◇</span> Trade Provider Approvals</a>
                @endif
                <div class="nav-label">Trade Finance</div>
                @if(Route::has('ra.trade.finance.ledger'))
                    <a href="{{ route('ra.trade.finance.ledger') }}" class="nav-link {{ request()->routeIs('ra.trade.finance.ledger*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Payment Ledger</a>
                @endif
                @if(Route::has('ra.trade.finance.rates'))
                    <a href="{{ route('ra.trade.finance.rates') }}" class="nav-link {{ request()->routeIs('ra.trade.finance.rates*') ? 'active' : '' }}"><span class="nav-icon">%</span> Commission Settings</a>
                @endif
                @if(Route::has('ra.trade.finance.preview'))
                    <a href="{{ route('ra.trade.finance.preview') }}" class="nav-link {{ request()->routeIs('ra.trade.finance.preview*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Invoice Previews</a>
                @endif
                <a href="{{ route('ra.trade.admin.jobs') }}" class="nav-link {{ request()->routeIs('ra.trade.admin.jobs*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Trade Job Oversight</a>
                <a href="{{ route('ra.support') }}" class="nav-link {{ request()->routeIs('ra.support*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Support centre</a>
                <!-- RA_W112_ORDERED_ADMIN -->
                @if(Route::has('ra.w111.complaints.index'))
                <div class="nav-label">Customer Service</div>
                <a href="{{ route('ra.w111.complaints.index') }}" class="nav-link {{ request()->routeIs('ra.w111.complaints.*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Customer Complaints</a>
                <!-- RA_W116_NOTIFICATION_LINK -->
                @if(Route::has('ra.w116.notifications.index'))
                <a href="{{ route('ra.w116.notifications.index') }}" class="nav-link {{ request()->routeIs('ra.w116.notifications.*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Complaint Notifications</a>
                @endif
                @endif

                @if(\Illuminate\Support\Facades\Route::has('ra.admin.marketing') && \App\Services\RaMarketing::enabled())<a href="{{ route('ra.admin.marketing') }}" class="nav-link {{ request()->routeIs('ra.admin.marketing*') ? 'active' : '' }}"><span class="nav-icon">✺</span> Marketing Studio prices</a>@endif
                @if(\Illuminate\Support\Facades\Route::has('ra.admin.mailbox-settings') && \Illuminate\Support\Facades\Schema::hasTable('ra_mailbox_pricing'))<a href="{{ route('ra.admin.mailbox-settings') }}" class="nav-link {{ request()->routeIs('ra.admin.mailbox-settings*') ? 'active' : '' }}"><span class="nav-icon">✉</span> Mailbox settings</a>@endif
                @if(\Illuminate\Support\Facades\Route::has('ra.admin.growth'))<a href="{{ route('ra.admin.growth') }}" class="nav-link {{ request()->routeIs('ra.admin.growth*') ? 'active' : '' }}"><span class="nav-icon">✦</span> Growth Centre offers</a>@endif
                <a href="{{ route('ra.w128.apis.index') }}" class="nav-link {{ request()->routeIs('ra.w128.apis.*') ? 'active' : '' }}"><span class="nav-icon">⌁</span> Website APIs</a>
<!-- RA_W26_ADMIN_LINK -->
<span class="nav-link unavailable"><span class="nav-icon">▣</span> Marketplace · Upcoming</span>
            @else
                <a href="{{ route('ra.pos') }}" class="nav-link {{ request()->routeIs('ra.pos') ? 'active' : '' }}"><span class="nav-icon">◫</span> Overview</a>
                <!-- RA_W272_OVERVIEW_FIRST -->
                @if(\Illuminate\Support\Facades\Route::has('ra.hub.marketplace') && in_array(auth()->user()->ra_role, ['owner','manager'], true))
                <a href="{{ route('ra.hub.marketplace') }}" class="nav-link {{ request()->routeIs('ra.hub.marketplace') ? 'active' : '' }}"><span class="nav-icon">▦</span> Marketplace</a>
                @endif
                @if(\Illuminate\Support\Facades\Route::has('ra.hub.customer_services') && in_array(auth()->user()->ra_role, ['owner','manager','cashier','technician','staff'], true))
                <a href="{{ route('ra.hub.customer_services') }}" class="nav-link {{ request()->routeIs('ra.hub.customer_services') ? 'active' : '' }}"><span class="nav-icon">◷</span> Customer Services</a>
                @endif
                @if(\Illuminate\Support\Facades\Route::has('ra.marketing') && \App\Services\RaMarketing::enabled() && in_array(auth()->user()->ra_role, ['owner','manager'], true))
                <a href="{{ route('ra.marketing') }}" class="nav-link {{ request()->routeIs('ra.marketing*') ? 'active' : '' }}"><span class="nav-icon">✺</span> Marketing Studio</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.discounts') && (\App\Services\RaTillDiscounts::available() || \App\Services\RaMultibuy::available() || \App\Services\RaGiveaways::available()))
                <a href="{{ route('ra.discounts') }}" class="nav-link {{ request()->routeIs('ra.discounts*') ? 'active' : '' }}"><span class="nav-icon">%</span> Discounts and promo codes</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.aftercare.templates') && \App\Services\RaRepairAftercare::waiversOn())
                <a href="{{ route('ra.aftercare.templates') }}" class="nav-link {{ request()->routeIs('ra.aftercare.templates') ? 'active' : '' }}"><span class="nav-icon">✎</span> Repair forms</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.aftercare.reviews') && \App\Services\RaRepairAftercare::reviewsOn((int) auth()->user()->ra_shop_id))
                <a href="{{ route('ra.aftercare.reviews') }}" class="nav-link {{ request()->routeIs('ra.aftercare.reviews') ? 'active' : '' }}"><span class="nav-icon">★</span> Review requests</a>
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Route::has('ra.customers.duplicates') && \App\Services\Platform\RaCustomerMerge::available())
                <a href="{{ route('ra.customers.duplicates') }}" class="nav-link {{ request()->routeIs('ra.customers.duplicates','ra.customers.merge*') ? 'active' : '' }}"><span class="nav-icon">⧉</span> Duplicate customers</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.integrations') && (config('ra_platform_tools.integrations_directory') || \App\Services\Platform\RaWebhooks::available() || (config('ra_platform_tools.api_keys_enabled') && \Illuminate\Support\Facades\Schema::hasTable('ra_api_clients'))))
                <a href="{{ route('ra.integrations') }}" class="nav-link {{ request()->routeIs('ra.integrations*') ? 'active' : '' }}"><span class="nav-icon">⇄</span> Integrations</a>
                @endif
                {{-- Website booking widget now opens from the Website Management hub (brief 17 Dec, item 6). --}}
                @if(auth()->user()->ra_role === 'owner' && !\Illuminate\Support\Facades\Route::has('ra.website.hub') && \Illuminate\Support\Facades\Route::has('ra.website-widget') && \App\Services\Website\RaWebsiteWidget::available())
                <a href="{{ route('ra.website-widget') }}" class="nav-link {{ request()->routeIs('ra.website-widget*') ? 'active' : '' }}"><span class="nav-icon">⌘</span> Website booking widget</a>
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Route::has('ra.appointments') && \App\Services\Website\RaAppointments::available())
                <a href="{{ route('ra.appointments') }}" class="nav-link {{ request()->routeIs('ra.appointments*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Appointment settings</a>
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager','staff'], true) && \Illuminate\Support\Facades\Route::has('ra.device-checks') && \App\Services\Connections\RaDeviceChecks::available())
                <a href="{{ route('ra.device-checks') }}" class="nav-link {{ request()->routeIs('ra.device-checks*') ? 'active' : '' }}"><span class="nav-icon">⊘</span> IMEI checks</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.woocommerce') && \App\Services\Connections\RaWooCommerce::available())
                <a href="{{ route('ra.woocommerce') }}" class="nav-link {{ request()->routeIs('ra.woocommerce*') ? 'active' : '' }}"><span class="nav-icon">⇅</span> WooCommerce</a>
                @endif
                @if(\App\Services\RaGoogleConnect::on() && in_array(auth()->user()->ra_role, ['owner', 'manager'], true))
                <a href="{{ route('ra.google-connect') }}" class="nav-link {{ request()->routeIs('ra.google-connect*') ? 'active' : '' }}"><span class="nav-icon">G</span> Connect with Google</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.google-calendar') && \App\Services\Connections\RaGoogleCalendar::available())
                <a href="{{ route('ra.google-calendar') }}" class="nav-link {{ request()->routeIs('ra.google-calendar*') ? 'active' : '' }}"><span class="nav-icon">▦</span> Google Calendar</a>
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Route::has('ra.print-agent') && \App\Services\Printing\RaPrintAgent::available())
                <a href="{{ route('ra.print-agent') }}" class="nav-link {{ request()->routeIs('ra.print-agent*') ? 'active' : '' }}"><span class="nav-icon">⎙</span> Print agent</a>
                @endif
                @if(\Illuminate\Support\Facades\Route::has('ra.labels') && \App\Services\RaLabels::available())
                <a href="{{ route('ra.labels') }}" class="nav-link {{ request()->routeIs('ra.labels*') ? 'active' : '' }}"><span class="nav-icon">▥</span> Print labels</a>
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Route::has('ra.email-reports') && \App\Services\Platform\RaEmailReports::available())
                <a href="{{ route('ra.email-reports') }}" class="nav-link {{ request()->routeIs('ra.email-reports*') ? 'active' : '' }}"><span class="nav-icon">✉</span> Email reports</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.growth') && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'growth-centre'))
                <a href="{{ route('ra.growth') }}" class="nav-link {{ request()->routeIs('ra.growth*') ? 'active' : '' }}"><span class="nav-icon">✦</span> Business Growth Centre</a>
                @endif
                @if(\Illuminate\Support\Facades\Route::has('ra.hub.tips') && in_array(auth()->user()->ra_role, ['owner','manager'], true))
                <a href="{{ route('ra.hub.tips') }}" class="nav-link {{ request()->routeIs('ra.hub.tips') ? 'active' : '' }}"><span class="nav-icon">✦</span> Free Daily Marketing Tips</a>
                @if(\App\Services\Grow\Grow::for('academy', auth()->user()))
                <a href="{{ route('ra.academy') }}" class="nav-link {{ request()->routeIs('ra.academy*') ? 'active' : '' }}"><span class="nav-icon">✎</span> Academy</a>
                @endif
                @if(\App\Services\Grow\Grow::for('trade', auth()->user()))
                <a href="{{ route('ra.trade-signups') }}" class="nav-link {{ request()->routeIs('ra.trade-signups*') ? 'active' : '' }}"><span class="nav-icon">⇄</span> Trade sign-ups</a>
                @endif
                @if(\App\Services\Grow\Grow::for('domain', auth()->user()))
                <a href="{{ route('ra.domain') }}" class="nav-link {{ request()->routeIs('ra.domain*') ? 'active' : '' }}"><span class="nav-icon">⌂</span> Your website address</a>
                @endif
                @endif
    <div class="nav-label">Wholesale Marketplace</div>
    <a href="{{ route('ra.wholesale.application') }}" class="nav-link {{ request()->routeIs('ra.wholesale.application*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Supplier Application</a>
    <a href="{{ route('ra.wholesale.catalogue.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.catalogue.supplier*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Listings</a>
    <!-- RA_W42_LINK -->
    <a href="{{ route('ra.wholesale.stock.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.stock.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Stock Updates</a>
    <!-- RA_W55_LINK -->
    <a href="{{ route('ra.wholesale.exposure.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.exposure.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Availability Risk</a>
    <!-- RA_W54_LINK -->
    <a href="{{ route('ra.wholesale.csv.index') }}" class="nav-link {{ request()->routeIs('ra.wholesale.csv.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier CSV Imports</a>
    <!-- RA_W61_LINK -->
    <a href="{{ route('ra.wholesale.visibility.index') }}" class="nav-link {{ request()->routeIs('ra.wholesale.visibility.*') ? 'active' : '' }}"><span class="nav-icon">◫</span> Supplier Listing Visibility</a>
    <!-- RA_W28_ORDER_NAV -->
    <a href="{{ route('ra.wholesale.orders.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.orders.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Incoming Wholesale Enquiries</a>
    <!-- RA_W46_LINK -->
    <a href="{{ route('ra.wholesale.fees.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.fees.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Fee Estimates</a>
    <!-- RA_W47_LINK -->
    <a href="{{ route('ra.wholesale.reconcile.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.reconcile.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Reconciliation</a>
    <!-- RA_W45_LINK -->
    <a href="{{ route('ra.wholesale.terms.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.terms.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Payment Terms</a>
    <!-- RA_W43_LINK -->
    <a href="{{ route('ra.wholesale.reviews.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.reviews.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Feedback</a>
    <!-- RA_W32_HANDOFF -->
    <a href="{{ route('ra.wholesale.handoffs.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.handoffs.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Handover</a>
    <!-- RA_W33_LINK -->
    <a href="{{ route('ra.wholesale.disputes.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.disputes.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Disputes</a>
    <!-- RA_W31_TIER_PRICING -->
    <a href="{{ route('ra.wholesale.tiers.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.tiers.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Volume Pricing</a>
    <!-- RA_W63_MARKETPLACE_LINK -->
    <a href="{{ route('ra.wholesale.marketplace.home') }}" class="nav-link {{ request()->routeIs('ra.wholesale.marketplace.*') ? 'active' : '' }}"><span class="nav-icon">▦</span> Wholesale Marketplace</a>
    <a href="{{ route('ra.wholesale.catalogue.browse') }}" class="nav-link {{ request()->routeIs('ra.wholesale.catalogue.browse*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Catalogue</a>
    <!-- RA_W28_ORDER_NAV -->
    <a href="{{ route('ra.wholesale.orders.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.orders.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Order Requests</a>
    <!-- RA_W46_LINK -->
    <a href="{{ route('ra.wholesale.fees.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.fees.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Buyer Fee Estimates</a>
    <!-- RA_W47_LINK -->
    <a href="{{ route('ra.wholesale.reconcile.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.reconcile.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Buyer Reconciliation</a>
    <!-- RA_W45_LINK -->
    <a href="{{ route('ra.wholesale.terms.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.terms.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Buyer Payment Terms</a>
    <!-- RA_W44_LINK -->
    <a href="{{ route('ra.wholesale.cart.index') }}" class="nav-link {{ request()->routeIs('ra.wholesale.cart.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Multi-Supplier Cart</a>
    <!-- RA_W43_LINK -->
    <a href="{{ route('ra.wholesale.reviews.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.reviews.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Buyer Feedback</a>
    <!-- RA_W32_HANDOFF -->
    <a href="{{ route('ra.wholesale.handoffs.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.handoffs.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Handover</a>
    <!-- RA_W34_LINK -->
    <a href="{{ route('ra.wholesale.intake.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.intake.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Intake Drafts</a>
    <!-- RA_W48_LINK -->
    <a href="{{ route('ra.wholesale.inspection.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.inspection.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Buyer Inspections</a>
    <!-- RA_W49_LINK -->
    <a href="{{ route('ra.wholesale.grnlink.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.grnlink.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> PO / GRN Handoff</a>
    <!-- RA_W52_GRN_READINESS -->
    <a href="{{ route('ra.wholesale.grnreadiness.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.grnreadiness.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Goods Receipt Readiness</a>
    <!-- RA_W51_READINESS -->
    <a href="{{ route('ra.wholesale.po.readiness') }}" class="nav-link {{ request()->routeIs('ra.wholesale.po.readiness') ? 'active' : '' }}"><span class="nav-icon">▤</span> PO Readiness</a>
    <!-- RA_W33_LINK -->
    <a href="{{ route('ra.wholesale.disputes.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.disputes.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Disputes</a>
    <!-- RA_W31_TIER_PRICING -->
    <a href="{{ route('ra.wholesale.tiers.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.tiers.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Volume Pricing</a>
                <div class="nav-label">Store operations</div>
                @if(in_array(auth()->user()->ra_role, ['owner','manager','cashier'], true))
                    @include('ra.counter-shortcuts', ['sidebar' => true])
                    <a href="{{ route('ra.hardware') }}" class="nav-link {{ request()->routeIs('ra.hardware') ? 'active' : '' }}"><span class="nav-icon">▤</span> Hardware & Printing</a>
                    <!-- RA_UNIVERSAL_HARDWARE_NAV_20261202 -->
                    <a href="{{ route('ra.hardware.universal.index') }}" class="nav-link {{ request()->routeIs('ra.hardware.universal.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Universal Hardware Settings</a>
                    <a href="{{ route('ra.returns.index') }}" class="nav-link {{ request()->routeIs('ra.returns.*', 'ra.financial.refund.*') ? 'active' : '' }}"><span class="nav-icon">↩</span> Returns &amp; Refunds</a>
                    <a href="{{ route('ra.invoices.index') }}" class="nav-link {{ request()->routeIs('ra.invoices.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Invoices &amp; Payments</a>
                    <a href="{{ route('ra.financial') }}" class="nav-link {{ request()->routeIs('ra.financial*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Financial</a>
                    <!-- RA_W772_CLEAN_VOID_MENU -->
                    @if(auth()->user()->ra_role === 'owner')
                    <a href="{{ route('ra.financial.clean-void.index') }}" class="nav-link {{ request()->routeIs('ra.financial.clean-void*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Clean Sale VOID Review</a>
                    @endif
<a href="{{ route('ra.reports') }}" class="nav-link {{ request()->routeIs('ra.reports') ? 'active' : '' }}"><span class="nav-icon">▤</span> Reports</a>

@if(auth()->check() && in_array(auth()->user()->ra_role, ['owner','manager'], true) && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'retail-vat'))
<a href="{{ route('ra.tax.review') }}" class="nav-link {{ request()->routeIs('ra.tax.review') ? 'active' : '' }}"><span class="nav-icon">▤</span> VAT Review</a>
<a href="{{ route('ra.tax.settings') }}" class="nav-link {{ request()->routeIs('ra.tax.settings*') ? 'active' : '' }}"><span class="nav-icon">▤</span> VAT Settings</a>
<a href="{{ route('ra.tax.branch.index') }}" class="nav-link {{ request()->routeIs('ra.tax.branch.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Branch VAT Settings</a>
<a href="{{ route('ra.tax.margin.index') }}" class="nav-link {{ request()->routeIs('ra.tax.margin.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Margin Evidence</a>
<a href="{{ route('ra.tax.preflight') }}" class="nav-link {{ request()->routeIs('ra.tax.preflight') ? 'active' : '' }}"><span class="nav-icon">▤</span> Margin Preflight</a>
@endif
                    @if(auth()->check() && in_array(auth()->user()->ra_role, ['owner','manager'], true))
                    <!-- RA_P23_PROCUREMENT_NAV -->
                    <a href="{{ route('ra.procurement.overview') }}" class="nav-link {{ request()->routeIs('ra.procurement.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Procurement Overview</a>
<!-- RA_W27_LINKS -->
<!-- RA_W26_OWNER_LINK -->
<a href="{{ route('ra.po.index') }}" class="nav-link {{ request()->routeIs('ra.po.*', 'ra.grn.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Purchase Orders</a>
                    @endif
                @endif
                @if(in_array(auth()->user()->ra_role,['owner','manager','cashier'],true))
                    <a href="{{ route('ra.fast_repair') }}" class="nav-link {{ request()->routeIs('ra.fast_repair*') ? 'active' : '' }}"><span class="nav-icon">＋</span> New Repair</a>
                @elseif(auth()->user()->ra_role === 'technician' && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'retail-repairs'))
                    <a href="{{ route('ra.fast_repair') }}" class="nav-link counter-action {{ request()->routeIs('ra.fast_repair*') ? 'active' : '' }}">Book Repair</a>
                @endif
                <a data-ra-repair-notifications href="{{ route('ra.repair_notifications.index') }}" class="nav-link {{ request()->routeIs('ra.repair_notifications.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Repair Notifications</a>

<!-- RA_W98_REPAIR_OPERATIONS_NAV -->
@if(auth()->check() && in_array(auth()->user()->ra_role, ['owner', 'manager'], true))
<a href="{{ route('ra.w98.operations.index') }}" class="nav-link {{ request()->routeIs('ra.w98.operations.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Repair Operations (10)</a>
@endif

<!-- RA_W91_REPAIR_REVIEW_HUB_NAV -->
@if(auth()->check() && in_array(auth()->user()->ra_role,['owner','manager'],true))
    <a href="{{ route('ra.w91.repair_review.index') }}" class="nav-link {{ request()->routeIs('ra.w91.repair_review.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Repair Review Hub</a>
@endif
<a href="{{ route('ra.repairs') }}" class="nav-link {{ request()->routeIs('ra.repairs*') ? 'active' : '' }}"><span class="nav-icon">◇</span> Repairs</a>

@if(auth()->check() && in_array(auth()->user()->ra_role,['owner','manager','staff'],true))
<a href="{{ route('ra.pos_repair_requests.create') }}" class="nav-link {{ request()->routeIs('ra.pos_repair_requests.*') ? 'active' : '' }}"><span class="nav-icon">◇</span> New Repair Request</a>
<a href="{{ route('ra.storefront.inbox') }}" class="nav-link"><span class="nav-icon">▤</span> Website Requests</a>
<a href="{{ route('ra.online_requests.index') }}" class="nav-link {{ request()->routeIs('ra.online_requests.*') ? 'active' : '' }}"><span class="nav-icon">◇</span> Online Repair Requests</a>
@endif
<a href="{{ route('ra.repair_quotes.index') }}" class="nav-link {{ request()->routeIs('ra.repair_quotes.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Repair Quotes</a>
<a href="{{ route('ra.repair_board') }}" class="nav-link {{ request()->routeIs('ra.repair_board','ra.repair_diag.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Repair Jobs Board</a>
@if(auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role, ['owner','manager','cashier','technician'], true) && \App\Services\Tickets\RaTicketTools::enabled((int) auth()->user()->ra_shop_id))
<a href="{{ route('ra.tickets.calendar') }}" class="nav-link {{ request()->routeIs('ra.tickets.calendar') ? 'active' : '' }}"><span class="nav-icon">▦</span> Repair calendar</a>
@if(in_array(auth()->user()->ra_role, ['owner','manager'], true))<a href="{{ route('ra.tickets.statuses') }}" class="nav-link {{ request()->routeIs('ra.tickets.statuses') ? 'active' : '' }}"><span class="nav-icon">◇</span> Ticket statuses</a>@endif
@endif
@if(auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role, ['owner','manager'], true) && \App\Services\Tickets\RaRepairCalculator::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.tickets.calculator') }}" class="nav-link {{ request()->routeIs('ra.tickets.calculator') ? 'active' : '' }}"><span class="nav-icon">£</span> Repair price calculator</a>@endif
@if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && Route::has('ra.spt') && \App\Services\Spt\RaSptDashboard::opens((int) auth()->user()->ra_shop_id))
                    <div class="nav-label">App Management</div>
                    <a href="{{ route('ra.spt') }}" class="nav-link {{ request()->routeIs('ra.spt*') ? 'active' : '' }}"><span class="nav-icon">▣</span> Old dashboard</a>
                @endif
                @if(Route::has('ra.price-grid') && \App\Http\Controllers\RaPriceGridController::allowed(auth()->user()))
                    <a href="{{ route('ra.price-grid') }}" class="nav-link {{ request()->routeIs('ra.price-grid*') ? 'active' : '' }}"><span class="nav-icon">▦</span> Price grid</a>
                @endif
                @if(Route::has('ra.prices') && \App\Services\Prices\RaPriceGrades::on((int) auth()->user()->ra_shop_id) && \App\Http\Controllers\RaDevicePriceGridController::allowed(auth()->user()))
                    <a href="{{ route('ra.prices') }}" class="nav-link {{ request()->routeIs('ra.prices*') ? 'active' : '' }}"><span class="nav-icon">▦</span> Prices</a>
                    @if(\App\Services\AccessoryPrices\RaAccessoryPriceSheet::on((int) auth()->user()->ra_shop_id))
                    <a href="{{ route('ra.grid.accessories') }}" class="nav-link {{ request()->routeIs('ra.grid.accessories*') ? 'active' : '' }}"><span class="nav-icon">▦</span> Accessory prices</a>
                    @endif
                @elseif(Route::has('ra.grid.repairs') && \App\Http\Controllers\RaDevicePriceGridController::allowed(auth()->user()))
                    <a href="{{ route('ra.grid.repairs') }}" class="nav-link {{ request()->routeIs('ra.grid.repairs*') ? 'active' : '' }}"><span class="nav-icon">▦</span> Repair prices grid</a>
                    <a href="{{ route('ra.grid.devices') }}" class="nav-link {{ request()->routeIs('ra.grid.devices*') ? 'active' : '' }}"><span class="nav-icon">▦</span> Buy and sell prices</a>
                    @if(\App\Services\AccessoryPrices\RaAccessoryPriceSheet::on((int) auth()->user()->ra_shop_id))
                    <a href="{{ route('ra.grid.accessories') }}" class="nav-link {{ request()->routeIs('ra.grid.accessories*') ? 'active' : '' }}"><span class="nav-icon">▦</span> Accessory prices</a>
                    @endif
                @endif
                @if(auth()->user()->ra_role === 'owner' && !\App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'retail-trade') && Route::has('ra.trade.jobs'))
                    <div class="nav-label">Trade Repairs</div>
                    <a href="{{ route('ra.trade.jobs') }}" class="nav-link {{ request()->routeIs('ra.trade.jobs*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Trade jobs (history)</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'retail-trade'))
                    <div class="nav-label">Trade Repairs</div>
                    @if(Route::has('ra.trade.directory'))
                        <a href="{{ route('ra.trade.directory') }}" class="nav-link {{ request()->routeIs('ra.trade.directory') ? 'active' : '' }}"><span class="nav-icon">⌕</span> Find Trade Providers</a>
                    @endif
                    @if(Route::has('ra.trade.notifications.index'))
<a href="{{ route('ra.trade.notifications.index') }}" class="nav-link {{ request()->routeIs('ra.trade.notifications.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Trade Notifications</a>
@endif
                    @if(Route::has('ra.trade.jobs'))
                        <a href="{{ route('ra.trade.jobs') }}" class="nav-link {{ request()->routeIs('ra.trade.jobs*') ? 'active' : '' }}"><span class="nav-icon">▤</span> My Trade Jobs</a>
                    @endif
                    @if(Route::has('ra.trade.mine'))
                        <a href="{{ route('ra.trade.mine') }}" class="nav-link {{ request()->routeIs('ra.trade.mine*', 'ra.trade.services.*') ? 'active' : '' }}"><span class="nav-icon">◇</span> Offer Trade Repairs</a>
                    @endif
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && Route::has('ra.trade.tracking') && \App\Services\RaTradeTracking::enabled())
                    <div class="nav-label">Trade Tracking</div>
                    <a href="{{ route('ra.trade.tracking') }}" class="nav-link {{ request()->routeIs('ra.trade.tracking*') ? 'active' : '' }}"><span class="nav-icon">⇄</span> Buying &amp; Selling Tracker</a>
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && Route::has('ra.corporate.index') && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'retail-corporate'))
                    <div class="nav-label">Corporate Repairs</div>
                    <a href="{{ route('ra.corporate.index') }}" class="nav-link {{ request()->routeIs('ra.corporate.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Corporate Accounts & Batches</a>                    @if(Route::has('ra.corporate.finance.register'))<a href="{{ route('ra.corporate.finance.register') }}" class="nav-link {{ request()->routeIs('ra.corporate.finance.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Finance Register</a>@endif
                                    @if(Route::has('ra.corporate.workload'))
                        <a href="{{ route('ra.corporate.workload') }}" class="nav-link {{ request()->routeIs('ra.corporate.workload') ? 'active' : '' }}"><span class="nav-icon">▤</span> Workload</a>
                    @endif
                    @if(Route::has('ra.corporate.ageing'))
                        <a href="{{ route('ra.corporate.ageing') }}" class="nav-link {{ request()->routeIs('ra.corporate.ageing') ? 'active' : '' }}"><span class="nav-icon">▤</span> Ageing Watchlist</a>
                    @endif
                    @if(Route::has('ra.corporate.followups'))
                        <a href="{{ route('ra.corporate.followups') }}" class="nav-link {{ request()->routeIs('ra.corporate.followups') ? 'active' : '' }}"><span class="nav-icon">▤</span> Follow-ups</a>
                    @endif
                    @if(Route::has('ra.corporate.reminders'))
                        <a href="{{ route('ra.corporate.reminders') }}" class="nav-link {{ request()->routeIs('ra.corporate.reminders') ? 'active' : '' }}"><span class="nav-icon">▤</span> Reminder Queue</a>
                    @endif
                    @if(Route::has('ra.corporate.operations.report'))
                        <a href="{{ route('ra.corporate.operations.report') }}" class="nav-link {{ request()->routeIs('ra.corporate.operations.report') ? 'active' : '' }}"><span class="nav-icon">▤</span> Operations Report</a>
                    @endif
@endif
                <div class="nav-label">Stock &amp; customers</div>
                <a href="{{ route('ra.products') }}" class="nav-link {{ request()->routeIs('ra.products*') ? 'active' : '' }}"><span class="nav-icon">▦</span> Products</a>
                @php
                    [$raStockRequestsOn, $raStockRequestsBadge] = app(\App\Services\RaStockRequests::class)->nav(auth()->user());
                @endphp
                <a href="{{ route('ra.damaged-stock.index') }}" class="nav-link {{ request()->routeIs('ra.damaged-stock.*') ? 'active' : '' }}"><span class="nav-icon">⊘</span> Damaged Stock</a>
                @if($raStockRequestsOn)
                    <a href="{{ route('ra.stock-requests.index') }}" class="nav-link {{ request()->routeIs('ra.stock-requests.*') ? 'active' : '' }}"><span class="nav-icon">⇄</span> Stock Requests @if($raStockRequestsBadge)<span class="pill warn" aria-label="{{ $raStockRequestsBadge }} waiting">{{ $raStockRequestsBadge }}</span>@endif</a>
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true))
                    @if(auth()->check() && in_array(auth()->user()->ra_role, ['owner','manager'], true))
                    <a href="{{ route('ra.stock.index') }}" class="nav-link {{ request()->routeIs('ra.stock.*') ? 'active' : '' }}"><span class="nav-icon">▣</span> Stock Controls</a>
                    @endif
                    @if(\App\Services\Phones\PhoneTrade::for(auth()->user()))<a href="{{ route('ra.phones') }}" class="nav-link {{ request()->routeIs('ra.phones*') && !request()->routeIs('ra.phones.sale') ? 'active' : '' }}"><span class="nav-icon">▯</span> Phones by IMEI</a>
                    <a href="{{ route('ra.phones.sale') }}" class="nav-link {{ request()->routeIs('ra.phones.sale') ? 'active' : '' }}"><span class="nav-icon">▤</span> Bulk sale</a>
                    <a href="{{ route('ra.accounts') }}" class="nav-link {{ request()->routeIs('ra.accounts*') && !request()->routeIs('ra.accounts.sales') ? 'active' : '' }}"><span class="nav-icon">£</span> Accounts</a>
                    <a href="{{ route('ra.accounts.sales') }}" class="nav-link {{ request()->routeIs('ra.accounts.sales') ? 'active' : '' }}"><span class="nav-icon">≡</span> Sales list</a>@endif
                    <a href="{{ route('ra.inventory') }}" class="nav-link {{ request()->routeIs('ra.inventory*') ? 'active' : '' }}"><span class="nav-icon">▣</span> Inventory</a>
                    @if(\App\Services\Stock\RaStockTools::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.stock-tools.adjust') }}" class="nav-link {{ request()->routeIs('ra.stock-tools.*') ? 'active' : '' }}"><span class="nav-icon">±</span> Stock Tools</a>@endif
                @endif
                
                @if(auth()->check() && in_array(auth()->user()->ra_role, ['owner','manager'], true))
                <a href="{{ route('ra.w101.devices.index') }}" class="nav-link {{ request()->routeIs('ra.w101.devices.*') ? 'active' : '' }}"><span class="nav-icon">▣</span> Customer Devices</a>
                @endif
                <!-- RA_W112_ORDERED_DEVICE -->
                @if(auth()->check() && in_array(auth()->user()->ra_role, ['owner','manager'],true))
                  @if(Route::has('ra.w105.assets.index'))
                    <a href="{{ route('ra.w105.assets.index') }}" class="nav-link {{ request()->routeIs('ra.w105.assets.*') ? 'active' : '' }}"><span class="nav-icon">▣</span> Loaner Assets</a>
                  @endif
                  @if(Route::has('ra.w106.storage.index'))
                    <a href="{{ route('ra.w106.storage.index') }}" class="nav-link {{ request()->routeIs('ra.w106.storage.*') ? 'active' : '' }}"><span class="nav-icon">▣</span> Repair Storage Bins</a>
                  @endif
                @endif
<a href="{{ route('ra.customers') }}" class="nav-link {{ request()->routeIs('ra.customers*') ? 'active' : '' }}"><span class="nav-icon">♙</span> Customers</a>
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && !config('ra_customer_services.one_entry'))
                    <a href="{{ route('ra.support') }}" class="nav-link {{ request()->routeIs('ra.support*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Support</a>
                <!-- RA_W112_ORDERED_OWNER -->
                @if(auth()->check() && in_array(auth()->user()->ra_role, ['owner','manager','cashier'], true) && Route::has('ra.w111.complaints.index') && !config('ra_customer_services.one_entry'))
                <div class="nav-label">Customer Service</div>
                <a href="{{ route('ra.w111.complaints.index') }}" class="nav-link {{ request()->routeIs('ra.w111.complaints.*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Customer Complaints</a>
                <!-- RA_W116_NOTIFICATION_LINK -->
                @if(Route::has('ra.w116.notifications.index'))
                <a href="{{ route('ra.w116.notifications.index') }}" class="nav-link {{ request()->routeIs('ra.w116.notifications.*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Complaint Notifications</a>
                @endif
                @endif

                @endif
                <div class="nav-label">Catalogue Management</div>
                <a href="{{ route('ra.catalog2.home') }}" class="nav-link {{ request()->routeIs('ra.catalog2.home') ? 'active' : '' }}"><span class="nav-icon">▧</span> Catalogue Overview</a>
                <a href="{{ route('ra.category.manager') }}" class="nav-link {{ request()->routeIs('ra.category.manager') ? 'active' : '' }}"><span class="nav-icon">▧</span> Categories</a>
                <a href="{{ route('ra.catalog2.library') }}" class="nav-link {{ request()->routeIs('ra.catalog2.library') ? 'active' : '' }}"><span class="nav-icon">▣</span> Device Types, Brands &amp; Models</a>
                <a href="{{ route('ra.catalog2.repairs') }}" class="nav-link"><span class="nav-icon">⚒</span> Repair Services</a>
                <a href="{{ route('ra.retail.index') }}" class="nav-link"><span class="nav-icon">▤</span> Buy From Us</a>
                <a href="{{ route('ra.sell.index') }}" class="nav-link"><span class="nav-icon">⇄</span> Sell To Us</a>
                <a href="{{ route('ra.accessory.manage') }}" class="nav-link {{ request()->routeIs('ra.catalog2.accessories') ? 'active' : '' }}"><span class="nav-icon">◉</span> Accessories</a>
                <a href="{{ route('ra.junk.index') }}" class="nav-link {{ request()->routeIs('ra.junk.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> All Junk</a>
                <div class="nav-label">Management</div>
                @if(in_array(auth()->user()->ra_role,['owner','manager'],true))
                    <a href="{{ route('ra.repair.settings') }}" class="nav-link {{ request()->routeIs('ra.repair.settings*') ? 'active' : '' }}"><span class="nav-icon">⚙</span> Repair Methods</a>
                    @if(\Illuminate\Support\Facades\Route::has('ra.trade-buying.index') && \App\Services\RaTradeBuying::enabled() && \App\Services\RaTradeInvites::link((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.trade-buying.index') }}" class="nav-link {{ request()->routeIs('ra.trade-buying*') ? 'active' : '' }}"><span class="nav-icon">⇩</span> Trade Buying</a>@endif
                    @if(auth()->user()->ra_role === 'owner')
                    @if(auth()->user()->ra_role === 'owner' && \App\Services\RaShopMove::enabled())<a href="{{ route('ra.move') }}" class="nav-link {{ request()->routeIs('ra.move*') ? 'active' : '' }}"><span class="nav-icon">⇄</span> Move from another POS</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.migration.index'))<a href="{{ route('ra.migration.index') }}" class="nav-link {{ request()->routeIs('ra.migration.*') ? 'active' : '' }}"><span class="nav-icon">⇄</span> Migration review</a>@endif
                    <a data-ra-counter-settings href="{{ route('ra.counter.settings') }}" class="nav-link {{ request()->routeIs('ra.counter.settings*') ? 'active' : '' }}"><span class="nav-icon">⚙</span> Counter Preferences</a>
                    @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \App\Support\RaDeliveryMethods::enabled())<a href="{{ route('ra.hub.delivery') }}" class="nav-link {{ request()->routeIs('ra.hub.delivery*') ? 'active' : '' }}"><span class="nav-icon">🚚</span> Delivery Methods</a>@endif
                    @if(auth()->user()->ra_role==='owner' && \Illuminate\Support\Facades\Route::has('ra.website.hub'))<a href="{{ route('ra.website.hub') }}" class="nav-link {{ request()->routeIs('ra.website.*','ra.website-widget*') ? 'active' : '' }}"><span class="nav-icon">🌐</span> Website Management</a>@endif
                    @if(\App\Services\RaAppBuilder::visible(auth()->user()))
                        <a href="{{ route('ra.builder.index') }}" class="nav-link {{ request()->routeIs('ra.builder.*') ? 'active' : '' }}"><span class="nav-icon">▯</span> Mobile App Builder</a>
                    @endif
                    @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && \Illuminate\Support\Facades\Route::has('ra.pricing.bulk'))<a href="{{ route('ra.pricing.bulk') }}" class="nav-link {{ request()->routeIs('ra.pricing.bulk*') ? 'active' : '' }}"><span class="nav-icon">%</span> Bulk Pricing</a>@endif
                    @if(auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role,['owner','manager'],true) && \App\Services\Reports\RaShopDashboard::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.dashboard') }}" class="nav-link {{ request()->routeIs('ra.dashboard*') ? 'active' : '' }}"><span class="nav-icon">◫</span> Dashboard</a>@endif
                    @if(auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role,['owner','manager'],true) && \App\Services\Customers\RaCustomerGroups::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.customer-groups') }}" class="nav-link {{ request()->routeIs('ra.customer-groups*') ? 'active' : '' }}"><span class="nav-icon">♙</span> Customer groups</a>@endif
                    @if(auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role,['owner','manager'],true) && \App\Services\Customers\RaPayMethods::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.payment-methods') }}" class="nav-link {{ request()->routeIs('ra.payment-methods*') ? 'active' : '' }}"><span class="nav-icon">£</span> Payment methods</a>@endif
                    @if(auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role,['owner','manager','cashier'],true) && \App\Services\Customers\RaStoreCredit::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.store-credit') }}" class="nav-link {{ request()->routeIs('ra.store-credit*') ? 'active' : '' }}"><span class="nav-icon">£</span> Store credit</a>@endif
                    @if(auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role,['owner','manager','cashier'],true) && \App\Services\Customers\RaRepeatBills::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.repeat-bills') }}" class="nav-link {{ request()->routeIs('ra.repeat-bills*') ? 'active' : '' }}"><span class="nav-icon">↻</span> Repeat bills</a>@endif
                    @if(auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role,['owner','manager','cashier'],true) && \App\Services\RaEstimates::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.estimates') }}" class="nav-link {{ request()->routeIs('ra.estimates*','ra.leads*') ? 'active' : '' }}"><span class="nav-icon">£</span> Estimates &amp; leads</a>@endif
                    @if(auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role,['owner','manager','cashier'],true) && \App\Services\Till\RaTillExtras::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.till.jobs') }}" class="nav-link {{ request()->routeIs('ra.till.*') ? 'active' : '' }}"><span class="nav-icon">£</span> Till jobs</a>@endif
                    @if(\App\Services\Prices\RaTradePrices::on(auth()->user()))<a href="{{ route('ra.price-lists.trade') }}" class="nav-link {{ request()->routeIs('ra.price-lists.trade*') ? 'active' : '' }}"><span class="nav-icon">£</span> Trade prices</a>@endif
                    @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && \Illuminate\Support\Facades\Route::has('ra.price-lists.index') && \App\Services\RaPriceLists::available())<a href="{{ route('ra.price-lists.index') }}" class="nav-link {{ request()->routeIs('ra.price-lists*') ? 'active' : '' }}"><span class="nav-icon">£</span> Price Lists</a>@endif
                    @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && \Illuminate\Support\Facades\Route::has('ra.trade-website.accounts') && \App\Services\RaTradeWebsite::accountsEnabled())<a href="{{ route('ra.trade-website.accounts') }}" class="nav-link {{ request()->routeIs('ra.trade-website*') ? 'active' : '' }}"><span class="nav-icon">T</span> Website Trade</a>@endif
                    @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && \Illuminate\Support\Facades\Route::has('ra.accessories-theme') && \App\Services\RaAccessoriesTheme::enabled())<a href="{{ route('ra.accessories-theme') }}" class="nav-link {{ request()->routeIs('ra.accessories-theme*') ? 'active' : '' }}"><span class="nav-icon">A</span> Accessories Website</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.trade-notify.inbox') && \App\Services\RaTradeNotify::enabled() && \App\Services\RaTradeInvites::link((int) auth()->user()->ra_shop_id))@php $raAlerts = \App\Services\RaTradeNotify::unread((int) auth()->id()); @endphp<a href="{{ route('ra.trade-notify.inbox') }}" class="nav-link {{ request()->routeIs('ra.trade-notify.inbox') ? 'active' : '' }}"><span class="nav-icon">🔔</span> Supplier Alerts @if($raAlerts)<span class="pill pending">{{ $raAlerts }}</span>@endif</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.trade-supplier.show') && \App\Services\RaTradeInvites::enabled() && \App\Services\RaTradeInvites::link((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.trade-supplier.show') }}" class="nav-link {{ request()->routeIs('ra.trade-supplier*') ? 'active' : '' }}"><span class="nav-icon">⇄</span> Trade Supplier</a>@endif
                    @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && \Illuminate\Support\Facades\Route::has('ra.trade-invites.index') && \App\Services\RaTradeInvites::enabled() && \App\Services\RaTradeInvites::isTrader((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.trade-invites.index') }}" class="nav-link {{ request()->routeIs('ra.trade-invites*') ? 'active' : '' }}"><span class="nav-icon">✉</span> Invited Shops</a>@endif
                    @if(auth()->user()->ra_role==='owner' && \Illuminate\Support\Facades\Route::has('ra.terminals'))<a href="{{ route('ra.terminals') }}" class="nav-link {{ request()->routeIs('ra.terminals*') ? 'active' : '' }}"><span class="nav-icon">▭</span> Card Terminals</a>@endif
                    @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && \Illuminate\Support\Facades\Route::has('ra.marketplaces'))<a href="{{ route('ra.marketplaces') }}" class="nav-link {{ request()->routeIs('ra.marketplaces*') ? 'active' : '' }}"><span class="nav-icon">🛒</span> Marketplaces</a>@endif
                    @if(auth()->user()->ra_role==='owner' && \Illuminate\Support\Facades\Route::has('ra.store'))<a href="{{ route('ra.store') }}" class="nav-link {{ request()->routeIs('ra.store*') ? 'active' : '' }}"><span class="nav-icon">★</span> Online Platforms</a>@endif
                    @if(auth()->user()->ra_role==='owner' && \Illuminate\Support\Facades\Route::has('ra.billing'))<a href="{{ route('ra.billing') }}" class="nav-link {{ request()->routeIs('ra.billing*') ? 'active' : '' }}"><span class="nav-icon">£</span> Billing</a>@endif
                    @endif
                @endif
                @if(!config('ra_customer_services.one_entry') && in_array(auth()->user()->ra_role,['owner','manager'],true) && \Illuminate\Support\Facades\Route::has('ra.business') && app(\App\Services\RaCrmPortal::class)->configured())<a href="{{ route('ra.business') }}" class="nav-link {{ request()->routeIs('ra.business*') ? 'active' : '' }}"><span class="nav-icon">✦</span> My Business Services</a>@endif
                @if(\Illuminate\Support\Facades\Route::has('ra.email.index') && app(\App\Services\RaBusinessEmail::class)->hasAny(auth()->user()))<a href="{{ route('ra.email.index') }}" class="nav-link {{ request()->routeIs('ra.email.*') ? 'active' : '' }}"><span class="nav-icon">✉</span> {{ \App\Services\RaEmailManagement::enabled() ? 'Email Management' : 'Business Email' }}</a>@endif
                @if(\Illuminate\Support\Facades\Route::has('ra.live_chat.index') && \App\Services\RaLiveChat::enabled() && \App\Services\RaLiveChat::staff(auth()->user()))@php $raChatUnread = \App\Services\RaLiveChat::unreadCount(auth()->user()); @endphp<a href="{{ route('ra.live_chat.index') }}" class="nav-link {{ request()->routeIs('ra.live_chat.*') ? 'active' : '' }}"><span class="nav-icon">💬</span> Live Chat @if($raChatUnread)<span class="pill pending" aria-label="{{ $raChatUnread }} unread">{{ $raChatUnread }}</span>@endif</a>@endif
                <a href="{{ route('ra.branches') }}" class="nav-link {{ request()->routeIs('ra.branches*') ? 'active' : '' }}"><span class="nav-icon">⌂</span> Branches</a>
                @if(!config('ra_customer_services.one_entry') && in_array(auth()->user()->ra_role, ['owner','manager'], true) && !auth()->user()->ra_support_grant_id && \Illuminate\Support\Facades\Route::has('ra.support_access'))<a href="{{ route('ra.support_access') }}" class="nav-link {{ request()->routeIs('ra.support_access*') ? 'active' : '' }}"><span class="nav-icon">⚿</span> Support Access</a>@endif
                @if(!config('ra_customer_services.one_entry') && \App\Services\RaLiveSupport::enabled() && \App\Services\RaLiveSupport::canShare(auth()->user()))<a href="{{ route('ra.live_support') }}" class="nav-link {{ request()->routeIs('ra.live_support*') ? 'active' : '' }}"><span class="nav-icon">◉</span> Live help</a>@endif
                @if(!config('ra_customer_services.one_entry') && \App\Services\RaHelpGuides::available())<a href="{{ route('ra.help') }}" class="nav-link {{ request()->routeIs('ra.help') || request()->routeIs('ra.help.show') ? 'active' : '' }}"><span class="nav-icon">?</span> Help guides</a>@endif
                @if(config('ra_desktop_devices.enabled') && in_array(auth()->user()->ra_role ?? null,['owner','manager'],true))<a href="{{ route('ra.devices.index') }}" class="nav-link {{ request()->routeIs('ra.devices.*') ? 'active' : '' }}"><span class="nav-icon">▭</span> Desktop tills</a>@endif
                @if(auth()->user()->ra_role === 'owner')
                    <a href="{{ route('ra.staff') }}" class="nav-link {{ request()->routeIs('ra.staff', 'ra.staff.*') ? 'active' : '' }}"><span class="nav-icon">♧</span> Staff & Access</a>
                    @if(auth()->user()->ra_role === 'owner' && \App\Services\Staff\RaStaffRoles::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.staff-roles') }}" class="nav-link {{ request()->routeIs('ra.staff-roles*') ? 'active' : '' }}"><span class="nav-icon">♧</span> Staff Roles</a>@endif
                    @if(auth()->user()->ra_role === 'owner' && \App\Services\Staff\RaAccountTools::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.shop-rules') }}" class="nav-link {{ request()->routeIs('ra.shop-rules*') ? 'active' : '' }}"><span class="nav-icon">☑</span> Shop Rules</a>@endif
                @endif
            @endif
            @if(auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role, ['owner','manager'], true))
            @if(\App\Services\Reports\RaShopReports::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.reports.all') }}" class="nav-link {{ request()->routeIs('ra.reports.all','ra.reports.view') ? 'active' : '' }}"><span class="nav-icon">▦</span> All reports</a>@endif
            @if(\App\Services\Reports\RaExpenses::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.expenses') }}" class="nav-link {{ request()->routeIs('ra.expenses*') ? 'active' : '' }}"><span class="nav-icon">£</span> Expenses</a>@endif
            @endif
            @if(auth()->user()->ra_shop_id && auth()->user()->ra_role !== 'super_admin' && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'all-pages'))<a href="{{ route('ra.all-pages') }}" class="nav-link {{ request()->routeIs('ra.all-pages') ? 'active' : '' }}"><span class="nav-icon">≡</span> All pages</a>@endif
            @if(auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role, ['owner', 'manager'], true) && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'ai-usage'))<a href="{{ route('ra.ai-usage') }}" class="nav-link {{ request()->routeIs('ra.ai-usage') ? 'active' : '' }}"><span class="nav-icon">✦</span> AI use and limits</a>@endif
            @if(\App\Services\RaStaffHours::available(auth()->user()))<a href="{{ route('ra.hours') }}" class="nav-link {{ request()->routeIs('ra.hours*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Staff hours</a>@endif
            @include('ra.features.nav')
            @if(auth()->user()->ra_role === 'owner' && auth()->user()->ra_shop_id && \App\Services\RaStarterMenus::available() && \App\Services\RaStarterMenus::style((int) auth()->user()->ra_shop_id) === 'full')
            <a href="{{ route('ra.starter.section', 'settings') }}" class="nav-link {{ request()->routeIs('ra.starter.section') ? 'active' : '' }}"><span class="nav-icon" aria-hidden="true">☰</span> Starter sidebar</a>
            @endif
