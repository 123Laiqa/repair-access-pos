<section class="card" data-marketplace>
    <h2>Marketplace opportunities</h2>
    <p class="sub">For you in this shop only. Review one UK selling tip on this page every {{ \App\Services\AgentPro\EvaMarketplaceAdvice::DAYS }} days. No messages or automatic listings.</p>
    @unless($choices['alerts'])
        <p class="sub">Tips are paused while Show alerts is off.</p>
    @endunless
    @if($marketplace['due'])
        <h3>Would one item cover its costs?</h3>
        <p>Pick an item you own. Compare a realistic sale price with stock cost, repairs, fees, postage, VAT where applicable and likely returns. Profit is never guaranteed.</p>
        <ul>
            <li><span><b>eBay</b> · For a used phone, describe faults and check business listing, final value and regulatory fees.</span></li>
            <li><span><b>Amazon</b> · For eligible accessories, check brand and category approval, selling plan, referral and fulfilment costs.</span></li>
            <li><span><b>Back Market</b> · Only consider refurbished devices if you qualify as a verified professional seller. Confirm quality requirements and commission terms first.</span></li>
            <li><span><b>Etsy</b> · Consider your own original designs or eligible craft supplies. Skip ordinary phone resale. Check listing, transaction and payment fees. Commercial app access is restricted.</span></li>
        </ul>
        <p>Check current marketplace rules first. Only dropship where permitted with an approved wholesale supplier agreed in advance. Remain the seller of record and handle delivery and returns. Never buy from a retailer after a sale to fulfil an order.</p>
    @endif
    <form method="POST" action="{{ route('ra.eva.alerts.marketplace') }}" class="acts">
        @csrf
        <input type="hidden" name="shop" value="{{ auth()->user()->ra_shop_id }}">
        @if($marketplace['due'])
            <button class="btn" name="action" value="dismiss">Done for now</button>
        @endif
        @if($marketplace['enabled'])
            <button class="btn light" name="action" value="off">Turn off marketplace tips</button>
        @elseif($choices['alerts'])
            <button class="btn light" name="action" value="on">Turn on marketplace tips</button>
        @endif
    </form>
</section>
