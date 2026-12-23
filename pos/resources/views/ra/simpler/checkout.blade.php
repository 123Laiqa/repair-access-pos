{{-- One rule for when a sale can be completed, used by both till screens. The server checks everything again. --}}
<style>#ra-sale-why{margin:8px 0 0;font-weight:650;color:#33475b}#ra-sale-why:empty{display:none}#ra-complete-sale:disabled{background:#e6ecf3;border-color:#c5d1de;color:#4f657b;opacity:1}</style>
<script>
(()=>{
 const $=id=>document.getElementById(id),done=$('ra-complete-sale'),form=$('ra-sale-form'),branch=$('ra-checkout-branch'),method=$('ra-method'),customer=$('ra-checkout-customer'),tendered=$('ra-tendered');
 const shut=done.disabled,why=document.createElement('p');why.id='ra-sale-why';why.setAttribute('role','status');done.setAttribute('aria-describedby','ra-sale-why');done.after(why);
 const pence=v=>{v=String(v).trim();return /^\d{1,8}(\.\d{1,2})?$/.test(v)?Math.round(Number(v)*100):null;};
 const total=()=>Math.round(parseFloat($('ra-cart-total').textContent.replace(/[^0-9.]/g,'')||'0')*100);
 // What is still missing, or '' when the sale can go ahead.
 function missing(){
  if(shut)return branch&&branch.options.length?'There is nothing to sell yet. Add a product first.':'Ask the owner for a branch first.';
  if(!branch.value)return 'Choose a branch.';
  const lines=[...document.querySelectorAll('#ra-cart-items .panel')].filter(r=>r.querySelector('.ra-product').value);
  if(!lines.length)return 'Add an item to start.';
  for(const r of lines){const q=r.querySelector('.ra-qty'),s=r.querySelector('input[name$="[serial]"]');
   if(!q.checkValidity())return q.validationMessage&&q.validity.customError?q.validationMessage:'Check the quantity of each item.';
   if(s.required&&!s.value.trim())return 'Enter the IMEI or serial number of each device.';}
  const m=method.value,due=total();
  if(m==='on_account'&&!customer.value)return 'Choose the customer whose account this goes on.';
  if(m==='cash'&&!tendered.disabled){const t=pence(tendered.value);if(t===null)return 'Enter the cash you were given.';if(t<due)return 'The cash is £'+((due-t)/100).toFixed(2)+' short.';}
  if(m==='split_recorded'){const left=pence($('ra-tender-due').textContent.replace(/[^0-9.]/g,''));if($('ra-tender-warning').textContent.trim())return $('ra-tender-warning').textContent.trim();
   if(left>0&&!$('ra-allow-balance')?.checked)return '£'+(left/100).toFixed(2)+' still to pay.';if(left>0&&!customer.value)return 'Choose the customer who owes the rest.';}
  return '';
 }
 const first={card_recorded:$('ra-terminal-box')?'Send the amount to your terminal, or take it on your own card machine first. This only records it.':'Take the card payment on your card machine first. This only records it.',bank_transfer_recorded:'Check the bank transfer has arrived first. This only records it.'};
 function gate(){const m=missing(),t=m||first[method.value]||'';done.disabled=!!m;if(why.textContent!==t)why.textContent=t;return !m;}
 let queued=0;const soon=()=>{if(!queued)queued=setTimeout(()=>{queued=0;gate();},0);};
 window.raSaleGate=gate;
 document.addEventListener('ra-cart-changed',soon);form.addEventListener('input',soon);form.addEventListener('change',soon);form.addEventListener('click',soon);
 form.addEventListener('submit',e=>{const by=e.submitter;if((!by||by===done)&&!gate()){e.preventDefault();e.stopImmediatePropagation();}},true);
 soon();
})();
</script>
