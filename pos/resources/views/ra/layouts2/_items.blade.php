@if($v2 && $ckL['lines'] === 'table')<div class="ck-th" aria-hidden="true"><span>Item</span><span>Price</span><span>In stock</span><span>Number</span><span>Total</span><span></span></div>@endif
<div id="ra-cart-items"></div><p class="ck-empty" id="ck-empty">{{ \App\Support\RaSimpler::on() ? 'Add an item to start.' : 'Nothing here yet. Tap a product or scan it.' }}</p>
