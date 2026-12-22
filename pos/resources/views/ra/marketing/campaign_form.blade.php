@extends('ra.layout')
@section('title','Prepare a campaign')
@section('topbar','Marketing Studio')
@section('content')
@php $val = fn($k) => old($k, is_array($v[$k] ?? null) ? implode("\n", $v[$k]) : ($v[$k] ?? '')); @endphp
<div class="page-head"><div><div class="eyebrow">GOOGLE ADS</div><h1>{{ $k['name'] }}</h1><p class="muted">{{ $wordsOnly ? 'Change the words below. Nothing changes at Google until you approve it on the next page.' : 'This makes a draft in the POS. Nothing goes to Google yet.' }}</p></div></div>
@include('ra.marketing._tabs')
@if($step === 'repairs')<p class="notice">We added repair searches, with some phone models. Take out any you don't repair.</p>
@elseif($step === 'trim')<p class="notice">We took out the buying, selling and accessory searches. Put back any that bring you customers.</p>
@elseif($step === 'fix')<p class="notice">We took out what Google refused. Add new wording if you like, as long as it is true for your shop.</p>@endif
<form method="POST" action="{{ route('ra.marketing.campaigns.save') }}" class="card">@csrf
<input type="hidden" name="kind" value="{{ $kind }}">@if($edit)<input type="hidden" name="id" value="{{ $edit->id }}">@endif
@foreach((array) old('does', $v['does'] ?? []) as $x)<input type="hidden" name="does[]" value="{{ $x }}">@endforeach
@unless($wordsOnly)
<div class="field"><label for="c-branch">Which shop?</label><select id="c-branch" name="branch_id">@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) old('branch_id', $branch->id) === (int) $b->id)>{{ $b->name }}@if($b->postcode) ({{ $b->postcode }})@endif</option>@endforeach</select></div>
<div class="field"><label for="c-miles">How many miles around the shop? ({{ $k['min'] }} to {{ $k['max'] }})</label><input id="c-miles" type="number" name="miles" min="{{ $k['min'] }}" max="{{ $k['max'] }}" required value="{{ $val('miles') }}"></div>
<div class="field"><label for="c-budget">Daily budget (£)</label><input id="c-budget" name="budget" inputmode="decimal" required value="{{ $val('budget') }}"><p class="muted">£5 a day is a good start. You pay Google directly, about £152 in a full month at £5 a day.</p></div>
<div class="field"><label for="c-phone">Phone number for the call button</label><input id="c-phone" name="phone" required value="{{ $val('phone') }}"></div>
@endunless
<div class="field"><label for="c-url">Website page the ad opens</label><input id="c-url" type="url" name="url" required placeholder="https://" value="{{ $val('url') }}"><p class="muted">Your contact page is usually the safest choice. Google can object to pages showing makers' logos.</p></div>
<div class="field"><label for="c-heads">Headlines (one on each line, 30 letters at most)</label><textarea id="c-heads" name="headlines" rows="8" required>{{ $val('headlines') }}</textarea></div>
<div class="field"><label for="c-desc">Descriptions (one on each line, 90 letters at most)</label><textarea id="c-desc" name="descriptions" rows="4" required>{{ $val('descriptions') }}</textarea></div>
<div class="field"><label for="c-words">Searches to show for (one on each line)</label><textarea id="c-words" name="keywords" rows="10" required>{{ $val('keywords') }}</textarea></div>
@if($ideas)<div class="field"><button class="btn light" type="button" id="c-ideas">Find more searches with Google</button><p class="muted" id="c-ideas-msg" role="status"></p><div id="c-ideas-list" style="display:flex;flex-wrap:wrap;gap:8px"></div></div>
<script>
document.getElementById('c-ideas').onclick = async function () {
    const msg = document.getElementById('c-ideas-msg'), list = document.getElementById('c-ideas-list'), box = document.getElementById('c-words');
    this.disabled = true; msg.textContent = 'Asking Google…'; list.textContent = '';
    try {
        const r = await fetch(@json(route('ra.marketing.campaigns.ideas')), {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())}, body: JSON.stringify({keywords: box.value})});
        const d = await r.json();
        if (!r.ok) throw new Error(d.message || 'Google could not be asked. Try again.');
        msg.textContent = d.ideas.length ? 'Press one to add it. The number is searches a month across the UK.' : 'Google has no more ideas for these searches.';
        d.ideas.forEach(i => { const b = document.createElement('button'); b.type = 'button'; b.className = 'btn light small'; b.textContent = i.text + ' (' + i.searches.toLocaleString('en-GB') + ')'; b.onclick = () => { box.value = box.value.trim() + '\n' + i.text; b.remove(); }; list.append(b); });
    } catch (e) { msg.textContent = e.message; }
    this.disabled = false;
};
</script>@endif
<p class="muted">Only say what is true for your shop. Don't suggest you are Apple, Samsung or any other maker, or approved by them unless you are.</p>
<button class="btn primary" type="submit">Save and check</button></form>
@endsection
