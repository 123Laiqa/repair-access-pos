<script>
(()=>{const menu=document.querySelector('.ra-lookup'),wide=matchMedia('(min-width:801px)');
 document.querySelectorAll('[data-l2-menu]').forEach(b=>b.addEventListener('click',()=>menu.click()));
 // On wide screens the branch sits at the top of a side menu; on phones it stays in the header.
 const slot=document.getElementById('l2-branch'),chip=document.querySelector('.ra-branch-chip'),home=chip?.parentElement,after=chip?.nextSibling;
 if(slot&&chip){const place=()=>wide.matches?slot.append(chip):home.insertBefore(chip,after);place();wide.addEventListener('change',place);}})();
</script>
@if(in_array($raPlaces['key'], config('ra_layouts2.gated'), true))
<script>
// Say it and Call Eva press Eva's own buttons in her chat, and stay hidden for anyone she is not switched on for.
addEventListener('load',()=>{const c=document.getElementById('ra-chat'),round=document.querySelector('.rc-round');if(!c||!round)return;const call=c.querySelector('.rc-call'),mic=c.querySelector('.rc-mic'),open=()=>{if(c.hidden)round.click();};
 const show=()=>{document.querySelectorAll('[data-ev-call]').forEach(b=>b.hidden=call.hidden);document.querySelectorAll('[data-ev-say]').forEach(b=>b.hidden=mic.hidden);};show();new MutationObserver(show).observe(call,{attributes:true,attributeFilter:['hidden']});new MutationObserver(show).observe(mic,{attributes:true,attributeFilter:['hidden']});
 document.addEventListener('click',e=>{if(e.target.closest('[data-ev-call]')){open();call.click();}});
 const pass=(t,e)=>mic.dispatchEvent(new PointerEvent(t,{button:0,pointerId:e.pointerId,pointerType:e.pointerType}));
 document.querySelectorAll('[data-ev-say]').forEach(b=>{let on=false;const go=e=>{if(e.button)return;e.preventDefault();b.setPointerCapture(e.pointerId);on=true;open();pass('pointerdown',e);},off=e=>{if(on){on=false;pass('pointerup',e);}};
  b.addEventListener('pointerdown',go);b.addEventListener('pointerup',off);b.addEventListener('pointercancel',off);b.addEventListener('contextmenu',e=>e.preventDefault());b.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();open();mic.focus();}});});});
</script>
@endif
