@extends('ra.layout')
@section('title','Branch repair settings')
@section('topbar','Website settings')
@section('content')
<style>
.branch-rules{max-width:920px}.branch-rules fieldset{border:0;padding:0;margin:18px 0;min-width:0}.branch-rules legend,.branch-rules label.field-title{font-weight:700;margin-bottom:8px;display:block}.branch-rules .choices{display:flex;flex-wrap:wrap;gap:8px}.branch-rules .choices label{display:flex;align-items:center;gap:7px;padding:8px 12px;border:1px solid #c9d3df;border-radius:8px}.branch-rules input[type=checkbox]{width:18px;height:18px}.branch-rules .result-list{display:grid;gap:6px;max-height:230px;overflow:auto;margin:8px 0}.branch-rules .result-list label{display:flex;align-items:center;gap:8px;padding:5px}.branch-rules .targets{display:flex;flex-wrap:wrap;gap:6px}.branch-rules .targets button{font:inherit;padding:4px 8px;border-radius:6px;border:1px solid #a9bacb;cursor:pointer;background:#edf4f9}.branch-rules .field{margin:12px 0}.branch-rules [hidden]{display:none!important}
</style>
<div class="branch-rules">
<div class="pagehead"><div><div class="eyebrow">Website settings</div><h1>Branch repair settings</h1>
<p class="sub">Every branch starts with the shop’s published repair catalogue and prices. Choose exceptions for individual branches below.</p></div></div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice" role="alert">{{ $errors->first() }}</div>@endif
<form class="card" method="post" action="{{ route('ra.website.branch_repairs.save') }}" id="rule-form">@csrf
<fieldset><legend>Branches to update</legend><div class="choices">@forelse($branches as $id=>$name)<label><input type="checkbox" name="branches[]" value="{{ $id }}">{{ $name }}</label>@empty<p>No active branches.</p>@endforelse</div></fieldset>
<div class="field"><label for="scope">Apply to</label><select name="scope" id="scope">@foreach(\App\Services\BranchRepairRules::SCOPES as $key=>$name)<option value="{{ $key }}" @selected($scope===$key)>{{ $name }}</option>@endforeach</select></div>
<div class="field"><label for="filter-items">Find items</label><input id="filter-items" type="search" placeholder="Search by name"></div>
<div class="result-list" id="matches"></div><p id="search-status" role="status" class="tiny"></p>
<div class="targets" id="chosen" aria-label="Selected items"></div>
<div class="field"><label for="rule-action">Change</label><select id="rule-action" name="action">
<option value="disable">Switch off at these branches</option><option value="enable">Remove this availability restriction</option>
<option value="price">Set branch repair price</option><option value="default_price">Use shop repair price</option><option value="inherit">Reset selected exceptions to shop defaults</option>
</select></div>
<div class="field" id="price-row" hidden><label for="rule-price">Price per repair (£)</label><input id="rule-price" name="price" type="number" min="0" step="0.01" max="999999.99"></div>
<p class="tiny">Switching off a device type or brand also switches off its matching repairs. A price change never enables a disabled repair.</p>
<button type="submit" class="btn" id="save-rule" disabled>Apply to selected branches</button>
<noscript>Enable JavaScript to search and choose multiple catalogue items.</noscript>
</form>
<div class="card"><h2>Branch exceptions</h2><div class="table-wrap"><table><thead><tr><th>Branch</th><th>Applies to</th><th>Availability</th><th>Price</th></tr></thead><tbody>
@forelse($rules as $rule)<tr><td>{{ $rule->branch_name }}</td><td>{{ $labels[$rule->scope]->get($rule->target_id,'Archived item') }}</td><td>{{ $rule->disabled?'Switched off':'Shop default' }}</td><td>{{ $rule->price_pence===null?'Shop price':'£'.number_format($rule->price_pence/100,2) }}</td></tr>
@empty<tr><td colspan="4">All branches use shop defaults.</td></tr>@endforelse
</tbody></table></div>{{ $rules->withQueryString()->links() }}</div></div>
<script>
(()=>{
 const form=document.querySelector('#rule-form'), scope=form.querySelector('#scope'), action=form.querySelector('#rule-action');
 const matches=form.querySelector('#matches'), selected=form.querySelector('#chosen'), filter=form.querySelector('#filter-items');
 const status=form.querySelector('#search-status'), save=form.querySelector('#save-rule'), price=form.querySelector('#rule-price');
 const picks=new Map();let results=Object.entries(@json($options)).map(([id,label])=>({id,label})),version=0,timer;
 function controls(){
   const service=scope.value==='service';
   for(const o of action.options){if(['price','default_price'].includes(o.value))o.disabled=!service;}
   if(action.selectedOptions[0].disabled)action.value='disable';
   price.disabled=action.value!=='price';price.required=!price.disabled;form.querySelector('#price-row').hidden=price.disabled;
   save.disabled=!(picks.size && form.querySelector('[name="branches[]"]:checked'));
 }
 function draw(){
   matches.replaceChildren();selected.replaceChildren();
   for(const {id,label} of results){
     const row=document.createElement('label'),box=document.createElement('input');box.type='checkbox';box.checked=picks.has(String(id));
     box.onchange=()=>{if(box.checked)picks.set(String(id),label);else picks.delete(String(id));draw()};
     row.append(box,document.createTextNode(label));matches.append(row);
   }
   for(const [id,label] of picks){const chip=document.createElement('button'), hidden=document.createElement('input');chip.type='button';
     chip.textContent=label+' ×';chip.setAttribute('aria-label','Remove '+label);chip.onclick=()=>{picks.delete(id);draw()};
     hidden.type='hidden';hidden.name='targets[]';hidden.value=id;selected.append(chip,hidden);}
   status.textContent=results.length===60?'Showing 60 matches. Type more to narrow the list.':results.length+' matches';
   controls();
 }
 function search(){const current=++version;clearTimeout(timer);results=[];draw();status.textContent='Searching…';
   timer=setTimeout(async()=>{try{const url=new URL(form.action);url.searchParams.set('scope',scope.value);url.searchParams.set('q',filter.value);
     const res=await fetch(url,{headers:{Accept:'application/json'}});if(!res.ok)throw Error();const data=await res.json();
     if(current===version){results=data.options;draw()}
   }catch{if(current===version)status.textContent='Search unavailable. Edit the search to retry.'}},180);
 }
 filter.oninput=search;scope.onchange=()=>{picks.clear();filter.value='';search()};form.onchange=controls;draw();
})();
</script>
@endsection
