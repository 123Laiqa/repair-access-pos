@extends('ra.layout')
@section('title',$record['id']?'Edit trade-in condition':'Add trade-in condition')
@section('topbar','Trade-in conditions')
@section('content')
<div class="pagehead"><h1>{{ $record['id']?'Edit trade-in condition':'Add trade-in condition' }}</h1><a class="btn light" href="{{ route('ra.sell.conditions.index') }}">All conditions</a></div>
<form class="card" method="post" action="{{ $record['id']?route('ra.sell.conditions.update',$record['id']):route('ra.sell.conditions.store') }}">@csrf
@if($record['id'])@method('PATCH')<input type="hidden" name="version" value="{{ old('version',$record['version']) }}">@endif
<div class="field"><label for="condition-name">Condition name</label><input id="condition-name" name="name" required maxlength="80" value="{{ old('name',$record['name']) }}" placeholder="e.g. Excellent"></div>
<div class="field"><label for="condition-bullets">What should the customer check?</label>
<textarea id="condition-bullets" name="bullets" rows="5" aria-describedby="condition-bullets-help">{{ old('bullets',implode("\n",$record['bullets'])) }}</textarea>
<small id="condition-bullets-help">Enter one point per line. These appear as a list when a customer selects the condition.</small></div>
<fieldset><legend>Which devices use this condition?</legend>
<label><input type="radio" name="scope_mode" value="global" @checked(old('scope_mode',$record['scope_mode'])==='global')> All devices</label>
<label><input type="radio" name="scope_mode" value="selected" @checked(old('scope_mode',$record['scope_mode'])==='selected')> Selected device types, brands or models</label>
<div id="scope-picker" data-search="{{ route('ra.sell.conditions.options') }}">
<div class="form-grid"><div class="field"><label for="scope-kind">Browse by</label><select id="scope-kind"><option value="type">Device type</option><option value="brand">Brand</option><option value="model">Model</option></select></div>
<div class="field"><label for="scope-search">Find a catalogue entry</label><input type="search" maxlength="100" id="scope-search" autocomplete="off" placeholder="Search the device library"></div></div>
<p id="scope-status" aria-live="polite"></p><div id="scope-results" class="actions" aria-label="Matching catalogue entries"></div>
<h3>Selected entries</h3><ul id="scope-selected">@foreach($selected as $key=>$label)
<li data-target="{{ $key }}"><input type="hidden" name="targets[]" value="{{ $key }}"><span>{{ $label }}</span> <button type="button" class="btn light" aria-label="Remove {{ $label }}">Remove</button></li>
@endforeach</ul><p>Choosing a device type includes its brands and models. Choosing a brand includes its models.</p></div>
</fieldset>
@if($record['id'] && !$record['active'])
<label><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" @checked(old('active',0))> Reactivate this condition</label>
@else
<input type="hidden" name="active" value="1">
@endif
<p><button class="btn" type="submit">Save condition</button></p>
</form>
@if($record['id'] && $record['active'])
<details class="card"><summary>Archive condition</summary><p>Customers will no longer see this condition. Its prices and past requests remain on record.</p>
<form method="post" action="{{ route('ra.sell.conditions.archive',$record['id']) }}">@csrf<input type="hidden" name="version" value="{{ $record['version'] }}">
<button class="btn danger" type="submit">Archive {{ $record['name'] }}</button></form></details>
@endif
<script>
(() => {
    const picker=document.getElementById('scope-picker');
    const form=picker.closest('form'), search=document.getElementById('scope-search'), kind=document.getElementById('scope-kind');
    const results=document.getElementById('scope-results'), list=document.getElementById('scope-selected'), status=document.getElementById('scope-status');
    const choices=new Map([...list.children].map(li=>[li.dataset.target,li]));
    let timer, sequence=0;
    function select(item) {
        if (choices.has(item.key)) return;
        const li=document.createElement('li'), input=document.createElement('input'), button=document.createElement('button');
        li.dataset.target=item.key;
        input.type='hidden'; input.name='targets[]'; input.value=item.key;
        button.type='button'; button.className='btn light'; button.textContent='Remove'; button.setAttribute('aria-label','Remove '+item.label);
        li.append(input,document.createTextNode(item.label+' '),button); list.appendChild(li); choices.set(item.key,li);
    }
    list.addEventListener('click',e=>{
        if (!e.target.matches('button')) return;
        const li=e.target.closest('li'); choices.delete(li.dataset.target); li.remove(); schedule(0);
    });
    async function load(id) {
        const url=new URL(picker.dataset.search,location.origin); url.searchParams.set('kind',kind.value); url.searchParams.set('q',search.value);
        try {
            const res=await fetch(url,{headers:{Accept:'application/json'}});
            if (!res.ok) throw new Error();
            const data=await res.json(); if (id!==sequence) return;
            results.replaceChildren();
            for (const item of data.items) {
                const button=document.createElement('button'); button.type='button'; button.className='btn light';
                button.textContent=item.label; button.disabled=choices.has(item.key);
                button.addEventListener('click',()=>{ select(item); button.disabled=true; status.textContent='Added '+item.label; });
                results.appendChild(button);
            }
            status.textContent=data.more?'Showing 25 matches. Type more to narrow your search.':(data.items.length?'Choose an entry to add it.':'No matching entries.');
        } catch {
            if (id===sequence) { results.replaceChildren(); status.textContent='Could not load the catalogue. Change the search to try again.'; }
        }
    }
    function schedule(delay=200) {
        clearTimeout(timer); const id=++sequence; results.replaceChildren();
        if (picker.hidden) return;
        status.textContent='Searching…'; timer=setTimeout(()=>load(id),delay);
    }
    function toggle() { picker.hidden=form.elements.scope_mode.value!=='selected'; schedule(0); }
    form.querySelectorAll('[name=scope_mode]').forEach(input=>input.addEventListener('change',toggle));
    search.addEventListener('input',()=>schedule()); kind.addEventListener('change',()=>schedule(0)); toggle();
})();
</script>
@endsection
