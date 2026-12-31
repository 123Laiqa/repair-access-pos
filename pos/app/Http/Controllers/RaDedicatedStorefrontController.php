<?php

namespace App\Http\Controllers;

use App\Services\RaStorefrontPageCopy;
use App\Services\StorefrontCatalogue;
use App\Services\StorefrontHomeSections;
use App\Services\StorefrontRequests;
use App\Services\WebsiteFulfilment;
use App\Support\RaDedicatedStorefront;
use App\Support\RaStaffPortalOrigin;
use App\Support\StorefrontTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

final class RaDedicatedStorefrontController extends Controller
{
    private function customer(Request $request): void
    {
        abort_unless($request->attributes->get(RaDedicatedStorefront::CUSTOMER) === true, 404);
    }

    public function profileFor(int $shop): array
    {
        return $this->profile($shop, RaStorefrontPageCopy::forShop($shop));
    }

    private function profile(int $shop, array $copy): array
    {
        $profile = \App\Services\RaStorefrontPublicContact::profile($shop, StorefrontTenant::publicProfile());
        $name = trim((string) $profile['name']);
        $profile['name'] = $copy['brand_name'] ?? (strtolower($name) === 'phone fix zone' ? 'Phone Fix Zone' : $name);
        // The newsletter sign-up only appears when it is switched on; the consent text shown is the one stored with each sign-up.
        $profile = $profile + WebsiteFulfilment::profile($shop) + ['policies' => \App\Services\RaWebsiteSettings::policies($shop), 'newsletter' => \App\Services\RaNewsletter::enabled(), 'newsletterConsent' => (string) config('ra_newsletter.consent_text')];
        return self::withWebsiteHome($shop, $profile);
    }

    /** Landing-page content, repair options and payment terms; each key only while its flag is on. */
    public static function withWebsiteHome(int $shop, array $profile): array
    {
        $home = app(\App\Services\RaWebsiteHome::class);
        if (\App\Services\RaWebsiteHome::homeEnabled()) {
            $profile['websiteHome'] = (object) $home->publicHome($shop);
            $profile['websitePayments'] = $home->publicPayments($shop);
        }
        if (($repair = $home->publicRepair($shop)) !== null) {
            $profile['websiteFulfilment'] = ($profile['websiteFulfilment'] ?? []) + ['repair' => $repair];
        }
        // Trade website: the sections this shop shows. Absent unless the shop opted in, and the
        // storefront then keeps its own fixed Repair / Buy / Sell / Accessories list.
        if (($sections = \App\Services\RaWebsiteSections::publicSections($shop)) !== null) {
            $profile['websiteSections'] = $sections;
        }
        // Accessories theme (RA_ACCESSORIES_THEME_ENABLED, off by default): pricing mode, top bar, promo banner.
        if (\App\Services\RaAccessoriesTheme::enabled()) {
            $profile['websiteAccessories'] = \App\Services\RaAccessoriesTheme::publicSettings($shop, request()->getHost());
        }
        // Giveaways (RA_GIVEAWAYS): a banner linking to the entry page while one is open.
        if (($giveaway = \App\Services\RaGiveaways::websiteBanner($shop)) !== null) {
            $profile['giveaway'] = $giveaway;
        }
        return $profile;
    }

