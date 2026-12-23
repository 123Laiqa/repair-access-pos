@extends('ra.layout')
@section('title','Ticket statuses')
@section('topbar','Repair management')
@section('content')
@php($T = \App\Services\Tickets\RaTicketTools::class)
<style>.ts-row{display:grid;grid-template-columns:34px minmax(150px,1fr) 150px 170px auto;gap:10px;align-items:center;padding:10px 4px;border-top:1px solid var(--stroke);background:#fff}.ts-row.drag{opacity:.5}.ts-move{display:flex;flex-direction:column}.ts-move button{border:0;background:none;color:#56697e;cursor:pointer;min-width:34px;min-height:24px;line-height:1;font-size:14px}.ts-row form.ts-f{display:contents}.ts-act{display:flex;gap:6px;justify-content:flex-end}.ts-in{font-size:12.5px;color:#56697e}
@media(max-width:760px){.ts-row{grid-template-columns:34px 1fr 1fr}.ts-row .ts-name{grid-column:2/4}.ts-row select{grid-column:2}.ts-row .ts-in{grid-column:3}.ts-row .ts-act{grid-column:2/4;justify-content:flex-start}}</style>
<div class="pagehead"><div><div class="eyebrow">Repairs</div><h1>Ticket statuses</h1><p class="sub">Rename them, change the colours and add your own. Each one belongs to a stage. Customers are told the stage, not your own name for it.</p></div><a class="btn soft" href="{{ route('ra.repairs') }}">All tickets</a></div>
<div class="card"><h2>Add a status</h2><form method="POST" action="{{ route('ra.tickets.statuses.save') }}" class="form-grid">@csrf
<div class="field"><label for="n-n">Name</label><input id="n-n" name="name" maxlength="40" required value="{{ old('name') }}" placeholder="Such as: Waiting for customer call"></div>
<div class="field"><label for="n-s">Stage it belongs to</label><select id="n-s" name="stage" required>@foreach($T::STAGES as $k => $v)@continue($k === 'collected')<option value="{{ $k }}" @selected(old('stage') === $k)>{{ $v[0] }}</option>@endforeach</select></div>
<div class="field"><label for="n-c">Colour</label><select id="n-c" name="colour">@foreach($T::COLOURS as $k => $v)<option value="{{ $k }}" @selected(old('colour', 'blue') === $k)>{{ $v[0] }}</option>@endforeach</select></div>
<div class="field"><label>&nbsp;</label><button class="btn">Add status</button></div></form></div>
<div class="card"><h2>Your statuses</h2><p class="tiny">This is the order staff see in lists. Use the arrows to move one.</p><div id="ts">
@foreach($rows as $s)@php($c = $T::COLOURS[$s->colour] ?? $T::COLOURS['grey'])
<div class="ts-row" data-id="{{ $s->id }}"><div class="ts-move"><button type="button" data-by="-1" aria-label="Move {{ $s->name }} up">▲</button><button type="button" data-by="1" aria-label="Move {{ $s->name }} down">▼</button></div>
<form method="POST" class="ts-f" action="{{ route('ra.tickets.statuses.save', $s->id) }}">@csrf<input class="ts-name" name="name" maxlength="40" required value="{{ $s->name }}" aria-label="Name" style="background:{{ $c[1] }};color:{{ $c[2] }};font-weight:700">
<select name="colour" aria-label="Colour of {{ $s->name }}">@foreach($T::COLOURS as $k => $v)<option value="{{ $k }}" @selected($s->colour === $k)>{{ $v[0] }}</option>@endforeach</select>
<span class="ts-in">{{ $s->is_main ? 'Built-in stage' : 'In '.$T::STAGES[$s->stage][0].($used[$s->id] ?? 0 ? ', '.$used[$s->id].($used[$s->id] == 1 ? ' ticket' : ' tickets') : '') }}</span><div class="ts-act"><button class="btn soft small">Save</button>@unless($s->is_main)<button class="btn light small" form="rm-{{ $s->id }}" aria-label="Remove {{ $s->name }}">Remove</button>@endunless</div></form></div>
@endforeach</div>@foreach($rows->where('is_main', false) as $s)<form id="rm-{{ $s->id }}" method="POST" action="{{ route('ra.tickets.statuses.remove', $s->id) }}" onsubmit="return confirm('Remove this status? Tickets using it go back to the built-in one.')">@csrf @method('DELETE')</form>@endforeach</div>
<script>
(()=>{const box=document.getElementById('ts');box.addEventListener('click',async e=>{const b=e.target.closest('[data-by]');if(!b)return;const r=b.closest('.ts-row');const o=b.dataset.by<0?r.previousElementSibling:r.nextElementSibling;if(!o)return;b.dataset.by<0?o.before(r):o.after(r);b.focus();
const f=new FormData();f.append('_token','{{ csrf_token() }}');box.querySelectorAll('.ts-row').forEach(x=>f.append('ids[]',x.dataset.id));let ok=false;try{ok=(await fetch('{{ route('ra.tickets.statuses.order') }}',{method:'POST',body:f,headers:{Accept:'application/json'}})).ok}catch(x){}if(!ok)alert('The order was not saved. Please try again.')})})();
</script>
@endsection
