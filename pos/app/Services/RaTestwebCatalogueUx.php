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

        // Require each exact change once; custom/standalone layouts are unaffected.
        if (substr_count($html, $recommendations) !== 1 || substr_count($html, $empty) !== 1) return $html;
        return strtr($html, [$recommendations => $conservative, $empty => $help]);
    }
}