    public function home(Request $request)
    {
        $this->customer($request);
        $shop = RaDedicatedStorefront::shopId($request);
        // A theme the owner published from Website Setup → Themes replaces the standard design; otherwise nothing changes.
        // The shop's Theme Store subdomain shows its installed design; the main domain keeps its published (or standard) design.
        $template = \App\Services\RaThemeStore::templateForHost($shop, $request->getHost())
            ?? \App\Services\RaWebsiteLive::liveTemplate($shop)
            ?? file_get_contents(resource_path('views/ra/website/dedicated-shop.html'));
        abort_if($template === false, 503);
        $template = \App\Services\RaLocalBookingPage::apply($template, $shop);
        $template = \App\Services\RaPilotExchange::page($template, $shop);
        $nonce = base64_encode(random_bytes(24));
        $html = self::fill($template, $this->homeFields($shop), $nonce, $request->session()->token());
        $stripeScripts = '';
        if (str_contains($html,'function raInlineElementsMount(') && (app(\App\Services\RaInlineRepairCheckout::class)->canOffer($shop) || app(\App\Services\RaInlineRepairCheckout::class)->canOffer($shop,'buy'))) {
            $tag = '<script nonce="'.$nonce.'" src="'.\App\Services\RaInlineRepairCheckout::SDK.'"></script>';
            $at = stripos($html,'</head>');
            if ($at !== false) {
                $html = substr_replace($html,$tag,$at,0);
                $stripeScripts = ' https://js.stripe.com https://*.js.stripe.com';
            }
        }
        if (\App\Services\RaLiveChat::liveFor($shop)) {
            // Website live chat: one script from this domain, only when the switch and the shop's own setting are both on.
            $tag = '<script nonce="'.$nonce.'" src="/storefront/account/chat/widget.js" defer></script>';
            $at = strripos($html, '</body>');
            $html = $at === false ? $html.$tag : substr_replace($html, $tag, $at, 0);
        }
        if (($tag = \App\Http\Controllers\RaTradeSiteController::retailScript($request, $shop, $nonce)) !== '') {
            $at = strripos($html, '</body>');
            $html = $at === false ? $html.$tag : substr_replace($html, $tag, $at, 0);
        }
        if ($tag = \App\Services\Grow\TradeJoin::script($shop, $nonce)) {
            $at = strripos($html, '</body>');
            $html = $at === false ? $html.$tag : substr_replace($html, $tag, $at, 0);
        }
        $html = \App\Services\RaPilotExchange::wording(\App\Services\RaQuickModels::page($html, $shop, $nonce), $shop);
        $html = \App\Services\RaTestSamples::page($html, $shop, $nonce);
        $html = \App\Services\RaBookingRetry::page($html, $shop, $nonce);
        $html = \App\Services\RaSocialLinks::page($html, $shop, $nonce);
        $html = \App\Services\RaPlainLogo::page($html, $shop);
        return response($html)
          ->header('Content-Type','text/html; charset=UTF-8')
          ->header('X-Content-Type-Options','nosniff')
          ->header('Referrer-Policy','strict-origin-when-cross-origin')
          ->header('Content-Security-Policy',"script-src 'nonce-{$nonce}'{$stripeScripts}; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");
    }

    /** Everything a storefront theme receives about the shop. Needs the storefront tenant to be bound. */
    public function homeFields(int $shop): array
    {
        $copy = RaStorefrontPageCopy::forShop($shop);
        $profile = $this->profile($shop, $copy);
        $heading = $copy['headline'] ?? 'Life happens. Get connected again.';
        $intro = $copy['intro'] ?? 'From cracked screens to battery problems, find the right service for your device.';
        $canQuote = \Illuminate\Support\Facades\Route::has('storefront.repair-quotes.catalogue')
            && \App\Services\ShopRepairQuotations::repairWebsiteEnabled($shop)
            && \Illuminate\Support\Facades\Schema::hasTable(\App\Services\ShopRepairQuotations::OFFERS)
            && \Illuminate\Support\Facades\Schema::hasTable(\App\Services\ShopRepairQuotations::HIDDEN)
            && \App\Services\ShopRepairQuotations::publicOffers($shop)->exists();
        return ['profile'=>$profile, 'headline'=>$heading, 'intro'=>$intro, 'canQuote'=>$canQuote];
    }

    /** Fills the storefront template contract (ra-storefront-v1) shared by every theme. */
    public static function fill(string $template, array $fields, string $nonce, string $token): string
    {
        return strtr($template, [
            '__RA_NONCE__'=>$nonce,
            '__RA_TITLE_HTML__'=>e($fields['profile']['name']),
            '__RA_HEADING_HTML__'=>e($fields['headline']),
            '__RA_INTRO_HTML__'=>e($fields['intro']),
            '__RA_COPY_JSON__'=>json_encode($fields, JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE),
            '__RA_TOKEN_HTML__'=>e($token),
        ]);
    }

    public function journey(Request $request, string $journey)
    {
        $this->customer($request);
        return redirect('https://'.RaStaffPortalOrigin::publicHost().'/#/'.$journey);
    }

    public function accountScript(Request $request)
    {
        $this->customer($request);
        return response()->file(resource_path('views/ra/website/dedicated-account.js'), [
            'Content-Type'=>'application/javascript; charset=UTF-8', 'X-Content-Type-Options'=>'nosniff',
        ]);
    }

