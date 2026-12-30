<?php

namespace App\Services;

/**
 * Customer presentation for enrolled, signed native testwebs only.
 * A catalogue claim is not a compatibility record: a universal flag alone
 * cannot prove that the item fits the selected phone. Do not modify the feed.
 */
final class RaTestwebCatalogueUx
{
    public static function render(string $html): string
    {
        $recommendations = <<<'OLD'
const related=accessoryProducts.filter(item=>item.id!==p.id).slice(0,4);
OLD;
        $conservative = <<<'NEW'
// ra signed testweb compatibility: require explicit model and same-branch stock.
const branch=storeList[S.branch];
const exactId=value=>/^[1-9][0-9]*$/.test(String(value??''));
const positiveStock=value=>Number.isSafeInteger(Number(value))&&Number(value)>0;
const availableHere=item=>!!branch&&positiveStock(item.stock)&&item.branchStock&&Object.prototype.hasOwnProperty.call(item.branchStock,String(branch.id))&&positiveStock(item.branchStock[branch.id]);
const testListing=item=>/(^|[^a-z0-9])(test|qa|fixture|demo)([^a-z0-9]|$)/i.test(String(item.raw?.name||item.name||''));
const related=p.channel==='buy'&&navTabs.includes('accessories')&&exactId(p.modelId)&&availableHere(p)&&!testListing(p)?accessoryProducts.filter(item=>{
 if(item.id===p.id||item.channel!=='accessories'||testListing(item)||!availableHere(item)||!Number.isFinite(item.price)||item.price<=0||[item.enabled,item.active,item.publish_website,item.categoryEnabled].some(v=>v===false||v===0||v==='0'))return false;
 return Array.isArray(item.compatibleDevices)&&item.compatibleDevices.some(device=>device&&exactId(device.id)&&String(device.id)===String(p.modelId));
}).slice(0,4):[];
NEW;
        $empty = <<<'OLD'
${list.length?productGrid(list,S.section,'g4'):quoteCards()?'':`<div class="empty"><h3>No matching products</h3><p>Try a different search or reset filters.</p>${btn('Reset filters','resetfilters','outline')}</div>`}${quoteCards()}
OLD;
        $help = <<<'NEW'
${list.length?productGrid(list,S.section,'g4'):quoteCards()?'':`<div class="empty" data-ra-testweb-empty><h3>${sourceProducts().length?'No matching products':S.section==='sell'?'Online trade-in prices are not listed yet':'No products are listed online yet'}</h3><p>${sourceProducts().length?'Try a different search or reset filters.':S.section==='sell'&&storeList.some((b,i)=>acceptsTrade(i))?'Bring your device to the shop for an in-store valuation.':'Contact the shop to ask what is available.'}</p>${sourceProducts().length?btn('Reset filters','resetfilters','outline'):''}${navTabs.includes(S.section)&&storeList.length?btn(S.section==='sell'&&storeList.some((b,i)=>acceptsTrade(i))?'Find our store':'Contact our store','stores','outline'):''}</div>`}${quoteCards()}
NEW;

        $home = <<<'OLD'
function home(){const s=S.section,heads=
OLD;
        $honestHome = <<<'NEW'
// Native signed storefronts currently post purchases and Sell requests separately.
function raTestwebPricedSell(){return catalogueLoaded&&navTabs.includes('sell')&&storeList.some((b,i)=>acceptsTrade(i))&&products.some(p=>p.channel==='sell'&&p.modelId&&p.conditionId&&p.condition&&p.offerVersion&&Number.isFinite(p.price)&&p.price>0&&p.raw?.cat&&![p.enabled,p.active,p.publish_website,p.categoryEnabled].some(v=>v===false||v===0||v==='0'))}
function raTestwebStatusLink(){return section('Already sold a device to us?',`<div class="card row between"><p>Track your device inspection, valuation and payment.</p>${btn('Check sell order status','status','outline')}</div>`)}
// A model with an actual fixed service or quote-only service is actionable.
// An empty feed is not permission to fabricate a repair or advertise a quote.
function raTestwebHasRepairRows(){return products.some(p=>p.channel==='repair'&&p.raw?.cat&&![p.enabled,p.active,p.publish_website,p.categoryEnabled].some(v=>v===false||v===0||v==='0')&&(p.services?.some(s=>s[0])||(Array.isArray(p.askQuote)&&p.askQuote.some(n=>typeof n==='string'&&n.trim()))))}
function raTestwebEmptyRepair(){if(!catalogueLoaded||S.section!=='repair'||!navTabs.includes('repair')||raTestwebHasRepairRows())return null;
 const contact=storeList.length?btn('Contact our store','stores','dark'):'';
 return '<section class="hero" data-ra-testweb-empty-repair><div class="wrap"><div><div class="eyebrow">Repair enquiries</div><h1>Online repair prices are not listed yet</h1><p>Contact the shop to ask what repairs are available.</p>'+contact+'</div><div class="heroart">'+heroArt('repair')+'</div></div></section>'+giveawayBanner()+section('Already booked a repair?',`<div class="card row between"><p>Check your existing repair request.</p>${btn('Check repair status','status','outline')}</div>`)+shopLocal();
}
function raTestwebEmptyHome(){const s=S.section;
if(s==='repair')return raTestwebEmptyRepair();
if(catalogueLoaded&&['buy','sell','accessories'].includes(s)&&navTabs.includes(s)&&!sourceProducts().length){
 const quoteOnly=quoteItems.some(item=>item.channel===s),valuation=s==='sell',accepting=valuation&&storeList.some((b,i)=>acceptsTrade(i));
 const heading=valuation?'Online trade-in prices are not listed yet':'No products are listed online yet';
 const description=quoteOnly?'Browse the items available to enquire about.':accepting?'Bring your device to a participating store for an in-store valuation.':'Contact the shop to ask what is available.';
 const action=quoteOnly?'<a class="btn dark" href="#/'+s+'/catalogue">Browse items for enquiry</a>':storeList.length?btn(accepting?'Find our store':'Contact our store','stores','dark'):'';
 return '<section class="hero" data-ra-testweb-empty-home><div class="wrap"><div><div class="eyebrow">'+(valuation?'Trade-in enquiries':'Product enquiries')+'</div><h1>'+heading+'</h1><p>'+description+'</p>'+action+'</div><div class="heroart">'+heroArt(s)+'</div></div></section>'+giveawayBanner()+(valuation?raTestwebStatusLink():'')+shopLocal();
}
return null;
}
function home(){const s=S.section,heads=
NEW;
        $dispatch = <<<'OLD'
function render(){let html=S.view==='home'?home():S.view==='accessory-devices'?fitPicker():S.view==='repair-devices'?repairDevices():
OLD;
        $safeDispatch = <<<'NEW'
function render(){let html=S.view==='home'?(raTestwebEmptyHome()??home()):S.view==='accessory-devices'?fitPicker():S.view==='repair-devices'?(raTestwebEmptyRepair()??repairDevices()):
NEW;
        $catalogHeading = <<<'OLD'
${S.section==='sell'?'Get an online valuation':'Explore the collection'}
OLD;
        $honestHeading = <<<'NEW'
${catalogueLoaded&&['buy','sell','accessories'].includes(S.section)&&!sourceProducts().length?(S.section==='sell'?'Trade-in enquiries':'Product enquiries'):(S.section==='sell'?'Get an online valuation':'Explore the collection')}
NEW;
        $catalogIntro = <<<'OLD'
${S.section==='repair'?'Choose your device to explore repair services.':S.section==='sell'?'Choose your device to find out what it could be worth.':'Premium technology. Better value.'}
OLD;
        $honestIntro = <<<'NEW'
${catalogueLoaded&&['buy','sell','accessories'].includes(S.section)&&!sourceProducts().length?(S.section==='sell'?'Online trade-in prices are not listed yet.':'No products are listed online yet.'):(S.section==='repair'?'Choose your device to explore repair services.':S.section==='sell'?'Choose your device to find out what it could be worth.':'Premium technology. Better value.')}
NEW;

        $buyHomeTrade = <<<'OLD'
html+=feature('Upgrade for less with trade-in.','Find out what your old device is worth and put its accepted value towards your next purchase.','sell','Value my old device','sell-home')
OLD;
        $buyHomeStandalone = <<<'NEW'
if(raTestwebPricedSell())html+=feature('Sell your device separately.','Check available estimated Sell prices. A purchase and a sale are separate requests.','sell','Explore Sell prices','sell-home')
NEW;
        $sellHomeTrade = <<<'OLD'
html+=feature('Your old device. Your next upgrade.','Put the accepted value of your old device towards something new.','buy','Explore devices','buy-home',true)
OLD;
        $sellHomeStandalone = <<<'NEW'
if(catalogueLoaded&&navTabs.includes('buy')&&products.some(p=>p.channel==='buy'&&Number.isFinite(p.price)&&p.price>0))html+=feature('Explore devices to buy.','Browse available devices in a separate purchase.','buy','Explore devices','buy-home',true)
NEW;
        $buyDetailTrade = <<<'OLD'
${phone?`<div class="feature"><div><h2>Trade in. Upgrade for less.</h2><p>Sell your old device and put its accepted value towards your next purchase.</p>${btn('Value my old device','sell-home','outline')}</div>${heroArt('sell')}</div>`:''}
OLD;
        $buyDetailStandalone = <<<'NEW'
${phone&&raTestwebPricedSell()?`<div class="feature"><div><h2>Sell your device separately.</h2><p>Check available estimated Sell prices. A purchase and a sale are separate requests.</p>${btn('Explore Sell prices','sell-home','outline')}</div>${heroArt('sell')}</div>`:''}
NEW;

        // Require each exact change once; custom/standalone layouts are unaffected.
        foreach ([$recommendations,$empty,$home,$dispatch,$catalogHeading,$catalogIntro,$buyHomeTrade,$sellHomeTrade,$buyDetailTrade] as $marker) {
            if (substr_count($html, $marker) !== 1) return $html;
        }
        return strtr($html, [$recommendations => $conservative, $empty => $help, $home => $honestHome, $dispatch => $safeDispatch, $catalogHeading => $honestHeading, $catalogIntro => $honestIntro, $buyHomeTrade => $buyHomeStandalone, $sellHomeTrade => $sellHomeStandalone, $buyDetailTrade => $buyDetailStandalone]);
    }
}
