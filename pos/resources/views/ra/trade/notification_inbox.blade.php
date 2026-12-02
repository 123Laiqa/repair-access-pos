@extends('ra.layout')
@section('title','Trade Notifications')
@section('topbar','Trade notifications')
@section('content')
<div class="pagehead">
 <div><div class="eyebrow">T11 / TRADE REPAIRS</div><h1>Trade Notifications</h1><p class="sub">Shop-scoped sender and provider updates. Existing job notifications only; no new messages or payments.</p></div>
 <div class="actions"><a class="btn light" href="{{ route('ra.trade.jobs') }}">My Trade Jobs</a></div>
</div>
@if(session('message'))<div class="notice success">{{ session('message') }}</div>@endif
<div class="card">
 <h2>Filters</h2>
 <form method="GET" action="{{ route('ra.trade.notifications.index') }}" class="grid two">
  <div><label>Read status</label><select name="filter"><option value="unread" @selected($filter==='unread')>Unread</option><option value="all" @selected($filter==='all')>All updates</option><option value="read" @selected($filter==='read')>Read</option></select></div>
  <div><label>Notification type</label><select name="direction"><option value="all" @selected($direction==='all')>Incoming and outgoing</option><option value="sender" @selected($direction==='sender')>My shop as sender</option><option value="provider" @selected($direction==='provider')>My shop as provider</option></select></div>
  <div><button class="btn" type="submit">Apply filters</button></div>
 </form>
</div>
<div class="card" id="ra-t13-notifications"><h2>Trade updates <small style="font-size:.65em;font-weight:normal;">· Live refresh</small></h2><div style="overflow-x:auto"><table>
 <thead><tr><th>When</th><th>Job</th><th>Notification</th><th>Status</th><th>Action</th></tr></thead><tbody>
 @forelse($notifications as $n)
 <tr><td>{{ $n->created_at }}</td><td><a href="{{ route('ra.trade.jobs.show',$n->job_id) }}">#{{ $n->job_id }}</a></td><td><strong>{{ $n->title }}</strong><p class="sub">{{ $n->message }}</p></td><td>{{ $n->read_at ? 'Read' : 'Unread' }}</td><td>
 @if(!$n->read_at)
 <form method="POST" action="{{ route('ra.trade.notifications.read',$n->id) }}">@csrf<button class="btn light" type="submit">Open &amp; mark read</button></form>
 @else
 <a class="btn light" href="{{ route('ra.trade.jobs.show',$n->job_id) }}">Open job</a>
 @endif
 </td></tr>
 @empty
 <tr><td colspan="5">No matching trade notifications.</td></tr>
 @endforelse
 </tbody></table></div>{{ $notifications->links() }}</div>
<div class="card" style="margin-top:12px" id="ra-t13-controls">
 <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
  <label style="display:inline-flex;gap:8px;align-items:center;margin:0"><input id="ra-t13-enabled" type="checkbox" checked> Auto-refresh every 20 seconds</label>
  <button type="button" class="btn light" id="ra-t13-refresh">Refresh now</button>
  <span id="ra-t13-status" role="status" aria-live="polite">Live polling enabled</span>
 </div>
</div>
<script>
(function(){
 'use strict';
 var enabled=document.getElementById('ra-t13-enabled');
 var status=document.getElementById('ra-t13-status');
 var button=document.getElementById('ra-t13-refresh');
 var current=document.getElementById('ra-t13-notifications');
 if(!enabled||!status||!button||!current||!window.fetch||!window.DOMParser)return;
 var busy=false;
 async function refresh(force){
  if(busy||(!force&&(!enabled.checked||document.hidden)))return;
  if(!force&&current.contains(document.activeElement)&&document.activeElement!==document.body)return;
  busy=true; status.textContent='Checking for updates…';
  try{
   var response=await fetch(window.location.href,{method:'GET',credentials:'same-origin',cache:'no-store',headers:{'Accept':'text/html','X-Requested-With':'XMLHttpRequest'}});
   if(!response.ok||response.redirected)throw new Error('Session or connection needs attention');
   var html=await response.text();
   var doc=new DOMParser().parseFromString(html,'text/html');
   var incoming=doc.getElementById('ra-t13-notifications');
   if(!incoming)throw new Error('Unexpected page response');
   if(current.innerHTML!==incoming.innerHTML) current.innerHTML=incoming.innerHTML;
   status.textContent='Checked '+new Date().toLocaleTimeString();
  }catch(e){status.textContent='Refresh unavailable — use Refresh now or reload page';}
  finally{busy=false;}
 }
 button.addEventListener('click',function(){refresh(true);});
 enabled.addEventListener('change',function(){status.textContent=enabled.checked?'Live polling enabled':'Auto-refresh paused';});
 window.setInterval(function(){refresh(false);},20000);
})();
</script>

@endsection