    public function catalogue(Request $request)
    {
        $this->customer($request);
        $shop = RaDedicatedStorefront::shopId($request);
        if ($request->query('times') === '1') return self::visitTimes($request, $shop);
        $items = StorefrontCatalogue::items(true);
        $quotes = StorefrontCatalogue::$quotes;
        $pictures = StorefrontCatalogue::$pictures;
        $ordered = StorefrontCatalogue::$ordered;
        $accessories = StorefrontCatalogue::$accessories;
        // Made-up samples, on a test website only, for sections where the shop has no stock of its own yet.
        $samples = \App\Services\RaTestSamples::add($shop, $items, $quotes);
        // Accessories theme trade-only mode: product prices never leave the server for visitors without an approved trade account.
        [$items, $pricing] = \App\Services\RaAccessoriesTheme::gate($request, $shop, array_merge($items, $samples));
        $response = response()->json(['items'=>$items, 'homeSections'=>StorefrontHomeSections::publicSections($shop, $items),
            'shop'=>$this->profile($shop, RaStorefrontPageCopy::forShop($shop))] + ($quotes ? ['quotes'=>$quotes] : []) + ($pictures ? ['pictures'=>$pictures] : []) + ($ordered ? ['ordered'=>true] : []) + ($accessories ? ['accessories'=>$accessories] : []) + ($pricing !== null ? ['pricing'=>$pricing] : []));
        return ($pricing['mode'] ?? null) === 'trade_only' ? $response->header('Cache-Control', 'private, no-store') : $response;
    }

