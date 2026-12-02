@extends('ra.layout')
@section('title','All Junk')
@section('topbar','All Junk')
@section('content')
<div class="pagehead">
 <div><div class="eyebrow">CATALOGUE MANAGEMENT</div><h1>All Junk</h1><p class="sub">Restore items or safely remove unused records. Stock, repair history and shared models are protected by each module.</p></div>
 <a class="btn light" href="{{ route('ra.catalog2.home') }}">← Catalogue Overview</a>
</div>
<div class="card">
 <div class="quick">
  <a class="btn {{ $kind==='all'?'':'light' }}" href="{{ route('ra.junk.index') }}">All ({{ $counts->sum() }})</a>
  <a class="btn {{ $kind==='buy'?'':'light' }}" href="{{ route('ra.junk.index',['module'=>'buy']) }}">Buy From Us ({{ $counts->get('buy',0) }})</a>
  <a class="btn {{ $kind==='repairs'?'':'light' }}" href="{{ route('ra.junk.index',['module'=>'repairs']) }}">Repairs ({{ $counts->get('repairs',0) }})</a>
  <a class="btn {{ $kind==='accessories'?'':'light' }}" href="{{ route('ra.junk.index',['module'=>'accessories']) }}">Accessories ({{ $counts->get('accessories',0) }})</a>
  <a class="btn {{ $kind==='sell'?'':'light' }}" href="{{ route('ra.junk.index',['module'=>'sell']) }}">Sell To Us ({{ $counts->get('sell',0) }})</a>
  <a class="btn {{ $kind==='categories'?'':'light' }}" href="{{ route('ra.junk.index',['module'=>'categories']) }}">Categories ({{ $counts->get('categories',0) }})</a>
 </div>
 <form method="GET" action="{{ route('ra.junk.index') }}" class="actions">
  <input type="hidden" name="module" value="{{ $kind }}">
  <input name="q" class="input-search" value="{{ $search }}" placeholder="Search junk items" aria-label="Search junk items">
  <button class="btn" type="submit">Search</button>
 </form>
</div>
{{-- K03-K04 CATEGORY BULK RESTORE v1; each selected record is validated again on the server --}}
@if($canEdit && ($kind === 'all' || $kind === 'categories'))
<div class="card" id="ra-category-bulk-restore-panel">
 <h2>Restore selected categories</h2>
 <p class="tiny">Select up to 25 categories currently in Junk. Restore is all-or-nothing; no categories are permanently deleted. A subcategory can be restored only when its parent is already active and not in Junk. Restore the parent first if needed.</p>
 <form id="ra-category-bulk-restore" action="{{ route('ra.category.bulk-restore') }}" method="POST">
  @csrf
  <input type="hidden" name="return_to" value="{{ $kind }}">
  <button type="submit" class="btn soft small" id="ra-category-bulk-submit" disabled>Restore selected (0)</button>
  <span class="tiny" id="ra-category-bulk-count" role="status" aria-live="polite">No categories selected</span>
 </form>
</div>
@endif
<div class="card no-pad"><div class="table-wrap"><table>
 <thead><tr><th>Module</th><th>Item</th><th>Moved to Junk</th><th>Actions</th></tr></thead><tbody>
 @forelse($items as $item)
 @php
   $restoreRoute=['buy'=>'ra.retail.restore','repairs'=>'ra.counter-junk.restore','accessories'=>'ra.accessory-junk.restore','sell'=>'ra.sell.restore','categories'=>'ra.category.restore'][$item->kind];
   $deleteRoute=['buy'=>'ra.retail.permanent','repairs'=>'ra.counter-junk.permanent','accessories'=>'ra.accessory-junk.permanent','sell'=>'ra.sell.permanent','categories'=>'ra.category.permanent'][$item->kind];
   $names=['buy'=>'Buy From Us','repairs'=>'Repair Services','accessories'=>'Accessories','sell'=>'Sell To Us','categories'=>'Categories'];
 @endphp
 <tr>
  <td>{{ $names[$item->kind] }}</td>
  <td>
  @if($canEdit && $item->kind === 'categories')
   <label class="tiny" style="display:inline-flex;align-items:center;gap:7px;margin-right:8px;">
     <input type="checkbox" form="ra-category-bulk-restore" class="ra-category-bulk-check" name="category_ids[]" value="{{ $item->id }}" aria-label="Select category {{ $item->title }} for restore">
     Select
   </label>
  @endif
  <div class="table-title">{{ $item->title }}</div><div class="table-sub">{{ $item->detail }}</div>
 </td>
  <td>{{ $item->junked_at }}</td>
  <td><div class="actions">
   @if($canEdit)
   <form action="{{ route($restoreRoute,$item->id) }}" method="POST">
    @csrf
    @if($item->kind === 'categories')
     <input type="hidden" name="return_to" value="universal">
    @endif
    <button class="btn soft small" type="submit">Restore</button>
   </form>
   @endif
   @if($canPurge)
   <form action="{{ route($deleteRoute,$item->id) }}" method="POST" onsubmit="return confirm('Permanently delete this unused item? This cannot be undone. Items with protected history should be rejected.');">
    @csrf
    @method('DELETE')
    @if($item->kind === 'categories')
     <input type="hidden" name="return_to" value="universal">
    @endif
    <button class="btn danger small" type="submit">Permanent Delete</button>
   </form>
   @endif
   @unless($canEdit)<span class="tiny">View only</span>@endunless
  </div></td>
 </tr>
 @empty
 <tr><td colspan="4"><div class="empty"><b>No junk items found</b><p>Try another module or search.</p></div></td></tr>
 @endforelse
 </tbody></table></div></div>
<script>
/* K03-K04 CATEGORY BULK RESTORE v1; server validates scope, parents and dependencies. */
(function(){
 'use strict';
 var panel=document.getElementById('ra-category-bulk-restore-panel');
 var form=document.getElementById('ra-category-bulk-restore');
 var submit=document.getElementById('ra-category-bulk-submit');
 var counter=document.getElementById('ra-category-bulk-count');
 if(!panel || !form || !submit || !counter)return;
 var boxes=Array.from(document.querySelectorAll('.ra-category-bulk-check'));
 function update(){
  var count=boxes.filter(function(b){return b.checked}).length;
  submit.disabled=count<1 || count>25;
  submit.textContent='Restore selected ('+count+')';
  counter.textContent=count>25?'Maximum 25 categories per operation':(count?count+' selected; no permanent deletions':'No categories selected');
 }
 boxes.forEach(function(b){b.addEventListener('change',update)});
 form.addEventListener('submit',function(ev){
  if(submit.disabled || !confirm('Restore the selected Junk categories to their previous active states?'))ev.preventDefault();
 });
 update();
})();
</script>
@endsection
