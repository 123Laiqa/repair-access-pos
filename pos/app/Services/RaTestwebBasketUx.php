<?php

namespace App\Services;

/**
 * Presentation-only pilot for the exact native basket. The caller must already
 * have verified the enrolled signed public testweb binding with RaQuickModels.
 * Unknown template variants stay unchanged.
 */
final class RaTestwebBasketUx
{
    public static function render(string $html): string
    {
        $start = 'function basket(){';
        $end = 'function authGate(){';
        if (substr_count($html, $start) !== 1 || substr_count($html, $end) !== 1) return $html;
        $at = strpos($html, $start);
        $until = strpos($html, $end, $at);
        if ($until === false) return $html;
        $native = substr($html, $at, $until - $at);

        $edits = [
            <<<'OLD'
function basket(){if(!deliveryBasket())S.fulfilment='Click & collect';
OLD
            =>
            <<<'NEW'
function basket(){/* ra signed testweb basket UX */if(!deliveryBasket())S.fulfilment='Click & collect';const deviceInBasket=S.cart.some(x=>!x.offer&&find(x.id)?.channel==='buy');const phoneInBasket=S.cart.some(x=>!x.offer&&find(x.id)?.channel==='buy'&&find(x.id)?.cat==='Mobile Phones');const tradeEnabled=deviceInBasket&&navTabs.includes('sell')&&storeList.some((b,i)=>acceptsTrade(i));const pricedTrade=tradeEnabled&&products.some(p=>p.channel==='sell'&&p.modelId&&p.conditionId&&p.condition&&p.offerVersion&&Number.isFinite(p.price)&&p.price>0&&p.raw?.cat&&![p.enabled,p.active,p.publish_website,p.categoryEnabled].some(v=>v===false||v===0||v==='0'));
NEW,
            <<<'OLD'
<span class="pill">${x.offer?'50% offer':p.grade==='Brand new'?'Brand new':'Refurbished'}</span>
OLD
            =>
            <<<'NEW'
${x.offer?'<span class="pill">50% offer</span>':p.channel==='accessories'?'':p.grade==='Brand new'?'<span class="pill">Brand new</span>':'<span class="pill">Refurbished</span>'}
NEW,
            <<<'OLD'
link('Edit device','edititem',`data-value="${i}"`)
OLD
            =>
            <<<'NEW'
link(p.channel==='accessories'?'Edit accessory':'Edit device','edititem',`data-value="${i}"`)
NEW,
            <<<'OLD'
<div class="card stack"><h2>Complete your upgrade</h2><p>Compatible accessories at half price with an eligible phone.</p>${offerData.map(o=>{let p=S.cart.find(x=>find(x.id).cat==='Mobile Phones');
OLD
            =>
            <<<'NEW'
${phoneInBasket&&offerData.length?`<div class="card stack"><h2>Complete your upgrade</h2><p>Compatible accessories at half price with an eligible phone.</p>${offerData.map(o=>{let p=S.cart.find(x=>!x.offer&&find(x.id)?.channel==='buy'&&find(x.id)?.cat==='Mobile Phones');
NEW,
            <<<'OLD'
}).join('')}</div><div class="card soft stack"><h2>Trade in. Pay less.</h2><p>Value your old device and use approved credit towards your new purchase.</p>${btn('Value my device','sell-home','outline')}</div><div class="card stack"><h2>How would you like to receive your order?</h2>
OLD
            =>
            <<<'NEW'
}).join('')}</div>`:''}${pricedTrade?`<div class="card soft stack"><h2>Sell your device separately.</h2><p>Check available estimated Sell prices. A purchase and a sale are separate requests.</p>${btn('Explore Sell prices','sell-home','outline')}</div>`:tradeEnabled?`<div class="card soft stack"><h2>Get your valuation in store</h2><p>Online trade-in prices are not listed yet. Contact your local store to ask about a valuation.</p>${btn('Find our store','stores','outline')}</div>`:''}<div class="card stack"><h2>How would you like to receive your order?</h2>
NEW,
        ];
        foreach ($edits as $from => $to) {
            if (substr_count($native, $from) !== 1) return $html;
        }

        return substr_replace($html, strtr($native, $edits), $at, strlen($native));
    }
}