    /**
     * Free visit times for one of the shop's public branches, a week at a time. Served from the catalogue address
     * (?times=1&branch=&from=) because connected shop websites only forward a fixed list of addresses.
     */
    public static function visitTimes(Request $request, int $shop)
    {
        $branch = (int) $request->query('branch', 0);
        $from = (string) $request->query('from', '');
        $known = $branch > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $from) === 1
            && \App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('ra_shop_id', $shop)->where('id', $branch)->where('is_active', 1)->whereNull('deleted_at'))->exists();
        if (!$known) return response()->json(['error' => 'Choose a branch and date.'], 422);
        $times=app(\App\Services\RaWebsiteSettings::class)->visitTimes($shop,$branch,$from);
        if (\App\Services\RaCollectionWindows::enabled($shop)) {
            $main=\App\Services\RaQuickModels::repairBranch($shop) ?? StorefrontTenant::branch();
            if ((int)$main === $branch) $times['collection_windows']=app(\App\Services\RaCollectionWindows::class)->publicDays($shop,$branch,$from);
        }
        return response()->json($times)->header('Cache-Control','private, no-store');
    }

    /** Same-origin postcode check for the storefront address form (postcodes.io via the server). */
    public function postcode(Request $request)
    {
        $this->customer($request);
        $shop = StorefrontTenant::shop();
        $prefix = \App\Services\RaLocalPostcodeLookup::enabledFor($shop) && $request->has('prefix');
        $pc = (string) $request->query($prefix ? 'prefix' : 'postcode', '');
        if (!preg_match('/^[A-Za-z0-9 ]{2,10}$/', $pc)) return response()->json(['error' => 'Enter a valid UK postcode.'], 422);
        return \App\Http\Controllers\RaWebsitePublicApiController::postcodeResponse(app(\App\Services\RaPostcodeLookup::class), $pc, $shop, $prefix);
    }

    public function submit(Request $request)
    {
        $this->customer($request);
        abort_unless($request->headers->get('Origin') === 'https://'.RaStaffPortalOrigin::publicHost()
            && $request->isJson(),403);
        return $this->process($request);
    }

    /** Back from Stripe's payment page. Never trusts the URL: it asks Stripe with the shop's own key. */
    public function paid(Request $request)
    {
        $this->customer($request);
        $ref = strtoupper(trim((string) $request->query('ref', '')));
        $session = (string) $request->query('session_id', '');
        abort_unless(preg_match('/^(ORD|REP)-[A-F0-9]{12}$/D', $ref) === 1, 404);
        $shop = StorefrontTenant::shop();
        $row = StorefrontRequests::table()->where('ra_shop_id', $shop)->where('reference', $ref)->whereIn('kind', ['buy','repair'])->first();
        abort_unless($row, 404);
        if ($row->kind === 'repair' || \App\Services\RaCollectionOnlinePay::owns($row)) {
            abort_unless(\App\Services\RaCollectionOnlinePay::owns($row), 404);
            $d=\App\Services\RaCollectionOnlinePay::snapshot($row);
            abort_unless(($d['host']??'')===\App\Support\StorefrontTenant::domain(),404);
            // Ask Stripe about the saved payment when the address has no session, for example after Klarna's own back link.
            if ($session==='') $session=(string)($d['session_id']??'');
            $state=$session!=='' ? app(\App\Services\RaCollectionOnlinePay::class)->confirm($shop,$session,$ref) : 'pending';
            $row=StorefrontRequests::table()->where('id',$row->id)->first();
            return response()->view('ra.website.payment-status',\App\Services\RaPaymentStatusPage::data($row,$state,$request->boolean('cancelled')))
                ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
        }
        $state = 'cancelled';
        if ($session !== '') $state = app(\App\Services\RaStorefrontOnlinePay::class)->confirm($shop, $session);
        if (\App\Services\RaStorefrontOnlinePay::paidOnline(StorefrontRequests::table()->where('id', $row->id)->first())) $state = 'paid';
        return response()->view('ra.website.online-paid', ['state' => $state, 'ref' => $ref, 'mode' => (string) config('ra_stripe.mode', 'test')])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /** Shared by the shop address and the staging preview once the caller has checked tenant and origin. */
    public function process(Request $request)
    {
        $sessionKey = 'public-pos-shop:'.hash('sha256', $request->session()->getId());
        $originKey = 'public-pos-source:'.hash('sha256',(string)$request->ip());
        if (RateLimiter::tooManyAttempts($sessionKey,45) || RateLimiter::tooManyAttempts($originKey,1200)) {
            return response()->json(['error'=>'Too many requests. Please try again in a minute.'],429);
        }
        RateLimiter::hit($sessionKey,60);
        RateLimiter::hit($originKey,60);
        $raw = $request->getContent();
        if (strlen($raw)>16384) {
            return response()->json(['error'=>'Request too large.'],413);
        }
        $data = json_decode($raw,true);
        if (!is_array($data)) {
            return response()->json(['error'=>'Please check the form.'],422);
        }
        if (($data['action'] ?? null) === 'request_state' && \App\Services\RaBookingRetry::on(StorefrontTenant::shop())) {
            return response()->json(\App\Services\RaBookingRetry::state(StorefrontTenant::shop(), $data['key'] ?? null))->header('Cache-Control', 'private, no-store');
        }
        if (($data['action'] ?? null) === 'newsletter_subscribe') {
            try {
                return response()->json(['message' => \App\Services\RaNewsletter::subscribe(StorefrontTenant::shop(), $data['email'] ?? null,
                    $data['consent'] ?? null, (string) ($data['source'] ?? 'website_footer'), $request->ip())]);
            } catch (ValidationException $e) {
                return response()->json(['error'=>collect($e->errors())->flatten()->first()],422);
            }
        }
        if (($data['action'] ?? null) === 'repair_quote') {
            try {
                return response()->json(StorefrontRequests::repairQuote($data));
            } catch (ValidationException $e) {
                $reason=collect($e->errors())->flatten()->first();
                // A coverage refusal is a successful read-only quote check, not a failed booking write.
                // Only the corrected signed local testweb collection UI consumes this typed result.
                // Avoid intermediaries replacing a 422 body; other callers keep their original contract.
                if (($data['method']??null)==='collect'
                    && \App\Services\RaLocalPostcodeLookup::enabledFor(StorefrontTenant::shop())
                    && (\App\Services\RaCollectionRollout::eligible(StorefrontTenant::shop()) || \App\Services\RaQuickModels::eligible(StorefrontTenant::shop()))) {
                    $code=match($reason) {
                        'Sorry, this address is outside our service area.'=>'outside_service_area',
                        'We could not verify your postcode. Please contact the shop to confirm coverage.'=>'postcode_unverified',
                        'Please contact the shop to confirm coverage and the service fee.',
                        'Please contact the shop to confirm the service fee.',
                        'We could not check your postcode just now. Please try again in a moment or call the shop.'=>'coverage_unavailable',
                        default=>null,
                    };
                    if ($code!==null) return response()->json(['available'=>false,'reason_code'=>$code,'reason'=>$reason,'error'=>$reason])
                        ->header('Cache-Control','private, no-store');
                }
                return response()->json(['available'=>false,'error'=>$reason],422);
            }
        }
        // Owner, 18 Dec 2026: quote requests, "Can't find my device" and contact messages go to the shop's pos@ mailbox.
        $enquiry = ['quote_request' => 'quote', 'device_not_listed' => 'not_listed', 'contact_message' => 'contact'][$data['action'] ?? ''] ?? null;
        if ($enquiry && \App\Services\RaWebsiteEnquiries::enabled()) {
            try {
                return response()->json(\App\Services\RaWebsiteEnquiries::submit(StorefrontTenant::shop(), $enquiry, $data));
            } catch (ValidationException $e) {
                return response()->json(['error'=>collect($e->errors())->flatten()->first()],422);
            }
        }
        if (($data['action'] ?? null) === 'status') {
            $ref = $data['ref'] ?? null;
            $email = $data['email'] ?? null;
            if (!is_string($ref) || !is_string($email) || strlen($ref)>32 || strlen($email)>200) {
                return response()->json(['error'=>'Check the reference and email.'],422);
            }
            if ($sample = \App\Services\RaTestSamples::status($ref, $email)) return response()->json($sample);
            $row = StorefrontRequests::table()->where('ra_shop_id', StorefrontTenant::shop())
                ->where('reference', strtoupper(trim($ref)))->where('customer_email', strtolower(trim($email)))->first();
            if (!$row) {
                return response()->json(['error'=>'No matching reference and email.'],404);
            }
            $status = $row->kind === 'repair'
                ? DB::table('ra_public_repair_requests')->where('ra_shop_id',$row->ra_shop_id)
                    ->where('ra_branch_id',$row->ra_branch_id)->where('reference',$row->reference)->value('status')
                : $row->status;
            return response()->json(['status'=>$status, 'ref'=>$row->reference]);
        }
        try {
            // Before anything that can hold stock or open a payment.
            if (\App\Services\RaTestSamples::asked($data)) {
                return response()->json(\App\Services\RaTestSamples::submit($data))->header('Cache-Control','private, no-store');
            }
            if (in_array($data['action'] ?? null,['exchange_pay','exchange_status'],true)) {
                return response()->json(app(\App\Services\RaExchangeCheckout::class)->customer($data))->header('Cache-Control','private, no-store');
            }
            if (($data['type'] ?? null) === 'exchange') {
                return response()->json(\App\Services\RaPilotExchange::submit($data))->header('Cache-Control', 'private, no-store');
            }
            // Accessories theme trade-only mode: the website shows no retail prices, so it takes no retail orders either.
            if (($data['type'] ?? null) === 'buy') \App\Services\RaAccessoriesTheme::assertRetailOrdersOpen(StorefrontTenant::shop(), $request->getHost());
            // A customer who changed the amount or the way to pay replaces their own unpaid hold.
            $restart = app(\App\Services\RaCheckoutRestart::class);
            if ($answer = $restart->before(StorefrontTenant::shop(), $data)) {
                return response()->json($answer, isset($answer['error']) ? 422 : 200)->header('Cache-Control','private, no-store');
            }
            $result = StorefrontRequests::submit($data);
            // Retail website checkout: send the customer to Stripe when the shop takes card payments online.
            // Any failure leaves the usual pay-at-store order.
            if (($result['type'] ?? null) === 'buy' && ($result['status'] ?? null) === 'pending') {
                $url = app(\App\Services\RaStorefrontOnlinePay::class)->start(StorefrontTenant::shop(), (string) $result['ref']);
                if ($url) $result['payUrl'] = $url;
            }
            if (in_array($result['type']??null,['repair','buy'],true)) {
                $row=StorefrontRequests::table()->where('ra_shop_id',StorefrontTenant::shop())->where('reference',$result['ref'])->first();
                if ($row && \App\Services\RaCollectionOnlinePay::owns($row)) {
                    $d=\App\Services\RaCollectionOnlinePay::snapshot($row);
                    if ($d['status']==='paid') return response()->json($result+['paid'=>true]);
                    $inline=app(\App\Services\RaInlineRepairCheckout::class)->attempt(StorefrontTenant::shop(),(string)$result['ref'],($data['inline_elements']??false)===true);
                    if (in_array($inline['kind'],['fallback','klarna'],true)) return response()->json($result+['payUrl'=>$inline['url'],'paymentRequired'=>true])
                        ->header('Cache-Control','private, no-store');
                    if ($inline['kind']==='elements') return response()->json($result+['payElements'=>$inline['payment'],'paymentRequired'=>true])
                        ->header('Cache-Control','private, no-store');
                    if ($inline['kind']==='blocked' && ($answer = $restart->after(StorefrontTenant::shop(), (string)$result['ref']))) {
                        return response()->json($answer)->header('Cache-Control','private, no-store');
                    }
                    if ($inline['kind']!=='hosted' || $row->kind==='buy') return response()->json(['error'=>'Secure payment is not confirmed. Retry with the same details or contact the shop.'],503);
                    $url=app(\App\Services\RaCollectionOnlinePay::class)->start(StorefrontTenant::shop(),(string)$result['ref']);
                    if (!$url) return response()->json(['error'=>($result['method']??null)==='collect'?'Online payment could not be opened. No collection is confirmed. Retry with the same details or contact the shop.':'Online payment could not be opened. No repair is confirmed. Retry with the same details or contact the shop.'],503);
                    return response()->json($result+['payUrl'=>$url,'paymentRequired'=>true]);
                }
            }
            return response()->json($result);
        } catch (ValidationException $e) {
            return response()->json(['error'=>collect($e->errors())->flatten()->first()],422);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error'=>'Temporarily unavailable. Retry with the same details.'],503);
        }
    }
}
