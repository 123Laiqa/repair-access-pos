@extends('ra.website_widget.widget_layout')
@section('body')
@php($old = $old ?? []) @php($errors = $errors ?? new \Illuminate\Support\MessageBag())
@if($w->booking_enabled && $w->tracker_enabled)
<nav class="tabs"><a href="{{ route('ra.widget.page', [$w->public_key, 'tab' => 'book']) }}" class="{{ $tab === 'book' ? 'on' : '' }}">Book a repair</a>
<a href="{{ route('ra.widget.page', [$w->public_key, 'tab' => 'track']) }}" class="{{ $tab === 'track' ? 'on' : '' }}">Track a repair</a></nav>
@endif
<div class="card">
@if($errors->any())<div class="err" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($tab === 'book' && $w->booking_enabled)
<h2 style="margin-top:0">Book a repair at {{ $shop->name }}</h2>
<form method="POST" action="{{ route('ra.widget.book', $w->public_key) }}" id="book">
<input type="hidden" name="form_token" value="{{ $token }}"><div class="hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
@if($branches->count() === 1)<input type="hidden" name="branch_id" value="{{ $branches->first()->id }}"><p class="muted">{{ $branches->first()->name }}, {{ trim($branches->first()->address.' '.$branches->first()->postcode) }}</p>
@else<label for="branch">Branch</label><select id="branch" name="branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}" @selected(($old['branch_id'] ?? null) == $b->id)>{{ $b->name }}</option>@endforeach</select>@endif
<div class="row"><div><label for="brand">Make</label><input id="brand" name="device_brand" required maxlength="100" placeholder="Apple" value="{{ $old['device_brand'] ?? '' }}"></div>
<div><label for="model">Model</label><input id="model" name="device_model" required maxlength="130" placeholder="iPhone 13" value="{{ $old['device_model'] ?? '' }}"></div></div>
<label for="issue">What's wrong?</label><textarea id="issue" name="issue" rows="3" required minlength="10" maxlength="3000">{{ $old['issue'] ?? '' }}</textarea>
<label for="date">Day</label><input id="date" type="date" min="{{ now('Europe/London')->toDateString() }}" max="{{ now('Europe/London')->addDays(60)->toDateString() }}" value="{{ isset($old['appointment_at']) ? substr($old['appointment_at'],0,10) : '' }}">
<div id="slots" class="slots" aria-live="polite"><span class="muted">Pick a day to see free times.</span></div>
<label for="name">Your name</label><input id="name" name="customer_name" required maxlength="160" autocomplete="name" value="{{ $old['customer_name'] ?? '' }}">
<div class="row"><div><label for="phone">Phone</label><input id="phone" name="customer_phone" required maxlength="40" autocomplete="tel" inputmode="tel" value="{{ $old['customer_phone'] ?? '' }}"></div>
<div><label for="email">Email (for your booking copy)</label><input id="email" name="customer_email" type="email" maxlength="200" autocomplete="email" value="{{ $old['customer_email'] ?? '' }}"></div></div>
<label class="check"><input type="checkbox" name="consent" value="1" required> {{ $shop->name }} can contact me about this repair.</label>
<button class="btn" type="submit">Send booking</button></form>
@elseif($tab === 'track' && $w->tracker_enabled)
<h2 style="margin-top:0">Track your repair</h2>
@if(!empty($result))
<p class="muted">{{ $result['reference'] }} · {{ $result['device'] }}</p><p><span class="status">{{ $result['status'] }}</span></p>
@if(!empty($result['appointment_at']))<p>Appointment: {{ \Carbon\Carbon::parse($result['appointment_at'], 'UTC')->setTimezone('Europe/London')->format('l j F, H:i') }}</p>@endif
@if(!empty($result['due_date']))<p class="muted">Expected by {{ \Carbon\Carbon::parse($result['due_date'])->format('j M Y') }}</p>@endif
@if(!empty($result['url']))<p><a href="{{ $result['url'] }}" target="_blank" rel="noopener noreferrer">See full repair details</a></p>@endif
@endif
<form method="POST" action="{{ route('ra.widget.track', $w->public_key) }}">
<input type="hidden" name="form_token" value="{{ $token }}">
<label for="ref">Repair or booking reference</label><input id="ref" name="reference" required maxlength="30" placeholder="RA-R1234 or WEB-…" value="{{ $old['reference'] ?? '' }}">
<label for="tphone">Phone number on the repair</label><input id="tphone" name="phone" required maxlength="40" inputmode="tel" autocomplete="tel">
<button class="btn" type="submit">Check status</button></form>
@endif
</div>
@endsection
@section('scripts')
@if($tab === 'book' && $w->booking_enabled)
<script>
(function(){var d=document.getElementById('date'),b=document.getElementById('branch'),box=document.getElementById('slots'),fixed=document.querySelector('input[name=branch_id][type=hidden]');
var url=@json(route('ra.widget.slots', $w->public_key));var chosen=@json($old['appointment_at'] ?? null);
function load(){if(!d.value){return;}var branch=b?b.value:fixed.value;box.textContent='Loading free times…';
fetch(url+'?branch_id='+encodeURIComponent(branch)+'&date='+encodeURIComponent(d.value)).then(function(r){return r.json();}).then(function(j){box.textContent='';
if(!j.data||!j.data.length){box.innerHTML='<span class="muted">No free times that day. Please try another day.</span>';return;}
j.data.forEach(function(s){var l=document.createElement('label');var i=document.createElement('input');i.type='radio';i.name='appointment_at';i.value=s.starts_at;i.required=true;
if(chosen&&chosen===s.starts_at)i.checked=true;l.appendChild(i);l.appendChild(document.createTextNode(s.time));box.appendChild(l);});}).catch(function(){box.textContent='Could not load times. Please try again.';});}
d.addEventListener('change',load);if(b)b.addEventListener('change',load);load();})();
</script>
@endif
@endsection
