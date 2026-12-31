@extends('ra.layout')
@section('title', 'Screen help')
@section('topbar', 'Screen help')
@section('content')
<style>.sh-top{display:flex;flex-wrap:wrap;gap:10px 28px;align-items:center;justify-content:space-between}.sh-facts{display:flex;flex-wrap:wrap;gap:6px 28px;margin:0}.sh-facts div{min-width:0}.sh-facts dt{font-size:12px;color:#5a6f88}.sh-facts dd{margin:0;font-weight:700;color:#122c49;overflow-wrap:anywhere}
.sh-stage{position:relative;background:#122c49;border-radius:12px;min-height:320px;display:grid;place-items:center;overflow:hidden;margin-top:16px}.sh-stage canvas{max-width:100%;height:auto;display:block}.sh-stage [hidden]{display:none!important}.sh-say{color:#fff;font-size:17px;text-align:center;padding:32px;margin:0}</style>
<section class="card"><div class="sh-top"><dl class="sh-facts"><div><dt>Shop</dt><dd>{{ $h->shop }}</dd></div><div><dt>Till</dt><dd>{{ $h->till }}, {{ $h->branch }}</dd></div>
<div><dt>Ticket</dt><dd>@if($h->ra_support_ticket_id)<a href="{{ route('ra.support.show', $h->ra_support_ticket_id) }}" target="_blank" rel="noopener">{{ $h->ra_support_ticket_id }}: {{ $h->ticket }}</a>@else None @endif</dd></div>
<div><dt>Allowed by</dt><dd id="sh-by">{{ $h->allower ?: 'Not yet' }}</dd></div><div><dt>Time left</dt><dd id="sh-left">Not started</dd></div></dl>
<form method="post" action="{{ route('ra.admin.computer_help.end', $h->uid) }}">@csrf<button class="btn" style="background:#b42f27;border-color:#b42f27">End session</button></form></div>
<div class="sh-stage"><canvas id="sh-pic" hidden role="img" aria-label="The shop's screen"></canvas><p class="sh-say" id="sh-say" role="status">Waiting for the shop to press Allow.</p></div>
<p class="tiny" style="margin:12px 0 0">See only. Nothing is recorded, and only this browser can open the picture.</p></section>
<script>
(()=>{const $=i=>document.getElementById(i),say=$('sh-say'),pic=$('sh-pic'),at={{ Js::from(route('ra.admin.computer_help.picture', $h->uid, false)) }},uid={{ Js::from($h->uid) }};
let have=0,shown=0,key=null,raw='',over=false;
const words={paused:'The shop has paused. No picture is sent.',private:'Hidden: a sign-in, card, password or code page is open.',none:'Nothing to show just now. The POS window may be minimised.',late:'No new picture just now.',starting:'Starting.'};
const blank=t=>{pic.hidden=true;pic.width=pic.width;say.hidden=false;say.textContent=t};
const clock=s=>Math.floor(s/60)+':'+String(s%60).padStart(2,'0');
async function show(s,data){
 if(raw!==s.key){key=await crypto.subtle.importKey('raw',Uint8Array.from(atob(s.key),c=>c.charCodeAt(0)),'AES-GCM',false,['decrypt']);raw=s.key}
 const open=await crypto.subtle.decrypt({name:'AES-GCM',iv:data.slice(0,12),additionalData:new TextEncoder().encode(uid+':'+s.seq)},key,data.slice(12));
 const img=await createImageBitmap(new Blob([open],{type:'image/jpeg'}));if(over)return;
 pic.width=img.width;pic.height=img.height;pic.getContext('2d').drawImage(img,0,0);img.close();pic.hidden=false;say.hidden=true;shown=Date.now()}
async function tick(){const began=Date.now();
 try{const stop=new AbortController(),t=setTimeout(()=>stop.abort(),8000),r=await fetch(at+'?have='+have,{credentials:'same-origin',cache:'no-store',signal:stop.signal}),b=await r.arrayBuffer();clearTimeout(t);
  if([401,403,404].includes(r.status)||r.redirected){over=true;blank('You can no longer see this screen.');return}
  if(r.ok){const n=new DataView(b).getUint32(0),s=JSON.parse(new TextDecoder().decode(b.slice(4,4+n)));
   if(s.state==='ended'){over=true;key=null;raw='';blank('Ended. '+s.why+'.');$('sh-left').textContent='Ended';return}
   if(s.state==='offered')$('sh-left').textContent='Not started';
   if(s.state==='live'){$('sh-by').textContent=s.by;$('sh-left').textContent=clock(s.left);
    if(s.note){blank(words[s.note]||words.none);have=Math.max(have,s.seq)}else if(b.byteLength>4+n){await show(s,b.slice(4+n));have=s.seq}}}
 }catch(e){}
 if(!over)setTimeout(tick,Math.max(200,1000-(Date.now()-began)))}
setInterval(()=>{if(!over&&!pic.hidden&&Date.now()-shown>5000)blank(words.late)},250);
tick();addEventListener('pagehide',()=>{over=true;blank('')});addEventListener('pageshow',e=>{if(e.persisted)location.reload()})})();
</script>
@endsection
