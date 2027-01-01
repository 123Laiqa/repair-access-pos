{{-- Shared by both checkout layouts (checkout and checkout_simple), so there is one copy of these rules. --}}
<template id="ra-tender-template"><div class="ra-tender-row form-grid" style="margin:12px 0">
<div class="field"><label for="ra-tender-method-__INDEX__">Method</label><select name="tenders[__INDEX__][method]" id="ra-tender-method-__INDEX__" class="ra-tender-method"><option value="cash">Cash</option><option value="card_recorded">Card — recorded</option><option value="bank_transfer_recorded">Bank transfer — recorded</option></select></div>
<div class="field"><label for="ra-tender-amount-__INDEX__">Amount received (£)</label><input name="tenders[__INDEX__][amount]" id="ra-tender-amount-__INDEX__" class="ra-tender-amount" inputmode="decimal" pattern="[0-9]{1,8}(\.[0-9]{1,2})?" placeholder="0.00"></div>
<div class="field"><label for="ra-tender-reference-__INDEX__">Reference (optional)</label><input name="tenders[__INDEX__][reference]" id="ra-tender-reference-__INDEX__" class="ra-tender-reference" maxlength="160" placeholder="Payment reference"></div>
<div class="field"><label>&nbsp;</label><button class="btn soft small ra-remove-tender" type="button">Remove payment</button></div>
</div></template>
@include('ra.operations.partials.checkout_customer_dialog')
@if(\App\Support\RaSimpler::on())@include('ra.simpler.checkout')@endif
<script>
(function(){
 const target=document.getElementById('ra-cart-items');
 const tpl=document.getElementById('ra-cart-template').innerHTML;
 const branch=document.getElementById('ra-checkout-branch');
 const stock=@json($checkoutStock);
 const paymentMethod=document.getElementById('ra-method');
 const tenderSection=document.getElementById('ra-tender-section');
 const tenderItems=document.getElementById('ra-tender-items');
 const tenderTemplate=document.getElementById('ra-tender-template').innerHTML;
 const allowBalance=document.getElementById('ra-allow-balance');
 const customer=document.getElementById('ra-checkout-customer');
 const savedItems=@json(is_array(old('items')) ? array_values(old('items')) : (($draft ?? null) ? $draft->rows : []));
 const savedTenders=@json(is_array(old('tenders')) ? array_values(old('tenders')) : []);
 const lookupUrl=@json(route('ra.checkout.lookup'));
 @php($lookupChannel = in_array(request()->query('channel'), ['buy','accessories'], true) ? request()->query('channel') : null)
 const lookupChannel=@json($lookupChannel);
 const searchInput=document.getElementById('ra-cart-search');
 const searchButton=document.getElementById('ra-cart-search-button');
 const scanMode=document.getElementById('ra-cart-scan');
 const searchStatus=document.getElementById('ra-cart-search-status');
 const searchResults=document.getElementById('ra-cart-search-results');
 const lookupProducts=new Map();
 let lookupGeneration=0,lookupTimer=null,lookupAbort=null;
 let seq=0;
 const MAX_ROWS=50;
 function ensureOption(sel,id){
     if(Array.from(sel.options).some(option=>option.value===id))return;
     const item=lookupProducts.get(id);
     if(!item)return;
     const option=document.createElement('option');
     option.value=id;option.dataset.price=String(item.price_pence);option.dataset.serial=item.serialized?'1':'0';
     option.textContent=item.name+(Number(id)<0?'':' ('+item.sku+')')+' — '+money(item.price_pence);
     sel.appendChild(option);
 }
 let tenderSeq=0;
 let cartPence=0;
 const money=value=>'£'+(value/100).toFixed(2);
 function pence(value){
     const text=String(value).trim();
     if(!/^\d{1,8}(\.\d{1,2})?$/.test(text))return text===''?0:null;
     const parts=text.split('.');
     return Number(parts[0])*100+Number((parts[1]||'').padEnd(2,'0'));
 }
 function refreshTenderTotals(){
     let cash=0,noncash=0,invalid=false,rowWarning='';
     const cashEntries=[];
     tenderItems.querySelectorAll('.ra-tender-row').forEach(row=>{
         const input=row.querySelector('.ra-tender-amount');
         input.setCustomValidity('');
         const amount=pence(input.value);
         if(amount===null){invalid=true;return;}
         if(amount===0 && row.querySelector('.ra-tender-reference').value.trim()){
             rowWarning='A payment reference needs a positive received amount.';
             input.setCustomValidity(rowWarning);
         }
         if(row.querySelector('.ra-tender-method').value==='cash'){
             cash+=amount;
             if(amount>0)cashEntries.push({input,amount});
         }else noncash+=amount;
     });
     let remaining=Math.max(0,cartPence-noncash);
     for(const entry of cashEntries){
         if(remaining===0){
             rowWarning='Remove the cash entry that is not needed to pay this balance.';
             entry.input.setCustomValidity(rowWarning);
         }
         remaining=Math.max(0,remaining-entry.amount);
     }
     const received=cash+noncash;
     const change=Math.max(0,received-cartPence);
     const due=Math.max(0,cartPence-received);
     document.getElementById('ra-tender-applied').textContent=money(Math.min(cartPence,received));
     document.getElementById('ra-tender-due').textContent=money(due);
     document.getElementById('ra-tender-change').textContent=money(Math.min(cash,change));
     document.getElementById('ra-tender-warning').textContent=invalid?'Enter amounts in pounds with up to two decimal places.':noncash>cartPence?'Card and bank payments exceed the sale total. Correct these amounts before recording the sale.':rowWarning?rowWarning:due>0 && !allowBalance?.checked?'Add the remaining payment, or ask an owner or manager to authorize a balance due.':'Final payment amounts and change are checked on the server.';
     customer.required=(paymentMethod.value==='split_recorded' && due>0 && !!allowBalance?.checked) || paymentMethod.value==='on_account' || paymentMethod.value==='store_credit';
 }
 let creditFor='';
 async function creditLook(){
     const box=document.getElementById('ra-credit-box'),out=document.getElementById('ra-credit-status'),id=customer.value;
     if(!id){creditFor='';out.textContent='Choose the customer first to see their credit.';return;}
     if(creditFor===id)return;creditFor=id;out.textContent='Checking…';
     try{const r=await fetch(box.dataset.url+'?customer='+encodeURIComponent(id),{headers:{Accept:'application/json'}});if(!r.ok)throw 0;const j=await r.json();
         if(creditFor===id)out.textContent=j.pence>0?'They have '+money(j.pence)+' of store credit. It pays as much of the total as it can.':'This customer has no store credit.';}
     catch(_){if(creditFor===id){creditFor='';out.textContent='The credit could not be checked. It is checked again when you complete the sale.';}}
 }
 function refreshPaymentMode(){
     const split=paymentMethod.value==='split_recorded';
     tenderSection.hidden=!split;
     tenderSection.disabled=!split;
     const m=paymentMethod.value,giftBox=document.getElementById('ra-gift-box'),loyaltyBox=document.getElementById('ra-loyalty-box');
     if(giftBox){giftBox.hidden=m!=='gift_card';giftBox.disabled=m!=='gift_card';}
     if(loyaltyBox){loyaltyBox.hidden=m!=='loyalty_points';loyaltyBox.disabled=m!=='loyalty_points';}
     const creditBox=document.getElementById('ra-credit-box');if(creditBox){creditBox.hidden=creditBox.disabled=m!=='store_credit';if(m==='store_credit')creditLook();}
     const restCash=(m==='store_credit'&&document.getElementById('ra-credit-rest')?.value==='cash')||(m==='gift_card'&&document.getElementById('ra-gift-rest')?.value==='cash')||(m==='loyalty_points'&&document.getElementById('ra-loyalty-rest')?.value==='cash');
     document.getElementById('ra-cash-box').hidden=!(m==='cash'||restCash);
     document.getElementById('ra-tendered').disabled=!(m==='cash'||restCash);
     const secureCard=document.getElementById('ra-secure-card');
     const onAccountHelp=document.getElementById('ra-on-account-help');if(onAccountHelp)onAccountHelp.hidden=m!=='on_account';
     const notSingle=split||m==='gift_card'||m==='loyalty_points'||m==='on_account'||m==='store_credit';
     if(secureCard){secureCard.disabled=notSingle || secureCard.dataset.unavailable==='1';document.getElementById('ra-secure-card-warning').hidden=!notSingle;}
     refreshTenderTotals();
 }
 function addTender(saved={}){
     if(!saved || typeof saved!=='object')saved={};
     if(tenderItems.children.length>=10)return;
     const wrapper=document.createElement('div');
     wrapper.innerHTML=tenderTemplate.replaceAll('__INDEX__',tenderSeq++);
     const row=wrapper.firstElementChild;
     row.querySelector('.ra-tender-method').value=saved.method||'cash';
     row.querySelector('.ra-tender-amount').value=saved.amount||'';
     row.querySelector('.ra-tender-reference').value=saved.reference||'';
     row.querySelector('.ra-remove-tender').addEventListener('click',()=>{row.remove();refreshTenderTotals();});
     row.querySelectorAll('input,select').forEach(el=>{el.addEventListener('input',refreshTenderTotals);el.addEventListener('change',refreshTenderTotals);});
     tenderItems.appendChild(row);
     refreshTenderTotals();
 }

 function available(productId){
     return Number(stock[branch.value]?.[productId] || 0);
 }

 function cancelLookup(){
     lookupGeneration++;
     clearTimeout(lookupTimer);
     lookupAbort?.abort();
     lookupAbort=null;
     searchResults.replaceChildren();
     searchResults.removeAttribute('aria-busy');
 }

 function resetLookup(message){
     cancelLookup();
     searchInput.value='';
     searchStatus.textContent=message || (branch.value?'Type a product name or scan a code.':'Choose a branch to search its stock.');
 }

 function syncSerial(row,clear=false){
     const sel=row.querySelector('.ra-product');
     const serial=row.querySelector('input[name$="[serial]"]');
     const tracked=!!sel.value && sel.selectedOptions[0]?.dataset.serial==='1';
     if(clear || !tracked)serial.value='';
     serial.required=tracked;
     serial.disabled=!tracked;
     serial.placeholder=tracked?'Enter IMEI or device serial':'For tracked devices only';
     row.querySelector('.ra-qty').max=tracked?'1':'100';
 }

 function addLookupItem(item,generation,branchId){
     if(generation!==lookupGeneration || branch.value!==branchId)return;
     if(!item.can_add)return;
     const rows=Array.from(target.querySelectorAll('.panel'));
     const matching=rows.filter(row=>row.querySelector('.ra-product').value===String(item.product_id));
     const serialKey=value=>String(value).trim().toUpperCase();
     if(item.serial && rows.some(row=>serialKey(row.querySelector('input[name$="[serial]"]').value)===serialKey(item.serial))){
         searchStatus.textContent='This device identifier is already in the cart.';
         searchInput.select();
         return;
     }
     // A scan can complete a device row whose product was chosen by name first.
     let row=item.serial?matching.find(entry=>!entry.querySelector('input[name$="[serial]"]').value.trim() && Number(entry.querySelector('.ra-qty').value)===1):null;
     const fillingSerial=!!row;
     if(matching.length>1 && !item.serialized){searchStatus.textContent='This product appears in more than one cart row. Remove the duplicate rows first.';return;}
     // Tracked devices: each IMEI/serial gets its own row of quantity 1.
     const combined=matching.reduce((sum,entry)=>sum+Number(entry.querySelector('.ra-qty').value||0),0);
     if(!Number.isInteger(combined) || combined<0 || combined+(fillingSerial?0:1)>item.available_quantity){
         searchStatus.textContent='Only '+item.available_quantity+' available at this branch. Check the quantities already in the cart.';
         return;
     }
     if(!row && !item.serialized)row=matching.find(entry=>Number(entry.querySelector('.ra-qty').value)>=1 && Number(entry.querySelector('.ra-qty').value)<100);
     if(!row && !item.serialized && matching.length){searchStatus.textContent='This product is already in the cart. Use a quantity from 1 to 100 in its existing row.';return;}
     const increment=!!row && !fillingSerial;
     if(!row)row=rows.find(entry=>!entry.querySelector('.ra-product').value);
     if(!row)row=add();
     if(!row){searchStatus.textContent='The cart has '+MAX_ROWS+' item rows. Remove a row before adding another item.';return;}
     row.querySelector('.ra-product').value=String(item.product_id);
     row.querySelector('.ra-qty').value=increment?String(Number(row.querySelector('.ra-qty').value)+1):'1';
     syncSerial(row,!fillingSerial);
     row.querySelector('input[name$="[serial]"]').value=item.serial||'';
     validateAllRows();
     calculate();
     window.raSaleGate?window.raSaleGate():(document.getElementById('ra-complete-sale').disabled=false);
     resetLookup(item.name+' added.'+(item.serialized && !item.serial?' Enter its IMEI in the item row, or its serial if it has no IMEI.':''));
     if(item.serialized && !item.serial)row.querySelector('input[name$="[serial]"]').focus();else searchInput.focus();
 }

 // Product tiles (checkout_simple): the same checks as choosing a search result.
 window.raCheckoutTiles={
     list:()=>Array.from(document.getElementById('ra-cart-template').content.querySelector('.ra-product').options).filter(o=>Number(o.value)>0).map(o=>({id:o.value,text:o.textContent.trim(),price:Number(o.dataset.price),serialized:o.dataset.serial==='1',cat:(o.dataset.cat||'').trim(),available:available(o.value)})),
     add:t=>{cancelLookup();addLookupItem({product_id:Number(t.id),name:t.name,price_pence:t.price,available_quantity:available(t.id),serialized:t.serialized,serial:null,can_add:available(t.id)>0},lookupGeneration,branch.value);},
 };

 // Adds one product by its exact code, with the same checks as a scan.
 window.raScanAdd=code=>{searchInput.value=code;return lookup('scan',true);};

 // Till extras: a line made on the server for this basket. Its id is negative, so it is never mixed up with a product.
 window.raTillAdd=(item,branchId)=>{
     if(branch.value!==String(branchId))return false;
     stock[branchId] ||= {};stock[branchId][item.id]=item.max;
     lookupProducts.set(String(item.id),{product_id:item.id,name:item.name,sku:item.sku,price_pence:item.price,serialized:false});
     const row=Array.from(target.querySelectorAll('.panel')).find(entry=>!entry.querySelector('.ra-product').value)||add();
     if(!row)return false;
     refreshProducts();
     row.querySelector('.ra-product').value=String(item.id);row.querySelector('.ra-qty').value='1';
     syncSerial(row,true);refreshProducts();
     if(item.max===1)row.querySelector('.ra-qty').max='1';
     window.raSaleGate?window.raSaleGate():(document.getElementById('ra-complete-sale').disabled=false);
     return true;
 };

 async function lookup(mode='search',addExact=false){
     cancelLookup();
     const generation=lookupGeneration,branchId=branch.value,query=searchInput.value.trim();
     if(!branchId){searchStatus.textContent='Choose a branch before searching.';branch.focus();return;}
     if(!query){searchStatus.textContent='Enter a product name, SKU, barcode or full IMEI / serial.';return;}
     if(query.length>180){searchStatus.textContent='Use a name or code of up to 180 characters.';return;}
     const controller=new AbortController();
     lookupAbort=controller;
     const url=new URL(lookupUrl,window.location.href);
     url.searchParams.set('branch_id',branchId);url.searchParams.set('q',query);url.searchParams.set('mode',mode);
     if(lookupChannel)url.searchParams.set('channel',lookupChannel);
     searchStatus.textContent='Finding products…';searchResults.setAttribute('aria-busy','true');
     const current=()=>generation===lookupGeneration && branch.value===branchId && searchInput.value.trim()===query;
     try{
         const response=await fetch(url.toString(),{headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store',signal:controller.signal});
         if(!current())return;
         if(!response.ok){
             searchStatus.textContent=response.status===403?'You no longer have access to this branch. Choose an assigned branch.':response.status===401?'Your session has expired. Reload this page to sign in.':response.status===429?'Too many searches. Wait a moment, then try again.':response.status===422?'Check the branch and enter a name or code of up to 180 characters.':'Search is unavailable. Try again or choose a product from the item row.';
             return;
         }
         const data=await response.json();
         if(!current())return;
         if(String(data.branch_id)!==branchId || data.query!==query || data.channel!==lookupChannel || data.mode!==mode || !['exact','ambiguous','results','none'].includes(data.result) || !Array.isArray(data.items) || data.items.length>20 || typeof data.has_more!=='boolean')throw new Error('Invalid lookup response');
         for(const item of data.items){
             if(!Number.isSafeInteger(item.product_id) || item.product_id<1 || typeof item.name!=='string' || typeof item.sku!=='string' || !Number.isSafeInteger(item.price_pence) || item.price_pence<0 || !Number.isSafeInteger(item.available_quantity) || item.available_quantity<0 || typeof item.serialized!=='boolean' || typeof item.can_add!=='boolean' || !(item.serial===null || typeof item.serial==='string' && item.serial.length<=120))throw new Error('Invalid lookup item');
         }
         stock[branchId] ||= {};
         for(const item of data.items){
             stock[branchId][item.product_id]=item.available_quantity;
             lookupProducts.set(String(item.product_id),item);
         }
         refreshProducts();
         if(addExact && data.result==='exact' && data.items.length===1 && data.items[0].can_add){addLookupItem(data.items[0],generation,branchId);return;}
         searchStatus.textContent=data.result==='none'?(mode==='scan'?'No exact code found at this branch. Check the code, or turn off Scanner mode to search by name.':'No matching products. Try another name or code.'):data.result==='ambiguous'?'This code matches more than one product. Choose the correct item below.':data.has_more?'Showing 20 matches. Narrow your search to find the right item.':'Choose an item to add it to the cart.';
         data.items.forEach(item=>{
             const button=document.createElement('button');button.type='button';button.className='btn light';
             button.style.cssText='display:block;width:100%;text-align:left;white-space:normal;overflow-wrap:anywhere;margin:6px 0';
             button.disabled=!item.can_add;
             const title=document.createElement('strong');title.textContent=item.name+' ('+item.sku+')';button.appendChild(title);
             const detail=document.createElement('span');detail.style.cssText='display:block;font-weight:normal';
             const reason=item.unavailable_reason==='reserved'?'Reserved for another sale':item.unavailable_reason==='serial_unavailable'?'This device is not available to sell':item.unavailable_reason==='no_stock'?'Out of stock':null;
             detail.textContent=money(item.unit_pence??item.price_pence)+' · '+item.available_quantity+' available'+(item.serial?' · IMEI / device serial: '+item.serial:'')+(reason?' · '+reason:'');button.appendChild(detail);
             button.addEventListener('click',()=>addLookupItem(item,generation,branchId));searchResults.appendChild(button);
         });
@if(\App\Services\RaScanStock::on((int) auth()->user()->ra_shop_id))
         // An IMEI that can't be added: say why (sold, at another branch, held, not known).
         if(/^\d{15}$/.test(query.replace(/[\s-]+/g,'')) && !data.items.some(item=>item.can_add)){
             const why=await fetch(@json(route('ra.scan-stock.out.look', [], false))+'?branch='+encodeURIComponent(branchId)+'&imei='+encodeURIComponent(query),{headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store'}).then(r=>r.ok?r.json():null).catch(()=>null);
             if(why && why.say && !why.can && current())searchStatus.textContent=why.say;
         }
@endif
     }catch(error){
         if(current() && error.name!=='AbortError')searchStatus.textContent='Search is unavailable. Try again or choose a product from the item row.';
     }finally{
         if(current()){searchResults.removeAttribute('aria-busy');lookupAbort=null;}
     }
 }

 function refreshProducts(){
     target.querySelectorAll('.panel').forEach(row=>{
         const sel=row.querySelector('.ra-product');
         const previous=sel.value;
         lookupProducts.forEach((item,id)=>{
             let option=Array.from(sel.options).find(entry=>entry.value===id);
             if(!option){option=document.createElement('option');option.value=id;sel.appendChild(option);}
             option.dataset.price=String(item.price_pence);option.dataset.serial=item.serialized?'1':'0';
             option.dataset.label=item.name+(item.product_id<0?'':' ('+item.sku+')')+' — '+money(item.price_pence);
         });
         Array.from(sel.options).forEach(option=>{
             if(!option.value)return;
             const qty=available(option.value);
             option.disabled=qty<1 && option.value!==previous;
             option.textContent=option.dataset.label+(branch.value ? ' — Available: '+qty : '');
         });
         if(!previous)sel.value='';
         syncSerial(row);
         validateRow(row);
     });
     calculate();
 }

 function validateRow(row){
     const sel=row.querySelector('.ra-product');
     const qtyInput=row.querySelector('.ra-qty');
     const qty=Number(qtyInput.value||0);
     const availableQty=sel.value?available(sel.value):0;
     let warning=row.querySelector('.ra-stock-warning');
     if(!warning){
         warning=document.createElement('small');
         warning.className='ra-stock-warning';
         warning.style.color='#b42318';
         qtyInput.parentElement.appendChild(warning);
     }
     let matchingRows=0;
     let combinedQty=0;
     if(sel.value){
         target.querySelectorAll('.panel').forEach(other=>{
             if(other.querySelector('.ra-product').value===sel.value){
                 matchingRows++;
                 combinedQty+=Number(other.querySelector('.ra-qty').value||0);
             }
         });
     }
     let message='';
     const trackedRow=sel.selectedOptions[0]?.dataset.serial==='1';
     if(matchingRows>1 && !trackedRow)message='Each product can appear only once. Remove the duplicate row and set the quantity on the remaining row.';
     else if(sel.value && (qty<1 || combinedQty>availableQty))message='Only '+availableQty+' available at this branch (cart quantity: '+combinedQty+').';
     warning.textContent=message;
     qtyInput.setCustomValidity(message);
 }

 function validateAllRows(){
     target.querySelectorAll('.panel').forEach(validateRow);
 }

 function calculate(){
     let total=0;
     target.querySelectorAll('.panel').forEach(row=>{
         const sel=row.querySelector('.ra-product');
         const option=sel.selectedOptions[0];
         row.querySelector('.ra-cart-item-name').textContent=sel.value?(option?.dataset.label||''):'';
         const listPrices=window.raListPrices;
         const price=(sel.value && listPrices && listPrices.has(sel.value))?listPrices.get(sel.value):Number(option?.dataset.price||0);
         if(sel.value && listPrices && listPrices.active && !listPrices.has(sel.value))document.dispatchEvent(new CustomEvent('ra-price-missing'));
         const qty=Number(row.querySelector('.ra-qty').value||0);
         if(sel.value && qty>0)total+=(window.raUnitPrice?window.raUnitPrice(row,price):price)*qty;
     });
     cartPence=total;
     window.raRecalculate=calculate;
     document.getElementById('ra-cart-total').textContent=money(total);
     refreshTenderTotals();
     quoteAmountDue();
     document.dispatchEvent(new CustomEvent('ra-cart-changed'));
 }

 // 16 Dec 2026: the amount due includes multibuy offers and any promo or manual discount, worked out on the server
 // the same way the sale is recorded, so the card terminal and the payment checks use what the customer really pays.
 const amountDueUrl=@json(route('ra.checkout.amount_due'));
 const amountDueOn=@json(empty($exchangeContext) && (\App\Services\RaMultibuy::available() || \App\Services\RaTillDiscounts::available()));
 let dueGen=0,dueTimer=null;
 function quoteAmountDue(){
     const line=document.getElementById('ra-offer-line'),totalEl=document.getElementById('ra-cart-total');
     if(!amountDueOn||!line)return;
     const items=[];
     target.querySelectorAll('.panel').forEach(row=>{const s=row.querySelector('.ra-product'),q=Number(row.querySelector('.ra-qty').value||0);if(s.value&&q>0)items.push({product_id:Number(s.value),quantity:q,...(window.raUnitPrice?{serial:row.querySelector('input[name$="[serial]"]').value.trim()}:{})});});
     const g=++dueGen;clearTimeout(dueTimer);
     if(!items.length){line.hidden=true;line.textContent='';delete totalEl.dataset.checking;return;}
     totalEl.dataset.checking='1';
     dueTimer=setTimeout(async()=>{
         const val=id=>document.getElementById(id)?.value||'';
         try{
             const r=await fetch(amountDueUrl,{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':document.querySelector('#ra-sale-form input[name=_token]')?.value||''},
                 body:JSON.stringify({items,customer_id:customer?.value?Number(customer.value):null,price_list_id:val('ra-price-list-choice')?Number(val('ra-price-list-choice')):null,
                     promo_code:val('ra-promo-code'),discount_percent:val('ra-discount-pct')?Number(val('ra-discount-pct')):null,discount_reason:val('ra-discount-reason')})});
             const j=await r.json().catch(()=>({}));if(g!==dueGen)return;
             if(!r.ok){line.hidden=false;line.textContent=(j.message||'Offers and discounts could not be checked.')+' The sale is priced when you complete it.';return;}
             const parts=(j.offers||[]).map(o=>o.name+' −'+money(o.saving_pence));
             if(j.discount_pence>0)parts.push('Discount −'+money(j.discount_pence));
             line.textContent=(parts.length?'Amount due includes: '+parts.join(', ')+'.':'')+(j.discount_error?' '+j.discount_error:'');
             line.hidden=line.textContent==='';
             cartPence=Number(j.total_pence);
             totalEl.textContent=money(cartPence);
             refreshTenderTotals();
             document.dispatchEvent(new CustomEvent('ra-cart-changed'));
         }catch(e){if(g===dueGen){line.hidden=false;line.textContent='Offers and discounts could not be checked. The sale is priced when you complete it.';}}
         finally{if(g===dueGen)delete totalEl.dataset.checking;}
     },200);
 }
 ['ra-promo-code','ra-discount-pct','ra-discount-reason'].forEach(id=>document.getElementById(id)?.addEventListener('change',()=>calculate()));

 function add(saved={}){
     if(!saved || typeof saved!=='object')saved={};
     if(target.children.length>=MAX_ROWS)return;
     const wrapper=document.createElement('div');
     wrapper.innerHTML=tpl.replaceAll('__INDEX__',seq++);
     const row=wrapper.firstElementChild;
     target.appendChild(row);
     const sel=row.querySelector('.ra-product');
     Array.from(sel.options).forEach(option=>{
         if(option.value)option.dataset.label=option.textContent;
     });
     if(saved.product_id){ensureOption(sel,String(saved.product_id));sel.value=String(saved.product_id);}
     if(saved.quantity)row.querySelector('.ra-qty').value=String(saved.quantity);
     if(saved.serial)row.querySelector('input[name$="[serial]"]').value=saved.serial;
     row.querySelector('.ra-remove').addEventListener('click',()=>{
         row.remove();
         validateAllRows();
         calculate();
     });
     sel.addEventListener('change',()=>{
         syncSerial(row,true);
         if(sel.selectedOptions[0]?.dataset.serial==='1')row.querySelector('.ra-qty').value='1';
     });
     row.querySelectorAll('input,select').forEach(el=>{
         el.addEventListener('input',()=>{
             validateAllRows();
             calculate();
         });
         el.addEventListener('change',()=>{
             validateAllRows();
             calculate();
         });
     });
     refreshProducts();
     return row;
 }

 branch.addEventListener('change',()=>{
     target.querySelectorAll('.ra-product').forEach(sel=>sel.value='');
     target.querySelectorAll('input[name$="[serial]"]').forEach(input=>input.value='');
     resetLookup();
     refreshProducts();
 });
 searchInput.addEventListener('input',()=>{
     cancelLookup();
     searchStatus.textContent=!branch.value?'Choose a branch before searching.':scanMode.checked?'Scan an exact barcode, SKU or IMEI, then press Enter.':searchInput.value.trim().length<2?'Type at least two characters, or enter an exact code.':'Finding products…';
     if(branch.value && !scanMode.checked && searchInput.value.trim().length>=2)lookupTimer=setTimeout(()=>lookup(),350);
 });
 searchInput.addEventListener('keydown',event=>{
     if(event.key==='Enter'){event.preventDefault();lookup(scanMode.checked?'scan':'search',scanMode.checked);}
     if(event.key==='Escape')resetLookup();
 });
 searchButton.addEventListener('click',()=>lookup(scanMode.checked?'scan':'search',scanMode.checked));
 document.getElementById('ra-cart-search-clear').addEventListener('click',()=>{resetLookup();searchInput.focus();});
 scanMode.addEventListener('change',()=>{
     cancelLookup();searchButton.textContent=scanMode.checked?'Add scanned item':'Find product';
     searchStatus.textContent=scanMode.checked?'Scan an exact barcode, SKU or IMEI, then press Enter.':'Type a product name or code, then choose a result.';searchInput.focus();
 });
 document.getElementById('ra-add-item').addEventListener('click',()=>add());
 document.getElementById('ra-add-tender').addEventListener('click',()=>addTender());
 paymentMethod.addEventListener('change',refreshPaymentMode);
 if(document.getElementById('ra-credit-box'))customer.addEventListener('change',refreshPaymentMode);
 allowBalance?.addEventListener('change',refreshTenderTotals);
 if(savedTenders.length)savedTenders.forEach(addTender); else addTender();
 if(savedItems.length)savedItems.forEach(add); else add();
 refreshPaymentMode();
@if(!($exchangeContext ?? null) && !old('items') && \App\Services\RaScanStock::on((int) auth()->user()->ra_shop_id) && ($raScanned = \App\Services\RaScanStock::imei(is_string(request()->query('scan')) ? request()->query('scan') : null)))
 // Sent here by Stock Out: that phone goes into the basket, and Scanner mode is on for the next one.
 if(branch.value){scanMode.checked=true;searchButton.textContent='Add scanned item';window.raScanAdd(@json($raScanned));}
@endif

 // 0104 bulk sales: check a pasted list, then add every ready device as its own row.
 const bulkBox=document.getElementById('ra-bulk-serials');
 if(bulkBox){
     const bulkStatus=document.getElementById('ra-bulk-status'),bulkBody=document.getElementById('ra-bulk-results');
     const bulkWrap=document.getElementById('ra-bulk-results-wrap'),bulkAdd=document.getElementById('ra-bulk-add');
     const csrf=document.querySelector('#ra-sale-form input[name="_token"]').value;
     let ready=[],checkedBranch='';
     const cartSerials=()=>Array.from(target.querySelectorAll('input[name$="[serial]"]')).map(input=>input.value.trim()).filter(Boolean);
     const resetBulk=()=>{ready=[];bulkAdd.hidden=true;bulkBody.replaceChildren();bulkWrap.hidden=true;};
     document.getElementById('ra-bulk-check').addEventListener('click',async()=>{
         resetBulk();
         if(!branch.value){bulkStatus.textContent='Choose a branch before checking IMEIs.';branch.focus();return;}
         if(!bulkBox.value.trim()){bulkStatus.textContent='Paste or scan at least one IMEI or serial.';bulkBox.focus();return;}
         bulkStatus.textContent='Checking…';
         checkedBranch=branch.value;
         try{
             const response=await fetch(@json(route('ra.checkout.imei_check')),{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':csrf},
                 body:JSON.stringify({branch_id:Number(branch.value),serials:bulkBox.value,in_cart:cartSerials()})});
             const json=await response.json().catch(()=>({}));
             if(!response.ok){bulkStatus.textContent=json.message||'The IMEIs could not be checked. Try again.';return;}
             json.rows.forEach(row=>{
                 const tr=document.createElement('tr');
                 [row.serial,row.name?row.name+' ('+row.sku+')':'—',row.message].forEach((text,index)=>{
                     const td=document.createElement('td');td.textContent=text;
                     if(index===2)td.style.color=row.status==='ok'?'#067647':'#b42318';
                     tr.appendChild(td);
                 });
                 tr.dataset.status=row.status;
                 bulkBody.appendChild(tr);
                 if(row.status==='ok')ready.push(row);
             });
             bulkWrap.hidden=false;
             bulkAdd.hidden=!ready.length;
             bulkAdd.textContent='Add '+ready.length+' ready '+(ready.length===1?'device':'devices');
             bulkStatus.textContent=json.ready+' ready, '+json.problems+' need attention.';
         }catch(error){bulkStatus.textContent='The IMEIs could not be checked. Try again.';}
     });
     bulkAdd.addEventListener('click',()=>{
         if(branch.value!==checkedBranch){resetBulk();bulkStatus.textContent='The branch changed. Check the IMEIs again.';return;}
         const inCart=new Set(cartSerials().map(value=>value.toUpperCase()));
         let added=0;
         for(const row of ready){
             if(inCart.has(row.serial.toUpperCase()))continue;
             lookupProducts.set(String(row.product_id),{price_pence:row.price_pence,serialized:true,name:row.name,sku:row.sku});
             let entry=Array.from(target.querySelectorAll('.panel')).find(panel=>!panel.querySelector('.ra-product').value);
             if(entry){ensureOption(entry.querySelector('.ra-product'),String(row.product_id));entry.querySelector('.ra-product').value=String(row.product_id);syncSerial(entry,true);entry.querySelector('input[name$="[serial]"]').value=row.serial;entry.querySelector('.ra-qty').value='1';}
             else entry=add({product_id:row.product_id,quantity:1,serial:row.serial});
             if(!entry){bulkStatus.textContent='The cart is full ('+MAX_ROWS+' rows). Added '+added+'.';break;}
             inCart.add(row.serial.toUpperCase());added++;
         }
         refreshProducts();
         validateAllRows();calculate();
         if(added)window.raSaleGate?window.raSaleGate():(document.getElementById('ra-complete-sale').disabled=false);
         resetBulk();
         if(!bulkStatus.textContent.startsWith('The cart is full'))bulkStatus.textContent=added+' '+(added===1?'device':'devices')+' added to the cart.';
         bulkBox.value='';
     });
     document.getElementById('ra-bulk-clear').addEventListener('click',()=>{bulkBox.value='';resetBulk();bulkStatus.textContent='';bulkBox.focus();});
     branch.addEventListener('change',resetBulk);
 }
 // Trade POS: a pasted list of SKU/quantity rows and IMEIs, previewed with the price list before it is added.
 const linesBox=document.getElementById('ra-bulk-lines-text');
 if(linesBox){
     const st=document.getElementById('ra-bulk-lines-status'),body=document.getElementById('ra-bulk-lines-results'),wrap=document.getElementById('ra-bulk-lines-wrap'),addBtn=document.getElementById('ra-bulk-lines-add');
     const csrf=document.querySelector('#ra-sale-form input[name="_token"]').value;
     let ready=[],checkedKey='';
     const keyNow=()=>[branch.value,customer?.value||'',document.getElementById('ra-price-list-choice')?.value||''].join('|');
     const cartSerials=()=>Array.from(target.querySelectorAll('input[name$="[serial]"]')).map(input=>input.value.trim()).filter(Boolean);
     const reset=()=>{ready=[];addBtn.hidden=true;addBtn.style.display='none';body.replaceChildren();wrap.hidden=true;};
     document.getElementById('ra-bulk-lines-check').addEventListener('click',async()=>{
         reset();
         if(!branch.value){st.textContent='Choose a branch before checking the list.';branch.focus();return;}
         if(!linesBox.value.trim()){st.textContent='Paste at least one row.';linesBox.focus();return;}
         st.textContent='Checking…';checkedKey=keyNow();
         try{
             const response=await fetch(@json(route('ra.checkout.bulk_lines')),{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':csrf},
                 body:JSON.stringify({branch_id:Number(branch.value),lines:linesBox.value,customer_id:customer?.value?Number(customer.value):null,
                   price_list_id:document.getElementById('ra-price-list-choice')?.value?Number(document.getElementById('ra-price-list-choice').value):null,in_cart:cartSerials()})});
             const json=await response.json().catch(()=>({}));
             if(!response.ok){st.textContent=json.message||'The list could not be checked. Try again.';return;}
             json.rows.forEach(row=>{
                 const tr=document.createElement('tr');
                 [row.input,row.name?row.name+' ('+row.sku+')'+(row.serial&&row.status==='ok'?' · '+row.serial:''):'—',row.quantity||'',row.product_id?money(row.unit_pence):'',row.status==='ok'?money(row.line_pence):'',row.message].forEach((text,index)=>{
                     const td=document.createElement('td');td.textContent=String(text);
                     if(index===5)td.style.color=row.status==='ok'?'#067647':'#b42318';
                     tr.appendChild(td);
                 });
                 body.appendChild(tr);
                 if(row.status==='ok')ready.push(row);
             });
             wrap.hidden=false;addBtn.hidden=!ready.length;addBtn.style.display=ready.length?'':'none';
             addBtn.textContent='Add '+ready.length+' ready '+(ready.length===1?'row':'rows');
             st.textContent=json.ready+' ready ('+money(json.total_pence)+(json.price_list?', '+json.price_list.name:', retail prices')+'), '+json.problems+' need attention.';
         }catch(error){st.textContent='The list could not be checked. Try again.';}
     });
     addBtn.addEventListener('click',()=>{
         if(keyNow()!==checkedKey){reset();st.textContent='The branch, customer or price list changed. Check the list again.';return;}
         let added=0;
         for(const row of ready){
             lookupProducts.set(String(row.product_id),{price_pence:row.product_pence??row.unit_pence,serialized:row.serialized,name:row.name,sku:row.sku});
             let entry=null;
             if(!row.serialized){
                 entry=Array.from(target.querySelectorAll('.panel')).find(panel=>panel.querySelector('.ra-product').value===String(row.product_id));
                 if(entry){const q=entry.querySelector('.ra-qty');q.value=String(Math.min(100,Number(q.value||0)+row.quantity));added++;continue;}
             }
             entry=Array.from(target.querySelectorAll('.panel')).find(panel=>!panel.querySelector('.ra-product').value);
             if(entry){const sel=entry.querySelector('.ra-product');ensureOption(sel,String(row.product_id));sel.value=String(row.product_id);syncSerial(entry,true);
                 if(row.serialized)entry.querySelector('input[name$="[serial]"]').value=row.serial;entry.querySelector('.ra-qty').value=String(row.quantity);}
             else entry=add({product_id:row.product_id,quantity:row.quantity,serial:row.serial||''});
             if(!entry){st.textContent='The cart is full ('+MAX_ROWS+' rows). Added '+added+'.';break;}
             added++;
         }
         refreshProducts();validateAllRows();calculate();
         if(added)window.raSaleGate?window.raSaleGate():(document.getElementById('ra-complete-sale').disabled=false);
         reset();
         if(!st.textContent.startsWith('The cart is full'))st.textContent=added+' '+(added===1?'row':'rows')+' added to the cart. Check the total, then complete the sale.';
         linesBox.value='';
     });
     document.getElementById('ra-bulk-lines-clear').addEventListener('click',()=>{linesBox.value='';reset();st.textContent='';linesBox.focus();});
     branch.addEventListener('change',reset);
 }
})();
</script>
<script>
(()=>{
 const method=document.getElementById('ra-method'),branch=document.getElementById('ra-checkout-branch'),customer=document.getElementById('ra-checkout-customer');
 const kick=()=>method.dispatchEvent(new Event('change'));
 ['ra-gift-rest','ra-loyalty-rest','ra-credit-rest'].forEach(id=>document.getElementById(id)?.addEventListener('change',kick));
 const money=p=>'£'+(p/100).toFixed(2);
 const giftBtn=document.getElementById('ra-gift-check');
 if(giftBtn){const code=document.getElementById('ra-gift-code'),status=document.getElementById('ra-gift-status');
  giftBtn.addEventListener('click',async()=>{const c=code.value.trim();if(!c){status.textContent='Enter the card code first.';return;}
   status.textContent='Checking…';
   try{const r=await fetch(@json(route('ra.gift-cards.lookup'))+'?code='+encodeURIComponent(c),{headers:{Accept:'application/json'}});
    const j=await r.json().catch(()=>({}));
    if(r.status===404){status.textContent='No gift card found with that code.';return;}
    if(!r.ok){status.textContent=j.message||'The card could not be checked.';return;}
    status.textContent=j.usable?('Card ending '+j.code_last4+': balance '+money(j.balance_pence)+(j.expires_on?', expires '+j.expires_on:'')+'.'):('Card ending '+j.code_last4+' cannot be used ('+j.status+(j.expires_on?', expiry '+j.expires_on:'')+').');
   }catch(e){status.textContent='The card could not be checked. Try again.';}});}
 const lstatus=document.getElementById('ra-loyalty-status');
 if(lstatus){const pts=document.getElementById('ra-loyalty-points');const base=@json(url('/pos/loyalty/customers'));let gen=0;
  const load=async()=>{if(method.value!=='loyalty_points')return;const id=customer.value;const g=++gen;
   if(!id){lstatus.textContent='Choose the customer first to see their points.';pts.removeAttribute('max');return;}
   lstatus.textContent='Loading points…';
   try{const r=await fetch(base+'/'+encodeURIComponent(id),{headers:{Accept:'application/json'}});const j=await r.json().catch(()=>({}));if(g!==gen)return;
    if(!r.ok){lstatus.textContent=j.message||'Points could not be loaded.';return;}
    pts.max=Math.max(0,j.points);
    lstatus.textContent=j.points+' points available (worth '+money(j.value_pence)+').'+(j.can_redeem?'':' Not enough points to redeem yet.');
   }catch(e){if(g===gen)lstatus.textContent='Points could not be loaded. Try again.';}};
  method.addEventListener('change',load);customer.addEventListener('change',load);load();}
 const seller=document.getElementById('ra-checkout-seller');
 if(seller){const filter=()=>{const b=branch.value;let keep=false;
   [...seller.options].forEach(o=>{if(!o.value)return;const ok=!b||o.dataset.branches==='all'||o.dataset.branches.split(',').includes(b);o.hidden=!ok;o.disabled=!ok;if(ok&&o.selected)keep=true;});
   if(!keep&&seller.value)seller.value='';};
  branch.addEventListener('change',filter);filter();}
})();
</script>
@if(!($exchangeContext ?? null) && \App\Services\RaPriceLists::available())
<script>
(()=>{
 const box=document.getElementById('ra-price-list');if(!box)return;
 const customer=document.getElementById('ra-checkout-customer'),choice=document.getElementById('ra-price-list-choice'),
   saveRow=document.getElementById('ra-price-list-save-row'),save=document.getElementById('ra-price-list-save'),
   nameEl=document.getElementById('ra-price-list-name'),secure=document.getElementById('ra-secure-card');
 const token=document.querySelector('#ra-sale-form input[name=_token]')?.value||'';
 const prices=new Map();prices.active=false;window.raListPrices=prices;
 const labels={customer:'customer’s list',override:'chosen for this sale',counter_default:'counter default'};
 let gen=0,pending=null;const asked=new Set();
 const ids=()=>{const s=new Set();document.querySelectorAll('#ra-cart-items .ra-product').forEach(sel=>{if(Number(sel.value)>0)s.add(sel.value);});
   document.querySelectorAll('#ra-cart-items .ra-product option').forEach(o=>{if(Number(o.value)>0&&s.size<3000)s.add(o.value);});return [...s];};
 async function load(){
  const g=++gen;const list=ids();list.forEach(i=>asked.add(i));
  if(saveRow){saveRow.hidden=!(choice&&choice.value&&customer.value);if(saveRow.hidden&&save)save.checked=false;}
  if(secure){const block=!!(choice&&choice.value);secure.dataset.listBlock=block?'1':'0';if(block)secure.disabled=true;else if(secure.dataset.unavailable!=='1')secure.disabled=false;}
  if(!list.length){nameEl.textContent='Retail price';prices.clear();prices.active=false;return;}
  nameEl.textContent='Checking…';
  try{
   const r=await fetch(box.dataset.quoteUrl,{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':token},
     body:JSON.stringify({customer_id:customer.value||null,price_list_id:(choice&&choice.value)||null,product_ids:list.map(Number)})});
   const j=await r.json().catch(()=>({}));if(g!==gen)return;
   if(!r.ok){nameEl.textContent=j.message||'Prices could not be checked. The sale is priced when you complete it.';return;}
   prices.clear();
   if(j.list){prices.active=true;for(const [k,v] of Object.entries(j.prices||{}))prices.set(String(k),Number(v));nameEl.textContent=j.list.name+' ('+(labels[j.source]||'price list')+')';}
   else{prices.active=false;nameEl.textContent='Retail price';}
   window.raRecalculate&&window.raRecalculate();
  }catch(e){if(g===gen)nameEl.textContent='Prices could not be checked. The sale is priced when you complete it.';}
 }
 const soon=()=>{clearTimeout(pending);pending=setTimeout(load,150);};
 customer.addEventListener('change',soon);choice&&choice.addEventListener('change',soon);
 document.addEventListener('ra-price-missing',()=>{if(ids().some(i=>!asked.has(i)))soon();});
 document.getElementById('ra-cart-items')?.addEventListener('change',e=>{if(e.target.classList.contains('ra-product'))soon();});
 load();
})();
</script>
@endif
@if(\App\Services\Phones\GridPhones::on((int) auth()->user()->ra_shop_id))<script src="{{ asset('js/ra-phone-till.js') }}?v={{ @filemtime(public_path('js/ra-phone-till.js')) }}" data-url="{{ route('ra.checkout.phone_prices') }}"></script>@endif
