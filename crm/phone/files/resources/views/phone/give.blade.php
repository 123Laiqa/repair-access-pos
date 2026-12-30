@extends('layout')
@section('title', 'Give a task')
@section('back', route('dashboard'))
@section('content')
@php($P = \App\Services\PhoneScreens::class) @php($who = (int) old('owner_user_id', $staff->first()?->id)) @php($when = old('when', array_key_first($times)))
@php($dup = $staff->countBy(fn ($s) => $P::first($s))) @php($call = fn ($s) => $dup[$P::first($s)] > 1 ? $s->name : $P::first($s))
<form class="p-wide" method="post" action="{{ route('tasks.give.store') }}" id="p-give">@csrf
@if($staff->isEmpty())<p class="p-none">There is no one to give a task to yet. Add them in Staff logins first.</p>@else
<fieldset><legend>Who is it for?</legend><div class="p-people">@foreach($staff as $s)<label><input type="radio" name="owner_user_id" value="{{ $s->id }}" data-name="{{ $call($s) }}" @checked($who === $s->id) required><span><i class="p-face" style="background:{{ $P::colour($s) }}">{{ mb_substr($s->name, 0, 1) }}</i>{{ $call($s) }}</span></label>@endforeach</div></fieldset>
<label for="p-job">What needs doing?</label><textarea id="p-job" name="job" required maxlength="5000">{{ old('job') }}</textarea>
@php($picked = $clients->firstWhere('id', (int) old('client_id')))
<label for="p-client">Which customer? (if any)</label><div class="p-search"><input id="p-client" autocomplete="off" value="{{ $picked?->displayName() }}" role="combobox" aria-expanded="false" aria-controls="p-list">@include('phone._icon', ['i' => 'find', 'w' => 19])<input type="hidden" name="client_id" value="{{ $picked?->id }}">
<div id="p-list" role="listbox" hidden>@foreach($clients as $c)<button type="button" role="option" data-id="{{ $c->id }}">{{ $c->displayName() }}</button>@endforeach</div></div>
<fieldset><legend>When by?@if(config('crm.office_timezone') === 'Europe/London') (UK time)@endif</legend><div class="p-chips">@foreach($times as $k => $t)<label><input type="radio" name="when" value="{{ $k }}" @checked($when === $k)><span>{{ $t['label'] }}</span></label>@endforeach<label><input type="radio" name="when" value="pick" @checked($when === 'pick')><span>Pick</span></label></div>
<input type="datetime-local" name="pick" value="{{ old('pick') }}" aria-label="Day and time" id="p-pick" @if($when !== 'pick') hidden @endif></fieldset>
<label class="p-switch"><input type="hidden" name="check" value="0"><input type="checkbox" name="check" value="1" @checked(old('check', '1') === '1')><i></i>I check it before it closes</label>
<button class="p-btn main" id="p-send">Give it to {{ $call($staff->firstWhere('id', $who) ?? $staff->first()) }}</button>@endif
</form>
<script>(() => { const f = document.getElementById('p-give'); if (!f.elements.job) return; const box = document.getElementById('p-client'), list = document.getElementById('p-list'), id = f.elements.client_id;
f.addEventListener('change', e => { if (e.target.name === 'owner_user_id') document.getElementById('p-send').textContent = 'Give it to ' + e.target.dataset.name;
if (e.target.name === 'when') { const p = document.getElementById('p-pick'), on = e.target.value === 'pick'; p.hidden = !on; p.required = on; if (on) p.showPicker?.(); } });
const show = on => { list.hidden = !on; box.setAttribute('aria-expanded', on); };
const filter = () => { const q = box.value.trim().toLowerCase(); let n = 0; list.querySelectorAll('button').forEach(b => { b.hidden = !b.textContent.toLowerCase().includes(q); n += !b.hidden; }); show(n > 0); };
box.addEventListener('focus', filter); box.addEventListener('input', () => { id.value = ''; box.setCustomValidity(''); filter(); });
list.addEventListener('click', e => { const b = e.target.closest('button'); if (b) { box.value = b.textContent; id.value = b.dataset.id; box.setCustomValidity(''); show(false); } });
document.addEventListener('pointerdown', e => { if (!e.target.closest('.p-search')) show(false); });
f.addEventListener('submit', e => { if (box.value.trim() && !id.value) { e.preventDefault(); box.setCustomValidity('Choose a customer from the list, or empty the box.'); box.reportValidity(); return; } document.getElementById('p-send').disabled = true; }); })();</script>
@endsection
