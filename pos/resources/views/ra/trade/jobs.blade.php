@extends('ra.layout')
@section('title','Trade Repair Jobs')
@section('topbar','Trade job management')
@section('content')
<div class="pagehead"><div><div class="eyebrow">SHOP-TO-SHOP WORKFLOW</div><h1>Trade repair jobs</h1><p class="sub">Manage outgoing bookings and incoming jobs. Payment is not collected here.</p></div><div class="actions">@include('ra.partials.manage_prices', ['context' => 'trade'])
@if(\App\Support\RaSimpler::on())
<a class="btn" href="{{ route('ra.trade.directory') }}">Find a repair provider</a>
</div></div>
<p class="muted">Sending a job asks the other shop to do it. Nothing is agreed until they accept it, or until you accept their quote.</p>
@else
<a class="btn" href="{{ route('ra.trade.directory') }}">+ New Trade Booking</a>
<a class="btn light" href="{{ route('ra.trade.directory') }}">Find providers</a>
</div></div>
@endif
@if(session('message'))<div class="notice success">{{ session('message') }}</div>@endif
<div class="card" id="ra-t13-jobs-list"><h2>Jobs</h2><form method="GET" action="{{ route('ra.trade.jobs') }}" class="grid two"><div><label>Direction</label><select name="direction"><option value="outgoing" @selected($direction==='outgoing')>Sent by my shop</option><option value="incoming" @selected($direction==='incoming')>Received as trade provider</option></select></div><div><label>Status</label><select name="status"><option value="">All statuses</option>@foreach(['awaiting_quote','quote_sent','quote_rejected','approved','awaiting_provider','accepted','diagnosing','in_progress','ready_to_return','completed','cancelled'] as $code)<option value="{{ $code }}" @selected($status===$code)>{{ ucwords(str_replace('_',' ',$code)) }}</option>@endforeach</select></div><button class="btn">Filter jobs</button></form><div style="overflow:auto"><table><thead><tr><th>Job</th><th>Provider</th><th>Repair</th><th>Method</th><th>Status</th><th>Action</th></tr></thead><tbody>@forelse($jobs as $job)<tr><td>#{{ $job->id }}</td><td>{{ $job->provider_name }}</td><td>{{ $job->device_type }} — {{ $job->repair_name }}</td><td>{{ ucwords(str_replace('_',' ',$job->method)) }}</td><td>{{ ucwords(str_replace('_',' ',$job->status)) }}</td><td><a class="btn light" href="{{ route('ra.trade.jobs.show',$job->id) }}">Open</a></td></tr>@empty<tr><td colspan="6">No matching trade jobs.</td></tr>@endforelse</tbody></table></div>{{ $jobs->links() }}</div>
<div class="card" id="ra-t13-jobs-unread"><h2>Unread trade updates</h2>@forelse($notifications as $n)<form method="POST" action="{{ route('ra.trade.notifications.read',$n->id) }}" style="margin-bottom:12px">@csrf<strong>{{ $n->title }}</strong><p class="sub">{{ $n->message }}</p><button class="btn light">Open job and mark read</button></form>@empty<p class="muted">No unread trade notifications.</p>@endforelse</div>
<div class="card" id="ra-t13-jobs-controls" style="margin-top:12px">
 <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
  <label style="display:inline-flex;gap:8px;align-items:center;margin:0"><input type="checkbox" id="ra-t13-jobs-enabled" checked> Auto-refresh jobs every 20 seconds</label>
  <button type="button" class="btn light" id="ra-t13-jobs-refresh">Refresh now</button>
  <span id="ra-t13-jobs-status" role="status" aria-live="polite">Live polling enabled</span>
 </div>
</div>
<script>
(function(){
 'use strict';
 const enabled=document.getElementById('ra-t13-jobs-enabled');
 const button=document.getElementById('ra-t13-jobs-refresh');
 const status=document.getElementById('ra-t13-jobs-status');
 if(!enabled||!button||!status||!window.fetch||!window.DOMParser)return;
 let busy=false;
 async function refresh(force){
  if(busy||(!force&&(!enabled.checked||document.hidden)))return;
  const ids=['ra-t13-jobs-list','ra-t13-jobs-unread'];
  if(!force && ids.some(id=>{const el=document.getElementById(id);return el&&el.contains(document.activeElement)&&document.activeElement!==document.body;}))return;
  busy=true;status.textContent='Checking for updates…';
  const controller=new AbortController();
  const timeout=setTimeout(()=>controller.abort(),12000);
  try{
   const response=await fetch(window.location.href,{method:'GET',credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal,headers:{'Accept':'text/html','X-Requested-With':'XMLHttpRequest'}});
   if(!response.ok||response.redirected)throw new Error('Session or connection issue');
   const html=await response.text();
   const parsed=new DOMParser().parseFromString(html,'text/html');
   if(parsed.querySelector('form[action*="login"]')&&!parsed.getElementById(ids[0]))throw new Error('Session expired');
   for(const id of ids){if(!parsed.getElementById(id)||!document.getElementById(id))throw new Error('Unexpected page response');}
   let changes=0;
   for(const id of ids){
    const existing=document.getElementById(id), next=parsed.getElementById(id);
    if(existing.innerHTML!==next.innerHTML){
     if(existing.contains(document.activeElement)&&document.activeElement!==document.body)continue;
     existing.innerHTML=next.innerHTML;changes++;
    }
   }
   status.textContent='Checked '+new Date().toLocaleTimeString()+(changes?' · Updates refreshed':'');
  }catch(err){status.textContent='Refresh unavailable — try Refresh now or reload';}
  finally{clearTimeout(timeout);busy=false;}
 }
 button.addEventListener('click',()=>refresh(true));
 enabled.addEventListener('change',()=>{status.textContent=enabled.checked?'Live polling enabled':'Auto-refresh paused';});
 window.setInterval(()=>refresh(false),20000);
})();
</script>

@endsection
