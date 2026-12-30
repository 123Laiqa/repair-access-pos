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
function home(){const s=S.section;
if(catalogueLoaded&&['buy','sell','accessories'].includes(s)&&navTabs.includes(s)&&!sourceProducts().length){
 const quoteOnly=quoteItems.some(item=>item.channel===s),valuation=s==='sell',accepting=valuation&&storeList.some((b,i)=>acceptsTrade(i));
 const heading=valuation?'Online trade-in prices are not listed yet':'No products are listed online yet';
 const description=quoteOnly?'Browse the items available to enquire about.':accepting?'Bring your device to a participating store for an in-store valuation.':'Contact the shop to ask what is available.';
 const action=quoteOnly?'<a class="btn dark" href="#/'+s+'/catalogue">Browse items for enquiry</a>':storeList.length?btn(accepting?'Find our store':'Contact our store','stores','dark'):'';
 return '<section class="hero" data-ra-testweb-empty-home><div class="wrap"><div><div class="eyebrow">'+(valuation?'Trade-in enquiries':'Product enquiries')+'</div><h1>'+heading+'</h1><p>'+description+'</p>'+action+'</div><div class="heroart">'+heroArt(s)+'</div></div></section>'+giveawayBanner()+shopLocal();
}
const heads=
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

        // Require each exact change once; custom/standalone layouts are unaffected.
        foreach ([$recommendations,$empty,$home,$catalogHeading,$catalogIntro] as $marker) {
            if (substr_count($html, $marker) !== 1) return $html;
        }
        return strtr($html, [$recommendations => $conservative, $empty => $help, $home => $honestHome, $catalogHeading => $honestHeading, $catalogIntro => $honestIntro]);
    }
}
