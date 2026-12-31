{{-- Owner, 22 Dec call: simpler till, chosen after comparing 20 other POS systems. Items on the left; basket, payment and one button on the
     right. Payment, stock and price rules are the shared partials, unchanged. RA_SIMPLE_CHECKOUT=false brings the earlier layout back. --}}
@extends('ra.layout')
@section('title','Checkout')
@section('topbar','Sell')
@section('content')
@php $ckL = \App\Services\RaShopLayouts::current((int) auth()->user()->ra_shop_id); $ckF = \App\Support\RaShopFeatures::states((int) auth()->user()->ra_shop_id); $ckOpen = old('payment_method') !== null; $v2 = $ckL['two'];
    if ($v2) $ckL = \App\Services\RaShopLayouts::till($ckL); @endphp
@unless($v2)@include('ra.operations.partials.retail_nav', ['active' => 'sell'])@endunless
<style>
.ck-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:0 0 14px}.ck-head h1{margin:0;font-size:24px}
.ck-head .retail-tools[open]{position:relative}
.ck{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(330px,1fr);gap:18px;align-items:start}.ck>*{min-width:0}
.ck-basket{position:sticky;top:90px;max-height:calc(100vh - 104px);overflow-y:auto;margin:0}
.ck .card{margin:0}.ck h2{margin:0 0 10px;font-size:17px}
#ra-cart-search{width:100%;font-size:17px;padding:14px 16px}.ck-line{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:8px 0}.ck-line p{margin:0}
.ck-tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;margin:12px 0}
.ck-tile{border:1px solid #d6e2ee;border-radius:12px;background:#fff;padding:12px;text-align:left;cursor:pointer;min-height:92px;display:flex;flex-direction:column;justify-content:space-between;gap:8px;font:inherit;color:#122c49}
.ck-tile:hover{border-color:#2583eb;background:#f6faff}.ck-tile:focus-visible,.ck-pay button:focus-visible{outline:3px solid #1668c0;outline-offset:2px}.ck-tile b{font-size:14px;line-height:1.3;overflow-wrap:anywhere}.ck-tile span{display:flex;justify-content:space-between;gap:8px;font-size:13px;color:#4c6075}.ck-tile span strong{color:#122c49;font-size:15px}
.ck-row{border-bottom:1px solid #e5ecf3;padding:10px 0}.ck-row-top{display:grid;grid-template-columns:minmax(0,1fr) auto auto auto;gap:10px;align-items:center}
.ck-row .ra-cart-item-name{font-weight:700;color:#122c49;font-size:14px;overflow-wrap:anywhere}.ck-row.filled .ra-product{display:none}.ck-row:not(.filled) .ra-cart-item-name{display:none}.ck-row.blank{display:none}
.ck-row .ra-qty{width:62px;text-align:center;padding:8px 4px}.ck-row .ck-x{border:0;background:none;color:#8a2b2b;font-size:20px;line-height:1;cursor:pointer;padding:8px}
.ck-row .field{margin:0}.ck-row .ck-imei{margin-top:8px}.ck-row:not(.tracked) .ck-imei{display:none}
.ck-empty{padding:22px 10px;text-align:center;color:#60758c}
.ck-total{display:flex;justify-content:space-between;align-items:baseline;margin:14px 0 2px}.ck-total strong{font-size:30px;color:#122c49}
.ck-pay{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin:12px 0}.ck-pay button{border:1px solid #c9d6e3;background:#fff;border-radius:10px;padding:10px;font:inherit;font-weight:700;font-size:13.5px;color:#102641;cursor:pointer}
.ck-pay button.big{padding:15px 10px;font-size:16px}.ck-pay button[aria-pressed="true"]{border-color:#2583eb;background:#eaf4ff;box-shadow:inset 0 0 0 1px #2583eb;color:#0f4f94}
.ck-quick{display:flex;gap:6px;flex-wrap:wrap;margin:8px 0 0}#ra-complete-sale{width:100%;padding:16px;font-size:18px;justify-content:center;margin-top:8px}
.ck-more{border-top:1px solid #e5ecf3;padding:10px 0 0;margin-top:12px}.ck-more>summary{cursor:pointer;font-weight:700;color:#1668c0;padding:4px 0}.ck-more .field{margin-top:10px}
.ck .ck-row .ra-cart-product{grid-column:auto}#ra-cash-box .field-help{display:none}
.ck-done{position:sticky;bottom:-1px;background:#fff;padding:8px 0 4px;z-index:2}.ck-done #ra-complete-sale{margin:0}
.ck-left{grid-template-columns:minmax(330px,1fr) minmax(0,1.5fr)}.ck-left .ck-basket{order:-1}
.ck-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 12px}.ck-tabs a,.ck-tabs span{padding:9px 14px;border-radius:10px;font-weight:700;font-size:14px;text-decoration:none;border:1px solid #c9d6e3;color:#102641;background:#fff}.ck-tabs span{background:#eaf4ff;border-color:#2583eb;color:#0f4f94}
.ck-step{display:flex;gap:8px;position:sticky;bottom:-1px;background:#fff;padding:8px 0 4px;z-index:2}.ck-step .btn{justify-content:center;padding:16px;font-size:17px}.ck-step #ck-go{flex:1}.ck-step[hidden],#ck-payment[hidden]{display:none!important}
.ck-back{border:0;background:none;color:#1668c0;font:inherit;font-weight:700;padding:8px 0;cursor:pointer}
.ck-jump{display:none}.ck-jump[hidden]{display:none!important}
@media(max-width:1000px){.ck-left .ck-basket{order:0}.ck,.ck-left{grid-template-columns:minmax(0,1fr)}.ck-done{position:static}.ck-basket{position:static;max-height:none;overflow:visible}.ck-jump{display:block;position:sticky;bottom:8px;z-index:4;text-align:center}}
@media(max-width:650px){.ck-head .retail-tools{width:auto}.ck-head h1{font-size:20px;white-space:nowrap}}
@media(max-width:480px){.ck-tiles{grid-template-columns:repeat(2,minmax(0,1fr))}}
@if($ckL['big_tiles']).ck-tiles{grid-template-columns:repeat(auto-fill,minmax(190px,1fr))}.ck-tile{min-height:124px;padding:16px}.ck-tile b{font-size:16px}.ck-tile span strong{font-size:18px}@media(max-width:480px){.ck-tiles{grid-template-columns:repeat(2,minmax(0,1fr))}}@endif
@if($ckL['basket_left'])@media(min-width:1001px){.ck-sided.ck-left{grid-template-columns:minmax(320px,1fr) minmax(0,1.5fr) 128px}}@endif
@media(min-width:1001px){.ck-sided:not(.ck-left){grid-template-columns:128px minmax(0,1.5fr) minmax(320px,1fr)}.ck-sided:not(.ck-left) .ck-acts{order:-1}.ck-sided .ck-acts{flex-direction:column}
.ck-cat-left{display:grid;grid-template-columns:150px minmax(0,1fr);gap:12px}.ck-cat-right{display:grid;grid-template-columns:minmax(0,1fr) 150px;gap:12px}.ck-cat-right .ck-cats{order:1}:is(.ck-cat-left,.ck-cat-right) .ck-cats{flex-direction:column;align-content:start;margin-top:12px}:is(.ck-cat-left,.ck-cat-right):has(.ck-cats[hidden]){display:block}}
.ck-cat-bottom{display:flex;flex-direction:column-reverse}
.ck-cats{display:flex;flex-wrap:wrap;gap:7px}.ck-cats[hidden]{display:none}.ck-cats button,.ck-acts a,.ck-acts button{border:1px solid #c9d6e3;background:#fff;border-radius:10px;padding:10px 13px;font:inherit;font-weight:700;font-size:13.5px;color:#102641;cursor:pointer;text-align:center}
.ck-cats button[aria-pressed="true"]{border-color:#2583eb;background:#eaf4ff;color:#0f4f94;box-shadow:inset 0 0 0 1px #2583eb}:is(.ck-cats,.ck-acts,.ck-keys) :focus-visible{outline:3px solid #1668c0;outline-offset:2px}
.ck-acts{display:flex;flex-wrap:wrap;gap:8px;align-self:start}.ck-basket .ck-acts{margin:12px 0}.ck-basket .ck-keys{max-width:none;margin-top:0}.ck-basket .ck-keys button{min-height:44px}
.ck-list{grid-template-columns:minmax(0,1fr)!important;gap:0}.ck-list .ck-tile{min-height:0;flex-direction:row;align-items:center;border-width:0 0 1px;border-radius:0;padding:12px 6px}.ck-list .ck-tile>span{flex:none;gap:18px}
.ck-bar{grid-column:1/-1;position:sticky;bottom:0;z-index:5;display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;background:#fff;border:1px solid var(--stroke);border-radius:14px;padding:10px 12px;box-shadow:0 -6px 20px rgba(15,23,42,.06)}.ck-bar .ck-step{position:static;padding:0;margin-left:auto;min-width:min(330px,100%)}
@media(max-width:1000px){.ck-bar{position:static}.ck-bar .ck-step{width:100%}.ck-find-in-basket .ck-basket{order:-1}}
.ck-keys{display:grid;grid-template-columns:repeat(3,1fr);gap:7px;margin:12px 0;max-width:330px}.ck-keys output{grid-column:1/-1;min-height:22px;font-weight:700;color:#122c49;font-size:14px}.ck-keys button{border:1px solid #c9d6e3;background:#f8fbff;border-radius:10px;min-height:50px;font:inherit;font-size:19px;font-weight:700;color:#122c49;cursor:pointer}.ck-keys button.w{font-size:14px}
</style>
@if($v2)@include('ra.layouts2._till_css')@endif
<div class="ck-head"><h1>{{ ['buy'=>'Sell a Device','accessories'=>'Sell Accessories'][(string)request()->string('channel')] ?? 'New sale' }}</h1><details class="retail-tools"><summary>More</summary><div class="actions">@include('ra.partials.manage_prices', ['context' => ['buy' => 'sale', 'accessories' => 'accessories'][(string) request()->string('channel')] ?? 'products'])<a href="{{ route('ra.storefront.inbox') }}" class="btn soft">Website collections</a><a href="{{ route('ra.stripe.payments.index') }}" class="btn soft">Online payments</a><a href="{{ route('ra.inventory') }}" class="btn soft">Stock levels</a>@if($tenderOptions['gift_card'] ?? false)<a href="{{ route('ra.gift-cards.index') }}" class="btn soft">Gift cards</a>@endif @if($tenderOptions['on_account'] ?? false)<a href="{{ route('ra.credit-accounts.index') }}" class="btn soft">Credit accounts</a>@endif @if(($tenderOptions['loyalty_points'] ?? false) && in_array(auth()->user()->ra_role, ['owner','manager'], true))<a href="{{ route('ra.loyalty.settings') }}" class="btn soft">Loyalty points</a>@endif @if(($tenderOptions['seller'] ?? false) && in_array(auth()->user()->ra_role, ['owner','manager'], true))<a href="{{ route('ra.staff-commissions.report') }}" class="btn soft">Staff commissions</a>@endif</div></details></div>
@if($branches->isEmpty())<div class="notice error">No active, assigned branch. Ask your shop owner to create and assign one.</div>@endif
@if(\App\Services\RaTradeInvites::posPaused((int) auth()->user()->ra_shop_id))<div class="notice error" role="alert" id="ra-till-paused">New counter sales are paused for this shop by the trader who invited it. You can still look up sales, refunds and reports.</div>@endif
<form method="POST" action="{{ route('ra.checkout.complete') }}" id="ra-sale-form" class="ck {{ $ckL['basket_left'] ? 'ck-left' : '' }} {{ $ckL['actions'] === 'side' ? 'ck-sided' : '' }} {{ $ckL['search'] === 'basket' ? 'ck-find-in-basket' : '' }} {{ $v2 ? 'ck2 s-'.$ckL['sale'].' g-'.$ckL['groups'].' a-'.$ckL['at'].' p-'.$ckL['pay'].' c-'.$ckL['cust'].' n-'.$ckL['lines'].' f-'.$ckL['search'] : '' }}">@csrf<input type="hidden" name="checkout_token" value="{{ old('checkout_token', $checkoutToken) }}">
<div class="card ck-main">
@if($draft ?? null)<input type="hidden" name="draft_id" value="{{ $draft->id }}"><div class="notice">Saved cart reopened{{ $draft->label ? ': '.$draft->label : '' }}. Completing this sale closes the saved cart. Stock is checked again when you complete the sale.</div>@endif
<div @if($branches->count() === 1) hidden @endif><div class="field"><label for="ra-checkout-branch">Branch *</label><select name="branch_id" id="ra-checkout-branch" required>@unless($exchangeContext ?? null)<option value="">Select branch</option>@endunless @foreach($branches as $b)<option value="{{ $b->id }}" @selected((string)old('branch_id',$exchangeContext['branch_id']??($draft->ra_branch_id ?? null)??($branches->contains('id',(int)request('branch')) ? (int)request('branch') : ($branches->count() === 1 ? $branches->first()->id : ''))) === (string)$b->id)>{{ $b->name }}</option>@endforeach</select></div></div>
@if($ckL['work_tabs'])
<nav class="ck-tabs" aria-label="What are you doing?"><span aria-current="page">Sell items</span>
@if($ckF['retail-repairs']['enabled'])<a href="{{ route('ra.fast_repair') }}">Book in a repair</a>@endif
@if($ckF['retail-buyback']['enabled'] && in_array(auth()->user()->ra_role, ['owner', 'manager'], true))<a href="{{ route('ra.catalog.index', ['tab' => 'intakes']) }}">Buy a device</a>@endif</nav>
@endif
@if($v2 && $ckL['cust'] === 'main')@include('ra.layouts2._customer')@endif
@if($ckL['search'] !== 'basket')@include('ra.operations.partials.checkout_search')@endif
@if($v2 && $ckL['tabs'])<div class="ck-views" id="ck-views" role="group" aria-label="Show">@foreach($ckL['tabs'] as $t)<button type="button" data-view="{{ $t }}" aria-pressed="false">{{ ['popular' => 'Popular', 'all' => 'All items', 'pad' => 'Number pad'][$t] }}</button>@endforeach</div>@endif
@if($tillExtras ?? false)@include('ra.till._buttons')@endif
@if(!($exchangeContext ?? null) && \App\Services\Till\RaTillCare::enabled((int) auth()->user()->ra_shop_id))@include('ra.till-care._till')@endif
@php $ckFavs = !($exchangeContext ?? null) && \App\Services\Phones\PhoneTrade::shop((int) auth()->user()->ra_shop_id) ? ['ids' => array_values(\App\Services\Phones\PhoneRules::shop((int) auth()->user()->ra_shop_id)['favourites']), 'mine' => \App\Services\Phones\PhoneTrade::for(auth()->user()) && \App\Services\Phones\PhoneRules::on(), 'url' => \App\Services\Phones\PhoneTrade::for(auth()->user()) ? route('ra.phones.favourite') : ''] : null; @endphp
@if($ckFavs)<div id="ck-favs" hidden><div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:12px"><b>★ Favourites</b>@if($ckFavs['mine'])<button type="button" class="btn soft" id="ck-star" aria-pressed="false">Choose favourites</button>@endif</div><p class="tiny" id="ck-star-say" role="status" hidden style="margin:8px 0 0"></p><div class="ck-tiles {{ $v2 ? 't2-'.$ckL['tile'] : '' }} {{ $ckL['products'] === 'list' ? 'ck-list' : '' }}" id="ck-fav-tiles" aria-label="Favourites"></div></div>@endif
<div class="ck-shelf ck-cat-{{ $ckL['categories'] }}">@if($ckL['categories'] !== 'none')<div class="ck-cats" id="ck-cats" role="group" aria-label="Product groups" hidden></div>@endif
@if($v2 && in_array('pad', $ckL['tabs'], true))@include('ra.operations.partials.checkout_keypad')@endif
<div class="ck-tiles {{ $v2 ? 't2-'.$ckL['tile'] : '' }} {{ $ckL['products'] === 'list' ? 'ck-list' : '' }}" id="ck-tiles" aria-label="Products in stock"></div></div>
<p class="tiny" id="ck-tiles-note" hidden></p>
@php $raOffers = empty($exchangeContext) ? \App\Services\RaMultibuy::live((int) auth()->user()->ra_shop_id) : collect(); @endphp
@if($raOffers->isNotEmpty())<div class="alert"><strong>Offers running now</strong> (taken off automatically; the receipt shows the saving):<ul>@foreach($raOffers as $o)<li>{{ $o->name }}: {{ \App\Services\RaMultibuy::describe($o) }}</li>@endforeach</ul></div>@endif
<details class="ck-more"><summary>Paste a list or add by hand</summary>
@include('ra.operations.partials.checkout_bulk')
<div class="quick"><button class="btn soft small" type="button" id="ra-add-item">＋ Choose from a list</button><a class="btn light small" href="{{ route('ra.products') }}">Add product</a></div>
</details>
@if($v2 && $ckL['sale'] !== 'tiles')@include('ra.layouts2._items')@endif
@if($ckL['keypad'] === 'products')@include('ra.operations.partials.checkout_keypad')@endif
</div>
<div class="card ck-basket" id="ck-basket" aria-label="Basket">
<h2>@if($v2)<span id="ck-count">Sale</span>@if($ckL['hide'])<button type="button" id="ck-fold" aria-expanded="true">Hide ›</button>@endif @else Basket @endif</h2>
@if($v2 && in_array($ckL['at'], ['over', 'under', 'top'], true))@include('ra.layouts2._acts')@endif
@if($ckL['search'] === 'basket')@include('ra.operations.partials.checkout_search')@endif
@unless($v2 && $ckL['cust'] === 'main')@include('ra.layouts2._customer')@endunless
@if(!($exchangeContext ?? null) && \App\Services\RaCustomerRecords::counterOptInEnabled())
<div class="field" id="ra-marketing-optin"><label><input type="checkbox" name="marketing_opt_in" value="1"> {{ config('ra_marketing_consent.wording') }}</label><p class="tiny">Only tick if the customer says yes. Leave unticked otherwise.</p></div>
@endif
@if($v2 && $ckL['sale'] !== 'tiles')@else @include('ra.layouts2._items') @endif
<div class="ck-total"><span>Total <span class="tiny">inc. VAT</span></span><strong id="ra-cart-total">£0.00</strong></div><p class="tiny" id="ra-offer-line" role="status" aria-live="polite" hidden></p>
@if($ckL['actions'] === 'basket')@include('ra.operations.partials.checkout_actions')@endif
@if($ckL['keypad'] === 'basket')@include('ra.operations.partials.checkout_keypad')@endif
@if($ckL['pay_step'] && $ckL['pay_step'] !== 'bar')
<div class="ck-step" id="ck-step" @if($ckOpen) hidden @endif>@if($ckL['pay_step'] === 'save')<button class="btn light" type="button" id="ck-save" hidden>{{ $v2 ? 'Keep' : 'Keep for later' }}</button>@endif @if($v2 && $ckL['pay'] === 'icon')<button class="btn light" type="button" id="ck-wipe" aria-label="Empty the basket" title="Empty the basket">{!! \App\Support\RaLayoutLook::icon('clear') !!}</button>@endif @if($v2 && $ckL['pay'] === 'methods')<button class="btn" type="button" data-m="cash">Cash</button><button class="btn" type="button" data-m="card_recorded">Card</button>@endif<button class="btn {{ $v2 && $ckL['pay'] === 'methods' ? 'light' : '' }}" type="button" id="ck-go">Go to payment</button></div>
@endif
<div id="ck-payment" @if($ckL['pay_step'] && !$ckOpen) hidden @endif>
@if($ckL['pay_step'])<button class="ck-back" type="button" id="ck-back">← Back to basket</button>@endif
<div class="ck-pay" id="ck-pay" role="group" aria-label="Payment method"></div>
<div id="ck-method-list"><div class="field"><label for="ra-method">Payment method *</label><select name="payment_method" id="ra-method"><option value="cash" @selected(old('payment_method','cash')==='cash')>Cash</option><option value="card_recorded" @selected(old('payment_method')==='card_recorded')>Card — manually recorded (no online charge)</option><option value="bank_transfer_recorded" @selected(old('payment_method')==='bank_transfer_recorded')>Bank transfer — manually recorded</option><option value="split_recorded" @selected(old('payment_method')==='split_recorded')>Split payments / balance due</option>@if($tenderOptions['gift_card'] ?? false)<option value="gift_card" @selected(old('payment_method')==='gift_card')>Gift card</option>@endif @if($tenderOptions['loyalty_points'] ?? false)<option value="loyalty_points" @selected(old('payment_method')==='loyalty_points')>Loyalty points</option>@endif @if($tenderOptions['on_account'] ?? false)<option value="on_account" @selected(old('payment_method')==='on_account')>On account (trade credit)</option>@endif @if($tenderOptions['store_credit'] ?? false)<option value="store_credit" @selected(old('payment_method')==='store_credit')>Store credit</option>@endif @foreach($tenderOptions['own'] ?? [] as $v => $l)<option value="{{ $v }}" @selected(old('payment_method')===$v)>{{ $l }}</option>@endforeach</select>@if($tenderOptions['on_account'] ?? false)<small class="field-help" id="ra-on-account-help" @if(old('payment_method')!=='on_account') hidden @endif>Choose the customer. The sale is added to their credit account and is due by their payment terms. Sales are refused if they are over their credit limit or have an overdue balance.</small>@endif</div></div>
@include('ra.operations.partials.checkout_tenders')
<div class="ck-done"><button class="btn" type="submit" id="ra-complete-sale" @disabled($branches->isEmpty() || $products->isEmpty())>Complete sale</button></div>
@unless(\App\Support\RaSimpler::on())<p class="field-help">Take the card or bank payment first. This button records the sale and updates stock.</p>@endunless
</div>
<details class="ck-more" id="ck-options" @if(old('promo_code') || old('discount_percent') || old('price_list_id') || old('label')) open @endif><summary>Discount, prices and save for later</summary>
@if(\App\Services\RaTillDiscounts::available() && empty($exchangeContext))<details class="retail-details" @if(old('promo_code') || old('discount_percent')) open @endif><summary><strong>Discount or promo code</strong></summary>
<div class="field"><label for="ra-promo-code">Promo code</label><input id="ra-promo-code" name="promo_code" maxlength="30" value="{{ old('promo_code') }}" autocomplete="off"></div>
<div class="field"><label for="ra-discount-pct">Or a discount on the whole sale (%)</label><input id="ra-discount-pct" name="discount_percent" type="number" min="1" max="{{ \App\Services\RaTillDiscounts::limit((int) auth()->user()->ra_shop_id, auth()->user()->ra_role) }}" value="{{ old('discount_percent') }}">
<small class="field-help">Your limit is {{ \App\Services\RaTillDiscounts::limit((int) auth()->user()->ra_shop_id, auth()->user()->ra_role) }}%. The sale total updates to include the discount once it has been checked.</small></div>
<div class="field"><label for="ra-discount-reason">Reason for the discount</label><input id="ra-discount-reason" name="discount_reason" maxlength="200" value="{{ old('discount_reason') }}"></div></details>@endif
@if(!($exchangeContext ?? null) && \App\Services\RaPriceLists::available())
<div class="panel" style="padding:12px 16px;margin:0 0 12px" id="ra-price-list" data-quote-url="{{ route('ra.price-lists.quote') }}">
<p style="margin:0"><strong>Prices:</strong> <span id="ra-price-list-name" aria-live="polite">Retail price</span></p>
@if(($canChooseList ?? false) && ($priceLists ?? collect())->isNotEmpty())
<div class="field" style="margin-top:8px"><label for="ra-price-list-choice">Price list for this sale (optional)</label><select id="ra-price-list-choice" name="price_list_id"><option value="">Use the customer’s list or the counter default</option>@foreach($priceLists as $pl)<option value="{{ $pl->id }}" @selected((string) old('price_list_id') === (string) $pl->id)>{{ $pl->name }}</option>@endforeach</select></div>
<label class="check-row" id="ra-price-list-save-row" hidden><input type="checkbox" name="save_price_list" value="1" id="ra-price-list-save" @checked(old('save_price_list'))> Save this list to the customer for future sales</label>
@endif
<p class="tiny" style="margin:6px 0 0">Cart prices and the total use this list. The invoice keeps the price charged.</p>
</div>
@endif
@if(($tenderOptions['seller'] ?? false) && $sellers->isNotEmpty())
<div class="field"><label for="ra-checkout-seller">Sold by (for staff commission)</label><select name="sold_by_user_id" id="ra-checkout-seller"><option value="">Not attributed</option>@foreach($sellers as $u)<option value="{{ $u->id }}" data-branches="{{ $u->branches }}" @selected((string)old('sold_by_user_id', auth()->id()) === (string)$u->id)>{{ $u->name }}</option>@endforeach</select><small class="field-help">Only staff who work at the chosen branch are listed. The commission rate in force today is saved with the sale.</small></div>
@endif
<div class="field"><label for="ra-draft-label">Save this cart for later (optional name)</label><input id="ra-draft-label" name="label" maxlength="80" value="{{ old('label', $draft->label ?? '') }}" placeholder="For example: trade order for J. Sample"></div><button class="btn light small" type="submit" id="ra-save-draft" formaction="{{ route('ra.checkout.drafts.save') }}" formnovalidate>{{ ($draft ?? null) ? 'Update saved cart' : 'Save cart' }}</button> <span class="tiny">Saved carts hold no stock and are visible to you{{ auth()->user()->ra_role === 'owner' ? '' : ' and the shop owner' }}.</span>
</details>
@if(($stripeCheckoutAvailable ?? false) && !($exchangeContext ?? null))
<hr class="separator"><h3>Secure online card payment</h3>
<p class="tiny">Secure online card checkout collects the full cart total. Use it only when no payment has already been taken for this cart. Stock is held while payment is pending; the receipt is recorded after payment is verified.</p>
<p class="tiny" id="ra-secure-card-warning" hidden>Secure online card checkout cannot be combined with split payments, a balance due, a gift card or loyalty points. Choose cash, card or bank transfer above to use this full-payment option.</p>
<button id="ra-secure-card" data-unavailable="{{ ($branches->isEmpty() || $products->isEmpty()) ? '1' : '0' }}" class="btn soft" type="submit" formaction="{{ route('ra.stripe.checkout.start') }}" @disabled($branches->isEmpty() || $products->isEmpty() || old('payment_method')==='split_recorded')>Continue to secure card payment</button>
@endif
</div>
@if($ckL['actions'] === 'side')@include($v2 ? 'ra.layouts2._acts' : 'ra.operations.partials.checkout_actions')@endif
@if($ckL['actions'] === 'bottom' || $ckL['pay_step'] === 'bar')
<div class="ck-bar">@if($ckL['actions'] === 'bottom')@include($v2 ? 'ra.layouts2._acts' : 'ra.operations.partials.checkout_actions')@endif
@if($ckL['pay_step'] === 'bar')<div class="ck-step" id="ck-step" @if($ckOpen) hidden @endif><button class="btn" type="button" id="ck-go">Go to payment</button></div>@endif</div>
@endif
</form>
<div class="ck-jump"><a class="btn" href="#ck-basket" id="ck-jump">Basket</a></div>
<div class="{{ $v2 ? 'ck2-after' : '' }}" style="margin-top:18px">@if($v2)@include('ra.operations.partials.retail_nav', ['active' => 'sell'])@endif @if(($openDrafts ?? collect())->isNotEmpty())<details class="retail-details" id="ra-drafts"><summary><strong>Saved carts ({{ $openDrafts->count() }})</strong></summary><ul class="plain-list" style="list-style:none;padding:0;margin:8px 0">@foreach($openDrafts as $d)<li style="padding:8px 0;border-bottom:1px solid #e5e7eb"><a href="{{ route('ra.checkout',['draft'=>$d->id]) }}">{{ $d->label ?: 'Cart #'.$d->id }}</a> <span class="tiny">{{ $d->line_count }} {{ $d->line_count === 1 ? 'row' : 'rows' }} · {{ $d->branch_name }}{{ auth()->user()->ra_role === 'owner' ? ' · '.$d->staff_name : '' }} · {{ \Illuminate\Support\Carbon::parse($d->updated_at)->format('j M H:i') }}</span><form method="POST" action="{{ route('ra.checkout.drafts.discard',$d->id) }}" style="display:inline" onsubmit="return confirm('Discard this saved cart?')">@csrf <button class="btn light small" type="submit">Discard</button></form></li>@endforeach</ul></details>@endif
<details class="retail-details"><summary>Recent sales</summary>
<div class="table-wrap"><table class="ra-recent-sales"><thead><tr><th>Receipt</th><th>Branch</th><th>Amount</th></tr></thead><tbody>
@forelse($lastSales as $s)<tr><td><a href="{{ route('ra.sales.show',$s->id) }}">#RA-{{ str_pad($s->id,6,'0',STR_PAD_LEFT) }}</a></td><td>{{ $s->branch_name }}</td><td>£{{ number_format($s->total_pence/100,2) }}</td></tr>
@empty<tr><td colspan="3" class="empty">No completed sales yet.</td></tr>@endforelse</tbody></table></div></details></div>
<template id="ra-cart-template"><div class="panel ck-row" style="background:none;border-width:0 0 1px;border-radius:0;box-shadow:none;padding:10px 0;margin:0"><div class="ck-row-top">
<div class="field ra-cart-product"><label for="ra-product-__INDEX__" class="sr-only">Product</label><select required id="ra-product-__INDEX__" name="items[__INDEX__][product_id]" class="ra-product"><option value="">Choose product</option>
@foreach($products as $p)<option value="{{ $p->id }}" data-price="{{ $p->price_pence }}" data-serial="{{ $p->serialized ? '1' : '0' }}" data-cat="{{ $p->category }}">{{ $p->name }}{{ $p->id < 0 ? '' : ' ('.$p->sku.')' }} — £{{ number_format($p->price_pence/100,2) }}</option>@endforeach
</select><span class="ra-cart-item-name" aria-live="polite"></span></div>
<div class="field"><label for="ra-quantity-__INDEX__" class="sr-only">Quantity</label><input required type="number" min="1" max="100" id="ra-quantity-__INDEX__" name="items[__INDEX__][quantity]" value="1" class="ra-qty"></div>
@if($v2 && $ckL['lines'] === 'table')<span class="ck-unit"></span><span class="ck-stock"></span>@endif<strong class="ck-price"></strong><button class="ck-x ra-remove" type="button" aria-label="Remove item" title="Remove item">×</button></div>
<div class="field ck-imei"><label for="ra-serial-__INDEX__">IMEI, or serial if it has none</label><input maxlength="120" id="ra-serial-__INDEX__" name="items[__INDEX__][serial]" placeholder="For tracked devices only"></div></div></template>
@include('ra.operations.partials.checkout_scripts')
@if($tillExtras ?? false)@include('ra.till._dialog')@endif
<script>
(()=>{
 // Layout only: buttons and tiles drive the same fields as before. Prices, stock and payments are checked on the server.
 const $=id=>document.getElementById(id),items=$('ra-cart-items'),method=$('ra-method'),done=$('ra-complete-sale'),branch=$('ra-checkout-branch'),customer=$('ra-checkout-customer'),search=$('ra-cart-search');
 const money=p=>'£'+(p/100).toFixed(2),rows=()=>[...items.querySelectorAll('.ck-row')],total=()=>Math.round(parseFloat($('ra-cart-total').textContent.replace(/[^0-9.]/g,'')||'0')*100);
 const sale=()=>rows().filter(r=>r.querySelector('.ra-product').value);
 const own=(row,usual)=>window.raUnitPrice?window.raUnitPrice(row,usual):usual; // a phone's own price beside its IMEI
 const priceOf=(id,fallback)=>window.raListPrices&&window.raListPrices.active&&window.raListPrices.has(id)?window.raListPrices.get(id):fallback;
 const V2=@json($v2 ? $ckL['js'] : null),LIMIT=V2?60:24,step=$('ck-step'),pay=$('ck-payment');
 // Layouts with a payment step: the basket button opens the payment choices in the same place.
 function paying(on){if(!step)return;pay.hidden=!on;step.hidden=on;}
 $('ck-keys')?.addEventListener('click',e=>{const k=e.target.closest('[data-k]')?.dataset.k;if(!k)return;if(k==='c')setMany('');else if(k==='find'){if(!many)return search.focus();search.value=many;setMany('');search.dispatchEvent(new Event('input',{bubbles:true}));$('ra-cart-search-button').click();}else if(many.length<18)setMany(many+k);});
 document.querySelector('.ck-acts')?.addEventListener('click',e=>{const a=e.target.closest('[data-act]')?.dataset.act;if(!a)return;
  if(a==='discount'){$('ck-options').open=true;const d=$('ra-promo-code');d.closest('details').open=true;d.focus();}
  else if(a==='customer')(document.querySelector('[data-cust="find"]')||{click:()=>customer.focus()}).click();
  else if(a==='keep'){if(sale().length)$('ra-save-draft').click();else $('ra-cart-search-status').textContent='Add a product first.';}
  else if(a==='clear'&&sale().length&&confirm('Empty the basket?'))sale().forEach(r=>r.querySelector('.ra-remove').click());});
 const NONE=@json($ckL['products'] === 'search');let group='',many='',view='',starring=false;const FAV=@json($ckFavs);
 const POP=V2?V2.popular:[],hues=V2?V2.hues:[];let cats=[];
 // Product groups come from the category saved on each product.
 function groups(list){const box=$('ck-cats'),names=[...new Set(list.map(t=>t.cat).filter(Boolean))].sort((a,b)=>a.localeCompare(b)).slice(0,30);cats=names;if(!box)return;if(!names.includes(group)&&!(V2&&group==='*'))group='';box.hidden=names.length<2;box.replaceChildren();
  if(V2){twoGroups(box,names,list);return;}
  ['',...names].forEach(n=>{const b=document.createElement('button');b.type='button';b.textContent=n||'All';b.setAttribute('aria-pressed',n===group?'true':'false');b.addEventListener('click',()=>{group=n;search.value='';search.dispatchEvent(new Event('input',{bubbles:true}));tiles();[...box.children].find(x=>x.getAttribute('aria-pressed')==='true').focus();});box.appendChild(b);});}
 // The layouts' own ways to show groups: a list, a drop-down, or groups first and then their products.
 function pick(n){group=n;if(search.value){search.value='';search.dispatchEvent(new Event('input',{bubbles:true}));}tiles();}
 function twoGroups(box,names,list){const pop=!V2.tabs.length&&POP.filter(id=>list.some(t=>Number(t.id)===id)).length>=4;if(group==='*'&&!pop)group='';
  if(V2.groups==='drill'){box.hidden=!group||names.length<2;if(!box.hidden){const b=document.createElement('button');b.type='button';b.textContent='← All groups';b.addEventListener('click',()=>pick(''));const h=document.createElement('strong');h.textContent=group;box.append(b,h);}return;}
  const all=(pop?['*']:[]).concat('',names),word=n=>n==='*'?'Popular':n||'All';
  if(V2.groups==='select'){const e=document.createElement('select');e.setAttribute('aria-label','Product group');all.forEach(n=>e.add(new Option(n?word(n):'All groups',n,false,n===group)));e.addEventListener('change',()=>{pick(e.value);$('ck-cats').querySelector('select')?.focus();});box.append(e);return;}
  all.forEach(n=>{const b=document.createElement('button');b.type='button';b.textContent=word(n);b.setAttribute('aria-pressed',n===group?'true':'false');b.addEventListener('click',()=>{pick(n);[...box.children].find(x=>x.getAttribute('aria-pressed')==='true')?.focus();});box.append(b);});}
 function twoShown(all,stock){
  if(view==='popular'||group==='*'){const p=POP.map(id=>stock.find(t=>Number(t.id)===id)).filter(Boolean);return p.length?p:stock;}
  return all;}
 function drill(box,note){cats.forEach((n,i)=>{const b=document.createElement('button');b.type='button';b.className='ck-tile ck-set';b.style.setProperty('--t',hues[i%hues.length]);const h=document.createElement('b');h.textContent=n;b.append(h);b.addEventListener('click',()=>{pick(n);$('ck-cats').querySelector('button')?.focus();});box.append(b);});note.hidden=true;}
 function setView(v){view=v;group='';$('ck-views').querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed',b.dataset.view===v?'true':'false'));$('ra-sale-form').classList.toggle('ck-pad-on',v==='pad');tiles();}
 $('ck-views')?.addEventListener('click',e=>{const v=e.target.closest('[data-view]')?.dataset.view;if(v)setView(v);});
 function setMany(v){many=v;const o=$('ck-many');if(o)o.textContent=v?v+' × (tap a product, or Find)':'';}
 function put(t){const n=t.serialized?1:Math.min(100,Math.max(1,Number(many)||1));for(let i=0;i<n;i++)window.raCheckoutTiles.add(t);setMany('');}
 function tiles(){
  const box=$('ck-tiles'),note=$('ck-tiles-note');box.replaceChildren();
  const stock=branch.value?window.raCheckoutTiles.list().filter(t=>t.available>0):[];
  favourites(stock);groups(stock);let all=stock.filter(t=>!group||t.cat===group);if(V2)all=twoShown(all,stock);
  if(NONE){note.hidden=false;note.textContent='Type or scan to find a product.';return;}
  if(V2&&V2.groups==='drill'&&!group&&cats.length>1&&view!=='popular')return drill(box,note);
  all.slice(0,LIMIT).forEach(t=>box.appendChild(tile(t)));
  note.hidden=all.length<=LIMIT&&all.length>0||!branch.value;
  note.textContent=all.length?'Showing '+LIMIT+' of '+all.length+' products in stock. Search for the rest.':'No products in stock at this branch yet.';
 }
 function tile(t){
   const m=t.text.match(/^(.*) \(([^()]*)\) — £[\d.,]+$/s);t.name=m?m[1]:t.text;
   const b=document.createElement('button');b.type='button';b.className='ck-tile';
   const n=document.createElement('b');n.textContent=t.name;const s=document.createElement('span'),p=document.createElement('strong'),q=document.createElement('span');
   p.textContent=money(priceOf(t.id,t.price));q.textContent=t.available+' left';s.append(p,q);b.append(n,s);if(V2){b.style.setProperty('--t',hues[Math.max(0,cats.indexOf(t.cat))%hues.length]);if(V2.tile==='photo'||V2.tile==='round'){const i=document.createElement('i');i.setAttribute('aria-hidden','true');i.textContent=t.name.split(/\s+/).slice(0,2).map(w=>w[0]).join('').toUpperCase();b.prepend(i);}}b.addEventListener('click',()=>starring?star(t):put(t));if(starring){b.setAttribute('aria-pressed',FAV.ids.includes(Number(t.id))?'true':'false');n.prepend(FAV.ids.includes(Number(t.id))?'★ ':'☆ ');}return b;
 }
 // Favourites: a row above the groups, in the order they were starred. Phone traders only.
 function favourites(stock){if(!FAV)return;const own=FAV.ids.map(id=>stock.find(t=>Number(t.id)===id)).filter(Boolean);$('ck-favs').hidden=!own.length&&!(FAV.mine&&stock.length);$('ck-fav-tiles').replaceChildren(...own.map(tile));}
 function star(t){const id=Number(t.id),on=!FAV.ids.includes(id),say=$('ck-star-say');
  fetch(FAV.url,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':document.querySelector('#ra-sale-form [name=_token]').value},body:JSON.stringify({product_id:id,on:on?1:0})}).then(r=>r.json().catch(()=>({})).then(j=>{if(!r.ok)throw new Error(j.message||'That did not work. Try again.');FAV.ids=j.ids;say.textContent=j.message;tiles();})).catch(e=>{say.textContent=e.message;});}
 $('ck-star')?.addEventListener('click',e=>{starring=!starring;e.currentTarget.setAttribute('aria-pressed',starring?'true':'false');e.currentTarget.textContent=starring?'Done':'Choose favourites';const s=$('ck-star-say');s.hidden=!starring;s.textContent='Tap a product to add it here or take it off.';tiles();});
 function refresh(){
  rows().forEach(r=>{const s=r.querySelector('.ra-product'),o=s.selectedOptions[0],on=!!s.value;r.classList.toggle('filled',on);r.classList.toggle('tracked',on&&o.dataset.serial==='1');if(on)r.classList.remove('blank');
   const name=r.querySelector('.ra-cart-item-name');if(on)name.textContent=name.textContent.replace(/ — £[\d.,]+$/,'');
   r.querySelector('.ck-price').textContent=on?money(own(r,priceOf(s.value,Number(o.dataset.price||0)))*Number(r.querySelector('.ra-qty').value||0)):'';
   const unit=r.querySelector('.ck-unit');if(unit){unit.textContent=on?money(own(r,priceOf(s.value,Number(o.dataset.price||0)))):'';r.querySelector('.ck-stock').textContent=on&&Number(s.value)>0?(window.raCheckoutTiles.list().find(t=>t.id===s.value)?.available??''):'';}});
  const n=sale().length;$('ck-empty').hidden=rows().some(r=>!r.classList.contains('blank'));
  done.textContent=n?'Complete sale · '+$('ra-cart-total').textContent:'Complete sale';
  if(V2){const c=sale().reduce((a,r)=>a+Number(r.querySelector('.ra-qty').value||0),0);$('ck-count').textContent=c?'Sale · '+c+(c===1?' item':' items'):'Sale';step?.querySelectorAll('[data-m]').forEach(b=>b.disabled=!n);if($('ck-wipe'))$('ck-wipe').disabled=!n;}
  if(step){$('ck-go').textContent=V2&&V2.pay==='methods'?'Other':V2&&V2.pay==='save'?(n?'Pay '+$('ra-cart-total').textContent:'Pay'):V2&&V2.sale==='form'?(n?'Sell':'Add an item'):n?'Take payment · '+$('ra-cart-total').textContent:'Take payment';$('ck-go').disabled=!n;if($('ck-save'))$('ck-save').hidden=!n||!$('ra-save-draft');if(!n)paying(false);}
  $('ck-jump').textContent=n?'Basket · '+n+(n===1?' item · ':' items · ')+$('ra-cart-total').textContent:'Basket';
  change();
 }
 function change(){
  const t=total(),v=parseFloat($('ra-tendered').value),c=$('ck-change'),cash=method.value==='cash';
  c.textContent=cash&&t>0&&v*100>=t?'Change to give: '+money(Math.round(v*100)-t):'';
  const q=$('ck-quick');q.replaceChildren();if(!cash||!t)return;
  [t,...[500,1000,2000,5000].map(n=>Math.ceil(t/n)*n)].filter((x,i,a)=>a.indexOf(x)===i).slice(0,4).forEach((x,i)=>{const b=document.createElement('button');b.type='button';b.className='btn light small';b.textContent=i?money(x):'Exact '+money(x);
   b.addEventListener('click',()=>{$('ra-tendered').value=(x/100).toFixed(2);change();});q.appendChild(b);});
 }
 const short={cash:'Cash',card_recorded:'Card',bank_transfer_recorded:'Bank transfer',split_recorded:'Split or part payment',on_account:'On account'};
 [...method.options].forEach(o=>{const b=document.createElement('button');b.type='button';b.textContent=short[o.value]||o.textContent;if(o.value==='cash'||o.value==='card_recorded')b.className='big';b.dataset.v=o.value;
  b.addEventListener('click',()=>{method.value=o.value;method.dispatchEvent(new Event('change',{bubbles:true}));});$('ck-pay').appendChild(b);});
 const pressed=()=>{$('ck-pay').querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed',b.dataset.v===method.value?'true':'false'));change();};
 method.closest('.field').querySelector('label').className='sr-only';method.style.display='none';
 $('ra-cash-box').insertAdjacentHTML('beforeend','<div class="ck-quick" id="ck-quick"></div><p id="ck-change" role="status" style="font-weight:700;margin:8px 0 0"></p>');
 method.addEventListener('change',pressed);$('ra-tendered').addEventListener('input',change);
 // The old layout starts with one empty line; here it stays out of sight until a product is chosen.
 rows().forEach(r=>{if(!r.querySelector('.ra-product').value)r.classList.add('blank');});
 $('ra-add-item').addEventListener('click',()=>{const r=rows().find(x=>x.classList.contains('blank'));if(r)r.classList.remove('blank');const last=rows().pop();last?.querySelector('.ra-product').focus();refresh();});
 if(step){$('ck-go').addEventListener('click',()=>{if(!sale().length)return;paying(true);$('ck-basket').scrollIntoView({block:'nearest'});$('ck-pay').querySelector('button').focus();});$('ck-back').addEventListener('click',()=>{paying(false);$('ck-go').focus();});
  $('ck-save')?.addEventListener('click',()=>$('ra-save-draft').click());
  // Pressing Enter in the basket opens payment first; it never completes a sale the cashier can't see.
  done.addEventListener('click',e=>{if(pay.hidden){e.preventDefault();e.stopImmediatePropagation();$('ck-go').click();}});}
 step?.addEventListener('click',e=>{const m=e.target.closest('[data-m]')?.dataset.m;if(!m)return;method.value=m;method.dispatchEvent(new Event('change',{bubbles:true}));$('ck-go').click();if(m==='cash')$('ra-tendered').focus();else done.focus();});
 $('ck-wipe')?.addEventListener('click',()=>{if(sale().length&&confirm('Empty the basket?'))sale().forEach(r=>r.querySelector('.ra-remove').click());});
 $('ck-fold')?.addEventListener('click',e=>{const f=$('ra-sale-form').classList.toggle('ck-folded');e.currentTarget.setAttribute('aria-expanded',f?'false':'true');e.currentTarget.textContent=f?'Show sale':'Hide ›';});
 // Empty lines must not block or join the sale.
 done.addEventListener('click',e=>{if(!sale().length){e.preventDefault();$('ra-cart-search-status').textContent='Add a product first.';search.focus();return;}rows().filter(r=>!r.querySelector('.ra-product').value).forEach(r=>r.remove());});
 $('ra-secure-card')?.addEventListener('click',()=>{if(sale().length)rows().filter(r=>!r.querySelector('.ra-product').value).forEach(r=>r.remove());});
 // A typed search replaces the tiles.
 search.addEventListener('input',()=>{$('ck-tiles').hidden=$('ck-tiles-note').hidden=search.value.trim()!=='';if(FAV&&search.value.trim())$('ck-favs').hidden=true;if(!search.value.trim())tiles();});
 let was='';document.addEventListener('ra-cart-changed',()=>{refresh();if($('ck-tiles').hidden&&!search.value.trim()){$('ck-tiles').hidden=false;}const k=branch.value+'|'+(window.raListPrices?[window.raListPrices.active,...window.raListPrices.values()].join():'');if(k!==was){was=k;tiles();}});
 branch.addEventListener('change',()=>{was='';tiles();});
 if(branch.value&&!search.value)$('ra-cart-search-status').textContent='Type to search, scan, or tap a product below.';
 // A hidden problem field must be visible for the browser to point at it.
 $('ra-sale-form').addEventListener('invalid',e=>{const d=e.target.closest('details');if(d)d.open=true;},true);
 if(V2&&!V2.tabs.length&&V2.groups!=='drill'&&POP.length>=4)group='*';
 if(V2&&V2.tabs.length)setView(V2.tabs.includes('popular')&&POP.length>=4?'popular':'all');else tiles();refresh();pressed();
 if('IntersectionObserver' in window)new IntersectionObserver(e=>{$('ck-jump').parentElement.hidden=e[0].isIntersecting;},{rootMargin:V2?'0px 0px -60px 0px':'0px 0px -25% 0px'}).observe($('ck-basket'));
 if(V2&&$('ck-go')&&'IntersectionObserver' in window)new IntersectionObserver(e=>{$('ck-jump').style.visibility=e[e.length-1].isIntersecting?'hidden':'';}).observe($('ck-go'));
 if(window.matchMedia('(min-width:1001px)').matches)search.focus({preventScroll:true});
})();
</script>
@endsection
