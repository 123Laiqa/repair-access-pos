@extends('ra.layout')
@section('title','Passcode, forms and review')
@section('topbar','Passcode, forms and review')
@section('content')
<div class="page-head"><div><div class="eyebrow">REPAIR RA-R{{ $repair->id }}</div><h1>Passcode, forms and review</h1>
<p class="muted">{{ $repair->device_brand }} {{ $repair->device_model }} · {{ $customer->name ?? 'Customer' }}</p></div>
<a class="btn light" href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($repair->id)) }}">Back to repair</a></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif

@if($passcodesOn)
<div class="card"><h2>Device passcode or pattern</h2>
<p class="muted">Stored encrypted. Every time someone shows it, their name is recorded. It is deleted automatically when the repair is collected or cancelled.</p>
@if($access)
<p>Saved: <strong>{{ \App\Services\RaRepairAftercare::KINDS[$access->kind] ?? $access->kind }}</strong>
@if($access->wiped_at) · deleted {{ \Carbon\Carbon::parse($access->wiped_at)->format('j M Y H:i') }}@endif
@if($access->views) · shown {{ $access->views }} {{ $access->views === 1 ? 'time' : 'times' }}@endif</p>
@if($revealed !== null)<div class="alert warning"><strong>{{ $access->kind === 'pattern' ? 'Pattern (dots 1 to 9 from the top left)' : 'Passcode' }}:</strong> <code style="font-size:1.2rem">{{ $revealed }}</code></div>
@elseif($access->secret_encrypted && !$access->wiped_at)
<form method="POST" action="{{ route('ra.aftercare.reveal', $repair->id) }}">@csrf<button class="btn light" type="submit">Show passcode</button></form>
@endif
@endif
@if(!in_array($repair->status, \App\Services\RaRepairAftercare::CLOSED, true))
<form method="POST" action="{{ route('ra.aftercare.passcode', $repair->id) }}" class="grid" style="margin-top:12px">@csrf
<label>Lock type <select name="kind">@foreach(\App\Services\RaRepairAftercare::KINDS as $k => $label)<option value="{{ $k }}" @selected(old('kind', $access->kind ?? 'pin') === $k)>{{ $label }}</option>@endforeach</select></label>
<label>PIN, password or pattern <input type="password" name="secret" autocomplete="off" maxlength="128" placeholder="Pattern example: 1-2-3-6-9"></label>
<button class="btn primary" type="submit">{{ $access ? 'Replace' : 'Save' }}</button></form>
@endif
</div>
@endif

@if($waiversOn)
<div class="card"><h2>Intake forms</h2>
@if($missing->isNotEmpty())<div class="alert warning">Still to agree: {{ $missing->pluck('title')->join(', ') }}.</div>@endif
@forelse($waivers as $w)
<p><strong>{{ $w->title }}</strong> (version {{ $w->template_version }}) · agreed by {{ $w->signed_name }} on {{ \Carbon\Carbon::parse($w->accepted_at)->format('j M Y H:i') }}</p>
@empty<p class="muted">The customer has not agreed to any forms for this repair.</p>@endforelse
@if(!in_array($repair->status, \App\Services\RaRepairAftercare::CLOSED, true))
@foreach($templates as $t)<a class="btn light" href="{{ route('ra.aftercare.form', [$repair->id, $t->id]) }}">Hand the screen to the customer: {{ $t->title }}</a> @endforeach
@if($templates->isEmpty())<p class="muted">No forms are set up yet. The shop owner adds them under Repair forms.</p>@endif
@endif
</div>
@endif

@if($reviewsOn)
<div class="card"><h2>Google review request</h2>
@if($review)<p>Status: <strong>{{ ucfirst($review->status) }}</strong>@if($review->skip_reason) ({{ str_replace('_', ' ', $review->skip_reason) }})@endif
@if($review->sent_at) · {{ \Carbon\Carbon::parse($review->sent_at)->format('j M Y H:i') }}@endif</p>
@else<p class="muted">A request goes out after the repair is collected, if the shop has review requests turned on.</p>@endif
@if(in_array(auth()->user()->ra_role, ['owner','manager','cashier'], true))
<form method="POST" action="{{ route('ra.aftercare.review-pref', $repair->id) }}">@csrf<input type="hidden" name="wants" value="{{ $wantsReviews ? 0 : 1 }}">
<button class="btn light" type="submit">{{ $wantsReviews ? 'This customer does not want review requests' : 'Allow review requests for this customer again' }}</button></form>
@endif
</div>
@endif
@endsection
