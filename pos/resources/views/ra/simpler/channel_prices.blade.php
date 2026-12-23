{{-- Says in words what each channel will charge while a price is being edited. --}}
<script>
document.querySelectorAll('form').forEach(f=>{
 const r=f.elements.price,w=f.elements.website_price,a=f.elements.app_price;if(!r||!w||!a)return;
 const n=e=>{const v=parseFloat(e.value);return e.value.trim()!==''&&v>0?v:null;},say=(e,t)=>{const s=e.parentElement.querySelector('small');s.setAttribute('aria-live','polite');s.textContent=t;},gbp=v=>v===null?'no price':'£'+v.toFixed(2);
 const show=()=>{const R=n(r),W=n(w),A=n(a);say(w,W!==null?'Its own price online: '+gbp(W)+'. Clear it to follow the retail price.':'Follows the retail price: '+gbp(R)+' online.');
  say(a,A!==null?'Its own price in the app: '+gbp(A)+'. Clear it to follow the website price.':'Follows the '+(W!==null?'website':'retail')+' price: '+gbp(W??R)+' in the app.');};
 [r,w,a].forEach(e=>e.addEventListener('input',show));show();
});
</script>
