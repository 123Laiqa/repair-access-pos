{{-- Locks the screen by hand or after a quiet spell. The server refuses everything until it is unlocked; this only draws the box. --}}
@php($raLockMinutes = (int) \App\Services\Till\RaTillCare::settings((int) auth()->user()->ra_shop_id)->lock_minutes)
<style>#sl-veil{position:fixed;inset:0;z-index:2147483000;background:#eef3f8;overflow:auto;padding:0 16px}html.sl-on{overflow:hidden}@media print{html.sl-on body{display:none}}</style>
<script>
(()=>{
 const minutes={{ $raLockMinutes }},key=@json(\App\Services\Till\RaTillCare::touchKey()),lockUrl=@json(route('ra.lock.on')),pageUrl=@json(route('ra.lock')),token=@json(csrf_token());
 let locked=false,last=Date.now();
 const read=()=>{try{return Number(localStorage.getItem(key))||0}catch(e){return 0}};
 const touch=()=>{if(locked)return;const now=Date.now();if(now-last<5000&&last!==now)return;last=now;try{localStorage.setItem(key,String(now))}catch(e){}};
 const quiet=()=>Date.now()-Math.max(last,read());
 async function lock(auto){
  if(locked)return;locked=true;
  const veil=document.createElement('div');veil.id='sl-veil';veil.setAttribute('role','dialog');veil.setAttribute('aria-modal','true');veil.setAttribute('aria-label','Screen locked');
  document.documentElement.classList.add('sl-on');document.querySelectorAll('dialog[open]').forEach(d=>d.close());
  const rest=[...document.body.children];document.body.appendChild(veil);rest.forEach(e=>{if(!['SCRIPT','STYLE'].includes(e.tagName))e.inert=true});
  try{
   const r=await fetch(lockUrl,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':token},body:JSON.stringify({auto:!!auto})});if(!r.ok)throw 0;
   const page=await fetch(pageUrl,{credentials:'same-origin',headers:{Accept:'text/html'}});const box=new DOMParser().parseFromString(await page.text(),'text/html').getElementById('sl-box');if(!box)throw 0;
   veil.appendChild(document.importNode(box,true));veil.querySelector('#sl-secret').focus();
  }catch(e){location.href=pageUrl;return}
  veil.addEventListener('submit',async ev=>{
   const f=ev.target;if(!f.dataset.sl)return;ev.preventDefault();const er=f.querySelector('.er'),b=f.querySelector('button');b.disabled=true;er.hidden=true;
   try{
    const r=await fetch(f.action,{method:'POST',credentials:'same-origin',headers:{Accept:'application/json'},body:new FormData(f)});const d=await r.json().catch(()=>({}));
    if(r.ok&&d.go){location.href=d.go;return}
    if(r.ok){veil.remove();rest.forEach(e=>e.inert=false);document.documentElement.classList.remove('sl-on');locked=false;last=0;touch();return}
    if(r.status===401||r.status===419){location.reload();return}
    er.textContent=d.errors?Object.values(d.errors)[0][0]:(r.status===429?'Too many tries. Wait a minute.':'That did not work. Try again.');er.hidden=false;const i=f.querySelector('input[type=password]');i.value='';i.focus();
   }catch(e){er.textContent='No connection. Try again.';er.hidden=false}
   b.disabled=false;
  });
 }
 document.addEventListener('click',e=>{if(e.target.closest('[data-ra-lock]')){e.preventDefault();lock(false)}});
 if(!minutes)return;
 // The time belongs to this sign-in, so a new person starts fresh.
 try{Object.keys(localStorage).forEach(k=>{if(k.startsWith('ra-last-touch')&&k!==key)localStorage.removeItem(k)})}catch(e){}
 // Coming back to a till that was left (or a laptop that slept) counts as quiet time too.
 if(read()&&Date.now()-read()>minutes*60000){lock(true)}else{last=0;touch()}
 ['pointerdown','keydown','wheel','touchstart'].forEach(n=>addEventListener(n,touch,{passive:true,capture:true}));
 setInterval(()=>{if(quiet()>minutes*60000)lock(true)},5000);
})();
</script>
