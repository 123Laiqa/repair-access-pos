@extends('ra.layout')
@section('title','Dispatch cut-off times')
@section('topbar','Dispatch cut-off')
@section('content')
@php $days = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun']; @endphp
<div class="pagehead"><div><div class="eyebrow">Online orders</div><h1>Dispatch cut-off times</h1><p class="sub">Orders placed before a branch's cut-off on a dispatch day go out that day; later orders go out on the next open dispatch day. Times are the branch's local time, so UK clock changes are handled automatically.</p></div></div>
<p class="retail-warning">This sets dispatch days only. It does not book couriers or turn on any delivery service on your website.</p>
@forelse($branches as $b)
<div class="card" style="margin-bottom:18px">
<h2>{{ $b->name }}</h2>
<div class="form-grid" style="align-items:start">
@foreach($services as $svc => $label)
@php $c = $cutoffs->get($b->id.':'.$svc); $picked = $c ? array_map('intval', explode(',', $c->dispatch_weekdays)) : [1, 2, 3, 4, 5]; @endphp
<form class="panel dc-rule" style="padding:16px" method="POST" action="{{ route('ra.dispatch-cutoffs.save') }}">@csrf
<input type="hidden" name="branch_id" value="{{ $b->id }}"><input type="hidden" name="service" value="{{ $svc }}"><input type="hidden" name="timezone" value="{{ $c->timezone ?? 'Europe/London' }}">
<fieldset @disabled(!$owner) style="border:0;padding:0;margin:0">
<h3>{{ $label }}</h3>
<input type="hidden" name="enabled" value="0">
<label class="check-row"><input type="checkbox" name="enabled" value="1" @checked($c ? $c->enabled : false)> This branch dispatches by {{ $label }}</label>
<div class="field"><label for="dc-time-{{ $b->id }}-{{ $svc }}">Cut-off time</label><input id="dc-time-{{ $b->id }}-{{ $svc }}" type="time" name="cutoff_time" required value="{{ $c ? substr($c->cutoff_time, 0, 5) : '14:00' }}"></div>
<div class="field"><span class="tiny">Dispatch days</span><div class="quick">@foreach($days as $n => $d)<label class="check-row"><input type="checkbox" name="dispatch_weekdays[]" value="{{ $n }}" @checked(in_array($n, $picked, true))> {{ $d }}</label>@endforeach</div></div>
@if($owner)<button class="btn soft small" type="submit">Save {{ $label }}</button>@endif
<p class="tiny" data-status role="status" aria-live="polite">{{ $c ? '' : 'Not set up yet.' }}</p>
</fieldset>
</form>
@endforeach
</div>
<h3>Closed days</h3>
<p class="tiny">Nothing is dispatched on a closed day, such as a bank holiday or stocktake.</p>
<ul class="dc-closures">@forelse($closures->get($b->id, collect()) as $cl)<li>{{ \Carbon\Carbon::parse($cl->closed_on)->format('D j M Y') }}{{ $cl->reason ? ' — '.$cl->reason : '' }}
<form class="dc-remove" method="POST" action="{{ route('ra.dispatch-cutoffs.closures.remove') }}" style="display:inline">@csrf<input type="hidden" name="branch_id" value="{{ $b->id }}"><input type="hidden" name="closed_on" value="{{ $cl->closed_on }}"><button class="btn light small" type="submit">Remove</button><span class="tiny" data-status></span></form></li>
@empty<li class="retail-muted">No closed days coming up.</li>@endforelse</ul>
<form class="form-grid dc-add" method="POST" action="{{ route('ra.dispatch-cutoffs.closures.add') }}">@csrf<input type="hidden" name="branch_id" value="{{ $b->id }}">
<div class="field"><label for="dc-close-{{ $b->id }}">Closed on</label><input id="dc-close-{{ $b->id }}" type="date" name="closed_on" required min="{{ now()->toDateString() }}"></div>
<div class="field"><label for="dc-reason-{{ $b->id }}">Reason (optional)</label><input id="dc-reason-{{ $b->id }}" name="reason" maxlength="120"></div>
<div class="field"><label>&nbsp;</label><button class="btn soft small" type="submit">Add closed day</button></div><p class="tiny" data-status role="status" aria-live="polite"></p>
</form>
</div>
@empty
<div class="notice">No branches assigned to you.</div>
@endforelse
@if($branches->isNotEmpty())
<div class="card"><h2>Check a dispatch day</h2>
<form id="dc-preview" class="form-grid" onsubmit="return false">
<div class="field"><label for="dc-p-branch">Branch</label><select id="dc-p-branch">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="dc-p-service">Service</label><select id="dc-p-service">@foreach($services as $svc => $label)<option value="{{ $svc }}">{{ $label }}</option>@endforeach</select></div>
<div class="field"><label for="dc-p-at">Order placed at (UK time)</label><input id="dc-p-at" type="datetime-local" value="{{ now('Europe/London')->format('Y-m-d\TH:i') }}"></div>
<div class="field"><label>&nbsp;</label><button class="btn soft" type="submit">Check</button></div>
</form>
<p id="dc-p-result" role="status" aria-live="polite"></p>
</div>
@endif
@include('ra.partials.json_form')
<script>
(() => {
  document.querySelectorAll('.dc-rule').forEach(f => { if (f.querySelector('button[type=submit]')) raJsonForm(f); });
  document.querySelectorAll('.dc-add, .dc-remove').forEach(f => raJsonForm(f, () => location.reload()));
  const f = document.getElementById('dc-preview'); if (!f) return;
  const out = document.getElementById('dc-p-result');
  f.addEventListener('submit', async () => {
    const at = document.getElementById('dc-p-at').value;
    const q = new URLSearchParams({ branch_id: document.getElementById('dc-p-branch').value, service: document.getElementById('dc-p-service').value });
    if (at) q.set('at', at + ':00 Europe/London');
    out.textContent = 'Checking…';
    const r = await fetch(@json(route('ra.dispatch-cutoffs.preview')) + '?' + q, { headers: { Accept: 'application/json' } });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) { out.textContent = j.message || 'Could not check.'; return; }
    out.textContent = j.eligible ? ('Dispatches on ' + new Date(j.dispatch_on + 'T12:00:00').toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' }) + (j.made_cutoff ? ' (made that day\'s cut-off).' : ' (missed the cut-off, so the next dispatch day).')) : j.reason;
  });
})();
</script>
@endsection
