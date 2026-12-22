@extends('ra.layout')
@section('title','Prepare a campaign')
@section('topbar','Marketing Studio')
@section('content')
@php $val = fn($k) => old($k, is_array($v[$k] ?? null) ? implode("\n", $v[$k]) : ($v[$k] ?? '')); @endphp
<div class="page-head"><div><div class="eyebrow">GOOGLE ADS</div><h1>{{ $k['name'] }}</h1><p class="muted">This makes a draft in the POS. Nothing goes to Google yet.</p></div></div>
@include('ra.marketing._tabs')
<form method="POST" action="{{ route('ra.marketing.campaigns.save') }}" class="card">@csrf
<input type="hidden" name="kind" value="{{ $kind }}">@if($edit)<input type="hidden" name="id" value="{{ $edit->id }}">@endif
<div class="field"><label for="c-branch">Which shop?</label><select id="c-branch" name="branch_id">@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) old('branch_id', $branch->id) === (int) $b->id)>{{ $b->name }}@if($b->postcode) ({{ $b->postcode }})@endif</option>@endforeach</select></div>
<div class="field"><label for="c-miles">How many miles around the shop? ({{ $k['min'] }} to {{ $k['max'] }})</label><input id="c-miles" type="number" name="miles" min="{{ $k['min'] }}" max="{{ $k['max'] }}" required value="{{ $val('miles') }}"></div>
<div class="field"><label for="c-budget">Daily budget (£)</label><input id="c-budget" name="budget" inputmode="decimal" required value="{{ $val('budget') }}"><p class="muted">£5 a day is a good start. You pay Google directly, about £152 in a full month at £5 a day.</p></div>
<div class="field"><label for="c-phone">Phone number for the call button</label><input id="c-phone" name="phone" required value="{{ $val('phone') }}"></div>
<div class="field"><label for="c-url">Website page the ad opens</label><input id="c-url" type="url" name="url" required placeholder="https://" value="{{ $val('url') }}"></div>
<div class="field"><label for="c-heads">Headlines (one on each line, 30 letters at most)</label><textarea id="c-heads" name="headlines" rows="8" required>{{ $val('headlines') }}</textarea></div>
<div class="field"><label for="c-desc">Descriptions (one on each line, 90 letters at most)</label><textarea id="c-desc" name="descriptions" rows="4" required>{{ $val('descriptions') }}</textarea></div>
<div class="field"><label for="c-words">Searches to show for (one on each line)</label><textarea id="c-words" name="keywords" rows="10" required>{{ $val('keywords') }}</textarea></div>
<p class="muted">Only say what is true for your shop. Don't suggest you are Apple, Samsung or any other maker, or approved by them unless you are.</p>
<button class="btn primary" type="submit">Save and check</button></form>
@endsection
